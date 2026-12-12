<?php

declare(strict_types=1);

namespace App\Domain\Presets;

/**
 * Dijelovi preseta koje biznis moze ukljuciti ili iskljuciti pri primjeni.
 */
enum PresetSection: string
{
    case Services = 'services';
    case Resources = 'resources';
    case Rules = 'rules';
    case Messages = 'messages';
    case Packages = 'packages';
    case Tags = 'tags';
    case Forms = 'forms';
    case Vouchers = 'vouchers';
    case Tables = 'tables';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
