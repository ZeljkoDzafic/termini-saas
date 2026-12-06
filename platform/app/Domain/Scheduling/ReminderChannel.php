<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Enums\NotificationChannel;
use App\Models\Appointment;

/**
 * T306 (FR-008 "SMS, email i opcioni WhatsApp podsjetnici") — isti obrazac kao
 * App\Domain\Billing\FiscalizationAdapter: AppointmentReminderService zavisi SAMO od ovog
 * interfejsa, nikad direktno od konkretnog SMS/email provajdera. Stvarni provajder je otvorena
 * odluka (docs/security/DPIA.md § Records of Processing — "SMS/email provajder nije izabran") —
 * App\Domain\Scheduling\NullReminderChannel je jedina implementacija dok se provajder ne ugovori
 * i doda kao zasebna klasa iza istog interfejsa (bind u AppServiceProvider, isti mehanizam kao
 * FiscalizationAdapter -> NullFiscalizationAdapter).
 *
 * Implementacija sama sastavlja tekst poruke iz $templateKey + podataka termina i NE smije taj
 * tekst vratiti pozivaocu niti ga logovati (AGENTS.md pravilo 7) — u notification_log idu samo
 * metapodaci iz ReminderDispatchReference.
 */
interface ReminderChannel
{
    public function dispatch(Appointment $appointment, NotificationChannel $channel, string $templateKey): ReminderDispatchReference;
}
