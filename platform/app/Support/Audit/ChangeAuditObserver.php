<?php

declare(strict_types=1);

namespace App\Support\Audit;

use App\Domain\Identity\CurrentUserContext;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;

/**
 * Generican observer za PISANJE (create/update/delete) nad ne-klinickim, tenant-owned
 * administrativnim modelima (Location, Resource — tasks.md T101 "promjene organizacije/lokacije
 * se audituju"). Za razliku od SensitiveModelObserver (koji auditira CITANJE klinickih modela
 * preko ReadAuditAggregator, jer se "retrieved" desava po svakom hidriranom redu i mora se
 * agregirati), ovdje je jedan audit red po dogadjaju dovoljan — create/update/delete su rijetki
 * u poredjenju sa citanjem.
 *
 * Registrovan preko Model::observe() u AppServiceProvider::boot() (isti obrazac kao
 * SensitiveModelObserver), ne preko traita u modelu — app/Models/** je van dosega ovog taska.
 */
final class ChangeAuditObserver
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly CurrentUserContext $currentUserContext,
        private readonly TenantContext $tenantContext,
    ) {}

    public function created(Model $model): void
    {
        $this->record('created', $model, $model->getAttributes());
    }

    public function updated(Model $model): void
    {
        $this->record('updated', $model, $model->getChanges());
    }

    public function deleted(Model $model): void
    {
        $this->record('deleted', $model, $model->getAttributes());
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function record(string $verb, Model $model, array $context): void
    {
        $this->auditLogger->record(new AuditEvent(
            action: strtolower(class_basename($model)).'.'.$verb,
            resourceType: $model->getTable(),
            // Model::getKey() je namjerno generican (mixed) jer ovaj observer radi nad BILO KOJIM
            // modelom (Location, Resource) — isti obrazac kao VersionedRecordService::assertMutable.
            // @phpstan-ignore-next-line cast.string
            resourceId: (string) $model->getKey(),
            patientIdentityId: null,
            purpose: null,
            consentGrantId: null,
            result: 'success',
            context: $context,
            actorUserId: $this->currentUserContext->id(),
            actingOrganizationId: $this->tenantContext->id(),
        ));
    }
}
