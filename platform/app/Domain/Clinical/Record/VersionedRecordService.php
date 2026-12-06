<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Record;

use App\Domain\Clinical\Record\Exceptions\InvalidCorrectionStateException;
use App\Domain\Clinical\Record\Exceptions\SignedRecordImmutableException;
use App\Enums\ClinicalRecordStatus;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * Ustav §4: "Potpisana bilješka, procedura, nalaz ili saglasnost ne mijenja se bez nove
 * verzije, autora, razloga i vremena." Generican servis za bilo koji model koji ima kolonu
 * tipa clinical_record_status i `supersedes_id` (clinical_notes koristi kolonu 'status', ostale
 * tabele iz schema.sql sekcije 05 — medications/conditions/observations/tooth_events/
 * treatment_plans/procedures — koriste 'record_status'; encounters ima 'status' ali NEMA
 * supersedes_id pa kod njega samo update()/assertMutable() ima smisla, ne i correct()).
 *
 * Namjerno BEZ dodirivanja app/Models (van dozvoljenog domena ovog agenta) — imutabilnost se
 * primjenjuje iskljucivo kroz ovaj servisni sloj, ne kroz override Eloquent Model::update()-a.
 */
final class VersionedRecordService
{
    /**
     * Baca ako zapis nije 'draft' — jedino stanje u kome je direktan update dozvoljen.
     */
    public function assertMutable(Model $model, string $statusColumn = 'record_status'): void
    {
        if ($this->statusOf($model, $statusColumn) !== ClinicalRecordStatus::Draft) {
            // Model::getKey() je namjerno generican (mixed) jer ovaj servis radi nad BILO KOJIM
            // modelom (vidi klasni komentar) — konkretan tip primarnog kljuca nije poznat ovdje.
            // @phpstan-ignore-next-line cast.string
            throw SignedRecordImmutableException::forModel($model::class, (string) $model->getKey());
        }
    }

    /**
     * Direktan update, dozvoljen SAMO dok je zapis 'draft'. Nakon 'signed' (ili 'corrected'/
     * 'entered_in_error'), jedini put naprijed je correct().
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(Model $model, array $attributes, string $statusColumn = 'record_status'): Model
    {
        $this->assertMutable($model, $statusColumn);

        $model->fill($attributes);
        $model->save();

        return $model;
    }

    /**
     * Kreira NOVU verziju kao NOVI red sa supersedes_id ka originalu, i original oznacava kao
     * 'corrected' — mijenja se ISKLJUCIVO status kolona originala (direktan query update, ne
     * $model->save(), da se izbjegne rekurzija kroz ovaj isti servis), klinicki sadrzaj
     * originala ostaje bajt-identican u bazi.
     *
     * @param  array<string, mixed>  $newAttributes  atributi/sadrzaj nove (ispravljene) verzije
     */
    public function correct(
        Model $model,
        array $newAttributes,
        string $statusColumn = 'record_status',
        ClinicalRecordStatus $newVersionStatus = ClinicalRecordStatus::Signed,
    ): Model {
        $current = $this->statusOf($model, $statusColumn);

        if ($current !== ClinicalRecordStatus::Signed) {
            throw InvalidCorrectionStateException::forStatus($current->value);
        }

        $newVersion = $model->replicate();
        $newVersion->setAttribute('supersedes_id', $model->getKey());
        $newVersion->fill($newAttributes);
        $newVersion->setAttribute($statusColumn, $newVersionStatus);
        $newVersion->save();

        $affected = $model->newQuery()
            ->whereKey($model->getKey())
            ->update([$statusColumn => ClinicalRecordStatus::Corrected->value]);

        if ($affected !== 1) {
            throw new RuntimeException(sprintf(
                'Ocekivan je tacno 1 azuriran red pri oznacavanju originala kao corrected, dobijeno %d (provjeri TenantContext/RLS).',
                $affected,
            ));
        }

        // Osvjezi in-memory atribut originala da pozivalac vidi konzistentno stanje bez
        // dodatnog upita, i da eventualni naredni assertMutable() na ISTOJ instanci ispravno baci.
        $model->setAttribute($statusColumn, ClinicalRecordStatus::Corrected);
        $model->syncOriginalAttribute($statusColumn);

        return $newVersion;
    }

    private function statusOf(Model $model, string $statusColumn): ClinicalRecordStatus
    {
        $value = $model->getAttribute($statusColumn);

        // getAttribute() je generican (mixed) jer $statusColumn varira po modelu (status vs
        // record_status, vidi klasni komentar) — stvarna vrijednost je uvijek string ili vec
        // ClinicalRecordStatus enum, nikad neserijalizabilan tip.
        // @phpstan-ignore-next-line cast.string
        return $value instanceof ClinicalRecordStatus ? $value : ClinicalRecordStatus::from((string) $value);
    }
}
