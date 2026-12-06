<?php

declare(strict_types=1);

namespace App\Filament\Practice\Support;

use Illuminate\Support\Facades\App;
use Illuminate\Translation\MessageSelector;

/**
 * Tipiziran omotac oko __() za Practice panel: uvijek vraca string (Larastan tipizira __() kao
 * string|array), a nedostajuci kljuc vraca sam kljuc, sto PracticeLocaleParityTest hvata.
 */
final class PracticeLang
{
    /**
     * @param  array<string, string|int|float>  $replace
     */
    public static function t(string $key, array $replace = []): string
    {
        $value = __($key, $replace);

        return is_string($value) ? $value : $key;
    }

    /**
     * Mnozina po pravilima jezika (1 termin, 2 termina, 5 termina; slovenacki ima 4 oblika).
     * Laravel-ov MessageSelector ne poznaje 'sr-Cyrl' i za njega bi uzeo englesko pravilo
     * (dva oblika), pa se pravilo mnozine racuna kao za 'sr' — pismo ne mijenja gramatiku.
     */
    public static function choice(string $key, int $count): string
    {
        $line = self::t($key, ['count' => $count]);
        $locale = App::getLocale();
        $pluralLocale = str_starts_with($locale, 'sr') ? 'sr' : $locale;

        $chosen = app(MessageSelector::class)->choose($line, $count, $pluralLocale);

        return is_string($chosen) ? $chosen : $line;
    }
}
