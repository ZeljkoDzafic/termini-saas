<?php

declare(strict_types=1);

namespace App\Support\Branding;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Avatar sa inicijalima kao inline SVG (data URI), umjesto Filamentovog podrazumijevanog
 * UiAvatarsProvider-a koji IME KORISNIKA salje na ui-avatars.com pri svakom prikazu panela.
 * Ime osoblja ordinacije je licni podatak; slanje trecoj strani bez osnova je GDPR problem, isti
 * razlog zbog kojeg se ni fontovi ne ucitavaju spolja (docs/design/DESIGN-SYSTEM.md).
 *
 * Boja pozadine je deterministicka po imenu (isti korisnik uvijek ista boja), iz sistemskih tonova.
 */
final class InitialsAvatarProvider implements AvatarProvider
{
    /** @var list<string> */
    private const array TONES = ['#007AFF', '#30B0C7', '#34C759', '#FF9500', '#AF52DE', '#5856D6', '#2F5A9A', '#C28F30'];

    public function get(Model $record): string
    {
        $name = Filament::getNameForDefaultAvatar($record);

        return self::svgDataUri($name);
    }

    public static function svgDataUri(string $name): string
    {
        $initials = self::initials($name);
        $tone = self::TONES[abs(crc32($name)) % count(self::TONES)];

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 64 64">'
            .'<rect width="64" height="64" rx="32" fill="'.$tone.'"/>'
            .'<text x="50%" y="50%" dy=".35em" text-anchor="middle" fill="#fff" '
            .'font-family="-apple-system,BlinkMacSystemFont,Inter,Segoe UI,sans-serif" font-size="26" font-weight="600">'
            .htmlspecialchars($initials, ENT_XML1 | ENT_QUOTES, 'UTF-8')
            .'</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    public static function initials(string $name): string
    {
        $parts = preg_split('/[\s@._-]+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $letters = array_map(static fn (string $part): string => Str::upper(Str::substr($part, 0, 1)), array_slice($parts, 0, 2));
        $initials = implode('', $letters);

        return $initials !== '' ? $initials : '?';
    }
}
