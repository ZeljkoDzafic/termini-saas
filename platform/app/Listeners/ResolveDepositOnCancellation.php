<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Domain\Billing\Deposits\DepositService;
use App\Events\AppointmentCancelled;
use App\Support\Tenancy\TenantContext;

/**
 * Otkazan termin ukida neplacen depozit, a placen vraca ili zadrzava po pravilu otkazivanja
 * lokacije (DepositService::onAppointmentCancelled). Bez tenant konteksta nema sta da se
 * rijesi (otkazivanje uvijek radi u kontekstu biznisa).
 */
final class ResolveDepositOnCancellation
{
    public function __construct(
        private readonly DepositService $deposits,
        private readonly TenantContext $tenant,
    ) {}

    public function handle(AppointmentCancelled $event): void
    {
        if (! $this->tenant->has()) {
            return;
        }

        $this->deposits->onAppointmentCancelled($event->appointmentId, $event->reason);
    }
}
