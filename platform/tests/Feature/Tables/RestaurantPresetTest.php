<?php

declare(strict_types=1);

namespace Tests\Feature\Tables;

use App\Domain\Presets\PresetApplier;
use App\Domain\Presets\PresetSection;
use App\Domain\Presets\PresetSelection;
use App\Models\DiningArea;
use App\Models\DiningTable;
use App\Models\Location;
use App\Models\Organization;
use App\Models\TableAdjacency;
use App\Models\TableDwellRule;
use App\Models\TableSetting;
use App\Models\TableShift;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * Spec 006: preset `restaurant` (kategorije restoran/kafic/pekara-bar) kreira zone, stolove, smjene, trajanje boravka i ukljucuje rezervaciju stolova.
 */
final class RestaurantPresetTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    private function org(): Organization
    {
        $org = $this->makeOrganization();
        app(TenantContext::class)->set($org->id);
        $this->makeLocation($org);

        return $org;
    }

    public function test_applies_example_setup_idempotently_and_enables_table_booking(): void
    {
        $org = $this->org();
        $applier = app(PresetApplier::class);

        $plan = $applier->apply($org->id, 'restaurant', PresetSelection::of([PresetSection::Tables->value], ['restaurant'], null, 'sr'));

        $this->assertGreaterThan(0, $plan->counts()['create']);
        $this->assertSame(3, DiningArea::query()->count());
        $this->assertSame(16, DiningTable::query()->count(), '4+4+2 sala, 4 terasa, 2 basta');
        $this->assertSame(14, TableShift::query()->count(), 'rucak i vecera, 7 dana');
        $this->assertSame(4, TableDwellRule::query()->count());
        $this->assertTrue(TableSetting::query()->exists());
        $this->assertTrue((bool) Location::query()->first()?->table_booking_enabled);
        $this->assertGreaterThan(0, TableAdjacency::query()->count());
        $this->assertStringContainsString('restaurant', (string) json_encode(Organization::query()->whereKey($org->id)->value('activity_keys')));

        $applier->apply($org->id, 'restaurant', PresetSelection::of([PresetSection::Tables->value], ['restaurant'], null, 'sr'));
        $this->assertSame(16, DiningTable::query()->count());
        $this->assertSame(14, TableShift::query()->count());
        $this->assertSame(4, TableDwellRule::query()->count());
    }

    public function test_category_selection_limits_what_is_created(): void
    {
        $org = $this->org();

        app(PresetApplier::class)->apply($org->id, 'restaurant', PresetSelection::of([PresetSection::Tables->value], ['bakery_bar'], null, 'sr'));

        $this->assertSame(1, DiningArea::query()->count());
        $this->assertSame(6, DiningTable::query()->count());
        $this->assertSame(7, TableShift::query()->count());
    }
}
