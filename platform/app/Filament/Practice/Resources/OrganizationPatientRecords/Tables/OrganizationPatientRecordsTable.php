<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\OrganizationPatientRecords\Tables;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Notifications\OptIn\ChannelOptInService;
use App\Filament\Practice\Resources\OrganizationPatientRecords\Schemas\OrganizationPatientRecordForm;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\OrganizationPatientRecord;
use App\Models\PatientIdentity;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * T201 — Practice panel tabela za lokalni karton. Tenant-scoping dolazi iz
 * OrganizationPatientRecord::BelongsToTenant (ergonomija) — stvarna odbrana je
 * App\Policies\OrganizationPatientRecordPolicy + RLS, isti obrazac kao LocationClosuresTable.
 *
 * `alerts_summary` badge broji stavke i boji se prema kriticnosti (App\Domain\Clinical\Patient
 * \PatientAlertsSummary): crvena ako ima bar jednu kriticnu stavku, zuta ako ima nekriticnih,
 * siva ako je prazno — isti prag kao Schemas\OrganizationPatientRecordInfolist.
 *
 * DeleteBulkAction je NAMJERNO IZOSTAVLJENA — OrganizationPatientRecordPolicy nema `delete()`
 * metodu (samo viewAny/view/create/update), pa bi akcija bila trajno neautorizovana; ovaj karton
 * se administrativno ne brise iz Practice panela.
 */
class OrganizationPatientRecordsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('patientIdentity'))
            ->columns([
                TextColumn::make('local_record_number')
                    ->label(PracticeLang::t('practice.ui.lokalni_broj_kartona'))
                    ->placeholder('—')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('patient_name')
                    ->label(PracticeLang::t('practice.ui.pacijent'))
                    ->getStateUsing(fn (OrganizationPatientRecord $record): ?string => EncryptedBinary::decrypt($record->patientIdentity?->legal_name_enc)),
                TextColumn::make('status')
                    ->label(PracticeLang::t('practice.ui.status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => OrganizationPatientRecordForm::statusOptions()[$state] ?? $state),
                TextColumn::make('alerts_summary')
                    ->label(PracticeLang::t('practice.ui.upozorenja'))
                    ->badge()
                    ->getStateUsing(fn (OrganizationPatientRecord $record): int => collect($record->alerts_summary)->count())
                    ->color(fn (OrganizationPatientRecord $record): string => self::alertsColor($record)),
                TextColumn::make('visit_count')->label(PracticeLang::t('growth.crm.visits'))->sortable()->toggleable(),
                TextColumn::make('no_show_count')->label(PracticeLang::t('growth.crm.no_shows'))->sortable()->toggleable()
                    ->badge()
                    ->color(fn (OrganizationPatientRecord $record): string => $record->online_booking_blocked ? 'danger' : ($record->no_show_count > 0 ? 'warning' : 'gray')),
                TextColumn::make('loyalty_points')->label(PracticeLang::t('growth.crm.loyalty_points'))->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->label(PracticeLang::t('practice.ui.kreiran'))
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                self::optInLinkAction(),
            ])
            ->toolbarActions([
                //
            ]);
    }

    /**
     * Opt-in link za messaging podsjetnike (Telegram/Viber).
     *
     * ZASTO POSTOJI: bez ovoga je jedini put do opt-in linka `php artisan notifications:opt-in-link
     * <uuid>` — osoblje ordinacije ne otvara terminal, pa bi Telegram i Viber kanali bili mrtvi u
     * praksi bez obzira sto kod radi. Kaskada tada tiho pada na SMS (najskuplji kanal).
     *
     * Token se izdaje TEK na potvrdu (`requiresConfirmation`), ne pri otvaranju reda — svaki klik
     * je novi jednokratni token. Vise aktivnih tokena po pacijentu je dozvoljeno po dizajnu
     * (`ChannelOptInService::issueToken`), pa ponovno generisanje ne kvari raniji link.
     *
     * Plaintext token NE IDE u log (AGENTS.md pravilo 7) — postoji samo u ovom odgovoru na ekranu
     * i u linku koji osoblje proslijedi pacijentu; u bazi je samo HMAC hash.
     */
    private static function optInLinkAction(): Action
    {
        return Action::make('optInLink')
            ->label(PracticeLang::t('practice.ui.link_za_podsjetnike'))
            ->icon('heroicon-o-chat-bubble-left-right')
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading(PracticeLang::t('practice.ui.generisi_link_za_telegram_viber_podsjetnike'))
            ->modalDescription(
                'Pacijent klikom na link daje saglasnost i povezuje svoj nalog. '
                .'Link je jednokratan i vremenski ograničen — pošaljite ga pacijentu e-mailom, '
                .'SMS-om ili kao QR kod.'
            )
            ->modalSubmitActionLabel(PracticeLang::t('practice.ui.generisi'))
            // Isti prag kao izmjena kartona: ko smije uređivati karton smije i poslati pacijentu
            // link za podsjetnike o njegovim terminima.
            ->authorize('update')
            ->action(function (OrganizationPatientRecord $record): void {
                $patient = $record->patientIdentity;

                if (! $patient instanceof PatientIdentity) {
                    Notification::make()
                        ->title(PracticeLang::t('practice.ui.karton_nema_povezan_pacijentski_identitet'))
                        ->body(PracticeLang::t('practice.ui.bez_globalnog_identiteta_pacijenta_link_se_ne_mo'))
                        ->danger()
                        ->send();

                    return;
                }

                $service = app(ChannelOptInService::class);
                $token = $service->issueToken($patient);

                $telegram = $service->telegramDeepLink($token);
                $viber = $service->viberDeepLink($token);

                if ($telegram === null && $viber === null) {
                    Notification::make()
                        ->title(PracticeLang::t('practice.ui.nijedan_messaging_kanal_nije_konfigurisan'))
                        ->body(PracticeLang::t('practice.ui.postavite_telegram_bot_username_i_ili_viber_chat'))
                        ->warning()
                        ->send();

                    return;
                }

                $lines = [];

                if ($telegram !== null) {
                    $lines[] = 'Telegram: '.$telegram;
                }

                if ($viber !== null) {
                    $lines[] = 'Viber: '.$viber;
                }

                Notification::make()
                    ->title(PracticeLang::t('practice.ui.link_izdat_posaljite_ga_pacijentu'))
                    ->body(implode("\n", $lines))
                    // Persistent: link se ne smije izgubiti sa ekrana prije nego ga osoblje
                    // iskopira; nema drugog nacina da ga ponovo vidi (u bazi je samo hash).
                    ->persistent()
                    ->success()
                    ->send();
            });
    }

    private static function alertsColor(OrganizationPatientRecord $record): string
    {
        /** @var Collection<int, array{critical?: bool}> $items */
        $items = collect($record->alerts_summary);

        if ($items->isEmpty()) {
            return 'gray';
        }

        return $items->contains(static fn (array $item): bool => (bool) ($item['critical'] ?? false)) ? 'danger' : 'warning';
    }
}
