<?php

declare(strict_types=1);

namespace App\Domain\Presets;

use App\Models\CustomPreset;
use App\Models\PresetFlag;
use App\Support\Tenancy\TenantContext;

/**
 * Katalog presetova: ugradjeni (config/presets/*.php, uz platformski prekidac iz `preset_flags`)
 * i vlastiti presetovi biznisa (`custom_presets`, samo u tenant kontekstu).
 *
 * Iskljucen preset se ne nudi i ne moze se primijeniti; vec primijenjeni entiteti ostaju netaknuti.
 */
final class PresetRegistry
{
    /** @var array<string, bool>|null */
    private ?array $flags = null;

    public function __construct(
        private readonly PresetResolver $resolver,
        private readonly TenantContext $tenant,
    ) {}

    /**
     * @return array<string, array<string, mixed>> sirovi ugradjeni presetovi po kljucu
     */
    public function builtin(): array
    {
        $out = [];

        foreach ((array) config('presets', []) as $definition) {
            if (is_array($definition) && is_string($definition['key'] ?? null)) {
                $row = [];

                foreach ($definition as $k => $v) {
                    $row[(string) $k] = $v;
                }

                $out[$definition['key']] = $row;
            }
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    public function builtinKeys(): array
    {
        return array_keys($this->builtin());
    }

    public function isEnabled(string $key): bool
    {
        return $this->flags()[$key] ?? true;
    }

    /**
     * @return list<string>
     */
    public function enabledBuiltinKeys(): array
    {
        return array_values(array_filter($this->builtinKeys(), fn (string $k): bool => $this->isEnabled($k)));
    }

    public function forgetFlags(): void
    {
        $this->flags = null;
    }

    /**
     * @return array<string, mixed>|null razrijesen preset ili null kad ne postoji (ili je iskljucen)
     */
    public function resolved(string $key, string $locale, bool $respectFlag = true): ?array
    {
        $builtin = $this->builtin();

        if (isset($builtin[$key])) {
            return $respectFlag && ! $this->isEnabled($key) ? null : $this->resolver->resolve($builtin[$key], $locale);
        }

        if (str_starts_with($key, 'custom_') && $this->tenant->has()) {
            $custom = CustomPreset::query()->where('preset_key', $key)->first();

            return $custom instanceof CustomPreset ? $this->resolver->resolve([...$custom->definition, 'literal' => true, 'key' => $custom->preset_key], $locale) : null;
        }

        return null;
    }

    /**
     * Kartice za izbor djelatnosti: ugradjeni (ukljuceni) + vlastiti presetovi tekuceg biznisa.
     *
     * @return list<array{key: string, name: string, description: string, custom: bool}>
     */
    public function catalog(string $locale, bool $includeCustom = true): array
    {
        $cards = [];

        foreach ($this->enabledBuiltinKeys() as $key) {
            $p = $this->resolver->resolve($this->builtin()[$key], $locale);
            $cards[] = ['key' => $key, 'name' => PresetArr::str($p, 'name'), 'description' => PresetArr::str($p, 'description'), 'custom' => false];
        }

        if ($includeCustom && $this->tenant->has()) {
            foreach (CustomPreset::query()->orderBy('name')->get() as $custom) {
                $cards[] = ['key' => $custom->preset_key, 'name' => $custom->name, 'description' => is_string($custom->definition['description'] ?? null) ? $custom->definition['description'] : '', 'custom' => true];
            }
        }

        return $cards;
    }

    /**
     * @return array<string, bool>
     */
    private function flags(): array
    {
        if ($this->flags === null) {
            $this->flags = [];

            foreach (PresetFlag::query()->get() as $flag) {
                $this->flags[$flag->preset_key] = $flag->enabled;
            }
        }

        return $this->flags;
    }
}
