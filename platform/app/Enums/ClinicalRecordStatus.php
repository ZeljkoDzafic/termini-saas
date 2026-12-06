<?php

declare(strict_types=1);

namespace App\Enums;

// db/schema.sql sekcija 01 — nativni PostgreSQL ENUM tip `clinical_record_status`.
// Ustav §4: potpisan klinicki zapis se ne mijenja, samo dobija novo stanje/verziju.
enum ClinicalRecordStatus: string
{
    case Draft = 'draft';
    case Signed = 'signed';
    case Corrected = 'corrected';
    case EnteredInError = 'entered_in_error';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
