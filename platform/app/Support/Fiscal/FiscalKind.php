<?php

declare(strict_types=1);

namespace App\Support\Fiscal;

/**
 * Jurisdikcija-neutralna vrsta fiskalnog dokumenta. Adapter je prevodi u protokol svoje
 * jurisdikcije (OFS: Normal/Sale, Normal/Refund, Copy, Training).
 */
enum FiscalKind: string
{
    case Sale = 'sale';
    case Refund = 'refund';
    case Copy = 'copy';
    case Training = 'training';

    public function needsReference(): bool
    {
        return $this === self::Refund || $this === self::Copy;
    }
}
