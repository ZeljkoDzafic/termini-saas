<?php

declare(strict_types=1);

namespace App\Support\Fiscal\Ofs;

/**
 * Sazeti odgovor OFS API-ja. Namjerno ne nosi tijelo kao tekst ni izuzetak HTTP klijenta (moze
 * sadrzavati URL); samo status, dekodiran JSON i klasifikaciju transportne greske.
 */
final readonly class OfsReply
{
    public const string NOT_SENT = 'not_sent';

    public const string UNKNOWN = 'unknown';

    /**
     * @param  array<array-key, mixed>|null  $json
     */
    public function __construct(
        public int $status,
        public ?array $json,
        public bool $emptyBody,
        /** null | 'not_sent' (zahtjev sigurno nije stigao) | 'unknown' (mozda je stigao: timeout, prekid). */
        public ?string $transportError = null,
    ) {}

    public static function transport(string $kind): self
    {
        return new self(0, null, true, $kind);
    }

    public function ok(): bool
    {
        return $this->transportError === null && $this->status >= 200 && $this->status < 300;
    }
}
