<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use App\Domain\Clinical\Coding\Mkb10Dental;
use App\Enums\AppointmentStatus;
use App\Enums\ClinicalRecordStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Enums\PriceType;
use App\Models\Appointment;
use App\Models\Condition;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PriceItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Izvjestaj ordinacije za period (spec 002 PX-09). Samo agregati i finansijski podaci, bez
 * ijednog klinickog sadrzaja. Svi upiti idu kroz tenant-scoped modele (BelongsToTenant + RLS).
 *
 * Prihod = ZAVRSENE uplate u periodu (gotovinski princip), ne izdati racuni. Gubitak od nedolazaka
 * je procjena: broj nedolazaka x fiksna cijena usluge iz cjenovnika (usluge bez fiksne cijene se
 * ne broje, da procjena nikad ne bude naduvana).
 *
 * @phpstan-type Row array{label: string, amount: string, count: int}
 * @phpstan-type Report array{revenue: string, unpaid: string, completed: int, no_shows: int, cancelled: int, no_show_loss: string, new_patients: int, by_provider: list<Row>, by_service: list<Row>, by_source: list<array{label: string, count: int}>}
 */
final class PracticeReport
{
    /**
     * @return Report
     */
    public function for(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $payments = Payment::query()
            ->with(['invoice.appointment.provider', 'invoice.appointment.service'])
            ->where('status', PaymentStatus::Completed->value)
            ->whereBetween('paid_at', [$from->utc(), $to->utc()])
            ->get();

        $revenue = '0.00';
        $byProvider = [];
        $byService = [];

        foreach ($payments as $payment) {
            $amount = CollectPaymentService::numeric($payment->amount);
            $revenue = bcadd($revenue, $amount, 2);
            $appointment = $payment->invoice?->appointment;

            $provider = $appointment?->provider->display_name ?? '—';
            $service = $appointment?->service->name ?? '—';

            $byProvider[$provider] = self::add($byProvider[$provider] ?? null, $provider, $amount);
            $byService[$service] = self::add($byService[$service] ?? null, $service, $amount);
        }

        $unpaid = '0.00';

        foreach (Invoice::query()->whereIn('status', [InvoiceStatus::Issued->value, InvoiceStatus::Overdue->value])->get() as $invoice) {
            $unpaid = bcadd($unpaid, CollectPaymentService::balance($invoice), 2);
        }

        $inPeriod = Appointment::query()->whereRaw('lower(slot) >= ? and lower(slot) < ?', [$from->utc(), $to->utc()]);

        $noShows = (clone $inPeriod)->where('status', AppointmentStatus::NoShow->value)->get(['id', 'service_id']);

        $fixedPrices = PriceItem::query()
            ->where('active', true)
            ->where('price_type', PriceType::Fixed->value)
            ->whereNotNull('service_id')
            ->get(['service_id', 'amount_min'])
            ->groupBy('service_id');

        $loss = '0.00';

        foreach ($noShows as $noShow) {
            $price = $fixedPrices->get((string) $noShow->service_id)?->first()?->amount_min;

            if ($price !== null) {
                $loss = bcadd($loss, CollectPaymentService::numeric($price), 2);
            }
        }

        $sources = [];

        foreach ((clone $inPeriod)->toBase()->selectRaw('source, count(*) as total')->groupBy('source')->get() as $row) {
            $source = $row->source ?? null;
            $total = $row->total ?? null;
            $sources[] = ['label' => is_string($source) ? $source : '—', 'count' => is_numeric($total) ? (int) $total : 0];
        }

        $firstVisits = Appointment::query()
            ->selectRaw('patient_identity_id')
            ->where('status', AppointmentStatus::Completed->value)
            ->whereNotNull('patient_identity_id')
            ->groupBy('patient_identity_id')
            ->havingRaw('min(lower(slot)) >= ? and min(lower(slot)) < ?', [$from->utc(), $to->utc()]);

        $newPatients = DB::query()->fromSub($firstVisits, 'first_visits')->count();

        return [
            'revenue' => $revenue,
            'unpaid' => $unpaid,
            'completed' => (clone $inPeriod)->where('status', AppointmentStatus::Completed->value)->count(),
            'no_shows' => $noShows->count(),
            'cancelled' => (clone $inPeriod)->where('status', AppointmentStatus::Cancelled->value)->count(),
            'no_show_loss' => $loss,
            'new_patients' => $newPatients,
            'by_provider' => self::sorted($byProvider),
            'by_service' => self::sorted($byService),
            'by_source' => $sources,
        ];
    }

