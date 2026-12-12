<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Appointments\Schemas;

use App\Enums\AppointmentStatus;
use App\Filament\Practice\Support\AppointmentStatusPresenter;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\Appointment;
use App\Models\AppointmentAttendee;
use App\Models\PatientIdentity;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Pregled termina. `triage_summary` se NAMJERNO ne prikazuje ovdje: to je opis simptoma iz
 * trijaze i ima vlastiti review tok (TriageAssessments resurs, Ustav §1).
 */
final class AppointmentInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(PracticeLang::t('practice.appointment.sections.slot'))
                    ->icon('heroicon-o-calendar-days')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('when')
                            ->label(PracticeLang::t('practice.appointment.fields.when'))
                            ->getStateUsing(fn (Appointment $record): string => self::when($record)),
                        TextEntry::make('status')
                            ->label(PracticeLang::t('practice.appointment.fields.status'))
                            ->badge()
                            ->formatStateUsing(fn (AppointmentStatus $state): string => AppointmentStatusPresenter::label($state))
                            ->color(fn (AppointmentStatus $state): string => AppointmentStatusPresenter::color($state)),
                        TextEntry::make('source')
                            ->label(PracticeLang::t('practice.appointment.fields.source'))
                            ->formatStateUsing(fn (string $state): string => self::sourceLabel($state)),
                        TextEntry::make('patient')
                            ->label(PracticeLang::t('practice.appointment.fields.patient'))
                            // Zaseban upit, NE $record->patientIdentity: relacija bi ostala zakacena na record, a
                            // njene bytea kolone (PHP stream) obaraju JSON serijalizaciju View stranice.
                            ->getStateUsing(fn (Appointment $record): string => PracticeOptions::patientLabel(
                                $record->patient_identity_id !== null ? PatientIdentity::query()->find($record->patient_identity_id) : null,
                            )),
                        // Bez tackastih putanja ("provider.display_name"): Filament tada record pretvara
                        // u string (toJson), a policy je na record vec zakacila patientIdentity sa
                        // bytea kolonama koje se ne mogu JSON-serijalizovati.
                        TextEntry::make('provider_name')
                            ->label(PracticeLang::t('practice.appointment.fields.provider'))
                            ->getStateUsing(fn (Appointment $record): string => $record->provider->display_name ?? PracticeLang::t('practice.common.unassigned')),
                        TextEntry::make('service_name')
                            ->label(PracticeLang::t('practice.appointment.fields.service'))
                            ->getStateUsing(fn (Appointment $record): string => $record->service->name ?? PracticeLang::t('practice.appointment.fields.service_missing')),
                        TextEntry::make('location_name')
                            ->label(PracticeLang::t('practice.appointment.fields.location'))
                            ->getStateUsing(fn (Appointment $record): string => $record->location->name ?? '—'),
                        TextEntry::make('chairs')
                            ->label(PracticeLang::t('practice.appointment.fields.resources'))
                            ->getStateUsing(fn (Appointment $record): string => self::resources($record)),
                        TextEntry::make('created_at')
                            ->label(PracticeLang::t('practice.appointment.fields.created_at'))
                            ->dateTime('d.m.Y H:i'),
                    ]),
                // Grupni termin (ADR T-0001 korak 4): sesija nema jednog klijenta, nego polaznike do kapaciteta usluge.
                Section::make(PracticeLang::t('practice.appointment.sections.attendees'))
                    ->icon('heroicon-o-user-group')
                    ->visible(fn (Appointment $record): bool => (int) ($record->service->group_capacity ?? 0) >= 2)
                    ->schema([
                        TextEntry::make('attendees_count')
                            ->label(PracticeLang::t('practice.appointment.fields.attendees_count'))
                            ->getStateUsing(fn (Appointment $record): string => self::attendeesSummary($record)),
                        TextEntry::make('attendees')
                            ->label(PracticeLang::t('practice.appointment.fields.attendees'))
                            ->listWithLineBreaks()
                            ->bulleted()
                            ->placeholder(PracticeLang::t('practice.appointment.fields.no_attendees'))
                            ->getStateUsing(fn (Appointment $record): array => self::attendeeLabels($record)),
                    ]),
            ]);
    }

    /**
     * Imena aktivnih polaznika grupnog termina. Zaseban upit po identitetu (isto kao polje klijenta), da relacija sa
     * bytea kolonama ne ostane zakacena na record.
     *
     * @return list<string>
     */
    public static function attendeeLabels(Appointment $record): array
    {
        $ids = AppointmentAttendee::query()
            ->where('appointment_id', $record->id)
            ->where('status', '<>', AppointmentAttendee::CANCELLED)
            ->orderBy('created_at')
            ->pluck('patient_identity_id')
            ->all();

        return array_values(array_map(
            static fn (mixed $id): string => PracticeOptions::patientLabel(is_string($id) ? PatientIdentity::query()->find($id) : null),
            $ids,
        ));
    }

    public static function attendeesSummary(Appointment $record): string
    {
        $taken = AppointmentAttendee::query()
            ->where('appointment_id', $record->id)
            ->where('status', '<>', AppointmentAttendee::CANCELLED)
            ->count();

        return $taken.' / '.(int) ($record->service->group_capacity ?? 0);
    }

    public static function when(Appointment $record): string
    {
        $tz = $record->location->timezone ?? PracticeOptions::timezone();
        $start = $record->slot->start?->setTimezone($tz);
        $end = $record->slot->end?->setTimezone($tz);

        if ($start === null) {
            return '—';
        }

        return $start->format('d.m.Y H:i').($end !== null ? ' – '.$end->format('H:i') : '');
    }

    public static function sourceLabel(string $source): string
    {
        $key = $source === 'marketplace' ? 'public_web' : $source;
        $label = PracticeLang::t('practice.source.'.$key);

        return $label === 'practice.source.'.$key ? $source : $label;
    }

    private static function resources(Appointment $record): string
    {
        $names = $record->resources()
            ->where('active', true)
            ->with('resource')
            ->get()
            ->map(fn ($row): string => (string) $row->resource?->name)
            ->filter()
            ->all();

        return $names === [] ? PracticeLang::t('practice.appointment.fields.no_resources') : implode(', ', $names);
    }
}
