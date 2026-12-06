<?php

declare(strict_types=1);

namespace App\Domain\Marketplace;

use App\Enums\PriceType;
use App\Models\PriceItem;

/**
 * Formatira javni prikaz cijene (`spec.md` US-09 acceptance: "cijena moze biti fiksna, 'od-do'
 * ili 'procjena nakon pregleda'", LANGUAGES-I18N.md "cijena unaprijed" za strane pacijente).
 */
final readonly class PricingDisplayService
{
    public function display(PriceItem $item): string
    {
        return match ($item->price_type) {
            PriceType::Fixed => sprintf('%s %s', $this->formatAmount($item->amount_min), $item->currency),
            PriceType::Range => sprintf(
                '%s–%s %s',
                $this->formatAmount($item->amount_min),
                $this->formatAmount($item->amount_max),
                $item->currency,
            ),
            PriceType::EstimateAfterExam => 'Procjena nakon pregleda',
        };
    }

    private function formatAmount(?string $amount): string
    {
        return number_format((float) $amount, 2, ',', '.');
    }
}
