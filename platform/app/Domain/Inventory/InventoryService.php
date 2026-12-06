<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Jedino mjesto koje mijenja stanje zalihe. Svaka promjena je red u dnevniku
 * (`inventory_movements`, samo dopisivanje) i azuriranje `quantity` u istoj transakciji, pod
 * zakljucavanjem artikla: dvije istovremene potrosnje ne mogu "potrositi" isti komad.
 * Iznosi u centima/stotinkama kroz bcmath (decimal:2), bez float gresaka.
 */
final class InventoryService
{
    public function receive(InventoryItem $item, string $quantity, ?string $lot = null, ?string $expiresOn = null, ?string $unitCost = null, ?string $note = null): InventoryMovement
    {
        $qty = self::positive($quantity);

        return $this->apply($item, 'receipt', $qty, [
            'lot_number' => self::text($lot, 60),
            'expires_on' => $expiresOn !== null && $expiresOn !== '' ? CarbonImmutable::parse($expiresOn)->toDateString() : null,
            'unit_cost' => $unitCost !== null && $unitCost !== '' && is_numeric($unitCost) ? number_format((float) $unitCost, 2, '.', '') : null,
            'note' => self::text($note, 300),
        ], updateCost: true);
    }

    public function use(InventoryItem $item, string $quantity, ?string $note = null): InventoryMovement
    {
        return $this->apply($item, 'usage', '-'.self::positive($quantity), ['note' => self::text($note, 300)]);
    }

    public function waste(InventoryItem $item, string $quantity, ?string $note = null): InventoryMovement
    {
        return $this->apply($item, 'waste', '-'.self::positive($quantity), ['note' => self::text($note, 300)]);
    }

    /**
     * Popis: postavlja stanje na izbrojanu kolicinu (razlika ide u dnevnik kao korekcija).
     */
    public function count(InventoryItem $item, string $counted, ?string $note = null): ?InventoryMovement
    {
        if (! is_numeric($counted) || (float) $counted < 0) {
            throw new InvalidArgumentException('Kolicina mora biti 0 ili veca.');
        }

        return DB::transaction(function () use ($item, $counted, $note): ?InventoryMovement {
            $locked = InventoryItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            $diff = bcsub(self::num($counted), self::num($locked->quantity), 2);

            return bccomp($diff, '0', 2) === 0 ? null : $this->apply($locked, 'adjustment', $diff, ['note' => self::text($note, 300)]);
        });
    }

    /**
     * Artikli na ili ispod minimalne zalihe, sa prijedlogom kolicine za narudzbu (do 2x minimum).
     *
     * @return Collection<int, array{item: InventoryItem, suggested: numeric-string}>
     */
    public function reorderList(): Collection
    {
        return InventoryItem::query()->where('active', true)->whereColumn('quantity', '<=', 'min_quantity')->orderBy('name')->get()
            ->map(fn (InventoryItem $i): array => [
                'item' => $i,
                'suggested' => bcsub(bcmul(self::num($i->min_quantity), '2', 2), self::num($i->quantity), 2),
            ])
            ->filter(fn (array $r): bool => bccomp($r['suggested'], '0', 2) > 0)
            ->values();
    }

    /**
     * Prijemi sa rokom trajanja u narednih N dana (ili vec istekli), za artikle koji jos imaju
     * zalihu. Orijentaciono: dnevnik ne prati potrosnju po lotu.
     *
     * @return Collection<int, InventoryMovement>
     */
    public function expiring(int $days = 60): Collection
    {
        return InventoryMovement::query()
            ->with('item')
            ->where('type', 'receipt')
            ->whereNotNull('expires_on')
            ->where('expires_on', '<=', now()->addDays($days)->toDateString())
            ->whereHas('item', fn ($q) => $q->where('active', true)->where('quantity', '>', 0))
            ->orderBy('expires_on')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function apply(InventoryItem $item, string $type, string $delta, array $extra, bool $updateCost = false): InventoryMovement
    {
        return DB::transaction(function () use ($item, $type, $delta, $extra, $updateCost): InventoryMovement {
            $locked = InventoryItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            $balance = bcadd(self::num($locked->quantity), self::num($delta), 2);

            if (bccomp($balance, '0', 2) < 0) {
                throw new InsufficientStockException((string) $locked->quantity);
            }

            $actor = Auth::id();
            $movement = InventoryMovement::create([
                ...$extra,
                'organization_id' => $locked->organization_id,
                'item_id' => $locked->id,
                'type' => $type,
                'quantity' => $delta,
                'balance_after' => $balance,
                'created_by_user_id' => is_string($actor) ? $actor : null,
            ]);

            $updates = ['quantity' => $balance];

            if ($updateCost && is_string($extra['unit_cost'] ?? null)) {
                $updates['unit_cost'] = $extra['unit_cost'];
            }

            $locked->forceFill($updates)->save();
            $item->setRawAttributes($locked->getAttributes(), true);

            return $movement;
        });
    }

    /**
     * @return numeric-string
     */
    public static function num(mixed $value): string
    {
        return is_numeric($value) ? number_format((float) $value, 2, '.', '') : '0.00';
    }

    private static function positive(string $quantity): string
    {
        if (! is_numeric($quantity) || (float) $quantity <= 0) {
            throw new InvalidArgumentException('Kolicina mora biti veca od 0.');
        }

        return number_format((float) $quantity, 2, '.', '');
    }

    private static function text(?string $value, int $max): ?string
    {
        return $value !== null && trim($value) !== '' ? mb_substr(trim($value), 0, $max) : null;
    }
}
