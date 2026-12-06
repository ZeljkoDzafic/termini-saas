<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\TriageAssessments\Tables;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Clinical\Triage\TriageAlreadyReviewedException;
use App\Domain\Clinical\Triage\TriageReviewService;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\TriageAssessment;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

/**
 * T603 — human review queue, REVIEW-ONLY (nema Create/Edit stranica u
 * TriageAssessmentResource — osoblje nikad slobodno ne uređuje AI izlaz). Jedina pisana akcija je
 * "Pregledaj" (reviewAction()), koja ide ISKLJUČIVO kroz TriageReviewService — nikad
 * `$record->update([...])` direktno — i hvata TriageAlreadyReviewedException kao notifikaciju,
 * isti try/catch-domain-exception obrazac kao
 * App\Filament\Practice\Resources\LocationClosures\Tables\LocationClosuresTable "Objavi" akcija.
 *
 * `reviewAction()` je javna static metoda (dijeljena sa Pages\ViewTriageAssessment header
 * akcijom) — isti obrazac kao Procedures\Tables\ProceduresTable::transitionActions().
 *
 * Autorizacija akcije koristi `->authorize('view')`, NE `->authorize('update')`:
 * App\Policies\TriageAssessmentPolicy namjerno ima SAMO view() (task ograničenje — ta klasa se
 * ne dira/ne proširuje ovdje). Ko god smije VIDJETI trijažni rezultat (ClinicalRead + Treatment
 * svrha + odnos sa pacijentom preko AccessEvaluator) smije ga i potvrditi — nema odvojene
 * "write" dozvole modelovane za ovaj review korak.
 *
 * Kolone NAMJERNO ne dekriptuju `input_enc` (sirov opis simptoma) — to ostaje rezervisano za
 * Pages\ViewTriageAssessment (isti obrazac kao ClinicalNotesTable koja ne prikazuje dekriptovan
 * sadržaj bilješke u listi, samo u View/Edit).
 */
class TriageAssessmentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('patient')
                    ->label(PracticeLang::t('practice.ui.pacijent'))
                    ->getStateUsing(fn (TriageAssessment $record): string => self::patientLabel($record)),
                TextColumn::make('category')
                    ->label(PracticeLang::t('practice.ui.kategorija'))
                    ->getStateUsing(fn (TriageAssessment $record): string => self::outputString($record, 'category')),
                TextColumn::make('urgency')
                    ->label(PracticeLang::t('practice.ui.hitnost'))
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'emergency' => 'danger',
                        'urgent' => 'warning',
                        'soon' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('specialty')
                    ->label(PracticeLang::t('practice.ui.predlozena_specijalnost'))
                    ->getStateUsing(fn (TriageAssessment $record): string => self::outputString($record, 'specialty')),
                IconColumn::make('reviewed')
                    ->label(PracticeLang::t('practice.ui.pregledano'))
                    ->boolean()
                    ->getStateUsing(fn (TriageAssessment $record): bool => $record->reviewed_by !== null),
                TextColumn::make('created_at')
                    ->label(PracticeLang::t('practice.ui.podneseno'))
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                ViewAction::make(),
                self::reviewAction(),
            ])
            ->toolbarActions([
                //
            ]);
    }

    /**
     * Dijeljena instanca akcije "Pregledaj" — koristi je i tabela (recordActions) i
     * Pages\ViewTriageAssessment (getHeaderActions), isti obrazac kao
     * ProceduresTable::transitionActions().
     */
    public static function reviewAction(): Action
    {
        return Action::make('review')
            ->label(PracticeLang::t('practice.ui.pregledaj'))
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->requiresConfirmation()
            ->modalDescription(PracticeLang::t('practice.ui.potvrdjujete_da_je_predlozeno_usmjerenje_sistema'))
            ->visible(fn (TriageAssessment $record): bool => $record->reviewed_by === null)
            ->authorize('view')
            ->action(function (TriageAssessment $record): void {
                $user = Auth::user();

                if (! $user instanceof User) {
                    return;
                }

                try {
                    app(TriageReviewService::class)->review($record, $user);
                } catch (TriageAlreadyReviewedException $e) {
                    Notification::make()
                        ->title(PracticeLang::t('practice.ui.pregled_odbijen'))
                        ->body($e->getMessage())
                        ->danger()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title(PracticeLang::t('practice.ui.trijazni_rezultat_pregledan'))
                    ->success()
                    ->send();
            });
    }

    private static function outputString(TriageAssessment $record, string $key): string
    {
        $value = $record->output[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : '—';
    }

    private static function patientLabel(TriageAssessment $record): string
    {
        $patient = $record->patientIdentity;

        if ($patient === null) {
            return 'Anonimno';
        }

        $name = EncryptedBinary::decrypt($patient->legal_name_enc);

        return $name !== null && $name !== '' ? $name : ('Pacijent '.substr($patient->id, 0, 8));
    }
}
