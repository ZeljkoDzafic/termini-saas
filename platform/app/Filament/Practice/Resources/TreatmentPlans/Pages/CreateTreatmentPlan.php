<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\TreatmentPlans\Pages;

use App\Domain\Clinical\TreatmentPlan\PlanEstimate;
use App\Domain\Clinical\TreatmentPlan\TreatmentPlanService;
use App\Filament\Practice\Resources\TreatmentPlans\Schemas\TreatmentPlanForm;
use App\Filament\Practice\Resources\TreatmentPlans\TreatmentPlanResource;
use App\Support\Tenancy\TenantContext;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

/**
 * tasks.md T206. Kreiranje IDE ISKLJUČIVO kroz
 * App\Domain\Clinical\TreatmentPlan\TreatmentPlanService::propose() — nikad kroz Filament-ov
 * podrazumijevani `static::getModel()::create($data)` — propose() postavlja početni status
 * (TreatmentPlanStatus::Proposed) i record_status (ClinicalRecordStatus::Draft), isto kao svaki
 * drugi domenski servis u ovom kodu (vidi CreateEmergencyDutyShift/CreateLocationClosure).
 *
 * `description_note` je virtuelno polje forme (Schemas\TreatmentPlanForm) sastavljeno ovdje u
 * `description` jsonb kolonu.
 */
class CreateTreatmentPlan extends CreateRecord
{
    protected static string $resource = TreatmentPlanResource::class;

    public function form(Schema $schema): Schema
    {
        return TreatmentPlanForm::configureCreate($schema);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $patientId = $data['patient_identity_id'] ?? null;
        $authorId = $data['author_provider_id'] ?? null;
        $title = $data['title'] ?? null;
        $note = $data['description_note'] ?? null;

        return app(TreatmentPlanService::class)->propose(
            organizationId: (string) app(TenantContext::class)->id(),
            patientIdentityId: is_string($patientId) ? $patientId : '',
            authorProviderId: is_string($authorId) ? $authorId : '',
            title: is_string($title) ? $title : '',
            description: ['note' => is_string($note) && $note !== '' ? $note : null, 'estimate' => PlanEstimate::normalize($data['estimate'] ?? null)],
        );
    }
}
