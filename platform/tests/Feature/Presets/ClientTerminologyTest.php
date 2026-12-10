<?php

declare(strict_types=1);

namespace Tests\Feature\Presets;

use App\Domain\Billing\SubscriptionService;
use App\Domain\Presets\PresetApplier;
use App\Domain\Presets\PresetSelection;
use App\Filament\Practice\Resources\OrganizationPatientRecords\OrganizationPatientRecordResource;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Spec 005 O02: labele panela prate terminologiju iz preseta (klijent / pacijent).
 */
final class ClientTerminologyTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    public function test_record_labels_follow_the_preset_terminology(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        app()->setLocale('bs');
        $practice = $this->makeBookablePractice();
        app(SubscriptionService::class)->startTrial($practice['organization'], 'start');
        $this->actAs($practice);

        $this->assertSame('Kartoni klijenata', OrganizationPatientRecordResource::getNavigationLabel());

        app(PresetApplier::class)->apply($practice['organization']->id, 'physio', PresetSelection::all('bs'));
        $this->assertSame('Kartoni pacijenata', OrganizationPatientRecordResource::getNavigationLabel());
        $this->assertSame('Karton pacijenta', OrganizationPatientRecordResource::getModelLabel());

        $this->travel(5)->minutes();
        app(PresetApplier::class)->apply($practice['organization']->id, 'salon', PresetSelection::all('bs'));
        $this->assertSame('Kartoni klijenata', OrganizationPatientRecordResource::getNavigationLabel());
    }
}
