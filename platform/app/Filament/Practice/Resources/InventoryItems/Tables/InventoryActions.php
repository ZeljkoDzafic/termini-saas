<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\InventoryItems\Tables;

use App\Domain\Inventory\InsufficientStockException;
use App\Domain\Inventory\InventoryService;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\InventoryItem;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use InvalidArgumentException;

/**
 * Kretanja zalihe (dijeljeno izmedju liste i pregleda artikla). Sve ide kroz InventoryService.
 */
final class InventoryActions
{
    public static function receive(): Action
    {
        return Action::make('receive')
            ->label(PracticeLang::t('practice.inventory.actions.receive'))
            ->icon('heroicon-o-arrow-down-tray')
            ->color('success')
            ->authorize('move')
            ->schema([
                TextInput::make('quantity')->label(PracticeLang::t('practice.inventory.fields.quantity'))->numeric()->minValue(0.01)->required(),
                TextInput::make('lot_number')->label(PracticeLang::t('practice.inventory.fields.lot'))->maxLength(60),
                DatePicker::make('expires_on')->label(PracticeLang::t('practice.inventory.fields.expires_on'))->native(false)->displayFormat('d.m.Y'),
                TextInput::make('unit_cost')->label(PracticeLang::t('practice.inventory.fields.unit_cost'))->numeric()->minValue(0),
                TextInput::make('note')->label(PracticeLang::t('practice.inventory.fields.note'))->maxLength(300),
            ])
            ->action(fn (InventoryItem $record, array $data) => self::run(fn () => app(InventoryService::class)->receive(
                $record, self::s($data['quantity'] ?? null), self::n($data['lot_number'] ?? null), self::n($data['expires_on'] ?? null), self::n($data['unit_cost'] ?? null), self::n($data['note'] ?? null),
            )));
    }

    public static function use(): Action
    {
        return self::simple('use', 'heroicon-o-minus-circle', 'primary', fn (InventoryItem $r, string $q, ?string $n) => app(InventoryService::class)->use($r, $q, $n));
    }

    public static function waste(): Action
    {
        return self::simple('waste', 'heroicon-o-trash', 'gray', fn (InventoryItem $r, string $q, ?string $n) => app(InventoryService::class)->waste($r, $q, $n));
    }

    public static function count(): Action
    {
        return Action::make('count')
            ->label(PracticeLang::t('practice.inventory.actions.count'))
            ->icon('heroicon-o-clipboard-document-check')
            ->color('gray')
            ->authorize('move')
            ->fillForm(fn (InventoryItem $record): array => ['counted' => (string) $record->quantity])
            ->schema([
                TextInput::make('counted')->label(PracticeLang::t('practice.inventory.fields.counted'))->numeric()->minValue(0)->required(),
                TextInput::make('note')->label(PracticeLang::t('practice.inventory.fields.note'))->maxLength(300),
            ])
            ->action(fn (InventoryItem $record, array $data) => self::run(fn () => app(InventoryService::class)->count($record, self::s($data['counted'] ?? null), self::n($data['note'] ?? null))));
    }

    /**
     * @param  callable(InventoryItem, string, ?string): mixed  $apply
     */
    private static function simple(string $name, string $icon, string $color, callable $apply): Action
    {
        return Action::make($name)
            ->label(PracticeLang::t('practice.inventory.actions.'.$name))
            ->icon($icon)
            ->color($color)
            ->authorize('move')
            ->schema([
                TextInput::make('quantity')->label(PracticeLang::t('practice.inventory.fields.quantity'))->numeric()->minValue(0.01)->required(),
                TextInput::make('note')->label(PracticeLang::t('practice.inventory.fields.note'))->maxLength(300),
            ])
            ->action(fn (InventoryItem $record, array $data) => self::run(fn () => $apply($record, self::s($data['quantity'] ?? null), self::n($data['note'] ?? null))));
    }

    private static function run(callable $callback): void
    {
        try {
            $callback();
        } catch (InsufficientStockException $e) {
            Notification::make()->title(PracticeLang::t('practice.inventory.errors.insufficient', ['available' => $e->available]))->danger()->send();

            throw new Halt;
        } catch (InvalidArgumentException) {
            Notification::make()->title(PracticeLang::t('practice.inventory.errors.invalid'))->danger()->send();

            throw new Halt;
        }

        Notification::make()->title(PracticeLang::t('practice.inventory.saved'))->success()->send();
    }

    private static function s(mixed $v): string
    {
        return is_scalar($v) ? (string) $v : '';
    }

    private static function n(mixed $v): ?string
    {
        return is_scalar($v) && (string) $v !== '' ? (string) $v : null;
    }
}
