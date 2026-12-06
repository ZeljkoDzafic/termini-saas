<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Enums\NotificationChannel;
use App\Models\Appointment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Testni/no-op kanal podsjetnika — nikad ne pravi stvaran mrezni poziv ka SMS/email/WhatsApp
 * provajderu (isti obrazac kao App\Domain\Billing\NullFiscalizationAdapter). Vraca sintetsku
 * lokalnu referencu i ne salje niti loguje nikakav sadrzaj poruke. Podrazumijevana implementacija
 * u lokalnom/staging okruzenju (i u testovima) dok stvaran provajder ne bude ugovoren i
 * implementiran kao zasebna klasa iza istog ReminderChannel interfejsa.
 */
final readonly class NullReminderChannel implements ReminderChannel
{
    public function dispatch(Appointment $appointment, NotificationChannel $channel, string $templateKey): ReminderDispatchReference
    {
        return new ReminderDispatchReference(
            providerMessageId: 'local-'.Str::uuid()->toString(),
            sentAt: CarbonImmutable::now(),
        );
    }
}
