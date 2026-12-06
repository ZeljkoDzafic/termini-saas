<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderAbsences\Schemas;

use App\Enums\AbsenceType;
use App\Enums\AbsenceVisibility;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Provider;
use App\Models\ProviderEngagement;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

/**
 * tasks.md T1005. `organization_id`/`provider_id` namjerno NISU polja na formi — oba dolaze sa
 * odabranog `provider_engagement_id` unutar App\Domain\Availability\AbsenceService::
 * createWithinEngagement() (vidi Pages\CreateProviderAbsence), isti obrazac kao
 * Locations\Schemas\LocationForm gdje se tenant kolona puni iz konteksta, ne iz inputa.
 *
 * `provider_engagement_id` je VIRTUELNO polje — ProviderAbsence nema `engagement_id` kolonu
 * (db/schema.sql sekcija 03), samo `provider_id`/`organization_id` koje servis izvede iz
 * angažmana u trenutku kreiranja. Zato ovo polje ima smisla SAMO na kreiranju — nakon toga se ne
 * može utvrditi "kroz koji je angažman" odsustvo upisano, pa je na izmjeni skriveno
 * (Pages\CreateProviderAbsence/EditProviderAbsence).
 *
 * `slot_start`/`slot_end` NISU kolone na modelu (kolona je jedinstven `tstzrange` slot) —
 * virtuelna polja koja Pages\Create/EditProviderAbsence sastave u
 * App\Support\Database\Values\TimeRange, isti obrazac kao EmergencyDutyShiftForm
 * slot_start/slot_end i LocationClosureForm period_start/period_end.
 *
 * `visibility` kontroliše ISKLJUČIVO cross-practice vidljivost (App\Domain\Availability\
 * CrossPracticeBusyMask, T1006) — osoblje SVOJE ordinacije uvijek vidi stvaran `absence_type` bez
 * obzira na ovu vrijednost, zato tabela (Tables\ProviderAbsencesTable) prikazuje pravi tip i kad
 * je vidljivost "busy_mask_only".
 */
class ProviderAbsenceForm
{
    /** @return array<string, string> */
    public static function absenceTypeOptions(): array
    {
        return [
            AbsenceType::AnnualLeave->value => 'Godišnji odmor',
            AbsenceType::Sick->value => 'Bolovanje',
            AbsenceType::Training->value => 'Edukacija',
            AbsenceType::Other->value => 'Ostalo',
        ];
    }

    /** @return array<string, string> */
    public static function visibilityOptions(): array
    {
        return [
            AbsenceVisibility::BusyMaskOnly->value => 'Samo zauzeće (cross-practice)',
            AbsenceVisibility::Details->value => 'Detalji vidljivi drugim ordinacijama',
        ];
    }

    /** @return array<string, string> */
    private static function engagementOptions(): array
    {
        // "Aktivan" = bez kraja ILI kraj u buducnosti/danas. NAPOMENA: whereNull/orWhereDate se
        // NAMJERNO grupuju u jedan closure — orWhere na najvisem nivou upita bi "probio" AND sa
        // ProviderEngagement::BelongsToTenant global scope-om (organization_id = ?) zbog SQL
        // operator precedencije (AND vezuje jace od OR), sto bi vratilo angazmane DRUGIH
        // organizacija sa ends_on IS NULL. Ustav §3 / ADR-0007 — tenant izolacija se ne smije
        // osloniti na slucajnost redoslijeda where klauzula.
        return ProviderEngagement::query()
            ->where(function (Builder $query): void {
                $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', now()->toDateString());
            })
            ->with('provider')
            ->orderBy('starts_on', 'desc')
            ->get()
            ->mapWithKeys(function (ProviderEngagement $engagement): array {
                $provider = $engagement->provider;
                $providerLabel = $provider instanceof Provider ? $provider->display_name : $engagement->provider_id;

                return [$engagement->id => sprintf('%s — %s', $providerLabel, $engagement->role)];
            })
            ->all();
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(PracticeLang::t('practice.ui.odsustvo'))
                    ->columns(2)
                    ->schema([
                        Select::make('provider_engagement_id')
                            ->label(PracticeLang::t('practice.ui.angazman_stomatolog'))
                            ->options(fn (): array => self::engagementOptions())
                            ->searchable()
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->hiddenOn('edit')
                            ->dehydrated(fn (string $operation): bool => $operation === 'create')
                            ->helperText(PracticeLang::t('practice.ui.samo_aktivni_angazmani_tekuce_ordinacije_kraj_od'))
                            ->columnSpanFull(),
                        Select::make('absence_type')
                            ->label(PracticeLang::t('practice.ui.vrsta_odsustva'))
                            ->options(self::absenceTypeOptions())
                            ->required(),
                        Select::make('visibility')
                            ->label(PracticeLang::t('practice.ui.vidljivost'))
                            ->options(self::visibilityOptions())
                            ->default(AbsenceVisibility::BusyMaskOnly->value)
                            ->required()
                            ->helperText(PracticeLang::t('practice.ui.osoblje_vase_ordinacije_uvijek_vidi_pravu_vrstu')),
                        DateTimePicker::make('slot_start')
                            ->label(PracticeLang::t('practice.ui.pocetak'))
                            ->native(false)
                            ->seconds(false)
                            ->required(),
                        DateTimePicker::make('slot_end')
                            ->label(PracticeLang::t('practice.ui.kraj'))
                            ->native(false)
                            ->seconds(false)
                            ->required()
                            ->after('slot_start'),
                        Textarea::make('note')
                            ->label(PracticeLang::t('practice.ui.napomena'))
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
