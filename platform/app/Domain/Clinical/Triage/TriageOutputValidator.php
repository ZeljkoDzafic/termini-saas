<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Triage;

/**
 * T602 "izlaz je strukturisan ... i prolazi JSON schema validaciju" — ručno pisan validator
 * umjesto eksternog JSON-schema paketa: nijedan takav paket nije u composer.json (provjereno
 * prije pisanja ove klase — justinrainbow/json-schema, opis/json-schema i slično nisu instalirani),
 * pa je ovo namjerno mala, eksplicitna provjera oblika umjesto nove zavisnosti.
 *
 * Oblik ogleda contracts/openapi.yaml TriageResult šemu, BEZ `emergency_routing` (to polje se
 * ne persistuje redundantno u TriageAssessment.output — vidi App\Domain\Clinical\Triage\
 * TriageEmergencyHandoff, računa se na čitanju).
 */
final class TriageOutputValidator
{
    /**
     * @param  array<string, mixed>  $output
     *
     * @throws TriageOutputValidationException
     */
    public function validate(array $output): void
    {
        $this->requireNonEmptyString($output, 'category');
        $this->requireNonEmptyString($output, 'urgency');
        $this->requireNonEmptyString($output, 'specialty');
        $this->requireNonEmptyString($output, 'rationale');
        $this->requireConfidence($output);
        $this->requireDurationRange($output);
        $this->rejectPii($output);
    }

    /**
     * @param  array<string, mixed>  $output
     */
    private function requireNonEmptyString(array $output, string $key): void
    {
        $value = $output[$key] ?? null;

        if (! is_string($value) || trim($value) === '') {
            throw new TriageOutputValidationException(sprintf('Polje "%s" mora biti neprazan string.', $key));
        }
    }

    /**
     * @param  array<string, mixed>  $output
     */
    private function requireConfidence(array $output): void
    {
        $confidence = $output['confidence'] ?? null;

        if (! is_float($confidence) && ! is_int($confidence)) {
            throw new TriageOutputValidationException('Polje "confidence" mora biti broj.');
        }

        if ($confidence < 0.0 || $confidence > 1.0) {
            throw new TriageOutputValidationException('Polje "confidence" mora biti u opsegu [0, 1].');
        }
    }

    /**
     * @param  array<string, mixed>  $output
     */
    private function requireDurationRange(array $output): void
    {
        if (! array_key_exists('duration_range', $output)) {
            throw new TriageOutputValidationException('Polje "duration_range" mora postojati (vrijednost može biti null).');
        }

        $range = $output['duration_range'];

        if ($range === null) {
            return;
        }

        if (
            ! is_array($range)
            || ! isset($range['min_minutes'], $range['max_minutes'])
            || ! is_int($range['min_minutes'])
            || ! is_int($range['max_minutes'])
            || $range['min_minutes'] < 0
            || $range['max_minutes'] < $range['min_minutes']
        ) {
            throw new TriageOutputValidationException(
                'Polje "duration_range" mora biti null ili {min_minutes, max_minutes} nenegativni cijeli brojevi sa min_minutes <= max_minutes.',
            );
        }
    }

    /**
     * T602 PII minimizacija: strukturisan izlaz nikad ne smije sadržavati identifikacione
     * podatke (ime, kontakt) — provjera dobro poznatih ključeva je jeftina dodatna sigurnosna
     * mreža uz disciplinu na strani TriageService, koji ovakva polja uopšte ne prosljeđuje
     * ovamo (Ustav §7).
     *
     * @param  array<string, mixed>  $output
     */
    private function rejectPii(array $output): void
    {
        $forbiddenKeys = [
            'name', 'full_name', 'legal_name', 'contact', 'phone', 'email',
            'patient_identity_id', 'date_of_birth', 'address',
        ];

        foreach ($forbiddenKeys as $forbiddenKey) {
            if (array_key_exists($forbiddenKey, $output)) {
                throw new TriageOutputValidationException(
                    sprintf('Polje "%s" ne smije biti u strukturisanom izlazu (PII minimizacija, Ustav §7).', $forbiddenKey),
                );
            }
        }
    }
}
