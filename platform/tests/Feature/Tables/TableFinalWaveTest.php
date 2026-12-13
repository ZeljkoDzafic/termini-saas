<?php

declare(strict_types=1);

namespace Tests\Feature\Tables;

use App\Domain\Crm\OnlineBookingBlockedException;
use App\Domain\Tables\GuestContact;
use App\Domain\Tables\TableAvailability;
use App\Domain\Tables\TableFloorBoard;
use App\Domain\Tables\TableReservationService;
use App\Domain\Tables\TableRuleException;
use App\Domain\Tables\TableSetupService;
use App\Filament\Practice\Pages\TableFloor;
use App\Filament\Practice\Pages\TableSetup;
use App\Models\OrganizationPatientRecord;
use App\Models\PatientIdentity;
use App\Models\TableGuestKey;
use App\Models\TableShift;
use App\Support\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Feature\Tables\Support\TableFixtures;
use Tests\TestCase;

/**
 * @phpstan-import-type Restaurant from TableFixtures
 *
 * Spec 006 O02: crtez sale po koordinatama, smjene preko ponoci i spajanje gostiju uz pristanak (iza flaga).
 */
final class TableFinalWaveTest extends TestCase
{
    use DatabaseTransactions;
    use TableFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    /**
     * @param  Restaurant  $r
     */
    private function nightShift(array $r): void
    {
        for ($weekday = 1; $weekday <= 7; $weekday++) {
            TableShift::create(['organization_id' => $r['organization']->id, 'location_id' => $r['location']->id, 'weekday' => $weekday, 'name' => 'Noc', 'starts_at' => '20:00:00', 'last_seating_at' => '01:00:00', 'ends_at' => '03:00:00']);
        }
    }

    public function test_shift_past_midnight_offers_slots_after_midnight_and_accepts_bookings_there(): void
    {
        $r = $this->makeRestaurant(['slot_interval_min' => 60, 'default_dwell_min' => 60], withShifts: false);
        $this->makeTable($r, 'S1', 1, 4);
        $this->nightShift($r);
        $date = $this->futureDate();

        $slots = app(TableAvailability::class)->slots($r['location'], $date, 2);
        $local = array_map(fn ($s): string => $s->start->setTimezone('Europe/Sarajevo')->format('d H:i'), $slots);

        $this->assertCount(6, $slots, '20,21,22,23,00,01');
        $this->assertSame('01:00', $slots[5]->start->setTimezone('Europe/Sarajevo')->format('H:i'));
        $this->assertNotSame(substr($local[0], 0, 2), substr($local[5], 0, 2), 'zadnje sjedanje pada sljedeci dan');

        $booking = app(TableReservationService::class)->book($r['location'], $slots[5]->start, 2, new GuestContact('Noc Gost', '+38761111222'));
        $this->assertSame($slots[5]->shiftId, $booking->reservation->shift_id);

        // zauzet sto poslije ponoci nije ponovo ponudjen (01:00 i 00:00 zbog buffera od 10 min)
        $this->assertCount(4, app(TableAvailability::class)->slots($r['location'], $date, 2));
    }

    public function test_staff_booking_after_midnight_belongs_to_previous_day_shift(): void
    {
        $r = $this->makeRestaurant(['slot_interval_min' => 60, 'default_dwell_min' => 60], withShifts: false);
        $this->makeTable($r, 'S1', 1, 4);
        $this->nightShift($r);
        $date = $this->futureDate();
        $after = $this->at($date, '00:00')->addDay()->addMinutes(30);

        $slot = app(TableAvailability::class)->slotAt($r['location'], $after, 2, public: false);
        $this->assertNotNull($slot);
        $this->assertNotNull($slot->shiftId, 'rezervacija u 00:30 pripada veceri od prethodnog dana');

        $capacity = app(TableFloorBoard::class)->shiftCapacity($r['location'], $date);
        $this->assertSame('20:00', $capacity[0]['starts_at']);
        $this->assertSame('03:00', $capacity[0]['ends_at']);
    }