    /**
     * Dijagnoze po MKB-10 sifri u periodu (broj dijagnoza i broj razlicitih pacijenata), za
     * izvjestaje zavodu za javno zdravstvo. Samo agregati; bez imena pacijenata.
     *
     * @return list<array{code: string, label: string, count: int, patients: int}>
     */
    public function diagnoses(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = Condition::query()
            ->toBase()
            ->selectRaw("coalesce(nullif(condition_code, ''), '—') as code, count(*) as total, count(distinct patient_identity_id) as patients")
            ->whereNotIn('record_status', [ClinicalRecordStatus::EnteredInError->value, ClinicalRecordStatus::Corrected->value])
            ->whereBetween('effective_at', [$from->utc(), $to->utc()])
            ->groupBy('code')
            ->orderByDesc('total')
            ->get();

        $result = [];

        foreach ($rows as $row) {
            $code = is_string($row->code ?? null) ? $row->code : '—';
            $result[] = [
                'code' => $code,
                'label' => Mkb10Dental::label($code),
                'count' => is_numeric($row->total ?? null) ? (int) $row->total : 0,
                'patients' => is_numeric($row->patients ?? null) ? (int) $row->patients : 0,
            ];
        }

        return $result;
    }

    /**
     * Redovi za CSV izvoz: svaka zavrsena uplata u periodu (datum, broj racuna, nacin, iznos,
     * stomatolog, usluga). Bez imena pacijenta: knjigovodji treba promet, ne identitet.
     *
     * @return list<list<string>>
     */
    public function paymentLines(CarbonImmutable $from, CarbonImmutable $to, string $timezone): array
    {
        $lines = [];

        foreach (Payment::query()
            ->with(['invoice.appointment.provider', 'invoice.appointment.service'])
            ->where('status', PaymentStatus::Completed->value)
            ->whereBetween('paid_at', [$from->utc(), $to->utc()])
            ->orderBy('paid_at')
            ->get() as $payment) {
            $appointment = $payment->invoice?->appointment;

            $lines[] = [
                $payment->paid_at?->setTimezone($timezone)->format('d.m.Y H:i') ?? '',
                mb_strtoupper(substr((string) $payment->invoice_id, -8)),
                $payment->method->value,
                number_format((float) CollectPaymentService::numeric($payment->amount), 2, ',', ''),
                $payment->currency,
                $appointment?->provider->display_name ?? '',
                $appointment?->service->name ?? '',
            ];
        }

        return $lines;
    }

    /**
     * @param  Row|null  $row
     * @param  numeric-string  $amount
     * @return Row
     */
    private static function add(?array $row, string $label, string $amount): array
    {
        $current = $row['amount'] ?? '0.00';

        return ['label' => $label, 'amount' => bcadd(CollectPaymentService::numeric($current), $amount, 2), 'count' => ($row['count'] ?? 0) + 1];
    }

    /**
     * @param  array<string, Row>  $rows
     * @return list<Row>
     */
    private static function sorted(array $rows): array
    {
        $list = array_values($rows);
        usort($list, static fn (array $a, array $b): int => bccomp(CollectPaymentService::numeric($b['amount']), CollectPaymentService::numeric($a['amount']), 2));

        return $list;
    }
}
