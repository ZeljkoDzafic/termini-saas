<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Procedures\Pages;

use App\Domain\Clinical\Odontogram\FdiToothCode;
use App\Domain\Clinical\Odontogram\Jaw;
use App\Domain\Clinical\Odontogram\ToothScope;
use App\Domain\Clinical\Odontogram\ToothScopeType;
use App\Domain\Clinical\Odontogram\ToothSurface;
use App\Domain\Clinical\TreatmentPlan\ProcedureService;
use App\Enums\Dentition;
use App\Filament\Practice\Resources\Procedures\ProcedureResource;
use App\Filament\Practice\Resources\Procedures\Schemas\ProcedureForm;
use App\Filament\Practice\Support\PracticeLang;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use ValueError;

/**
 * tasks.md T206 / spec.md US-04. Kreiranje IDE ISKLJUČIVO kroz
 * App\Domain\Clinical\TreatmentPlan\ProcedureService::createForScope() (oblik "zub" —
 * `reference_mode` = 'tooth') ili ::create() (oblik "plan"/"nijedno") — nikad kroz Filament-ov
 * podrazumijevani `static::getModel()::create($data)`.
 *
 * `reference_mode`/`scope_type`/`tooth_code`/`surfaces`/`dentition`/`quadrant`/`jaw` su virtuelna
 * polja forme (Schemas\ProcedureForm) — sastavljaju se ovdje u App\Domain\Clinical\Odontogram
 * \ToothScope. Neispravna kombinacija (npr. okluzalna povrsina na sjekicu, kvadrant koji ne
 * odgovara denticiji) baca InvalidArgumentException iz ToothScope/FdiToothCode — hvatano ovdje i
 * prikazano kao notifikacija, nikad tih 500 (isti obrazac kao ostale Create stranice u ovom
 * kodu koje hvataju domenske izuzetke, npr. EditEmergencyDutyShift).
 */
class CreateProcedure extends CreateRecord
{
    protected static string $resource = ProcedureResource::class;

    public function form(Schema $schema): Schema
    {
        return ProcedureForm::configureCreate($schema);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $organizationId = (string) app(TenantContext::class)->id();
        $service = app(ProcedureService::class);

        $mode = $data['reference_mode'] ?? 'none';
        $patientId = $this->stringOrEmpty($data['patient_identity_id'] ?? null);
        $authorId = $this->stringOrEmpty($data['author_provider_id'] ?? null);
        $procedureText = $this->stringOrEmpty($data['procedure_text'] ?? null);
        $procedureCode = $this->stringOrNull($data['procedure_code'] ?? null);
        $treatmentPlanId = $this->stringOrNull($data['treatment_plan_id'] ?? null);
        $performedAt = $this->parseDateTime($data['performed_at'] ?? null);

        if ($mode === 'tooth') {
            try {
                $scope = $this->buildScope($data);
            } catch (InvalidArgumentException|ValueError $e) {
                Notification::make()
                    ->title(PracticeLang::t('practice.ui.neispravan_opseg_zuba'))
                    ->body($e->getMessage())
                    ->danger()
                    ->send();

                throw new Halt;
            }

            $result = $service->createForScope(
                organizationId: $organizationId,
                patientIdentityId: $patientId,
                authorProviderId: $authorId,
                scope: $scope,
                procedureText: $procedureText,
                treatmentPlanId: $treatmentPlanId,
                procedureCode: $procedureCode,
                performedAt: $performedAt,
            );

            return $result['procedure'];
        }

        return $service->create(
            organizationId: $organizationId,
            patientIdentityId: $patientId,
            authorProviderId: $authorId,
            procedureText: $procedureText,
            treatmentPlanId: $mode === 'plan' ? $treatmentPlanId : null,
            toothEventId: null,
            procedureCode: $procedureCode,
            performedAt: $performedAt,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function buildScope(array $data): ToothScope
    {
        $scopeType = ToothScopeType::from($this->stringOrEmpty($data['scope_type'] ?? null));

        return match ($scopeType) {
            ToothScopeType::Tooth => ToothScope::tooth(
                FdiToothCode::fromString($this->stringOrEmpty($data['tooth_code'] ?? null)),
            ),
            ToothScopeType::Surface => ToothScope::surfaces(
                FdiToothCode::fromString($this->stringOrEmpty($data['tooth_code'] ?? null)),
                $this->toSurfaces($data['surfaces'] ?? []),
            ),
            ToothScopeType::Region => ToothScope::region(
                Dentition::from($this->stringOrEmpty($data['dentition'] ?? null)),
                $this->intOrZero($data['quadrant'] ?? null),
            ),
            ToothScopeType::Jaw => ToothScope::jaw(
                Dentition::from($this->stringOrEmpty($data['dentition'] ?? null)),
                Jaw::from($this->stringOrEmpty($data['jaw'] ?? null)),
            ),
        };
    }

    /**
     * @return list<ToothSurface>
     */
    private function toSurfaces(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $surfaces = [];

        foreach ($value as $item) {
            if (is_string($item)) {
                $surfaces[] = ToothSurface::from($item);
            }
        }

        return $surfaces;
    }

    private function parseDateTime(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value) : null;
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private function stringOrEmpty(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private function intOrZero(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
