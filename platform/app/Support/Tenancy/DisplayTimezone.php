<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Models\Location;
use DateTimeZone;
use Throwable;

/**
 * Zona u kojoj osoblje unosi i vidi vrijeme u panelu (ADR-0023). Aplikacija i baza rade u UTC; ovo je
 * samo prikazna zona za Filament (DateTimePicker, dateTime kolone), razrijesena iz lokacije
 * prve lokacije biznisa u tekucem kontekstu, uz rezervu `app.display_timezone`.
 */
final class DisplayTimezone
{
    /** @var array<string, string> */
    private array $resolved = [];

    public function __construct(private readonly TenantContext $tenant) {}

    public function resolve(): string
    {
        $organizationId = $this->tenant->id();

        if ($organizationId === null) {
            return $this->fallback();
        }

        return $this->resolved[$organizationId] ??= $this->lookup($organizationId);
    }

    private function lookup(string $organizationId): string
    {
        try {
            $timezone = Location::query()
                ->where('organization_id', $organizationId)
                ->orderBy('id')
                ->value('timezone');
        } catch (Throwable) {
            return $this->fallback();
        }

        return is_string($timezone) && $this->valid($timezone) ? $timezone : $this->fallback();
    }

    private function fallback(): string
    {
        $configured = config('app.display_timezone');

        return is_string($configured) && $this->valid($configured) ? $configured : 'UTC';
    }

    private function valid(string $timezone): bool
    {
        try {
            new DateTimeZone($timezone);
        } catch (Throwable) {
            return false;
        }

        return true;
    }
}
