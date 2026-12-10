<?php

declare(strict_types=1);

namespace App\Domain\Presets;

/**
 * Rezultat dry-run-a: sta ce nastati, sta vec postoji i sta se preskace (i zasto).
 */
final readonly class PresetPlan
{
    /**
     * @param  list<PresetPlanItem>  $items
     * @param  array<string, mixed>  $preset  razrijesen preset
     */
    public function __construct(public array $items, public array $preset, public string $plan) {}

    /**
     * @return list<PresetPlanItem>
     */
    public function creates(): array
    {
        return array_values(array_filter($this->items, static fn (PresetPlanItem $i): bool => $i->willCreate()));
    }

    /**
     * @return list<PresetPlanItem>
     */
    public function skipped(): array
    {
        return array_values(array_filter($this->items, static fn (PresetPlanItem $i): bool => $i->action === PresetPlanItem::SKIP));
    }

    /**
     * @return array{create: int, exists: int, skip: int}
     */
    public function counts(): array
    {
        $create = 0;
        $exists = 0;
        $skip = 0;

        foreach ($this->items as $item) {
            match ($item->action) {
                PresetPlanItem::CREATE => $create++,
                PresetPlanItem::EXISTS => $exists++,
                default => $skip++,
            };
        }

        return ['create' => $create, 'exists' => $exists, 'skip' => $skip];
    }

    /**
     * Razlozi preskakanja (jedinstveni, za poruku korisniku).
     *
     * @return list<string>
     */
    public function skipReasons(): array
    {
        $reasons = [];

        foreach ($this->skipped() as $item) {
            $reasons[] = $item->reason.($item->detail !== null ? ':'.$item->detail : '');
        }

        return array_values(array_unique($reasons));
    }
}
