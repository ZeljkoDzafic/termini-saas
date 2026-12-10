<?php

declare(strict_types=1);

namespace App\Domain\Presets;

/**
 * Jedna stavka plana primjene ("pregled prije primjene"). `payload` nosi podatke za kreiranje i
 * nikad se ne prikazuje korisniku.
 */
final readonly class PresetPlanItem
{
    public const string CREATE = 'create';

    public const string EXISTS = 'exists';

    public const string SKIP = 'skip';

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public PresetSection $section,
        public string $code,
        public string $label,
        public string $action,
        public ?string $reason = null,
        public ?string $detail = null,
        public array $payload = [],
    ) {}

    public function willCreate(): bool
    {
        return $this->action === self::CREATE;
    }
}
