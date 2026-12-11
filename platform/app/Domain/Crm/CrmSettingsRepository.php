<?php

declare(strict_types=1);

namespace App\Domain\Crm;

use App\Enums\BookingMode;
use App\Models\CrmSettings;
use Illuminate\Support\Str;

/**
 * Postavke CRM-a po biznisu. Red nastaje pri prvom citanju sa DB default vrijednostima (lojalnost i
 * cestitke iskljuceni, bez automatske blokade) — nista se ne ukljucuje samo od sebe.
 */
final class CrmSettingsRepository
{
    public function forOrganization(string $organizationId): CrmSettings
    {
        $settings = CrmSettings::query()->where('organization_id', $organizationId)->first();

        if ($settings instanceof CrmSettings) {
            return $settings;
        }

        CrmSettings::query()->insert(['id' => (string) Str::uuid(), 'organization_id' => $organizationId]);

        return CrmSettings::query()->where('organization_id', $organizationId)->firstOrFail();
    }

    /**
     * Predlozeni nacin potvrde za novu uslugu (C02). Bez konteksta biznisa ili sa nepoznatom vrijednoscu: `direct`.
     */
    public function defaultBookingMode(?string $organizationId): BookingMode
    {
        if ($organizationId === null) {
            return BookingMode::Direct;
        }

        $mode = BookingMode::tryFrom($this->forOrganization($organizationId)->default_booking_mode);

        return $mode === BookingMode::Indirect ? BookingMode::Indirect : BookingMode::Direct;
    }
}
