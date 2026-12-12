<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Appointments\Schemas;

use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeOptions;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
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
                Section::make(PracticeLang::t('practice.series.section'))
                    ->icon('heroicon-o-arrow-path')
                    ->description(PracticeLang::t('practice.series.description'))
                    ->columns(2)
                    ->collapsible()
                    ->schema([
                        Toggle::make('repeat')->label(PracticeLang::t('practice.series.repeat'))->live()->dehydrated()->columnSpanFull(),
                        Select::make('repeat_frequency')->label(PracticeLang::t('practice.series.frequency'))
                            ->options(['weekly' => PracticeLang::t('practice.series.weekly'), 'biweekly' => PracticeLang::t('practice.series.biweekly')])
                            ->default('weekly')->visible(fn (Get $get): bool => (bool) $get('repeat')),
                        TextInput::make('repeat_count')->label(PracticeLang::t('practice.series.count'))->numeric()->integer()->minValue(2)->maxValue(52)->default(8)
                            ->helperText(PracticeLang::t('practice.series.count_help'))->visible(fn (Get $get): bool => (bool) $get('repeat')),
                        DatePicker::make('repeat_until')->label(PracticeLang::t('practice.series.until'))->native(false)->displayFormat('d.m.Y')
                            ->helperText(PracticeLang::t('practice.series.until_help'))->visible(fn (Get $get): bool => (bool) $get('repeat')),
                        Select::make('repeat_on_conflict')->label(PracticeLang::t('practice.series.on_conflict'))
                            ->options(['skip' => PracticeLang::t('practice.series.skip'), 'abort' => PracticeLang::t('practice.series.abort')])
                            ->default('skip')->visible(fn (Get $get): bool => (bool) $get('repeat')),
                        TagsInput::make('repeat_excluded')->label(PracticeLang::t('practice.series.excluded'))->placeholder('2026-12-31')
                            ->helperText(PracticeLang::t('practice.series.excluded_help'))->visible(fn (Get $get): bool => (bool) $get('repeat'))->columnSpanFull(),
                    ]),
            ]);
    }
}
