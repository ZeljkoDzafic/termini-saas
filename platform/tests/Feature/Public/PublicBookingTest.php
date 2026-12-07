<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Domain\Scheduling\PublicBookingService;
use App\Domain\Scheduling\SlotNoLongerAvailableException;
use App\Enums\AppointmentStatus;
use App\Enums\BookingMode;
use App\Livewire\Public\BookAppointment;
use App\Models\Appointment;
use App\Models\PatientIdentity;
use App\Models\PracticeRelationship;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Spec 002 UX-05 / PX-06 — online zakazivanje sa javnog profila.
 *
 * @phpstan-import-type Practice from PracticeSchedulingFixtures
 */
final class PublicBookingTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    /**
     * @return Practice
     */
    private function publicPractice(BookingMode $mode = BookingMode::Direct): array
    {
        $practice = $this->makeBookablePractice();
        $practice['location']->forceFill(['public_listed' => true, 'public_slug' => 'test-'.substr((string) $practice['location']->id, 0, 8), 'emergency_phone' => '+387 51 000 111'])->save();
        $practice['service']->forceFill(['public' => true, 'booking_mode' => $mode->value])->save();
        app(TenantContext::class)->forget();
        RateLimiter::clear('public-booking|127.0.0.1');

        return $practice;
    }

    private function slotKey(string $providerId, CarbonImmutable $start): string
    {
        return $providerId.'|'.$start->utc()->toIso8601String();
    }

    public function test_page_shows_business_phone_above_form_and_free_times(): void
    {
        $practice = $this->publicPractice();
        $tomorrow = $this->tomorrowAt();

        $this->get('/ordinacije/'.$practice['location']->public_slug.'/zakazi')
            ->assertOk()
            ->assertSeeInOrder([__('ui.book_contact'), '+387 51 000 111', __('ui.book_step_service')]);

        Livewire::test(BookAppointment::class, ['slug' => $practice['location']->public_slug])
            ->call('chooseService', $practice['service']->id)
            ->call('chooseDate', $tomorrow->toDateString())
            ->assertSee('10:00');
    }

    public function test_guest_sends_request_that_staff_confirms_and_patient_appears_in_practice(): void
    {
        $practice = $this->publicPractice(BookingMode::Direct);
        $start = $this->tomorrowAt('10:00');

        $guest = Livewire::test(BookAppointment::class, ['slug' => $practice['location']->public_slug])
            ->call('chooseService', $practice['service']->id)
            ->call('chooseDate', $start->toDateString())
            ->call('chooseSlot', $this->slotKey($practice['provider']->id, $start))
            ->set('name', 'Gost Pacijent')
            ->set('phone', '+387 61 000 000')
            ->set('privacy', true)
            ->call('submit');
        $guest->assertSet('error', null);
        $guest->assertSee(__('ui.book_done_requested_title'));

        app(TenantContext::class)->set($practice['organization']->id);
        $appointment = Appointment::query()->where('source', PublicBookingService::SOURCE)->sole();

        // Gost NIKAD ne dobija automatsku potvrdu, ni za direct uslugu.
        $this->assertSame(AppointmentStatus::Requested, $appointment->status);
        $this->assertTrue(PracticeRelationship::query()->where('patient_identity_id', $appointment->patient_identity_id)->where('status', 'active')->exists());
    }

    public function test_guest_must_accept_privacy_and_honeypot_blocks_bots(): void
    {
        $practice = $this->publicPractice();
        $start = $this->tomorrowAt('10:00');

        $component = Livewire::test(BookAppointment::class, ['slug' => $practice['location']->public_slug])
            ->call('chooseService', $practice['service']->id)
            ->call('chooseDate', $start->toDateString())
            ->call('chooseSlot', $this->slotKey($practice['provider']->id, $start))
            ->set('name', 'Gost')
            ->set('phone', '061000000');

        $component->call('submit')->assertHasErrors(['privacy']);
        $component->set('privacy', true)->set('website', 'spam.example')->call('submit');

        app(TenantContext::class)->set($practice['organization']->id);
        $this->assertSame(0, Appointment::query()->where('source', PublicBookingService::SOURCE)->count());
    }

    public function test_signed_in_patient_gets_confirmed_direct_booking_and_double_click_is_idempotent(): void
    {
        $practice = $this->publicPractice(BookingMode::Direct);
        $start = $this->tomorrowAt('11:00');
        $user = User::query()->create(['email' => 'pacijent-'.uniqid().'@example.test'])->refresh();
        $patient = PatientIdentity::create(['user_id' => $user->id]);

        $this->actingAs($user);

        $component = Livewire::test(BookAppointment::class, ['slug' => $practice['location']->public_slug])
            ->call('chooseService', $practice['service']->id)
            ->call('chooseDate', $start->toDateString())
            ->call('chooseSlot', $this->slotKey($practice['provider']->id, $start))
            ->call('submit')
            ->assertSee(__('ui.book_done_confirmed_title'));

        $service = app(PublicBookingService::class);
        $again = $service->book($practice['location'], $practice['service'], $start->utc(), $practice['provider']->id, $patient);

        app(TenantContext::class)->set($practice['organization']->id);
        $appointments = Appointment::query()->where('patient_identity_id', $patient->id)->get();
        $this->assertCount(1, $appointments);
        $this->assertSame($appointments->first()?->id, $again->id);
        $this->assertSame(AppointmentStatus::Confirmed, $again->status);
    }

    public function test_service_with_buffer_before_can_be_booked_at_offered_time(): void
    {
        $practice = $this->publicPractice(BookingMode::Direct);
        $practice['service']->forceFill(['buffer_before_min' => 10])->save();
        app(TenantContext::class)->forget();
        $patient = PatientIdentity::create([]);
        $start = $this->tomorrowAt('10:00');

        $appointment = app(PublicBookingService::class)->book($practice['location'], $practice['service'], $start->utc(), $practice['provider']->id, $patient);

        $this->assertSame(AppointmentStatus::Confirmed, $appointment->status);
    }

    public function test_past_or_too_soon_start_is_rejected_server_side(): void
    {
        $practice = $this->publicPractice();
        $patient = PatientIdentity::create([]);

        $this->expectException(SlotNoLongerAvailableException::class);
        app(PublicBookingService::class)->book($practice['location'], $practice['service'], CarbonImmutable::now()->subHour()->startOfHour(), $practice['provider']->id, $patient);
    }

    public function test_time_outside_public_projection_is_rejected(): void
    {
        $practice = $this->publicPractice();
        $patient = PatientIdentity::create([]);

        $this->expectException(SlotNoLongerAvailableException::class);
        // 03:00 nije u radnom vremenu, pa ga javna projekcija nikad ne nudi.
        app(PublicBookingService::class)->book($practice['location'], $practice['service'], $this->tomorrowAt('03:00')->utc(), $practice['provider']->id, $patient);
    }

    public function test_unlisted_location_is_not_found(): void
    {
        $practice = $this->makeBookablePractice();
        app(TenantContext::class)->forget();

        $this->get('/ordinacije/nepostojeca-ordinacija/zakazi')->assertNotFound();
        // Postojeca, ali nejavna lokacija se takodje ne otkriva.
        $this->get('/ordinacije/'.$practice['location']->id.'/zakazi')->assertNotFound();
    }
}
