<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\TreatmentPlans\Schemas;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Enums\TreatmentPlanStatus;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\TreatmentPlan;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * tasks.md T206 — Pages\ViewTreatmentPlan. Isti obrazac kao
 * OrganizationPatientRecordInfolist: dekriptovan naziv pacijenta (EncryptedBinary::decrypt), a
 * status je prikazan kao badge sa lokalizovanom labelom.
 */
final class TreatmentPlanInfolist
{
    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            TreatmentPlanStatus::Proposed->value => 'Predložen',
            TreatmentPlanStatus::Accepted->value => 'Prihvaćen',
            TreatmentPlanStatus::InProgress->value => 'U toku',
            TreatmentPlanStatus::Completed->value => 'Završen',
            TreatmentPlanStatus::Cancelled->value => 'Otkazan',
        ];
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(PracticeLang::t('practice.ui.plan_terapije'))
                    ->columns(2)
                    ->schema([
                        TextEntry::make('patient')
                            ->label(PracticeLang::t('practice.ui.pacijent'))
                            ->getStateUsing(fn (TreatmentPlan $record): string => self::patientLabel($record)),
                        TextEntry::make('authorProvider.display_name')
                            ->label(PracticeLang::t('practice.ui.autor'))
                            ->placeholder('—'),
                        TextEntry::make('title')
                            ->label(PracticeLang::t('practice.ui.naziv_plana')),
                        TextEntry::make('status')
                            ->label(PracticeLang::t('practice.ui.status'))
                            ->badge()
                            ->formatStateUsing(fn (TreatmentPlanStatus $state): string => self::statusLabels()[$state->value] ?? $state->value),
                        TextEntry::make('record_status')
                            ->label(PracticeLang::t('practice.ui.verzija'))
                            ->badge(),
                        TextEntry::make('description')
                            ->label(PracticeLang::t('practice.ui.opis'))
                            ->getStateUsing(fn (TreatmentPlan $record): ?string => is_string($record->description['note'] ?? null) ? $record->description['note'] : null)
                            ->placeholder('—')
                            ->columnSpanFull(),
                    ]),
                Section::make(PracticeLang::t('practice.ui.procedure_u_ovom_planu'))
                    ->schema([
                        RepeatableEntry::make('procedures')
                            ->hiddenLabel()
                            ->schema([
                                TextEntry::make('procedure_text')->label(PracticeLang::t('practice.ui.procedura')),
                                TextEntry::make('status')->label(PracticeLang::t('practice.ui.status'))->badge(),
                            ])
                            ->columns(2),
                    ]),
            ]);
    }

    private static function patientLabel(TreatmentPlan $record): string
    {
        $patient = $record->patientIdentity;

        if ($patient === null) {
            return '—';
        }

        $name = EncryptedBinary::decrypt($patient->legal_name_enc);

        return $name !== null && $name !== '' ? $name : ('Pacijent '.substr($patient->id, 0, 8));
    }
}
