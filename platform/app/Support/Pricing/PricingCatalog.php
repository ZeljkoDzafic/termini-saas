<?php

declare(strict_types=1);

namespace App\Support\Pricing;

/**
 * Prikazni model javnog cjenovnika. Cijene i ogranicenja koja se prikazuju dolaze iskljucivo iz `config/pricing.php`
 * (staff i locations; ostala ogranicenja su u config/plans.php). Cijena `null` (ili iznos oznacen `proposed` dok `pricing.publish_proposed` nije
 * ukljucena) znaci "Cijena na upit": broj se nikad ne prikazuje.
 *
 * @phpstan-type PlanView array{key: string, plan_code: string, featured: bool, prices: array<string, int|null>, has_price: bool, extra_location: array<string, int|null>, trial_days: int|null, staff: int|null, locations: int|null}
 */
final class PricingCatalog
{
    /** @return list<PlanView> */
    public function plans(): array
    {
        $recommended = config('pricing.recommended');
        $currencies = array_keys($this->arrayConfig('pricing.currencies'));
        $out = [];

        foreach ($this->arrayConfig('pricing.plans') as $key => $plan) {
            $plan = is_array($plan) ? $plan : [];
            $code = is_string($plan['plan_code'] ?? null) ? $plan['plan_code'] : (string) $key;
            $visible = ! ($plan['proposed'] ?? false) || (bool) config('pricing.publish_proposed', false);
            $price = is_array($plan['price'] ?? null) ? $plan['price'] : [];
            $extra = is_array($plan['extra_location'] ?? null) ? $plan['extra_location'] : [];
            $limits = is_array($plan['limits'] ?? null) ? $plan['limits'] : [];
            $prices = [];
            $extras = [];
            foreach ($currencies as $currency) {
                $prices[$currency] = $visible ? $this->amount($price[$currency] ?? null) : null;
                $extras[$currency] = $visible ? $this->amount($extra[$currency] ?? null) : null;
            }

            $out[] = [
                'key' => (string) $key,
                'plan_code' => $code,
                'featured' => $recommended !== null && $recommended === (string) $key,
                'prices' => $prices,
                'has_price' => array_filter($prices, static fn (?int $p): bool => $p !== null) !== [],
                'extra_location' => $extras,
                'trial_days' => $this->amount($plan['trial_days'] ?? null),
                'staff' => $this->amount($limits['staff'] ?? null),
                'locations' => $this->amount($limits['locations'] ?? null),
            ];
        }

        return $out;
    }

    public function hasAnyPrice(): bool
    {
        return array_filter($this->plans(), static fn (array $p): bool => $p['has_price']) !== [];
    }

    /** Zadana valuta za jezik stranice. */
    public function currency(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $code = config('pricing.default_currency.'.$locale, 'BAM');
        $currencies = $this->arrayConfig('pricing.currencies');

        return is_string($code) && array_key_exists($code, $currencies) ? $code : (string) array_key_first($currencies);
    }

    public function label(string $currency): string
    {
        $label = config('pricing.currencies.'.$currency.'.label', $currency);

        return is_string($label) ? $label : $currency;
    }

    public function money(string $currency, int $amount): string
    {
        return $currency === 'EUR'
            ? number_format($amount, 0, ',', '.').' €'
            : number_format($amount, 0, ',', '.').' '.$this->label($currency);
    }

    /** Cijena plana u jednoj valuti (samo javno vidljiva), za admin i statistiku. */
    public function price(string $planCode, string $currency = 'BAM'): ?int
    {
        foreach ($this->plans() as $plan) {
            if ($plan['plan_code'] === $planCode) {
                return $plan['prices'][$currency] ?? null;
            }
        }

        return null;
    }

    /**
     * Schema.org Offer redovi: samo za planove sa postavljenom cijenom.
     *
     * @return list<array<string, mixed>>
     */
    public function offers(string $currency): array
    {
        $offers = [];
        foreach ($this->plans() as $plan) {
            $price = $plan['prices'][$currency] ?? null;
            if ($price === null) {
                continue;
            }
            $offers[] = [
                '@type' => 'Offer',
                'name' => $this->planName($plan['key']),
                'price' => (string) $price,
                'priceCurrency' => $currency,
                'priceSpecification' => ['@type' => 'UnitPriceSpecification', 'price' => (string) $price, 'priceCurrency' => $currency, 'unitText' => (string) config('pricing.period', 'month')],
            ];
        }

        return $offers;
    }

    public function planName(string $key): string
    {
        return (string) __('ui.b2b_plan_'.$key);
    }

    private function amount(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    /** @return array<array-key, mixed> */
    private function arrayConfig(string $key): array
    {
        $value = config($key, []);

        return is_array($value) ? $value : [];
    }
}
