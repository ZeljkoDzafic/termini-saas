<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Filament\Practice\Resources\OrganizationPatientRecords\Pages\ViewOdontogram;
use App\Models\OrganizationPatientRecord;
use App\Models\ToothEvent;
use App\Support\Authorization\Role;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Odontogram v2: klik na zub, upis nalaza po povrsinama, istorija zuba i vizuelni prikaz.
 */
final class OdontogramRecordingTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    public function test_dentist_records_caries_on_surfaces_and_it_shows_on_chart_and_history(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $practice = $this->makeBookablePractice(Role::Dentist);
        $this->actAs($practice);
        $practice['provider']->forceFill(['user_id' => $practice['user']->id])->save();
        $patient = $this->makePatient($practice['organization'], 'Zub Pacijent');
        $record = OrganizationPatientRecord::query()->create(['organization_id' => $practice['organization']->id, 'patient_identity_id' => $patient->id, 'status' => 'active', 'alerts_summary' => []]);

        $page = Livewire::test(ViewOdontogram::class, ['record' => $record->getRouteKey()]);
        $page->assertSeeHtml('data-odontogram-v2');
        $page->call('selectTooth', '36');
        $page->set('finding', 'caries');
        $page->set('surfaces', ['O', 'D']);
        $page->set('findingStatus', 'observed');
        $page->call('recordFinding');
        $page->assertSee(__('practice.odontogram.findings.caries'));

        $events = ToothEvent::query()->where('patient_identity_id', $patient->id)->where('tooth_code', '36')->get();
        $this->assertCount(1, $events);
        $first = $events->firstOrFail();
        $this->assertSame(['O', 'D'], $first->surfaces);
        $this->assertSame('caries', $first->clinical_code);
        $this->assertSame($practice['provider']->id, $first->author_provider_id);

        // Krunica planirana na 11 ide na cijeli zub, ne na povrsine.
        $page->call('selectTooth', '11');
        $page->set('finding', 'crown');
        $page->set('findingStatus', 'planned');
        $page->call('recordFinding');
        $this->assertSame([], ToothEvent::query()->where('patient_identity_id', $patient->id)->where('tooth_code', '11')->sole()->surfaces);
    }

    public function test_user_without_dentist_profile_cannot_record(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $practice = $this->makeBookablePractice(Role::OwnerAdmin);
        $this->actAs($practice);
        $patient = $this->makePatient($practice['organization'], 'Bez Profila');
        $record = OrganizationPatientRecord::query()->create(['organization_id' => $practice['organization']->id, 'patient_identity_id' => $patient->id, 'status' => 'active', 'alerts_summary' => []]);

        $page = Livewire::test(ViewOdontogram::class, ['record' => $record->getRouteKey()]);
        $page->call('selectTooth', '21');
        $page->assertSee(__('practice.odontogram.read_only'));
        $page->call('recordFinding');

        $this->assertSame(0, ToothEvent::query()->where('patient_identity_id', $patient->id)->count());
    }
}
