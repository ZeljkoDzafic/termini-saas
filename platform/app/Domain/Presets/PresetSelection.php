<?php

declare(strict_types=1);

namespace App\Domain\Presets;

/**
 * Sta biznis zeli od preseta: koje sekcije i koje podgrupe (null = sve), na kojoj lokaciji i na
 * kojem jeziku se kreiraju tekstovi.
 */
final readonly class PresetSelection
{
    /**
     * @param  list<PresetSection>  $sections
     * @param  list<string>|null  $groups
     */
    public function __construct(
        public array $sections,
        public ?array $groups = null,
        public ?string $locationId = null,
        public string $locale = 'bs',
    ) {}

    /**
     * @param  list<string>  $sections
     * @param  list<string>|null  $groups
     */
    public static function of(array $sections, ?array $groups = null, ?string $locationId = null, string $locale = 'bs'): self
    {
        return new self(
            array_values(array_filter(array_map(static fn (string $s): ?PresetSection => PresetSection::tryFrom($s), $sections))),
            $groups,
            $locationId,
            $locale,
        );
    }

    public static function all(string $locale = 'bs', ?string $locationId = null): self
    {
        return self::of(PresetSection::values(), null, $locationId, $locale);
    }

    public function has(PresetSection $section): bool
    {
        return in_array($section, $this->sections, true);
    }

    public function includesGroup(string $group): bool
    {
        return $this->groups === null || in_array($group, $this->groups, true);
    }
}
