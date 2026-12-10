<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ServicePackages\Tables;

use App\Domain\Billing\Packages\PackageException;
use App\Domain\Billing\Packages\PackageService;
use App\Domain\Billing\Plans\FeatureNotInPlanException;
use App\Filament\Practice\Support\BillingPresenter;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\ServicePackage;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

final class ServicePackagesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label(PracticeLang::t('practice.packages.fields.name'))->searchable()->weight('medium'),
                TextColumn::make('service.name')->label(PracticeLang::t('practice.packages.fields.service'))->placeholder(PracticeLang::t('practice.packages.fields.any_service')),
                TextColumn::make('sessions')->label(PracticeLang::t('practice.packages.fields.sessions'))->alignEnd(),
                TextColumn::make('price')->label(PracticeLang::t('practice.packages.fields.price'))
                    ->formatStateUsing(fn (ServicePackage $record): string => BillingPresenter::money($record->price, $record->currency))
                    ->alignEnd(),
                TextColumn::make('validity_days')->label(PracticeLang::t('practice.packages.fields.validity_days'))->placeholder('—')->toggleable(),
                IconColumn::make('active')->label(PracticeLang::t('practice.packages.fields.active'))->boolean(),
            ])
            ->filters([
                TernaryFilter::make('active')->label(PracticeLang::t('practice.packages.fields.active'))->default(true),
            ])
            ->recordActions([
                self::sell(),
                ActionGroup::make([EditAction::make()]),
            ]);
    }

    /**
     * Prodaja paketa klijentu ide iskljucivo kroz PackageService (dnevnik, plan, rok).
     */
    private static function sell(): Action
    {
        return Action::make('sell')
            ->label(PracticeLang::t('practice.packages.actions.sell'))
            ->icon('heroicon-o-shopping-cart')
            ->color('success')
            ->authorize('update')
            ->visible(fn (ServicePackage $record): bool => $record->active)
            ->schema([
                Select::make('patient_identity_id')
                    ->label(PracticeLang::t('practice.packages.fields.client'))
                    ->options(fn (): array => PracticeOptions::patients())
                    ->searchable()
                    ->required(),
            ])
            ->action(function (ServicePackage $record, array $data): void {
                $patientId = is_string($data['patient_identity_id'] ?? null) ? $data['patient_identity_id'] : '';

                try {
                    app(PackageService::class)->sell($record, $patientId);
                } catch (FeatureNotInPlanException $e) {
                    Notification::make()->title(PracticeLang::t('practice.plans.errors.limit_title'))->body($e->getMessage())->danger()->send();

                    return;
                } catch (PackageException $e) {
                    Notification::make()->title(PracticeLang::t('practice.packages.notifications.failed'))->body(PracticeLang::t('practice.packages.errors.'.$e->reason))->danger()->send();

                    return;
                }

                Notification::make()->title(PracticeLang::t('practice.packages.notifications.sold'))->success()->send();
            });
    }
}
