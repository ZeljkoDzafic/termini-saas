<?php

declare(strict_types=1);

namespace App\Domain\Presets;

use App\Models\PresetApplication;
use Illuminate\Support\Collection;

/**
 * Citanje dnevnika primjena u tenant kontekstu: koji su presetovi primijenjeni i koja je
 * terminologija (klijent/pacijent) aktivna za biznis.
 */
final class PresetHistory
{
    /**
     * @return Collection<int, PresetApplication>
     */
    public function applications(): Collection
    {
        return PresetApplication::query()->orderByDesc('applied_at')->get();
    }

    /**
     * @return array{client: string, resource_label: ?string}
     */
    public function terminology(): array
    {
        $latest = PresetApplication::query()->orderByDesc('applied_at')->first();
        $t = $latest instanceof PresetApplication && is_array($latest->summary['terminology'] ?? null) ? $latest->summary['terminology'] : [];

        return [
            'client' => ($t['client'] ?? 'client') === 'patient' ? 'patient' : 'client',
            'resource_label' => is_string($t['resource_label'] ?? null) ? $t['resource_label'] : null,
        ];
    }
}
