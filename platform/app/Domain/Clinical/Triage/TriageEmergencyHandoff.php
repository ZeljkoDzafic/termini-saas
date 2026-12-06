<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Triage;

use App\Domain\Directory\Search\Coordinates;
use App\Domain\Emergency\EmergencyResponse;
use App\Domain\Emergency\EmergencyRouter;

/**
 * T905 — spaja crvenu zastavicu iz trijaže sa već izgrađenim App\Domain\Emergency\EmergencyRouter
 * (ne duplira nijedno njegovo pravilo — koračno širenje radijusa, audit bez PII/koordinata,
 * garantovan neprazan odgovor). Kad postoje koordinate, puna pretraga dežurnih ordinacija; kad
 * ih nema (pacijent još nije podijelio lokaciju, moguće prije izbora ordinacije), fallback na
 * "samo telefon" odgovor — ISTI obrazac kao
 * App\Http\Controllers\Public\EmergencyNearbyController::phoneOnlyResponse(), jer Ustav §8
 * zahtijeva da telefon bude vidljiv ODMAH, bez obzira na to da li je lokacija poznata.
 */
final class TriageEmergencyHandoff
{
    public function __construct(private readonly EmergencyRouter $router) {}

    /**
     * Vraća null SAMO kad crvena zastavica nije podignuta — kad JESTE, uvijek vraća popunjen
     * EmergencyResponse (nikad null), bilo sa punom pretragom (origin poznat) ili sa telefonom
     * kao krajnjom sigurnosnom mrežom (origin nepoznat). Ovo garantuje da se emergency_routing
     * polje u contracts/openapi.yaml TriageResult šemi popuni u svim slučajevima crvene
     * zastavice, ne samo kad je lokacija dostupna.
     */
    public function routeIfRedFlag(bool $isRedFlag, ?Coordinates $origin, ?string $language): ?EmergencyResponse
    {
        if (! $isRedFlag) {
            return null;
        }

        if ($origin !== null) {
            return $this->router->route($origin, redFlag: true, language: $language);
        }

        return new EmergencyResponse(
            emergencyNotice: EmergencyRouter::EMERGENCY_NOTICE,
            emergencyPhonePublic: $this->router->emergencyPhonePublic(),
            locations: [],
            radiusExpandedToKm: null,
        );
    }
}
