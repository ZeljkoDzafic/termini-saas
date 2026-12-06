<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\AuditLogs;

use App\Filament\Practice\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\AccessAuditLog;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Istorija izmjena za vlasnika i DPO (spec 002 PX-12). SAMO CITANJE `access_audit_logs`.
 *
 * Tabela nema BelongsToTenant scope, pa se ordinacija filtrira EKSPLICITNO po
 * `acting_organization_id` (AGENTS.md pravilo 2); bez tenant konteksta upit ne vraca nista.
 * Nema create/edit/delete stranica ni akcija (Ustav §4, pravilo 3). Pristup: AccessAuditLogPolicy
 * (audit.read: owner_admin, auditor_dpo).
 */
class AuditLogResource extends Resource
{
    protected static ?string $model = AccessAuditLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Practice;

    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'istorija-izmjena';

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.audit.nav');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.audit.label');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.audit.plural');
    }

    /**
     * @return Builder<AccessAuditLog>
     */
    public static function getEloquentQuery(): Builder
    {
        $organizationId = app(TenantContext::class)->id();

        return AccessAuditLog::query()
            ->with('actor')
            ->when($organizationId === null, fn (Builder $query) => $query->whereRaw('false'))
            ->when($organizationId !== null, fn (Builder $query) => $query->where('acting_organization_id', $organizationId));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('occurred_at', 'desc')
            ->columns([
                TextColumn::make('occurred_at')
                    ->label(PracticeLang::t('practice.audit.when'))
                    ->dateTime('d.m.Y H:i:s', PracticeOptions::timezone())
                    ->sortable(),
                TextColumn::make('actor.email')
                    ->label(PracticeLang::t('practice.audit.who'))
                    ->placeholder(PracticeLang::t('practice.audit.system'))
                    ->searchable(),
                TextColumn::make('action')
                    ->label(PracticeLang::t('practice.audit.action'))
                    ->fontFamily('mono')
                    ->searchable(),
                TextColumn::make('resource_type')
                    ->label(PracticeLang::t('practice.audit.resource'))
                    ->color('gray'),
                TextColumn::make('result')
                    ->label(PracticeLang::t('practice.audit.result'))
                    ->badge()
                    ->color(fn (string $state): string => $state === 'success' ? 'success' : 'danger'),
            ])
            ->filters([
                SelectFilter::make('resource_type')
                    ->label(PracticeLang::t('practice.audit.resource'))
                    ->options(fn (): array => static::getEloquentQuery()->toBase()->reorder()->distinct()->orderBy('resource_type')->pluck('resource_type', 'resource_type')->map(fn (mixed $v): string => is_string($v) ? $v : '')->all()),
                Filter::make('period')
                    ->schema([
                        DatePicker::make('from')->label(PracticeLang::t('practice.appointment.fields.from'))->native(false),
                        DatePicker::make('until')->label(PracticeLang::t('practice.appointment.fields.until'))->native(false),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when(is_string($data['from'] ?? null) && $data['from'] !== '', fn (Builder $q) => $q->where('occurred_at', '>=', $data['from']))
                        ->when(is_string($data['until'] ?? null) && $data['until'] !== '', fn (Builder $q) => $q->where('occurred_at', '<', CarbonImmutable::parse(is_string($data['until'] ?? null) ? $data['until'] : 'now')->addDay()))),
            ])
            ->recordActions([])
            ->toolbarActions([]);
    }

    public static function getPages(): array
    {
        return ['index' => ListAuditLogs::route('/')];
    }
}