    public function test_floor_plan_lists_tables_in_natural_label_order(): void
    {
        $r = $this->makeRestaurant();

        foreach (['S10', 'S2', 'S1', 'S11', 'S3'] as $label) {
            $this->makeTable($r, $label, 1, 4);
        }

        $plan = app(TableFloorBoard::class)->plan($r['location'], $this->futureDate());
        $labels = array_map(static fn (array $t): string => $t['label'], $plan['areas'][0]['tables']);

        $this->assertSame(['S1', 'S2', 'S3', 'S10', 'S11'], $labels, 'S2 ide prije S10');
    }

    public function test_setup_validates_shift_windows_including_past_midnight(): void
    {
        $r = $this->makeRestaurant(withShifts: false);
        $service = app(TableSetupService::class);
        $base = $service->load($r['location']);
        $row = fn (string $s, string $l, string $e): array => ['id' => null, 'weekday' => 5, 'name' => 'Noc', 'starts_at' => $s, 'last_seating_at' => $l, 'ends_at' => $e, 'max_covers' => null, 'active' => true];

        $service->save($r['location'], [...$base, 'shifts' => [$row('18:00', '01:00', '02:00')]]);
        $this->assertSame(1, TableShift::query()->count());

        $this->expectException(TableRuleException::class);
        $service->save($r['location'], [...$base, 'shifts' => [$row('18:00', '10:00', '02:00')]]);
    }

    public function test_layout_positions_are_saved_clamped_and_scoped_to_the_location(): void
    {
        $r = $this->makeRestaurant();
        $t = $this->makeTable($r, 'S1', 1, 4);
        $other = $this->makeRestaurant();
        $foreign = $this->makeTable($other, 'X1', 1, 4);
        app(TenantContext::class)->set($r['organization']->id);

        $n = app(TableSetupService::class)->place($r['location'], [$t->id => [30, 140], $foreign->id => [5, 5]]);

        $this->assertSame(1, $n);
        $this->assertSame([30, 100], [$t->refresh()->grid_x, $t->grid_y]);
        $this->assertNull(DiningTableForeign::grid($foreign->id));

        app(TableSetupService::class)->place($r['location'], [$t->id => [null, null]]);
        $this->assertNull($t->refresh()->grid_x);
    }

    public function test_setup_page_places_a_table_and_floor_renders_the_map(): void
    {
        $r = $this->makeRestaurant();
        $t = $this->makeTable($r, 'S1', 1, 4);
        $this->makeTable($r, 'S2', 1, 4);
        $this->actAsRestaurant($r);

        /** @var Testable $setup */
        $setup = Livewire::test(TableSetup::class);
        $setup->call('placeTable', $t->id, 40, 60);
        $setup->assertSee(__('tables.layout.title'));
        $this->assertSame([40, 60], [$t->refresh()->grid_x, $t->grid_y]);

        /** @var Testable $floor */
        $floor = Livewire::test(TableFloor::class, ['location' => $r['location']->id, 'date' => $this->futureDate()]);
        $floor->assertSee('left: 40%; top: 60%;', false);
        $floor->assertSee('S2');
    }

    /**
     * @return Restaurant
     */
    private function matchingRestaurant(bool $enabled): array
    {
        $r = $this->makeRestaurant(['guest_matching_enabled' => $enabled]);
        $this->makeTable($r, 'S1', 1, 4);
        $this->makeTable($r, 'S2', 1, 4);

        return $r;
    }

    public function test_matching_is_off_by_default_each_booking_is_a_new_identity(): void
    {
        $r = $this->matchingRestaurant(false);
        $date = $this->futureDate();
        $service = app(TableReservationService::class);
        $guest = new GuestContact('Amra Test', '+387 61 111 222', null, 'sr', true);

        $a = $service->book($r['location'], $this->at($date, '12:00'), 2, $guest);
        $b = $service->book($r['location'], $this->at($date, '18:00'), 2, $guest);

        $this->assertNotSame($a->appointment->patient_identity_id, $b->appointment->patient_identity_id);
        $this->assertSame(0, TableGuestKey::query()->count());
    }

