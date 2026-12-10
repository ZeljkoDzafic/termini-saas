<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\Presets\Tables;

use App\Domain\Presets\PresetLang;
use App\Domain\Presets\PresetRegistry;
use App\Filament\Platform\Resources\Presets\PresetResource;
use App\Models\PresetFlag;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Filament\Actions\Action;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class PresetsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('preset_key', app(PresetRegistry::class)->builtinKeys()))
            ->defaultSort('preset_key')
            ->paginated(false)
            ->columns([
                TextColumn::make('preset_key')->label(PresetLang::t('ui.platform_key'))->sortable(),
                TextColumn::make('name')
                    ->label(PresetLang::t('ui.platform_name'))
                    ->getStateUsing(fn (PresetFlag $record): string => PresetLang::t($record->preset_key.'.name')),
                TextColumn::make('version')
                    ->label(PresetLang::t('ui.platform_version'))
                    ->getStateUsing(fn (PresetFlag $record): int => is_numeric(config('presets.'.$record->preset_key.'.version')) ? (int) config('presets.'.$record->preset_key.'.version') : 1),
                TextColumn::make('services')
                    ->label(PresetLang::t('ui.platform_services'))
                    ->getStateUsing(fn (PresetFlag $record): int => count((array) config('presets.'.$record->preset_key.'.services', []))),
                TextColumn::make('requires')
                    ->label(PresetLang::t('ui.platform_requires'))
                    ->getStateUsing(fn (PresetFlag $record): string => implode(', ', array_map(static fn (mixed $c): string => is_string($c) ? PresetLang::t('capabilities.'.$c) : '', (array) config('presets.'.$record->preset_key.'.requires', [])))),
                IconColumn::make('enabled')->label(PresetLang::t('ui.platform_enabled'))->boolean(),
            ])
            ->recordActions([
                Action::make('toggle')
                    ->label(fn (PresetFlag $record): string => $record->enabled ? PresetLang::t('ui.platform_disable') : PresetLang::t('ui.platform_enable'))
                    ->color(fn (PresetFlag $record): string => $record->enabled ? 'danger' : 'success')
                    ->visible(fn (): bool => PresetResource::isPlatformAdmin())
                    ->requiresConfirmation()
                    ->action(function (PresetFlag $record): void {
                        abort_unless(PresetResource::isPlatformAdmin(), 403);
                        $record->forceFill([
                            'enabled' => ! $record->enabled,
                            'updated_by_user_id' => Auth::id(),
                            'updated_at' => now(),
                        ])->save();
                        app(PresetRegistry::class)->forgetFlags();

                        app(AuditLogger::class)->record(new AuditEvent(
                            action: 'presets.flag_changed',
                            resourceType: 'preset_flags',
                            resourceId: null,
                            patientIdentityId: null,
                            purpose: 'administration',
                            consentGrantId: null,
                            result: 'success',
                            context: ['preset' => $record->preset_key, 'enabled' => $record->enabled],
                            actorUserId: Auth::id() !== null ? (string) Auth::id() : null,
                            actingOrganizationId: null,
                        ));
                    }),
            ]);
    }
}
