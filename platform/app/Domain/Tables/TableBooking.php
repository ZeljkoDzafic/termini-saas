<?php

declare(strict_types=1);

namespace App\Domain\Tables;

use App\Models\Appointment;
use App\Models\AppointmentDeposit;
use App\Models\TableReservation;

/**
 * Ishod rezervacije stola: termin, podaci rezervacije, dodjela i depozit (ako se trazi uplata).
 */
final readonly class TableBooking
{
    public function __construct(
        public Appointment $appointment,
        public TableReservation $reservation,
        public TableSlot $slot,
        public ?AppointmentDeposit $deposit = null,
    ) {}

    public function awaitsDeposit(): bool
    {
        return $this->deposit instanceof AppointmentDeposit;
    }
}
