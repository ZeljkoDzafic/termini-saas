<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Lab;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Models\LabOrder;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Routing\UrlGenerator;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Radni nalozi zubotehnickoj laboratoriji (spec 002 PX-18). Laboratorija radi preko potpisanog
 * linka (30 dana) bez naloga i vidi samo minimum za izradu: sifru naloga, inicijale, zube,
 * boju, upute i rok. Svaka promjena statusa ili cijene od strane laboratorije se auditira.
 */
final class LabOrderService
{
    /** Statusi koje laboratorija smije postaviti (otkaz i isporuku pacijentu radi ordinacija). */
    public const array LAB_STATUSES = ['accepted', 'in_progress', 'ready'];

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly SetsPostgresTenantVariable $variable,
        private readonly AuditLogger $audit,
        private readonly UrlGenerator $urls,
    ) {}

    public function labLink(LabOrder $order): string
    {
        return $this->urls->temporarySignedRoute('lab.order', CarbonImmutable::now()->addDays(30), [
            'organization' => $order->organization_id,
            'order' => $order->id,
        ]);
    }

    /** Inicijali pacijenta za laboratoriju (nikad puno ime). */
    public static function initials(LabOrder $order): string
    {
        $name = EncryptedBinary::decrypt($order->patientIdentity?->legal_name_enc) ?? '';
        $parts = preg_split('/\s+/u', trim($name)) ?: [];

        return implode('', array_map(fn (string $p): string => mb_strtoupper(mb_substr($p, 0, 1)).'.', array_slice(array_filter($parts), 0, 3)));
    }

    /**
     * @template T
     *
     * @param  callable(LabOrder): T  $callback
     * @return T
     */
    public function forLab(string $organizationId, string $orderId, callable $callback): mixed
    {
        return DB::transaction(function () use ($organizationId, $orderId, $callback): mixed {
            $this->variable->set($organizationId);

            return $this->tenant->runFor($organizationId, fn (): mixed => $callback(LabOrder::query()->with('patientIdentity')->whereKey($orderId)->lockForUpdate()->firstOrFail()));
        });
    }

    public function labUpdate(string $organizationId, string $orderId, string $status, ?string $price, ?string $dueDate, ?string $note): void
    {
        if (! in_array($status, self::LAB_STATUSES, true)) {
            throw new InvalidArgumentException('Status nije dozvoljen laboratoriji.');
        }

        $this->forLab($organizationId, $orderId, function (LabOrder $order) use ($status, $price, $dueDate, $note): void {
            if (in_array($order->status, ['delivered', 'cancelled'], true)) {
                throw new InvalidArgumentException('Nalog je zatvoren.');
            }

            $order->forceFill([
                'status' => $status,
                'lab_price' => $price !== null && is_numeric($price) && (float) $price >= 0 ? number_format((float) $price, 2, '.', '') : $order->lab_price,
                'due_date' => $dueDate !== null && $dueDate !== '' ? $dueDate : $order->due_date,
                'lab_note' => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 1000) : $order->lab_note,
            ])->save();

            $this->audit->record(new AuditEvent(
                action: 'lab_order.lab_updated',
                resourceType: 'lab_orders',
                resourceId: $order->id,
                patientIdentityId: $order->patient_identity_id,
                purpose: 'treatment',
                consentGrantId: null,
                result: 'success',
                context: ['status' => $status, 'lab' => $order->lab_name],
                actorUserId: null,
                actingOrganizationId: $order->organization_id,
            ));
            $this->audit->flush();
        });
    }
}
