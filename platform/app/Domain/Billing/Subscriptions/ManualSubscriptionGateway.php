<?php

declare(strict_types=1);

namespace App\Domain\Billing\Subscriptions;

use App\Models\Organization;
use App\Models\SubscriptionPayment;

/**
 * Rucno placanje pretplate (`PAYMENTS_DRIVER=manual`, zadano): nalog za uplatu (primalac iz config/legal.php `company`, racun banke iz
 * PAYMENTS_MANUAL_*, poziv na broj = `reference_number`, rok placanja). Nema kartice ni webhooka: pretplata se mijenja tek kad platform admin
 * rucno potvrdi uplatu (SubscriptionPaymentService::confirmManually). Aktivan tek kad su racun banke, naziv i adresa primaoca upisani
 * (fail-closed). Format poziva na broj prema modelu banke nije propisan [PROVJERA sa bankom/racunovodstvom]: koristi se nasa numericka referenca.
 */
final class ManualSubscriptionGateway implements SubscriptionGateway
{
    public function identifier(): string
    {
        return 'manual';
    }

    public function active(): bool
    {
        return $this->filled(config('subscription_billing.manual.bank_account'))
            && $this->filled(config('legal.company.legal_name'))
            && $this->filled(config('legal.company.address'));
    }

    public function createCheckout(Organization $organization, string $planCode, string $successUrl, string $cancelUrl): CheckoutSession
    {
        if (! $this->active()) {
            throw SubscriptionBillingException::because('disabled');
        }

        $payment = app(SubscriptionPaymentService::class)->openManualOrder($organization, $planCode);

        return new CheckoutSession($successUrl, $payment->reference_number, $this->instructions($payment));
    }

    /**
     * @return array<string, string>
     */
    public function instructions(SubscriptionPayment $payment): array
    {
        $instructions = [
            'recipient' => $this->text('legal.company.legal_name'),
            'recipient_address' => $this->text('legal.company.address'),
        ];

        if ($this->filled(config('legal.company.tax_id'))) {
            $instructions['tax_id'] = $this->text('legal.company.tax_id');
        }

        if ($this->filled(config('subscription_billing.manual.bank_name'))) {
            $instructions['bank'] = $this->text('subscription_billing.manual.bank_name');
        }

        $instructions['account'] = $this->text('subscription_billing.manual.bank_account');
        $instructions['amount'] = number_format(($payment->amount_minor ?? 0) / 100, 2, ',', '.').' '.trim((string) $payment->currency);
        $instructions['reference'] = $payment->reference_number;

        if ($payment->due_on !== null) {
            $instructions['due'] = $payment->due_on->format('d.m.Y.');
        }

        return $instructions;
    }

    public function parseWebhook(string $payload, array $headers): ?SubscriptionEvent
    {
        throw SubscriptionBillingException::because('unsupported');
    }

    private function text(string $key): string
    {
        $value = config($key);

        return is_string($value) ? $value : '';
    }

    private function filled(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '' && ! str_starts_with(trim($value), '[');
    }
}
