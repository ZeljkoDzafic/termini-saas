<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\OrganizationPatientRecords\RelationManagers;

use App\Domain\Crm\InsufficientLoyaltyPointsException;
use App\Domain\Crm\LoyaltyService;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\LoyaltyLedgerEntry;
use App\Models\OrganizationPatientRecord;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Exceptions\Halt;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Dnevnik bodova lojalnosti klijenta + rucna dodjela i unovcenje (samo dopisivanje).
 */
class LoyaltyRelationManager extends RelationManager
{
    protected static string $relationship = 'loyaltyEntries';

    /** Kartoni se gledaju na View stranici; pravo na dodavanje odlucuje policy, ne read-only zastavica. */
    public function isReadOnly(): bool
    {
        return false;
    }

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return PracticeLang::t('growth.crm.loyalty.title');
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('points')->label(PracticeLang::t('growth.crm.loyalty.points'))->numeric()->color(fn (LoyaltyLedgerEntry $e): string => $e->points < 0 ? 'danger' : 'success'),
                TextColumn::make('reason')->label(PracticeLang::t('growth.crm.loyalty.reason'))->formatStateUsing(fn (string $state): string => PracticeLang::t('growth.crm.loyalty.reasons.'.$state)),
                TextColumn::make('note')->label(PracticeLang::t('growth.crm.loyalty.note'))->placeholder('—'),
                TextColumn::make('created_at')->dateTime('d.m.Y. H:i')->sortable(),
            ])
            ->headerActions([
                $this->adjust('award', 'heroicon-o-plus-circle', 'success'),
                $this->adjust('redeem', 'heroicon-o-gift', 'warning'),
            ]);
    }

    private function adjust(string $name, string $icon, string $color): Action
    {
        return Action::make($name)
            ->label(PracticeLang::t('growth.crm.loyalty.'.$name))
            ->icon($icon)
            ->color($color)
            ->authorize('create', LoyaltyLedgerEntry::class)
            ->schema([
                TextInput::make('points')->label(PracticeLang::t('growth.crm.loyalty.points'))->numeric()->integer()->minValue(1)->required(),
                TextInput::make('note')->label(PracticeLang::t('growth.crm.loyalty.note'))->maxLength(200),
            ])
            ->action(function (array $data) use ($name): void {
                $record = $this->getOwnerRecord();
                assert($record instanceof OrganizationPatientRecord);
                $points = is_numeric($data['points'] ?? null) ? (int) $data['points'] : 0;
                $note = is_string($data['note'] ?? null) && $data['note'] !== '' ? $data['note'] : null;
                $userId = auth()->id() !== null ? (string) auth()->id() : null;

                try {
                    $name === 'award'
                        ? app(LoyaltyService::class)->award($record, $points, 'manual', $note, $userId)
                        : app(LoyaltyService::class)->redeem($record, $points, $note, $userId);
                } catch (InsufficientLoyaltyPointsException $e) {
                    Notification::make()->title(PracticeLang::t('growth.crm.loyalty.insufficient', ['available' => $e->available]))->danger()->send();

                    throw new Halt;
                }

                Notification::make()->title(PracticeLang::t('growth.crm.saved'))->success()->send();
            });
    }
}
