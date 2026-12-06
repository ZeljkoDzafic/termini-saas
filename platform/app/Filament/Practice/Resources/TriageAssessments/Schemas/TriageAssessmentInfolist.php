<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\TriageAssessments\Schemas;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\TriageAssessment;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

/**
 * T603 — Pages\ViewTriageAssessment. Ustav §1: NIGDJE u ovom prikazu se `output`/`urgency` ne
 * predstavlja kao dijagnoza — riječi poput "Dijagnoza" su namjerno izbjegnute u svim labelama,
 * koristi se "Predloženo usmjerenje" i eksplicitna napomena da odluku potvrđuje/koriguje
 * osoblje (tests/Feature/Filament/PracticeTriageAssessmentResourceTest proverava ovo grep-om
 * nad renderovanim view-om).
 *
 * `input_enc` se dekriptuje SAMO ovdje (View stranica), nikad u Tables\TriageAssessmentsTable
 * listi — isti obrazac kao Pages\ViewClinicalNote / ClinicalNotesTable (sirov sadržaj se
 * dekriptuje samo kad je pojedinačan zapis već prošao TriageAssessmentPolicy::view()).
 */
final class TriageAssessmentInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(PracticeLang::t('practice.ui.trijazni_upitnik'))
                    ->columns(2)
                    ->schema([
                        TextEntry::make('patient')
                            ->label(PracticeLang::t('practice.ui.pacijent'))
                            ->getStateUsing(fn (TriageAssessment $record): string => self::patientLabel($record)),
                        TextEntry::make('created_at')
                            ->label(PracticeLang::t('practice.ui.podneseno'))
                            ->dateTime('d.m.Y H:i'),
                        TextEntry::make('symptom_summary')
                            ->label(PracticeLang::t('practice.ui.opisani_simptomi_dekriptovano_za_prikaz'))
                            ->columnSpanFull()
                            ->getStateUsing(fn (TriageAssessment $record): string => self::decryptedSymptomSummary($record)),
                        TextEntry::make('answers')
                            ->label(PracticeLang::t('practice.ui.strukturisani_odgovori_na_upitnik'))
                            ->columnSpanFull()
                            ->getStateUsing(fn (TriageAssessment $record): string => self::decryptedAnswers($record)),
                    ]),
                Section::make(PracticeLang::t('practice.ui.predlozeno_usmjerenje_sistema_pravila'))
                    ->description(PracticeLang::t('practice.ui.automatski_prijedlog_deterministickog_sistema_pr'))
                    ->columns(2)
                    ->schema([
                        TextEntry::make('category')
                            ->label(PracticeLang::t('practice.ui.kategorija'))
                            ->getStateUsing(fn (TriageAssessment $record): string => self::outputValue($record, 'category')),
                        TextEntry::make('urgency')
                            ->label(PracticeLang::t('practice.ui.hitnost'))
                            ->badge()
                            ->color(fn (TriageAssessment $record): string => self::urgencyColor($record->urgency)),
                        TextEntry::make('specialty')
                            ->label(PracticeLang::t('practice.ui.predlozena_specijalnost'))
                            ->getStateUsing(fn (TriageAssessment $record): string => self::outputValue($record, 'specialty')),
                        TextEntry::make('duration_range')
                            ->label(PracticeLang::t('practice.ui.okvirno_trajanje_termina'))
                            ->getStateUsing(fn (TriageAssessment $record): string => self::durationLabel($record)),
                        TextEntry::make('rationale')
                            ->label(PracticeLang::t('practice.ui.obrazlozenje_pravila'))
                            ->columnSpanFull()
                            ->getStateUsing(fn (TriageAssessment $record): string => self::outputValue($record, 'rationale')),
                        TextEntry::make('confidence')
                            ->label(PracticeLang::t('practice.ui.pouzdanost_pravila_nije_statisticka_vjerovatnoca'))
                            ->getStateUsing(fn (TriageAssessment $record): string => self::confidenceLabel($record)),
                        TextEntry::make('model_name')
                            ->label(PracticeLang::t('practice.ui.model'))
                            ->placeholder('—'),
                        TextEntry::make('model_version')
                            ->label(PracticeLang::t('practice.ui.verzija_modela'))
                            ->placeholder('—'),
                        TextEntry::make('prompt_version')
                            ->label(PracticeLang::t('practice.ui.verzija_upitnika'))
                            ->placeholder('—'),
                    ]),
                Section::make(PracticeLang::t('practice.ui.pregled_osoblja'))
                    ->columns(2)
                    ->schema([
                        TextEntry::make('reviewedBy.email')
                            ->label(PracticeLang::t('practice.ui.pregledao_la'))
                            ->placeholder(PracticeLang::t('practice.ui.jos_nije_pregledano')),
                        TextEntry::make('reviewed_at')
                            ->label(PracticeLang::t('practice.ui.vrijeme_pregleda'))
                            ->dateTime('d.m.Y H:i')
                            ->placeholder('—'),
                    ]),
            ]);
    }

    private static function patientLabel(TriageAssessment $record): string
    {
        $patient = $record->patientIdentity;

        if ($patient === null) {
            return 'Anonimno (bez izabranog pacijenta)';
        }

        $name = EncryptedBinary::decrypt($patient->legal_name_enc);

        return $name !== null && $name !== '' ? $name : ('Pacijent '.substr($patient->id, 0, 8));
    }

    private static function decryptedSymptomSummary(TriageAssessment $record): string
    {
        $raw = self::decodedInput($record);

        $summary = $raw['symptom_summary'] ?? null;

        return is_string($summary) && $summary !== '' ? $summary : '—';
    }

    private static function decryptedAnswers(TriageAssessment $record): string
    {
        $raw = self::decodedInput($record);

        $answers = $raw['answers'] ?? [];

        if (! is_array($answers) || $answers === []) {
            return '—';
        }

        $parts = [];
        foreach ($answers as $key => $value) {
            $parts[] = sprintf('%s: %s', (string) $key, is_scalar($value) ? (string) $value : json_encode($value));
        }

        return implode(', ', $parts);
    }

    /**
     * @return array<string, mixed>
     */
    private static function decodedInput(TriageAssessment $record): array
    {
        $decrypted = EncryptedBinary::decrypt($record->input_enc);

        if ($decrypted === null || $decrypted === '') {
            return [];
        }

        /** @var mixed $decoded */
        $decoded = json_decode($decrypted, true);

        if (! is_array($decoded)) {
            return [];
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    private static function outputValue(TriageAssessment $record, string $key): string
    {
        $value = $record->output[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : '—';
    }

    private static function durationLabel(TriageAssessment $record): string
    {
        $range = $record->output['duration_range'] ?? null;

        if (! is_array($range) || ! isset($range['min_minutes'], $range['max_minutes'])) {
            return '—';
        }

        $min = $range['min_minutes'];
        $max = $range['max_minutes'];

        if (! is_int($min) || ! is_int($max)) {
            return '—';
        }

        return sprintf('%d–%d min', $min, $max);
    }

    private static function confidenceLabel(TriageAssessment $record): string
    {
        $confidence = $record->output['confidence'] ?? null;

        if (! is_numeric($confidence)) {
            return '—';
        }

        return Str::of((string) round((float) $confidence * 100))->append('%')->toString();
    }

    private static function urgencyColor(string $urgency): string
    {
        return match ($urgency) {
            'emergency' => 'danger',
            'urgent' => 'warning',
            'soon' => 'info',
            default => 'gray',
        };
    }
}
