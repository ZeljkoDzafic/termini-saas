<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderProfiles\Schemas;

use App\Domain\Identity\PublicProviderProfileSerializer;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\ProviderProfile;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;

/**
 * T109 — "Javni pregled" (Pages\ViewProviderProfile): stomatolog/owner_admin vidi TAČNO ono što
 * bi javni direktorijum vratio za ovog stomatologa, PRIJE objave. Sadržaj se NE sastavlja ovdje
 * — publicView() poziva isti App\Domain\Identity\PublicProviderProfileSerializer koji koristi i
 * javni put (App\Domain\Directory\Search\PublicProfileService -> /public/practices/{slug} i
 * /ordinacije/{slug}), pa preview ne može "lagati" ni zastarjeti u odnosu na javni odgovor
 * (jedan izvor istine, acceptance T109 "stomatolog vidi preview svog javnog profila prije
 * objave"). Test jednakosti: tests/Feature/Identity/ProviderProfileVisibilityTest.php.
 */
final class ProviderProfilePublicPreview
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(PracticeLang::t('practice.ui.javni_pregled'))
                    // Tehnicki prikaz za podrsku i provjeru vidljivosti polja; ordinaciji u
                    // svakodnevnom radu ne treba, pa je sklopljen dok ga neko ne otvori.
                    ->collapsible()
                    ->collapsed()
                    ->description(
                        'Tačno ovako polja ovog profila izgledaju u javnom odgovoru direktorijuma. '
                        .'Neobavezna polja se pojavljuju samo kad su označena kao "public"; polja '
                        .'označena kao pacijentska, ordinacijska ili interna ovdje NE postoje — isto '
                        .'pravilo primjenjuje i javni endpoint.'
                    )
                    ->schema([
                        TextEntry::make('public_preview')
                            ->label(PracticeLang::t('practice.ui.javni_odgovor_json'))
                            ->fontFamily(FontFamily::Mono)
                            ->getStateUsing(fn (ProviderProfile $record): string => self::publicViewJson($record)),
                    ]),
            ]);
    }

    /**
     * Javni pogled za ovaj profil — DIREKTAN poziv istog serializera koji koristi javni endpoint,
     * sa istim default jezikom ('bs') kao PublicProfileService::findBySlug(). Public API i za
     * testove (poređenje preview == javna serijalizacija).
     *
     * @return array<string, mixed>
     */
    public static function publicView(ProviderProfile $record): array
    {
        $provider = $record->provider;

        if ($provider === null) {
            return [];
        }

        return app(PublicProviderProfileSerializer::class)->serialize($provider);
    }

    public static function publicViewJson(ProviderProfile $record): string
    {
        $json = json_encode(
            self::publicView($record),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );

        return $json !== false ? $json : '{}';
    }
}
