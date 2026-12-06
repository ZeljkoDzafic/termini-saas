<?php

declare(strict_types=1);

namespace App\Domain\Emergency;

/**
 * Ustav §1 / EMERGENCY-CARE.md "Redoslijed prikaza": odgovor EmergencyRouter-a UVIJEK sadrzi
 * $emergencyNotice i $emergencyPhonePublic, bez obzira da li je nadjena ijedna dezurna ordinacija
 * — "platforma nije zamjena za hitnu medicinsku sluzbu" se prikazuje neautentikovano, bez izuzetka,
 * i telefon dolazi PRIJE bilo kakvog booking koraka (zato su ova dva polja obavezna, ne opciona,
 * cak i kad su $locations prazne).
 *
 * $radiusExpandedToKm je null ako je rezultat nadjen na prvom (najmanjem) radijusu; inace nosi
 * radijus na kojem je pretraga konacno uspjela (ili posljednji/najveci ako nigdje nema rezultata)
 * — EMERGENCY-CARE.md "Kad nema dezurne ordinacije u radijusu".
 */
final readonly class EmergencyResponse
{
    /**
     * @param  list<EmergencyDutyLocation>  $locations
     */
    public function __construct(
        public string $emergencyNotice,
        public string $emergencyPhonePublic,
        public array $locations,
        public ?float $radiusExpandedToKm,
    ) {}
}
