<?php

declare(strict_types=1);

namespace App\Support\Audit;

use App\Domain\Identity\CurrentUserContext;
use Illuminate\Database\Eloquent\Model;

/**
 * Ustav §4 zahtijeva "potpunu auditabilnost čitanja osjetljivih podataka", ali auditiranje
 * SVAKOG hidriranog reda pojedinačno bi bilo katastrofalno po performanse (lista od 200 zubnih
 * događaja = 200 INSERT-a) i bi zatrpalo audit log šumom umjesto signalom.
 *
 * Rješenje: SensitiveModelObserver poziva record() za svaki hidrirani model tokom requesta, ova
 * klasa ih grupiše po (klasa modela, organizacija, pacijent) i broji — na kraju requesta
 * (App\Http\Middleware\AuditRequest) flushInto() upisuje JEDAN audit red PO GRUPI, sa brojem
 * pročitanih redova u context-u, umjesto jednog reda po redu. Actor/tenant se hvataju U TRENUTKU
 * čitanja (ne pri flush-u) jer ResolveTenant čisti TenantContext/CurrentUserContext u finally
 * bloku PRIJE nego AuditRequest (spoljni middleware) stigne da pozove flush — u tom trenutku
 * konteksti više ne bi bili dostupni.
 */
final class ReadAuditAggregator
{
    /**
     * @var array<string, array{class: class-string<Model>, organizationId: ?string, patientIdentityId: ?string, actorUserId: ?string, count: int}>
     */
    private array $groups = [];

    public function __construct(private readonly CurrentUserContext $currentUserContext) {}

    public function record(Model $model): void
    {
        $organizationId = $this->stringAttribute($model, 'organization_id');
        $patientIdentityId = $this->stringAttribute($model, 'patient_identity_id');
        $actorUserId = $this->currentUserContext->id();

        $key = implode('|', [
            $model::class,
            $organizationId ?? '-',
            $patientIdentityId ?? '-',
            $actorUserId ?? '-',
        ]);

        if (! isset($this->groups[$key])) {
            $this->groups[$key] = [
                'class' => $model::class,
                'organizationId' => $organizationId,
                'patientIdentityId' => $patientIdentityId,
                'actorUserId' => $actorUserId,
                'count' => 0,
            ];
        }

        $this->groups[$key]['count']++;
    }

    public function pendingGroupCount(): int
    {
        return count($this->groups);
    }

    public function flushInto(AuditLogger $logger): void
    {
        foreach ($this->groups as $group) {
            $logger->record(new AuditEvent(
                action: 'read',
                resourceType: class_basename($group['class']),
                resourceId: null,
                patientIdentityId: $group['patientIdentityId'],
                purpose: null,
                consentGrantId: null,
                result: 'success',
                context: ['count' => $group['count']],
                actorUserId: $group['actorUserId'],
                actingOrganizationId: $group['organizationId'],
            ));
        }

        $this->groups = [];
    }

    /**
     * getAttribute() vraća mixed — organization_id/patient_identity_id su uuid string kolone,
     * ali Larastan to ne zna bez @property na modelu (van dosega ovog taska). Sužava na string
     * eksplicitno umjesto nesigurnog (string) casta.
     */
    private function stringAttribute(Model $model, string $key): ?string
    {
        $value = $model->getAttribute($key);

        return is_string($value) ? $value : null;
    }
}
