<?php

declare(strict_types=1);

namespace App\Domain\Billing\Gateway;

/**
 * Minimalni podaci o platiocu koje hostovana forma provajdera zahtijeva (Monri `ch_full_name` /
 * `ch_email`, Skrill `pay_from_email`).
 *
 * NAMJERNO se predaje EKSPLICITNO od pozivaoca, umjesto da ga gateway sam izvuce iz
 * App\Models\PatientIdentity: kontakt pacijenta je sifrovan (`contact_enc`) i njegovo slanje trecoj
 * strani je odluka koja ima pravnu posljedicu (subprocessor, GDPR osnov) — takva odluka ne smije
 * biti skrivena unutar adaptera koji "slucajno" procita jos jednu kolonu. Ovdje nema NIJEDNOG
 * klinickog podatka i nikad ga ne smije biti (Ustav §7, AGENTS.md pravilo 7).
 */
final readonly class GatewayCustomer
{
    public function __construct(
        public string $fullName,
        public ?string $email = null,
    ) {}
}
