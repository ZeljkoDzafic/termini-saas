<?php

declare(strict_types=1);

namespace App\Domain\Directory\Languages;

use App\Models\Allergy;
use App\Models\ClinicalNote;
use App\Models\Condition;
use App\Models\Encounter;
use App\Models\Medication;
use App\Models\Observation;
use App\Models\Procedure;
use App\Models\ToothEvent;
use App\Models\TreatmentPlan;
use App\Models\TriageAssessment;
use LogicException;

/**
 * Zajednicki fallback mehanizam za lokalizovana `jsonb` polja (bio stomatologa, javne poruke o
 * zatvaranju, nazivi usluga, sistemska obavjestenja) — LANGUAGES-I18N.md "Lokalizacija sadrzaja":
 * "Isti mehanizam za sve module, ne poseban po funkciji." Fallback: trazeni jezik -> fallback
 * organizacije/UI locale -> engleski -> prvi dostupni.
 */
final class LocalizedField
{
    public const string DEFAULT_FALLBACK_LANGUAGE = 'en';

    /**
     * @param  array<string, string>  $localized
     */
    public static function resolve(
        array $localized,
        string $preferredLanguage,
        string $fallbackLanguage = self::DEFAULT_FALLBACK_LANGUAGE,
    ): ?string {
        foreach ([$preferredLanguage, $fallbackLanguage, self::DEFAULT_FALLBACK_LANGUAGE] as $candidate) {
            if (isset($localized[$candidate]) && $localized[$candidate] !== '') {
                return $localized[$candidate];
            }
        }

        foreach ($localized as $value) {
            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * Klinicki zapis se NE prevodi automatski (Ustav §1, LANGUAGES-I18N.md "Klinicki zapis se
     * ne prevodi automatski") — pogresan automatski prevod medicinskog termina (doza, alergija,
     * kontraindikacija) je direktan sigurnosni rizik za pacijenta. Prevod kliničkog sadrzaja za
     * stranog pacijenta je zaseban, eksplicitno pokrenut i ljudski potvrdjen proces, NIKAD ovaj
     * opsti jsonb-fallback mehanizam. Pozvati OBAVEZNO prije koriscenja resolve() nad bilo cim
     * sto potice iz klinickog modela.
     *
     * @throws LogicException ako je $model instanca bilo kojeg klinickog modela.
     */
    public static function assertNotClinicalModel(object $model): void
    {
        $forbidden = [
            ClinicalNote::class,
            Condition::class,
            Observation::class,
            TreatmentPlan::class,
            Procedure::class,
            Medication::class,
            Allergy::class,
            ToothEvent::class,
            TriageAssessment::class,
            Encounter::class,
        ];

        foreach ($forbidden as $class) {
            if ($model instanceof $class) {
                throw new LogicException(sprintf(
                    'LocalizedField se ne smije koristiti nad klinickim modelom %s (Ustav §1) — '.
                    'prevod klinickog sadrzaja je zaseban, ljudski potvrdjen proces (LANGUAGES-I18N.md).',
                    $class,
                ));
            }
        }
    }
}
