<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use App\Enums\FiscalJurisdiction;
use Carbon\CarbonImmutable;

/**
 * Rezultat fiskalizacije jedne fakture — referenca fiskalnog racuna i vrijeme izdavanja.
 * Namjerno ne nosi nikakav klinicki ili licni podatak o pacijentu/stavkama (Ustav §7, AGENTS.md
 * pravilo 7 "logovi ne smiju sadrzavati...") — samo ono sto je potrebno da se racun kasnije
 * identifikuje kod fiskalnog provajdera.
 *
 * `jurisdiction` i `payload` su dodani uz `reference`/`issuedAt` (migracija 0001_01_01_000016
 * dodala `invoices.fiscal_jurisdiction` i `invoices.fiscal_payload`) i namjerno su NULLABLE sa
 * default vrijednostima: NullFiscalizationAdapter i dalje vraca samo lokalnu sintetsku referencu
 * bez jurisdikcije, pa postojeci pozivi i testovi ostaju netaknuti (dodavanje bez lomljenja).
 *
 * `payload` je FiscalPayload, ne obican array — allowlist kljuceva je jedina strukturna garancija
 * da klinicki opis stavke cjenovnika ne moze zavrsiti u `invoices.fiscal_payload` ni kod poreske
 * uprave. Vidi App\Domain\Billing\FiscalPayload.
 */
final readonly class FiscalReceiptReference
{
    public function __construct(
        public string $reference,
        public CarbonImmutable $issuedAt,
        public ?FiscalJurisdiction $jurisdiction = null,
        public ?FiscalPayload $payload = null,
    ) {}
}
