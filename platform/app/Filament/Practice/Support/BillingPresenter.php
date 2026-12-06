<?php

declare(strict_types=1);

namespace App\Filament\Practice\Support;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PriceType;
use App\Models\Invoice;
use App\Models\PriceItem;
use App\Support\Tenancy\TenantContext;

/**
 * Labele, boje i format iznosa za naplatu (spec 002 PX-05). Jedan izvor za cjenovnik, racune,
 * akcije u terminima i izvjestaje.
 */
final class BillingPresenter
{
    /** @var array<string, string> */
    private const array CURRENCY_SYMBOL = ['BAM' => 'KM', 'EUR' => '€', 'RSD' => 'RSD', 'MKD' => 'ден', 'HRK' => 'kn'];

    public static function money(mixed $amount, string $currency = 'BAM'): string
    {
        $value = is_numeric($amount) ? (float) $amount : 0.0;

        return number_format($value, 2, ',', '.').' '.(self::CURRENCY_SYMBOL[$currency] ?? $currency);
    }

    public static function priceLabel(PriceItem $item): string
    {
        return match ($item->price_type) {
            PriceType::Fixed => self::money($item->amount_min, $item->currency),
            PriceType::Range => self::money($item->amount_min, $item->currency).' – '.self::money($item->amount_max, $item->currency),
            PriceType::EstimateAfterExam => PracticeLang::t('practice.billing.price_types.estimate_after_exam'),
        };
    }

    public static function statusLabel(InvoiceStatus $status): string
    {
        return PracticeLang::t('practice.billing.invoice_status.'.$status->value);
    }

    public static function statusColor(InvoiceStatus $status): string
    {
        return match ($status) {
            InvoiceStatus::Draft => 'gray',
            InvoiceStatus::Issued => 'warning',
            InvoiceStatus::Overdue => 'danger',
            InvoiceStatus::Paid => 'success',
            InvoiceStatus::Void => 'gray',
        };
    }

    public static function methodLabel(PaymentMethod $method): string
    {
        return PracticeLang::t('practice.billing.methods.'.$method->value);
    }

    /** @return array<string, string> */
    public static function methodOptions(): array
    {
        $options = [];

        foreach ([PaymentMethod::Cash, PaymentMethod::Card, PaymentMethod::BankTransfer, PaymentMethod::Insurance] as $method) {
            $options[$method->value] = self::methodLabel($method);
        }

        return $options;
    }

    /** @return array<string, string> */
    public static function priceTypeOptions(): array
    {
        $options = [];

        foreach (PriceType::cases() as $type) {
            $options[$type->value] = PracticeLang::t('practice.billing.price_types.'.$type->value);
        }

        return $options;
    }

    /**
     * Fiksne, aktivne stavke cjenovnika ove ordinacije — jedine koje mogu na racun.
     *
     * @return array<string, string>
     */
    public static function invoiceablePriceItems(): array
    {
        $options = [];

        foreach (PriceItem::query()->where('active', true)->where('price_type', PriceType::Fixed->value)->orderBy('name')->get() as $item) {
            $options[(string) $item->id] = $item->name.' · '.self::money($item->amount_min, $item->currency);
        }

        return $options;
    }

    /**
     * @return list<string>
     */
    public static function defaultPriceItemsForService(?string $serviceId): array
    {
        if ($serviceId === null) {
            return [];
        }

        return array_values(array_map(
            static fn (mixed $id): string => is_scalar($id) ? (string) $id : '',
            PriceItem::query()
                ->where('service_id', $serviceId)
                ->where('active', true)
                ->where('price_type', PriceType::Fixed->value)
                ->pluck('id')
                ->all(),
        ));
    }

    public static function number(Invoice $invoice): string
    {
        return mb_strtoupper(substr((string) $invoice->id, -8));
    }

    public static function organizationId(): string
    {
        return (string) app(TenantContext::class)->id();
    }
}
