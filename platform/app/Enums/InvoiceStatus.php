<?php

declare(strict_types=1);

namespace App\Enums;

// db/schema.sql sekcija 09 — invoices.status CHECK constraint.
enum InvoiceStatus: string
{
    case Draft = 'draft';
    case Issued = 'issued';
    case Paid = 'paid';
    case Void = 'void';
    case Overdue = 'overdue';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
