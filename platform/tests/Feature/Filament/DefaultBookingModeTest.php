<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Crm\CrmSettingsRepository;
use App\Enums\BookingMode;
use App\Filament\Practice\Pages\CrmSettingsPage;
use App\Filament\Practice\Resources\Services\Pages\CreateService;
use App\Models\CrmSettings;
use App\Models\Service;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Spec 003 C02: zadani nacin potvrde na nivou biznisa predlaze vrijednost za NOVE usluge; postojece se ne mijenjaju.
 */
final class DefaultBookingModeTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_default_is_direct_and_owner_can_change_it_to_indirect(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $repository = app(CrmSettingsRepository::class);

        $this->assertSame(BookingMode::Direct, $repository->defaultBookingMode($practice['organization']->id));
        $this->assertSame(BookingMode::Direct, $repository->defaultBookingMode(null));

        Livewire::test(CrmSettingsPage::class)
            ->assertFormSet(['default_booking_mode' => 'direct'])
            ->fillForm(['default_booking_mode' => 'indirect'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('indirect', CrmSettings::query()->where('organization_id', $practice['organization']->id)->firstOrFail()->default_booking_mode);
        $this->assertSame(BookingMode::Indirect, $repository->defaultBookingMode($practice['organization']->id));
    }

    public function test_new_service_form_is_prefilled_but_existing_services_keep_their_own_mode(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $existing = $practice['service'];
        $this->assertSame(BookingMode::Direct, $existing->booking_mode);

        app(CrmSettingsRepository::class)->forOrganization($practice['organization']->id)->forceFill(['default_booking_mode' => 'indirect'])->save();

        Livewire::test(CreateService::class)->assertFormSet(['booking_mode' => 'indirect']);

        $this->assertSame(BookingMode::Direct, Service::query()->findOrFail($existing->id)->booking_mode);
    }

    public function test_database_rejects_staff_only_or_unknown_default(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $settings = app(CrmSettingsRepository::class)->forOrganization($practice['organization']->id);

        $this->expectException(QueryException::class);
        $settings->forceFill(['default_booking_mode' => 'staff_only'])->save();
    }
}
