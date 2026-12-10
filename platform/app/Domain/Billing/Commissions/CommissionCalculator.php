<?php

declare(strict_types=1);

namespace App\Domain\Billing\Commissions;

use App\Domain\Billing\CollectPaymentService;
use App\Enums\AppointmentStatus;
use App\Enums\PaymentStatus;
use App\Models\Appointment;
use App\Models\CommissionRule;
use App\Models\Invoice;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Obracun provizija osoblja (spec 004 X14). Osnov je ZAVRSEN termin u periodu (po pocetku termina);
 * pravilo se bira po specificnosti: osoblje + usluga > osoblje > usluga > zadano.
 *
 *  - `percent`: posto od ZAVRSENIH uplata na racunima tog termina (placeno kesom, karticom, bonom ili
 *    paketom; vracene uplate se ne racunaju). Termin bez uplate daje 0.
 *  - `fixed`: fiksni iznos po zavrsenom terminu, bez obzira na uplatu.
 *
 * Termin bez pravila ne daje proviziju. Iznosi su bcmath stringovi (decimal:2). Poziva se u tenant
 * kontekstu; obracun je informativan (isplata je odluka biznisa) i ne mijenja nikakve zapise.
 *
 * @phpstan-type Line array{date: string, provider_id: string, provider: string, service: string, currency: string, base: string, rule: string, commission: string}
 * @phpstan-type Summary array{provider_id: string, provider: string, currency: string, appointments: int, base: string, commission: string}
 */
final class CommissionCalculator
{
    /**
     * @return array{lines: list<Line>, summary: list<Summary>}
     */
    public function report(CarbonImmutable $from, CarbonImmutable $to, ?string $providerId = null, string $timezone = 'UTC'): array
    {
        $query = Appointment::query()
            ->with(['provider', 'service'])
            ->where('status', AppointmentStatus::Completed->value)
            ->whereNotNull('provider_id')
            ->whereRaw('lower(slot) >= ? and lower(slot) < ?', [$from->utc(), $to->utc()])
            ->orderByRaw('lower(slot)');

        if ($providerId !== null) {
            $query->where('provider_id', $providerId);
        }

        $appointments = $query->get();
        $rules = CommissionRule::query()->where('active', true)->get();
        $paid = $this->paidByAppointment(array_values($appointments->map(static fn (Appointment $a): string => (string) $a->id)->all()));

        $lines = [];
        $summary = [];

        foreach ($appointments as $appointment) {
            $rule = $this->ruleFor($rules, (string) $appointment->provider_id, $appointment->service_id);
            $payments = $paid[$appointment->id] ?? ['amount' => '0.00', 'currency' => 'BAM'];
            $commission = $this->commission($rule, $payments['amount']);
            $name = $appointment->provider->display_name ?? '—';

            $lines[] = [
                'date' => $appointment->slot->start?->setTimezone($timezone)->format('Y-m-d H:i') ?? '',
                'provider_id' => (string) $appointment->provider_id,
                'provider' => $name,
                'service' => $appointment->service->name ?? '—',
                'currency' => $payments['currency'],
                'base' => $payments['amount'],
                'rule' => $rule instanceof CommissionRule ? ($rule->type === 'percent' ? $rule->value.'%' : $rule->value) : '—',
                'commission' => $commission,
            ];

            $key = $appointment->provider_id.'|'.$payments['currency'];
            $summary[$key] ??= ['provider_id' => (string) $appointment->provider_id, 'provider' => $name, 'currency' => $payments['currency'], 'appointments' => 0, 'base' => '0.00', 'commission' => '0.00'];
            $summary[$key]['appointments']++;
            $summary[$key]['base'] = bcadd($summary[$key]['base'], $payments['amount'], 2);
            $summary[$key]['commission'] = bcadd($summary[$key]['commission'], $commission, 2);
        }

        return ['lines' => $lines, 'summary' => array_values($summary)];
    }

    /**
     * @param  Collection<int, CommissionRule>  $rules
     */
    public function ruleFor(Collection $rules, string $providerId, ?string $serviceId): ?CommissionRule
    {
        $best = null;
        $bestScore = 0;

        foreach ($rules as $rule) {
            if ($rule->provider_id !== null && $rule->provider_id !== $providerId) {
                continue;
            }

            if ($rule->service_id !== null && $rule->service_id !== $serviceId) {
                continue;
            }

            $score = match (true) {
                $rule->provider_id !== null && $rule->service_id !== null => 4,
                $rule->provider_id !== null => 3,
                $rule->service_id !== null => 2,
                default => 1,
            };

            if ($score > $bestScore) {
                $best = $rule;
                $bestScore = $score;
            }
        }

        return $best;
    }

    /**
     * @param  numeric-string  $base
     * @return numeric-string
     */
    private function commission(?CommissionRule $rule, string $base): string
    {
        if (! $rule instanceof CommissionRule) {
            return '0.00';
        }

        $value = CollectPaymentService::numeric($rule->value);

        if ($rule->type === 'fixed') {
            return $value;
        }

        // Posto sa pola-navise zaokruzivanjem na 2 decimale.
        $raw = bcdiv(bcmul($base, $value, 6), '100', 6);

        return bcadd($raw, '0.005', 2);
    }

    /**
     * @param  list<string>  $appointmentIds
     * @return array<string, array{amount: numeric-string, currency: string}>
     */
    private function paidByAppointment(array $appointmentIds): array
    {
        if ($appointmentIds === []) {
            return [];
        }

        $invoices = Invoice::query()->whereIn('appointment_id', $appointmentIds)->get(['id', 'appointment_id', 'currency']);
        $byInvoice = [];

        foreach ($invoices as $invoice) {
            $byInvoice[$invoice->id] = $invoice;
        }

        $result = [];

        foreach (Payment::query()->whereIn('invoice_id', array_keys($byInvoice))->where('status', PaymentStatus::Completed->value)->get() as $payment) {
            $invoice = $byInvoice[$payment->invoice_id] ?? null;

            if ($invoice === null || $invoice->appointment_id === null) {
                continue;
            }

            $current = $result[$invoice->appointment_id] ?? ['amount' => '0.00', 'currency' => $invoice->currency];
            $current['amount'] = bcadd($current['amount'], CollectPaymentService::numeric($payment->amount), 2);
            $result[$invoice->appointment_id] = $current;
        }

        return $result;
    }
}
