<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\PatientIntakes;

use App\Filament\Practice\Resources\PatientIntakes\Pages\ListPatientIntakes;
use App\Filament\Practice\Resources\PatientIntakes\Pages\ViewPatientIntake;
use App\Filament\Practice\Resources\PatientIntakes\Tables\PatientIntakesTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\PatientIntake;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Samoprijave novih pacijenata preko QR koda (spec 002 PX-16).
 */
class PatientIntakeResource extends Resource
{
    protected static ?string $model = PatientIntake::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQrCode;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Patients;

    protected static ?int $navigationSort = 0;

    protected static ?string $slug = 'samoprijave';

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.intake.nav');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.intake.label');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.intake.nav');
    }

    public static function getNavigationBadge(): ?string
    {
        $count = PatientIntake::query()->where('status', 'pending')->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return PatientIntakesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPatientIntakes::route('/'),
            'view' => ViewPatientIntake::route('/{record}'),
        ];
    }
}
