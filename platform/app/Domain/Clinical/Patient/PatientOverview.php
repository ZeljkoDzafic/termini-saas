<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Patient;

use App\Domain\Billing\CollectPaymentService;
use App\Enums\AppointmentStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\Payment;
use Carbon\CarbonImmutable;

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
            'plan' => null,
            'timeline' => $this->timeline($patientIdentityId, $withClinical, $withBilling, $timelineLimit),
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
}
