<?php

declare(strict_types=1);

namespace App\Domain\BookingChannels;

/**
 * Odakle je klijent dosao na stranicu zakazivanja: kod kratkog linka i/ili UTM oznake. Vrijednosti
 * dolaze iz URL-a (nepovjerljiv ulaz), pa se ciste prije upotrebe i odbacuju ako ne odgovaraju
 * istom uzorku koji nameci baza (`booking_links.utm_*` CHECK).
 */
final readonly class BookingAttribution
{
    /**
     * @param  array{source?: string, medium?: string, campaign?: string}  $utm
     */
    public function __construct(public ?string $linkCode = null, public array $utm = []) {}

    /**
     * @param  array<array-key, mixed>  $query  npr. request()->query()
     */
    public static function fromQuery(array $query): self
    {
        $utm = [];

        foreach (['source', 'medium', 'campaign'] as $key) {
            $clean = self::clean($query['utm_'.$key] ?? null);

            if ($clean !== null) {
                $utm[$key] = $clean;
            }
        }

        $code = $query['bl'] ?? null;

        return new self(is_string($code) && preg_match('/^[a-z0-9]{6,12}$/', $code) === 1 ? $code : null, $utm);
    }

    public static function clean(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^[A-Za-z0-9_.+ -]{1,100}$/', $value) !== 1) {
            return null;
        }

        return $value;
    }

    public function isEmpty(): bool
    {
        return $this->linkCode === null && $this->utm === [];
    }

    /**
     * @return array<string, string>
     */
    public function toQuery(): array
    {
        $query = [];

        foreach ($this->utm as $key => $value) {
            $query['utm_'.$key] = $value;
        }

        if ($this->linkCode !== null) {
            $query['bl'] = $this->linkCode;
        }

        return $query;
    }
}