    public function test_matching_requires_guest_consent_online_and_reuses_identity_by_phone_or_email(): void
    {
        $r = $this->matchingRestaurant(true);
        $date = $this->futureDate();
        $service = app(TableReservationService::class);

        $a = $service->book($r['location'], $this->at($date, '12:00'), 2, new GuestContact('Amra Test', '+387 61 111 222', 'amra@example.test', 'sr', true));
        $this->assertGreaterThanOrEqual(2, TableGuestKey::query()->count());

        // bez pristanka: nova identitet, nista se ne pamti
        $noConsent = $service->book($r['location'], $this->at($date, '13:00'), 2, new GuestContact('Amra Test', '+387 61 111 222', 'amra@example.test', 'sr', false));
        $this->assertNotSame($a->appointment->patient_identity_id, $noConsent->appointment->patient_identity_id);

        // isti telefon u drugom zapisu (lokalni format) uz pristanak: isti identitet
        $b = $service->book($r['location'], $this->at($date, '18:00'), 2, new GuestContact('Amra T.', '061 111 222', null, 'sr', true));
        $this->assertSame($a->appointment->patient_identity_id, $b->appointment->patient_identity_id);

        // isti e-mail, drugi telefon: isti identitet
        $c = $service->book($r['location'], $this->at($date, '19:30'), 2, new GuestContact('Amra', '+387 62 999 000', 'AMRA@example.test', 'sr', true));
        $this->assertSame($a->appointment->patient_identity_id, $c->appointment->patient_identity_id);
    }

    public function test_matching_brings_no_show_block_to_guests_without_an_account_but_never_matches_account_identities(): void
    {
        $r = $this->matchingRestaurant(true);
        $date = $this->futureDate();
        $service = app(TableReservationService::class);
        $guest = new GuestContact('Amra Test', '+387 61 111 222', null, 'sr', true);

        $first = $service->book($r['location'], $this->at($date, '12:00'), 2, $guest);
        $identity = (string) $first->appointment->patient_identity_id;
        OrganizationPatientRecord::query()->where('patient_identity_id', $identity)->update(['online_booking_blocked' => true, 'booking_block_reason' => 'no_show']);

        try {
            $service->book($r['location'], $this->at($date, '18:00'), 2, $guest);
            $this->fail('blokiran gost ne smije online rezervisati');
        } catch (OnlineBookingBlockedException) {
            $this->addToAssertionCount(1);
        }

        // osoblje (staff) i dalje smije unijeti rezervaciju
        $staff = $service->book($r['location'], $this->at($date, '18:00'), 2, new GuestContact('Amra Test', '+387 61 111 222'), 'staff');
        $this->assertSame($identity, $staff->appointment->patient_identity_id);

        // identitet vezan za korisnicki nalog se ne spaja
        PatientIdentity::query()->whereKey($identity)->update(['user_id' => $r['user']->id]);
        $other = $service->book($r['location'], $this->at($date, '19:30'), 2, $guest);
        $this->assertNotSame($identity, $other->appointment->patient_identity_id);
    }

    public function test_keys_hold_only_a_blind_index_never_a_readable_contact(): void
    {
        $r = $this->matchingRestaurant(true);
        $date = $this->futureDate();
        app(TableReservationService::class)->book($r['location'], $this->at($date, '12:00'), 2, new GuestContact('Amra Test', '+387 61 111 222', 'amra@example.test', 'sr', true));

        $dump = json_encode(DB::table('table_guest_keys')->get()->all(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('111222', $dump);
        $this->assertStringNotContainsString('amra', $dump);
        $this->assertSame(64, strlen((string) TableGuestKey::query()->first()?->key_hash));
    }
}

/** @internal pomoc za citanje koordinata tudjeg stola bez tenant scope-a */
final class DiningTableForeign
{
    public static function grid(string $id): ?int
    {
        $v = DB::table('dining_tables')->where('id', $id)->value('grid_x');

        return is_numeric($v) ? (int) $v : null;
    }
}
