<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Domain\Billing\Deposits\DepositService;
use App\Events\AppointmentNoShow;
use App\Support\Tenancy\TenantContext;

/**
 * Klijent nije dosao na termin: placen depozit ostaje biznisu (DepositService::onNoShow).
 */
final class ForfeitDepositOnNoShow
{
    public function __construct(
        private readonly DepositService $deposits,
        private readonly TenantContext $tenant,
    ) {}

    public function handle(AppointmentNoShow $event): void
    {
        if (! $this->tenant->has()) {
            return;
        }

        $this->deposits->onNoShow($event->appointmentId);
    }
}
