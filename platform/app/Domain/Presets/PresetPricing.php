<?php

declare(strict_types=1);

namespace App\Domain\Presets;

/**
 * Preracunava BAM cijene iz preseta u valutu biznisa (okvirno, biznis ih podesava). Nepoznata
 * valuta znaci "bez preracunavanja": iznos ostaje isti jer nema pouzdanog kursa.
 */
final class PresetPricing
{
    public function convert(float $amount, string $currency, string $from = 'BAM'): float
    {
        if ($from !== 'BAM' && $from !== $currency) {
            $fromRate = config('business_presets.currencies.'.$from.'.rate');
            $amount = is_numeric($fromRate) && (float) $fromRate > 0 ? $amount / (float) $fromRate : $amount;
        } elseif ($from === $currency) {
            return round($amount, 2);
        }

        $rule = config('business_presets.currencies.'.$currency);

        if (! is_array($rule) || ! isset($rule['rate'], $rule['step']) || ! is_numeric($rule['rate']) || ! is_numeric($rule['step'])) {
            return round($amount, 2);
        }

        $step = (float) $rule['step'];
        $value = $amount * (float) $rule['rate'];

        return $amount <= 0 ? 0.0 : max($step, round(round($value / $step) * $step, 2));
    }

    /**
     * @param  list<mixed>  $price  ['fixed', x] | ['range', min, max] | ['estimate']
     * @return array{type: string, min: ?float, max: ?float}
     */
    public function price(array $price, string $currency, string $from = 'BAM'): array
    {
        $type = is_string($price[0] ?? null) ? $price[0] : 'estimate';
        $min = isset($price[1]) && is_numeric($price[1]) ? $this->convert((float) $price[1], $currency, $from) : null;
        $max = isset($price[2]) && is_numeric($price[2]) ? $this->convert((float) $price[2], $currency, $from) : null;

        if ($type === 'range' && $min !== null && $max !== null && $max <= $min) {
            $max = $min + max(1.0, (float) (is_numeric(config('business_presets.currencies.'.$currency.'.step')) ? config('business_presets.currencies.'.$currency.'.step') : 1));
        }

        return ['type' => $type === 'estimate' ? 'estimate_after_exam' : $type, 'min' => $type === 'estimate' ? null : $min, 'max' => $type === 'range' ? $max : null];
    }

    /**
     * @param  list<mixed>  $deposit  ['fixed', x] | ['percent', p]
     * @return array{type: string, value: float}
     */
    public function deposit(array $deposit, string $currency, string $from = 'BAM'): array
    {
        $type = $deposit[0] === 'percent' ? 'percent' : 'fixed';
        $value = is_numeric($deposit[1] ?? null) ? (float) $deposit[1] : 0.0;

        return ['type' => $type, 'value' => $type === 'percent' ? round($value, 2) : $this->convert($value, $currency, $from)];
    }
}
