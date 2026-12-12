<?php

declare(strict_types=1);

namespace Tests\Feature\Tables;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Tables\GuestContact;
use App\Domain\Tables\TableReservationLinks;
use App\Domain\Tables\TableReservationService;
use App\Domain\Tables\TableWaitlistService;
use App\Livewire\Public\TableBooking;
use App\Mail\TableReservationMail;
use App\Models\Appointment;
use App\Models\TableReservation;
use App\Models\TableShift;
use App\Models\TableWaitlistEntry;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Feature\Tables\Support\TableFixtures;
use Tests\TestCase;

/**
 * Spec 006: javni JSON API, stranica rezervacije, link gosta (izmjena/otkaz), lista cekanja, obavijesti i widget.
 */
final class PublicTableFlowTest extends TestCase
{
    use DatabaseTransactions;
    use TableFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('table-booking|127.0.0.1');
        RateLimiter::clear('table-waitlist|127.0.0.1');
    }

    public function test_availability_and_reservation_through_the_api(): void
    {
        Mail::fake();
        $r = $this->makeRestaurant();
        $this->makeTable($r, 'S1', 1, 4);
        $slug = $r['location']->public_slug;
        $date = $this->futureDate();
        app(TenantContext::class)->forget();

        /** @var array{slots: list<array{starts_at: string}>} $json */
        $json = $this->getJson("/public/tables/{$slug}/availability?date={$date}&party_size=2")->assertOk()->json();
        $this->assertNotEmpty($json['slots']);
        $this->assertArrayNotHasKey('table_ids', $json['slots'][0]);

        $start = $json['slots'][0]['starts_at'];
        /** @var array{status: string, manage_url: string|null} $res */
        $res = $this->postJson("/public/tables/{$slug}/reservations", ['starts_at' => $start, 'party_size' => 2, 'name' => 'Amra Test', 'phone' => '+387 61 111 222', 'email' => 'amra@example.test', 'notes' => 'bez glutena', 'occasion' => 'birthday'])->assertCreated()->json();
        $this->assertSame('confirmed', $res['status']);
        $this->assertNotNull($res['manage_url']);

        // isti termin vise nije slobodan
        $this->postJson("/public/tables/{$slug}/reservations", ['starts_at' => $start, 'party_size' => 2, 'name' => 'Drugi Gost', 'phone' => '+387 61 111 333'])->assertStatus(409);
        $this->getJson("/public/tables/{$slug}/availability?date={$date}&party_size=2")->assertOk();
    }

    public function test_api_validation_and_disabled_location_are_404(): void
    {
        $r = $this->makeRestaurant([], ['table_booking_enabled' => false]);
        $slug = $r['location']->public_slug;
        app(TenantContext::class)->forget();

        $this->getJson("/public/tables/{$slug}/availability?date=2030-01-01&party_size=2")->assertNotFound();
        $this->postJson('/public/tables/nema-ga/reservations', [])->assertNotFound();

        $r2 = $this->makeRestaurant();
        app(TenantContext::class)->forget();
        $this->postJson("/public/tables/{$r2['location']->public_slug}/reservations", ['party_size' => 2])->assertStatus(422);
    }

    public function test_confirmation_email_is_neutral_and_reminder_command_sends_once(): void
    {
        Mail::fake();
        $r = $this->makeRestaurant();
        $this->makeTable($r, 'S1', 1, 4);
        $booking = app(TableReservationService::class)->book($r['location'], $this->at($this->futureDate(1), '18:00'), 2, new GuestContact('Amra Test', '+38761111222', 'amra@example.test', 'sr'), 'online', 'alergija na kikiriki');

        Mail::assertSent(TableReservationMail::class, function (TableReservationMail $m): bool {
            $html = $m->render();

            return $m->kind === 'confirmed' && ! str_contains($html, 'kikiriki') && ! str_contains($html, '38761111222') && str_contains($html, 'rezervacij');
        });

        // potvrda mora biti starija od sat vremena da bi podsjetnik isao
        TableReservation::query()->whereKey($booking->appointment->id)->update(['confirmation_sent_at' => now()->subHours(3)]);
        $this->travelTo(CarbonImmutable::parse($booking->slot->start)->subHours(10));
        $this->artisanCommand('tables:send-reminders')->assertSuccessful();
        $this->artisanCommand('tables:send-reminders')->assertSuccessful();
        Mail::assertSent(TableReservationMail::class, fn (TableReservationMail $m): bool => $m->kind === 'reminder');
        $this->assertSame(1, Mail::sent(TableReservationMail::class, fn (TableReservationMail $m): bool => $m->kind === 'reminder')->count());
    }

    public function test_guest_manage_link_shows_cancels_and_changes_and_unsigned_is_rejected(): void
    {
        $r = $this->makeRestaurant();
        $this->makeTable($r, 'S1', 1, 4);
        $date = $this->futureDate();
        $booking = app(TableReservationService::class)->book($r['location'], $this->at($date, '18:00'), 2, new GuestContact('Amra Test', '+38761111222', null, 'sr'));
        $url = TableReservationLinks::manageUrl($booking->appointment);
        $this->assertNotNull($url);
        app(TenantContext::class)->forget();

        $this->get('/rezervacija-stola/'.$r['organization']->id.'/'.$booking->appointment->id)->assertForbidden();
        $this->get($url)->assertOk()->assertSee(__('tables.manage.cancel'))->assertDontSee('Amra Test');

        $parts = parse_url($url);
        $update = str_replace('/rezervacija-stola/'.$r['organization']->id.'/'.$booking->appointment->id, '/rezervacija-stola/'.$r['organization']->id.'/'.$booking->appointment->id.'/otkaz', $url);
        $this->assertIsArray($parts);
        // potpis vazi samo za tacnu rutu: otkaz se radi potpisanim linkom iz stranice
        $this->post($update)->assertForbidden();

        $page = $this->get($url)->getContent();
        preg_match('#action="([^"]*otkaz[^"]*)"#', (string) $page, $m);
        $this->assertNotEmpty($m[1] ?? null);
        $this->post(html_entity_decode($m[1]))->assertRedirect();

        app(TenantContext::class)->set($r['organization']->id);
        $this->assertSame('cancelled', Appointment::query()->find($booking->appointment->id)?->status->value);
    }

    public function test_livewire_page_books_and_offers_waitlist_when_full(): void
    {
        Mail::fake();
        $r = $this->makeRestaurant();
        $this->makeTable($r, 'S1', 1, 4);
        $slug = $r['location']->public_slug;
        $date = $this->futureDate();
        $start = $this->at($date, '18:00')->toIso8601String();
        app(TenantContext::class)->forget();

        /** @var Testable $booking */
        $booking = Livewire::test(TableBooking::class, ['slug' => $slug]);
        $booking
            ->set('date', $date)->set('party', 2)->set('slot', $start)
            ->set('name', 'Amra Test')->set('phone', '+387 61 111 222')->set('email', 'amra@example.test')->set('privacy', true)
            ->call('submit')
            ->assertSet('error', null);
        $booking->assertSee(__('tables.public.done_confirmed_title'));

        // sto je zauzet u 18:00 -> druga rezervacija istog termina pada, a za pun dan lista cekanja
        $page = Livewire::test(TableBooking::class, ['slug' => $slug])->set('date', $date)->set('party', 2)->set('slot', $start)
            ->set('name', 'Drugi Gost')->set('phone', '+387 61 111 333')->set('privacy', true)->call('submit');
        $page->assertSet('error', __('tables.public.slot_taken'));

        $entry = null;
        Livewire::test(TableBooking::class, ['slug' => $slug])->set('date', $date)->set('party', 2)
            ->set('name', 'Cekam Sto')->set('phone', '+387 61 222 333')->set('email', 'ceka@example.test')->set('privacy', true)
            ->call('joinWaitlist')->assertSet('waitlisted', true);
        app(TenantContext::class)->set($r['organization']->id);
        $entry = TableWaitlistEntry::query()->first();
        $this->assertNotNull($entry);
        $this->assertSame('ceka@example.test', EncryptedBinary::decrypt($entry->guest_email_enc));
    }

    public function test_waitlist_is_notified_when_a_table_frees_up(): void
    {
        Mail::fake();
        $r = $this->makeRestaurant(['slot_interval_min' => 30]);
        $this->makeTable($r, 'S1', 1, 4);
        $date = $this->futureDate();
        $service = app(TableReservationService::class);
        // jedini slobodan termin dana je 12:00 (vecernja smjena je ugasena)
        $first = $service->book($r['location'], $this->at($date, '12:00'), 2, new GuestContact('A Test', '+38761111222'), 'staff');
        TableShift::query()->where('location_id', $r['location']->id)->where('starts_at', '>', '17:00:00')->update(['active' => false]);
        TableShift::query()->where('location_id', $r['location']->id)->where('starts_at', '12:00:00')->update(['last_seating_at' => '12:00:00']);
        app(TableWaitlistService::class)->join($r['location'], new GuestContact('Ceka Sto', '+38761222333', 'ceka@example.test'), $date, 2, '11:00', '13:00');

        $service->cancel($first->appointment, 'staff_request');

        Mail::assertSent(TableReservationMail::class, fn (TableReservationMail $m): bool => $m->kind === 'waitlist');
        $this->assertSame('notified', TableWaitlistEntry::query()->first()?->status);
    }

    public function test_widget_and_profile_show_table_reservation_for_restaurants(): void
    {
        $r = $this->makeRestaurant();
        $this->makeTable($r, 'S1', 1, 4);
        $slug = $r['location']->public_slug;
        app(TenantContext::class)->forget();

        /** @var array{type: string, labels: array{book: string}, book_url: string} $widget */
        $widget = $this->getJson("/public/widget/{$slug}")->assertOk()->json();
        $this->assertSame('table', $widget['type']);
        $this->assertSame(__('tables.widget.book'), $widget['labels']['book']);
        $this->assertStringContainsString('rezervacija-stola', $widget['book_url']);
    }
}
