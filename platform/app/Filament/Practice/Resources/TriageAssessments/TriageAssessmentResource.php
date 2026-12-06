<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\TriageAssessments;

use App\Filament\Practice\Resources\TriageAssessments\Pages\ListTriageAssessments;
use App\Filament\Practice\Resources\TriageAssessments\Pages\ViewTriageAssessment;
use App\Filament\Practice\Resources\TriageAssessments\Schemas\TriageAssessmentInfolist;
use App\Filament\Practice\Resources\TriageAssessments\Tables\TriageAssessmentsTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\TriageAssessment;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * T603 — Filament "Practice" panel resurs za trijažni rezultat (App\Models\TriageAssessment,
 * db/schema.sql sekcija 06). REVIEW-ONLY PO DIZAJNU: namjerno NEMA 'create'/'edit' stranicu —
 * osoblje nikad slobodno ne kreira/uređuje AI izlaz kroz formu, trijažni rezultat nastaje
 * ISKLJUČIVO kroz App\Domain\Clinical\Triage\TriageService::assess(). Jedina pisana radnja je
 * "Pregledaj" (Tables\TriageAssessmentsTable::reviewAction()), koja postavlja
 * `reviewed_by`/`reviewed_at` preko App\Domain\Clinical\Triage\TriageReviewService.
 *
 * Tenant-scoping dolazi iz TriageAssessment::BelongsToTenant (ergonomija) — stvarna odbrana je
 * App\Policies\TriageAssessmentPolicy + RLS, isti obrazac kao ostali Practice resursi. Anonimni
 * redovi (organization_id NULL) nisu vidljivi ni u jednom tenant kontekstu (model docblock) —
 * to je namjerno, ova lista pokriva samo trijažu vezanu za ovu ordinaciju.
 */
class TriageAssessmentResource extends Resource
{
    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.ui.ai_trijaza');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.ui.trijazni_rezultat');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.ui.trijazni_rezultati');
    }

    protected static ?string $model = TriageAssessment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Schedule;

    protected static ?int $navigationSort = 4;

    public static function infolist(Schema $schema): Schema
    {
        return TriageAssessmentInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TriageAssessmentsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTriageAssessments::route('/'),
            'view' => ViewTriageAssessment::route('/{record}'),
        ];
    }
}
