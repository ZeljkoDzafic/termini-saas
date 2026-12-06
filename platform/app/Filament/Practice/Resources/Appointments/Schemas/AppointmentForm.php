<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Appointments\Schemas;

use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeOptions;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Forma "Novi termin". Ne postoji Edit forma: termin se ne mijenja slobodnim uredjivanjem slota,
 * jer bi to zaobislo rezervaciju resursa (Ustav §5). Pomjeranje = otkazivanje + novi termin.
 */
final class AppointmentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(PracticeLang::t('practice.appointment.sections.patient'))
                    ->icon('heroicon-o-user')
                    ->schema([
                        Select::make('patient_identity_id')
                            ->label(PracticeLang::t('practice.appointment.fields.patient'))
                            ->options(fn (): array => PracticeOptions::patients())
                            // "Zakazi termin" iz kartona pacijenta (?patient=...).
                            ->default(fn (): ?string => is_string(request()->query('patient')) ? request()->query('patient') : null)
                            ->searchable()
                            ->required()
                            ->helperText(PracticeLang::t('practice.appointment.fields.patient_helper')),
                    ]),
                Section::make(PracticeLang::t('practice.appointment.sections.slot'))
                    ->icon('heroicon-o-calendar-days')
                    ->columns(2)
                    ->schema(AppointmentBookingFields::make()),
            ]);
    }
}
