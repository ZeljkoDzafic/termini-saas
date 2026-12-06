<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Patient;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Models\PatientIdentity;

/**
 * T202 / FR-003 / spec.md US-03 edge case "dupli profil pacijenta":
 *
 * "sistem predlaže moguća dupliranja (npr. po national_id_hash) ali NIKAD automatski ne spaja
 * zapise; spajanje zahtijeva eksplicitnu ljudsku potvrdu i audit trag odluke."
 *
 * Ova klasa SAMO vraca kandidate sa skorom — nikad ne mijenja bazu. Stvarno spajanje ide
 * iskljucivo kroz PatientMerger::merge().
 */
final class PatientDeduplicator
{
    /**
     * legal_name_enc/date_of_birth_enc su sifrovani (Crypt), ne mogu se porediti u SQL-u — zato
     * se poredjenje po imenu/datumu radi u PHP-u nakon dekriptovanja. Kod veceg broja pacijenata
     * ovo bi trebalo ograniciti (npr. na istu ordinaciju ili paginaciju); za MVP obim je prihvatljiv.
     */
    private const float NAME_SIMILARITY_THRESHOLD = 0.72;

    /**
     * @return list<PatientMatchCandidate> sortirano opadajuce po skoru
     */
    public function findCandidates(
        ?string $nationalId = null,
        ?string $legalName = null,
        ?string $dateOfBirth = null,
        ?string $excludePatientIdentityId = null,
    ): array {
        /** @var array<string, PatientMatchCandidate> $candidates */
        $candidates = [];

        if ($nationalId !== null && trim($nationalId) !== '') {
            $hash = EncryptedBinary::deterministicHash($nationalId);

            $matches = PatientIdentity::query()
                ->where('national_id_hash', $hash)
                ->when($excludePatientIdentityId !== null, fn ($query) => $query->where('id', '!=', $excludePatientIdentityId))
                ->get();

            foreach ($matches as $match) {
                $candidates[$match->id] = new PatientMatchCandidate($match->id, 1.0, ['national_id']);
            }
        }

        if ($legalName !== null && $dateOfBirth !== null) {
            $all = PatientIdentity::query()
                ->when($excludePatientIdentityId !== null, fn ($query) => $query->where('id', '!=', $excludePatientIdentityId))
                ->get();

            foreach ($all as $candidate) {
                // Vec potvrdjen po national_id (skor 1.0) — slabiji dokaz mu nista ne dodaje.
                if (isset($candidates[$candidate->id]) && $candidates[$candidate->id]->score >= 1.0) {
                    continue;
                }

                $candidateName = EncryptedBinary::decrypt($candidate->legal_name_enc);
                $candidateDob = EncryptedBinary::decrypt($candidate->date_of_birth_enc);

                if ($candidateName === null || $candidateDob === null) {
                    continue;
                }

                $nameScore = $this->nameSimilarity($legalName, $candidateName);
                $dobMatches = $candidateDob === $dateOfBirth;

                if ($nameScore >= self::NAME_SIMILARITY_THRESHOLD && $dobMatches) {
                    $score = min(0.95, 0.5 + $nameScore * 0.45);
                    $existing = $candidates[$candidate->id] ?? null;

                    if ($existing === null || $score > $existing->score) {
                        $candidates[$candidate->id] = new PatientMatchCandidate(
                            $candidate->id,
                            $score,
                            ['name_similarity', 'date_of_birth'],
                        );
                    }
                }
            }
        }

        $result = array_values($candidates);
        usort($result, static fn (PatientMatchCandidate $a, PatientMatchCandidate $b): int => $b->score <=> $a->score);

        return $result;
    }

    private function nameSimilarity(string $a, string $b): float
    {
        similar_text(mb_strtolower(trim($a)), mb_strtolower(trim($b)), $percent);

        return $percent / 100;
    }
}
