<?php

declare(strict_types=1);

namespace App\Domain\Presets;

/**
 * Tipiziran omotac oko __() za tekstove presetova (uvijek string).
 */
final class PresetLang
{
    /**
     * @param  array<string, string|int|float>  $replace
     */
    public static function t(string $key, array $replace = [], ?string $locale = null): string
    {
        $value = __('presets.'.$key, $replace, $locale);

        return is_string($value) ? $value : 'presets.'.$key;
    }

    public static function rule(string $code, ?string $locale = null): string
    {
        return self::t('rules.'.$code, [], $locale);
    }
}
