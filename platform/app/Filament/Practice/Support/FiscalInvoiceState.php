<?php

declare(strict_types=1);

namespace App\Filament\Practice\Support;

use App\Models\FiscalOutbox;
use App\Models\Invoice;
use App\Support\Fiscal\FiscalKind;

/**
 * Stanje fiskalizacije jedne fakture za prikaz u panelu (samo tehnicke oznake, bez pacijenta).
 */
final class FiscalInvoiceState
{
    public const string FISCALIZED = 'fiscalized';

    public const string WAITING = 'waiting';

    public const string FAILED = 'failed';

    public const string NEEDS_RECONCILE = 'needs_reconcile';

    public const string TRAINING = 'training';

    /**
     * @return array{state: string, reason: string|null}|null null = faktura nije u OFS toku
     */
    public static function for(Invoice $invoice): ?array
    {
        $entry = FiscalOutbox::query()
            ->where('organization_id', $invoice->organization_id)
            ->where('invoice_id', $invoice->id)
            ->whereIn('kind', [FiscalKind::Sale->value, FiscalKind::Training->value])
            ->orderBy('created_at')
            ->first();

        if (! $entry instanceof FiscalOutbox) {
            return null;
        }

        if ($entry->kind === FiscalKind::Training) {
            return ['state' => self::TRAINING, 'reason' => null];
        }

        return match ($entry->status) {
            FiscalOutbox::SENT => ['state' => self::FISCALIZED, 'reason' => null],
            FiscalOutbox::FAILED => ['state' => self::FAILED, 'reason' => $entry->last_error_class],
            FiscalOutbox::NEEDS_RECONCILE => ['state' => self::NEEDS_RECONCILE, 'reason' => $entry->last_error_class],
            default => ['state' => self::WAITING, 'reason' => $entry->last_error_class],
        };
    }

    /** Prevedena poruka za klasu greske (nepoznata klasa = opsta poruka). */
    public static function reasonLabel(?string $class): string
    {
        $known = [
            'disabled', 'config_invalid', 'unreachable', 'unauthorized', 'secure_element_missing', 'pin_required',
            'unavailable', 'not_available', 'transport', 'unknown_tax_label', 'missing_tax_label', 'max_attempts',
            'reconcile_window_expired', 'malformed_response', 'amount_mismatch', 'invalid_item_code', 'manual_resend',
        ];

        if ($class === null) {
            return PracticeLang::t('practice.fiscal.reason.pending');
        }

        return PracticeLang::t('practice.fiscal.reason.'.(in_array($class, $known, true) ? $class : 'other'));
    }
}
