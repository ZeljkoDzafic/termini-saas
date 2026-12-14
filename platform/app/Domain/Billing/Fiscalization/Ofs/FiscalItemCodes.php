<?php

declare(strict_types=1);

namespace App\Domain\Billing\Fiscalization\Ofs;

use App\Models\FiscalItemCode;
use App\Models\PriceItem;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Stabilan kod (OFS GTIN) i neutralan naziv za stavku kataloga. Kod se dodjeljuje JEDNOM (identity
 * kolona) i vezan je za stavku cjenovnika, pa je deterministican: ista usluga uvijek isti kod.
 * Naziv: prepisan `fiscal_name` -> naziv usluge iz kataloga (services.name) -> genericki naziv.
 * Naziv stavke cjenovnika (price_items.name) se NIKAD ne salje: moze nositi klinicki opis.
 */
final class FiscalItemCodes
{
    public const int MAX_NAME_LENGTH = 60;

    public function forPriceItem(string $organizationId, ?string $priceItemId): FiscalItemCode
    {
        $existing = $this->find($organizationId, $priceItemId);

        if ($existing instanceof FiscalItemCode) {
            return $existing;
        }

        // ON CONFLICT DO NOTHING: unique violation unutar transakcije bi prekinuo transakciju.
        DB::table('fiscal_item_codes')->insertOrIgnore([
            'id' => (string) Str::uuid(),
            'organization_id' => $organizationId,
            'price_item_id' => $priceItemId,
            'created_at' => CarbonImmutable::now()->toDateTimeString(),
        ]);

        return $this->find($organizationId, $priceItemId)
            ?? throw new \RuntimeException('Fiskalni kod stavke nije moguce dodijeliti.');
    }

    public function nameFor(string $organizationId, ?PriceItem $priceItem, FiscalItemCode $code): string
    {
        $name = $code->fiscal_name;

        if (($name === null || trim($name) === '') && $priceItem instanceof PriceItem && $priceItem->service_id !== null) {
            $name = Service::withoutTenantScope()
                ->where('organization_id', $organizationId)
                ->whereKey($priceItem->service_id)
                ->value('name');
        }

        if (! is_string($name) || trim($name) === '') {
            $generic = config('fiscalization.jurisdictions.ba-srp.generic_item_name');
            $name = is_string($generic) && trim($generic) !== '' ? $generic : 'Usluga';
        }

        return self::sanitize($name);
    }

    public static function sanitize(string $name): string
    {
        $name = (string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $name);
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));

        return mb_substr($name, 0, self::MAX_NAME_LENGTH);
    }

    private function find(string $organizationId, ?string $priceItemId): ?FiscalItemCode
    {
        $query = FiscalItemCode::withoutTenantScope()->where('organization_id', $organizationId);

        $query = $priceItemId === null
            ? $query->whereNull('price_item_id')
            : $query->where('price_item_id', $priceItemId);

        $code = $query->first();

        return $code instanceof FiscalItemCode ? $code : null;
    }
}
