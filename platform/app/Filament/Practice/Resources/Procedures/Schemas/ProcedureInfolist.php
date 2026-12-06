<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Procedures\Schemas;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Enums\ProcedureStatus;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Procedure;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * tasks.md T206 — Pages\ViewProcedure. Isti obrazac kao TreatmentPlanInfolist: dekriptovan
 * naziv pacijenta, status kao badge, i eksplicitan prikaz koja od tri reference (zub/plan/
 * nijedno, spec.md US-04) je postavljena.
 */
final class ProcedureInfolist
{
    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            ProcedureStatus::Planned->value => 'Planirano',
            ProcedureStatus::InProgress->value => 'U toku',
            ProcedureStatus::Completed->value => 'Završeno',
            ProcedureStatus::Cancelled->value => 'Otkazano',
        ];
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(PracticeLang::t('practice.ui.procedura'))
                    ->columns(2)
                    ->schema([
                        TextEntry::make('patient')
                            ->label(PracticeLang::t('practice.ui.pacijent'))
                            ->getStateUsing(fn (Procedure $record): string => self::patientLabel($record)),
                        TextEntry::make('authorProvider.display_name')
                            ->label(PracticeLang::t('practice.ui.autor'))
                            ->placeholder('—'),
                        TextEntry::make('procedure_text')
                            ->label(PracticeLang::t('practice.ui.opis_procedure')),
                        TextEntry::make('procedure_code')
                            ->label(PracticeLang::t('practice.ui.sifra'))
                            ->placeholder('—'),
                        TextEntry::make('status')
                            ->label(PracticeLang::t('practice.ui.status'))
                            ->badge()
                            ->formatStateUsing(fn (ProcedureStatus $state): string => self::statusLabels()[$state->value] ?? $state->value),
                        TextEntry::make('record_status')
                            ->label(PracticeLang::t('practice.ui.verzija'))
                            ->badge(),
                        TextEntry::make('reference')
                            ->label(PracticeLang::t('practice.ui.referenca'))
                            ->getStateUsing(fn (Procedure $record): string => self::referenceLabel($record)),
                        TextEntry::make('performed_at')
                            ->label(PracticeLang::t('practice.ui.izvedeno'))
                            ->dateTime('d.m.Y H:i')
                            ->placeholder('—'),
                    ]),
            ]);
    }

    private static function patientLabel(Procedure $record): string
    {
        $patient = $record->patientIdentity;

        if ($patient === null) {
            return '—';
        }

        $name = EncryptedBinary::decrypt($patient->legal_name_enc);

        return $name !== null && $name !== '' ? $name : ('Pacijent '.substr($patient->id, 0, 8));
    }

    private static function referenceLabel(Procedure $record): string
    {
        if ($record->tooth_event_id !== null) {
            $tooth = $record->toothEvent;

            return $tooth !== null ? 'Zub '.$tooth->tooth_code : 'Zub (događaj izbrisan)';
        }

        if ($record->treatment_plan_id !== null) {
            $plan = $record->treatmentPlan;

            return $plan !== null ? 'Plan terapije: '.$plan->title : 'Plan terapije';
        }

        return 'Nijedno (nezavisna procedura)';
    }
}
