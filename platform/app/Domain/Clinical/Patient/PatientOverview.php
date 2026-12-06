<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Patient;

use App\Domain\Billing\CollectPaymentService;
use App\Enums\AppointmentStatus;
use App\Enums\ClinicalRecordStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProcedureStatus;
use App\Enums\TreatmentPlanStatus;
use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Procedure;
use App\Models\TreatmentPlan;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Pregled pacijenta na vrhu kartona (spec 002 PX-23): sljedeci termin, zadnja posjeta, dug,
 * aktivni plan terapije i vremenska linija.
 *
 * Read-model, bez pisanja. Pozivalac odlucuje sta smije vidjeti: finansije samo uz billing.read,
 * klinicki dio (plan, procedure) samo uz clinical.read. Ovaj sloj ne radi provjeru, ali NIKAD ne
 * vraca podatke koje pozivalac nije trazio (`$withClinical`, `$withBilling`). Svi upiti idu kroz
 * tenant-scoped modele (BelongsToTenant + RLS) i citanje Appointment/Procedure/TreatmentPlan
 * auditira SensitiveModelObserver.
 *
 * @phpstan-type TimelineEvent array{at: CarbonImmutable, type: string, title: string, detail: string, tone: string}
 * @phpstan-type Overview array{next: ?Appointment, last: ?Appointment, balance: ?string, unpaid_invoices: int, plan: ?array{title: string, status: string, done: int, total: int}, timeline: list<TimelineEvent>}
 */
final class PatientOverview
{
    /**
     * @return Overview
     */
    public function for(string $patientIdentityId, bool $withClinical, bool $withBilling, int $timelineLimit = 12): array
    {
        $now = CarbonImmutable::now();

        $next = Appointment::query()
            ->with(['service', 'provider', 'location'])
            ->where('patient_identity_id', $patientIdentityId)
            ->whereIn('status', [AppointmentStatus::Requested->value, AppointmentStatus::Confirmed->value, AppointmentStatus::CheckedIn->value])
            ->whereRaw('lower(slot) >= ?', [$now->utc()])
            ->orderByRaw('lower(slot) asc')
            ->first();

        $last = Appointment::query()
            ->with(['service', 'provider', 'location'])
            ->where('patient_identity_id', $patientIdentityId)
            ->where('status', AppointmentStatus::Completed->value)
            ->orderByRaw('lower(slot) desc')
            ->first();

        $balance = null;
        $unpaid = 0;

        if ($withBilling) {
            $open = Invoice::query()
                ->where('patient_identity_id', $patientIdentityId)
                ->whereIn('status', [InvoiceStatus::Issued->value, InvoiceStatus::Overdue->value])
                ->get();

            $unpaid = $open->count();
            $balance = '0.00';

            foreach ($open as $invoice) {
                $balance = bcadd($balance, CollectPaymentService::balance($invoice), 2);
            }
        }

        return [
            'next' => $next,
            'last' => $last,
            'balance' => $balance,
            'unpaid_invoices' => $unpaid,
            'plan' => $withClinical ? $this->activePlan($patientIdentityId) : null,
            'timeline' => $this->timeline($patientIdentityId, $withClinical, $withBilling, $timelineLimit),
        ];
    }

    /**
     * @return array{title: string, status: string, done: int, total: int}|null
     */
    private function activePlan(string $patientIdentityId): ?array
    {
        $plan = TreatmentPlan::query()
            ->where('patient_identity_id', $patientIdentityId)
            ->whereIn('status', [TreatmentPlanStatus::Accepted->value, TreatmentPlanStatus::InProgress->value, TreatmentPlanStatus::Proposed->value])
            ->where('record_status', '!=', ClinicalRecordStatus::EnteredInError->value)
            ->orderByDesc('created_at')
            ->first();

        if (! $plan instanceof TreatmentPlan) {
            return null;
        }

        $procedures = $this->currentProcedures()->where('treatment_plan_id', $plan->id)->get();

        return [
            'title' => $plan->title,
            'status' => $plan->status->value,
            'done' => $procedures->where('status', ProcedureStatus::Completed)->count(),
            'total' => $procedures->where('status', '!=', ProcedureStatus::Cancelled)->count(),
        ];
    }

    /**
     * @return list<TimelineEvent>
     */
    private function timeline(string $patientIdentityId, bool $withClinical, bool $withBilling, int $limit): array
    {
        $events = [];

        foreach (Appointment::query()
            ->with(['service', 'provider'])
            ->where('patient_identity_id', $patientIdentityId)
            ->whereIn('status', [AppointmentStatus::Completed->value, AppointmentStatus::NoShow->value, AppointmentStatus::Cancelled->value, AppointmentStatus::Confirmed->value])
            ->orderByRaw('lower(slot) desc')
            ->limit($limit)
            ->get() as $appointment) {
            $start = $appointment->slot->start;

            if ($start === null) {
                continue;
            }

            $events[] = [
                'at' => $start,
                'type' => 'appointment.'.$appointment->status->value,
                'title' => $appointment->service->name ?? '—',
                'detail' => $appointment->provider->display_name ?? '',
                'tone' => match ($appointment->status) {
                    AppointmentStatus::Completed => 'green',
                    AppointmentStatus::NoShow, AppointmentStatus::Cancelled => 'red',
                    default => 'blue',
                },
            ];
        }

        if ($withClinical) {
            foreach ($this->currentProcedures()
                ->where('patient_identity_id', $patientIdentityId)
                ->where('status', ProcedureStatus::Completed->value)
                ->whereNotNull('performed_at')
                ->orderByDesc('performed_at')
                ->limit($limit)
                ->get() as $procedure) {
                if ($procedure->performed_at === null) {
                    continue;
                }

                $events[] = [
                    'at' => $procedure->performed_at,
                    'type' => 'procedure',
                    'title' => $procedure->procedure_text,
                    'detail' => (string) ($procedure->procedure_code ?? ''),
                    'tone' => 'teal',
                ];
            }
        }

        if ($withBilling) {
            foreach (Payment::query()
                ->whereIn('invoice_id', Invoice::query()->select('id')->where('patient_identity_id', $patientIdentityId))
                ->where('status', PaymentStatus::Completed->value)
                ->whereNotNull('paid_at')
                ->orderByDesc('paid_at')
                ->limit($limit)
                ->get() as $payment) {
                if ($payment->paid_at === null) {
                    continue;
                }

                $events[] = [
                    'at' => $payment->paid_at,
                    'type' => 'payment',
                    'title' => CollectPaymentService::numeric($payment->amount).' '.$payment->currency,
                    'detail' => $payment->method->value,
                    'tone' => 'gray',
                ];
            }
        }

        usort($events, static fn (array $a, array $b): int => $b['at'] <=> $a['at']);

        return array_slice($events, 0, $limit);
    }

    /**
     * Samo vazece verzije: bez zapisa unesenih greskom i bez verzija koje je zamijenila korekcija
     * (Ustav §4: potpisan zapis se ne mijenja, korekcija je nova verzija sa supersedes_id).
     *
     * @return Builder<Procedure>
     */
    private function currentProcedures(): Builder
    {
        return Procedure::query()
            ->where('record_status', '!=', ClinicalRecordStatus::EnteredInError->value)
            ->whereNotIn('id', Procedure::query()->select('supersedes_id')->whereNotNull('supersedes_id'));
    }
}
