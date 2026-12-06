<?php

declare(strict_types=1);

namespace App\Enums;

// db/schema.sql sekcija 02 — provider_languages.proficiency CHECK constraint.
enum LanguageProficiency: string
{
    case Native = 'native';
    case Fluent = 'fluent';
    case Professional = 'professional';
    case Basic = 'basic';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
