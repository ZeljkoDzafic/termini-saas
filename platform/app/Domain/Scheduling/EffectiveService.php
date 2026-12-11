<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Models\Service;
use App\Models\ServiceVariant;

/**
 * "Efektivna usluga" za izabranu varijantu (ADR T-0001 korak 1): kopija usluge u memoriji sa trajanjem varijante, koja
 * ide kroz AvailabilityEngine, HoldService, BookingService i RescheduleService nepromijenjena (trajanje je jedina razlika
 * u dostupnosti). Kopija se NIKAD ne cuva (`save()` bi prepisao uslugu trajanjem varijante); varijanta je vezana kao
 * relacija `selectedVariant` da je servisi koji prave termin mogu upisati u `appointments.service_variant_id`.
 */
final class EffectiveService
{
    public static function of(Service $service, ?ServiceVariant $variant): Service
    {
        if (! $variant instanceof ServiceVariant) {
            return $service;
        }

        if ($variant->service_id !== $service->id || $variant->active === false) {
            throw new \InvalidArgumentException('Varijanta ne pripada usluzi ili nije aktivna.');
        }

        $effective = clone $service;
        $effective->duration_min = $variant->duration_min;
        $effective->setRelation('selectedVariant', $variant);

        return $effective;
    }

    public static function variantIdOf(Service $service): ?string
    {
        $variant = $service->relationLoaded('selectedVariant') ? $service->getRelation('selectedVariant') : null;

        return $variant instanceof ServiceVariant ? $variant->id : null;
    }
}
