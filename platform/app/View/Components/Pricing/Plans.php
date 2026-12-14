<?php

declare(strict_types=1);

namespace App\View\Components\Pricing;

use App\Support\Pricing\PricingCatalog;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * Zajednicka komponenta cjenovnika: <x-pricing.plans />. Preklopnik valute, kartice planova, lista "U svakom paketu" i
 * napomena. Podaci iskljucivo iz PricingCatalog (config/pricing.php).
 *
 * @phpstan-import-type PlanView from PricingCatalog
 */
final class Plans extends Component
{
    /** @var list<PlanView> */
    public array $plans;

    public string $currency;

    /** @var array<string, string> valuta => oznaka (preklopnik) */
    public array $currencies = [];

    public bool $anyPrice;

    public ?string $contactEmail;

    public function __construct(private readonly PricingCatalog $catalog)
    {
        $this->plans = $catalog->plans();
        $this->currency = $catalog->currency();
        $this->anyPrice = $catalog->hasAnyPrice();
        $raw = config('pricing.currencies');
        foreach (array_keys(is_array($raw) ? $raw : []) as $code) {
            $this->currencies[(string) $code] = $code === 'BAM' ? 'KM' : (string) $code;
        }
        $email = config('pricing.contact_email');
        $this->contactEmail = is_string($email) && $email !== '' ? $email : null;
    }

    public function money(string $currency, int $amount): string
    {
        return $this->catalog->money($currency, $amount);
    }

    public function label(string $currency): string
    {
        return $this->catalog->label($currency);
    }

    public function render(): View
    {
        return view('components.pricing.plans');
    }
}
