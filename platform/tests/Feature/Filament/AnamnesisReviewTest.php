<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Filament\Practice\Resources\OrganizationPatientRecords\Pages\ViewOrganizationPatientRecord;
use App\Models\OrganizationPatientRecord;
use App\Support\Authorization\Role;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

final class AnamnesisReviewTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    public function test_stale_anamnesis_warns_and_dentist_marks_it_reviewed(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $practice = $this->makeBookablePractice(Role::Dentist);
        $this->actAs($practice);
        $patient = $this->makePatient($practice['organization'], 'Anamneza Pacijent');
        $record = OrganizationPatientRecord::query()->create(['organization_id' => $practice['organization']->id, 'patient_identity_id' => $patient->id, 'status' => 'active', 'alerts_summary' => [], 'anamnesis_reviewed_at' => now()->subMonths(14)]);

        $this->assertTrue($record->anamnesisStale());

        $page = Livewire::test(ViewOrganizationPatientRecord::class, ['record' => $record->getRouteKey()]);
        $page->assertSee(__('practice.anamnesis.stale'));
        $page->callAction('anamnesisReviewed');

        $this->assertFalse($record->refresh()->anamnesisStale());
    }
}
