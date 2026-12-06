<?php

declare(strict_types=1);

namespace App\Filament\Practice\Support;

use App\Enums\AppointmentStatus;

/**
 * Jedan izvor labela i boja statusa termina za tabelu, kalendar i dashboard — da "Stigao" u
 * kalendaru i u listi nikad ne budu dvije razlicite boje.
 */
final class AppointmentStatusPresenter
{
    public static function label(AppointmentStatus $status): string
    {
        return __('practice.status.'.$status->value);
    }

    /**
     * Filament boja (badge, akcije).
     */
    public static function color(AppointmentStatus $status): string
    {
        return match ($status) {
            AppointmentStatus::Requested, AppointmentStatus::Held => 'warning',
            AppointmentStatus::Confirmed => 'primary',
            AppointmentStatus::CheckedIn => 'info',
            AppointmentStatus::InProgress => 'success',
            AppointmentStatus::Completed => 'gray',
            AppointmentStatus::Cancelled, AppointmentStatus::NoShow => 'danger',
        };
    }

    /**
     * Ton dizajn sistema (docs/design/DESIGN-SYSTEM.md): ista boja statusa u kalendaru, legendi i
     * badge-u (color() iznad mapira na iste tonove kroz panel.css).
     */
    public static function tone(AppointmentStatus $status): string
    {
        return match ($status) {
            AppointmentStatus::Requested, AppointmentStatus::Held => 'orange',
            AppointmentStatus::Confirmed => 'blue',
            AppointmentStatus::CheckedIn => 'teal',
            AppointmentStatus::InProgress => 'green',
            AppointmentStatus::Completed => 'gray',
            AppointmentStatus::Cancelled, AppointmentStatus::NoShow => 'red',
        };
    }

    /**
     * CSS klasa bloka u kalendaru (resources/css/filament/practice/calendar.css).
     */
    public static function calendarClass(AppointmentStatus $status): string
    {
        return 'dh-cal-event--'.str_replace('_', '-', $status->value);
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        $options = [];

        foreach (AppointmentStatus::cases() as $status) {
            $options[$status->value] = self::label($status);
        }

        return $options;
    }

    /**
     * Statusi koji zauzimaju vrijeme u kalendaru (otkazani i no-show se ne crtaju kao zauzece).
     *
     * @return list<string>
     */
    public static function occupyingValues(): array
    {
        return [
            AppointmentStatus::Requested->value,
            AppointmentStatus::Held->value,
            AppointmentStatus::Confirmed->value,
            AppointmentStatus::CheckedIn->value,
            AppointmentStatus::InProgress->value,
            AppointmentStatus::Completed->value,
        ];
    }
}
