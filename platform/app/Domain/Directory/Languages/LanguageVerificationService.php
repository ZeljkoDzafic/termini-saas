<?php

declare(strict_types=1);

namespace App\Domain\Directory\Languages;

use App\Models\ProviderLanguage;

/**
 * Samodeklarisano vs. verifikovano (LANGUAGES-I18N.md "Verifikacija") — isti workflow provjere
 * kao licence u DENTIST-PROFILES.md. Javni prikaz MORA jasno razlikovati ova dva stanja i ne
 * smije tvrditi visi nivo znanja ("fluent") bez ikakve osnove (isto marketinsko pravilo kao za
 * "najbolji"/"100% bezbolno" u DENTIST-PROFILES.md).
 */
final class LanguageVerificationService
{
    public function verify(ProviderLanguage $language, ?string $evidenceObjectKey): void
    {
        $language->forceFill([
            'verified' => true,
            'evidence_object_key' => $evidenceObjectKey,
        ])->save();
    }

    public function revoke(ProviderLanguage $language): void
    {
        $language->forceFill(['verified' => false])->save();
    }

    /**
     * Javni tekstualni label koji EKSPLICITNO razlikuje samodeklarisano od verifikovanog —
     * nikad se ne prikazuje samo nivo znanja bez ovog razgranicenja.
     */
    public function publicLabel(ProviderLanguage $language): string
    {
        $level = ucfirst($language->proficiency->value);

        return $language->verified
            ? sprintf('%s (verifikovano)', $level)
            : sprintf('%s (samodeklarisano)', $level);
    }
}
