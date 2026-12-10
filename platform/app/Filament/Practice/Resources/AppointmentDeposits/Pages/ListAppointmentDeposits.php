<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\AppointmentDeposits\Pages;

use App\Filament\Practice\Resources\AppointmentDeposits\AppointmentDepositResource;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Location;
use Filament\Resources\Pages\ListRecords;

class ListAppointmentDeposits extends ListRecords
{
    protected static string $resource = AppointmentDepositResource::class;

    /** Politika povrata je kod lokacije (rok otkazivanja); ovdje se samo pokazuje biznisu. */
    public function getSubheading(): ?string
    {
        $hours = Location::query()->min('patient_cancel_notice_hours');

        return is_numeric($hours) ? PracticeLang::t('practice.deposits.policy', ['hours' => (int) $hours]) : null;
    }
}
