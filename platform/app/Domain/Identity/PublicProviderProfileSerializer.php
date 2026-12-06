<?php

declare(strict_types=1);

namespace App\Domain\Identity;

use App\Domain\Directory\Languages\LanguageVerificationService;
use App\Domain\Directory\Languages\LocalizedField;
use App\Models\Provider;
use App\Models\ProviderLanguage;

/**
 * T109 / FR-015 — JEDINI izvor istine za javnu serijalizaciju profesionalnog profila
 * stomatologa. Svaki javni izlaz (JSON API /public/practices/{slug}, HTML /ordinacije/{slug}
 * preko App\Domain\Directory\Search\PublicProfileService, i Filament "Javni pregled" preview)
 * MORA ići kroz ovu klasu — nikad kopija ove logike na drugom mjestu.
 *
 * Sigurnosni model je STRUKTURNA BIJELA LISTA, ne crna lista:
 *   - serijalizuju se isključivo polja eksplicitno navedena ovdje (osnovni javni identitet +
 *     OPTIONAL_PROFILE_FIELDS); sve što nije navedeno NE POSTOJI u izlazu, bez obzira na
 *     `field_visibility`;
 *   - licencni podaci (license_number_enc/hash, evidence_object_key, verification_note...),
 *     privatna adresa i bilo šta sa ProviderLicense/User modela se ovdje UOPŠTE NE ČITAJU —
 *     nema izvora, pa nema ni curenja (DENTIST-PROFILES.md "Licenca": javno smije samo
 *     "licenca verifikovana" + regulator + maskiran broj, i to je poseban, budući prikaz preko
 *     `public_number_mask`, nikad kroz ovaj serializer bez eksplicitne odluke);
 *   - neobavezna polja profila prolaze kroz App\Domain\Identity\FieldVisibility filter i u
 *     ANONIMNOM javnom odgovoru preživljava isključivo nivo `public` (fail closed za nepoznate
 *     vrijednosti — vidi FieldVisibility::forField).
 */
final readonly class PublicProviderProfileSerializer
{
    /**
     * Bijela lista NEOBAVEZNIH polja profila koja uopšte mogu biti kandidati za javni odgovor.
     * Polje koje nije ovdje se ne serijalizuje ni kad bi ga neko označio kao `public` u
     * `field_visibility` — vidljivost može samo suziti, nikad proširiti listu.
     */
    public const array OPTIONAL_PROFILE_FIELDS = [
        'short_bio',
        'full_bio',
        'professional_interests',
        'public_links',
    ];

    public function __construct(
        private LanguageVerificationService $languageVerificationService = new LanguageVerificationService,
    ) {}

    /**
     * Javni pogled na jednog stomatologa — tačno ovaj niz ide u javni odgovor direktorijuma.
     *
     * @return array<string, mixed>
     */
    public function serialize(Provider $provider, string $preferredLanguage = 'bs'): array
    {
        $base = [
            // Ime, profesionalni naziv i godine iskustva su osnovni javni identitet stomatologa
            // (DENTIST-PROFILES.md "Globalni profesionalni profil") — uvijek javni, ne prolaze
            // kroz field_visibility filter ispod.
            'display_name' => $provider->display_name,
            'professional_title' => $provider->professional_title,
            'years_experience' => $provider->years_experience,
            'accepting_new_patients' => $provider->accepting_new_patients,
            // $provider->profile je stvarno nullable (HasOne) — PHPStan-ov "nullsafe.neverNull"
            // ovdje je poznati lazno-pozitivan obrazac za `?->x ?? default` (vidi isti obrazac
            // u SearchIndexer::toIndexEntry() i TrustSignalsService::forProvider()).
            // @phpstan-ignore-next-line nullsafe.neverNull
            'verified_identity' => $provider->profile?->verified_identity ?? false,
            // Jezici imaju vlastiti javni prekidač (`provider_languages.public`, T1101) i
            // obavezno razgraničenje samodeklarisano/verifikovano (T1103) — ne field_visibility.
            'languages' => $provider->languages
                ->filter(fn (ProviderLanguage $l): bool => $l->public)
                ->map(fn (ProviderLanguage $l): array => [
                    'language_code' => $l->language_code,
                    'proficiency' => $l->proficiency->value,
                    'label' => $this->languageVerificationService->publicLabel($l),
                    'verified' => $l->verified,
                ])
                ->values()
                ->all(),
        ];

        $profile = $provider->profile;

        if ($profile === null) {
            return $base;
        }

        $optionalFields = [
            'short_bio' => LocalizedField::resolve($profile->short_bio, $preferredLanguage),
            'full_bio' => LocalizedField::resolve($profile->full_bio, $preferredLanguage),
            'professional_interests' => $profile->professional_interests,
            'public_links' => $profile->public_links,
        ];

        foreach (self::OPTIONAL_PROFILE_FIELDS as $field) {
            // U javni odgovor ulazi SAMO nivo `public`; polje bez unosa je public po defaultu,
            // a neispravna vrijednost pada na internal (fail closed) — FieldVisibility::forField.
            if (FieldVisibility::forField($profile->field_visibility, $field)->visibleInPublicResponse()) {
                $base[$field] = $optionalFields[$field];
            }
        }

        return $base;
    }
}
