<?php

declare(strict_types=1);

namespace App\Domain\Forms;

use App\Domain\Clinical\Patient\PatientIntakeService;
use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Identity\CurrentUserContext;
use App\Models\IntakeConsent;
use App\Models\PatientIntake;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Saglasnosti uz samoprijavu: verzija + hash prikazanog teksta, opoziv sa trajnim zapisom. Opoziv
 * saglasnosti `health` brise zdravstvene odgovore iz zapisa (minimizacija); opoziv `privacy` na
 * zahtjevu koji jos ceka odbija zahtjev (ostaje samo ime radi traga).
 */
final class IntakeConsentService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CurrentUserContext $user,
        private readonly PatientIntakeService $intakes,
    ) {}

    public static function version(): string
    {
        $version = config('business_presets.intake_consent_version');

        return is_string($version) && $version !== '' ? $version : '1';
    }

    public function grant(PatientIntake $intake, string $scope, string $shownText, string $locale): IntakeConsent
    {
        return IntakeConsent::query()->updateOrCreate(
            ['patient_intake_id' => $intake->id, 'scope' => $scope],
            [
                'organization_id' => $intake->organization_id,
                'consent_version' => self::version(),
                'text_sha256' => hash('sha256', $shownText),
                'locale' => mb_substr($locale, 0, 8),
                'granted_at' => now()->utc(),
                'revoked_at' => null,
                'revoked_reason' => null,
            ],
        );
    }

    public function revoke(IntakeConsent $consent, ?string $reason = null): IntakeConsent
    {
        return DB::transaction(function () use ($consent, $reason): IntakeConsent {
            $locked = IntakeConsent::query()->whereKey($consent->id)->lockForUpdate()->firstOrFail();

            if ($locked->revoked_at !== null) {
                return $locked;
            }

            $locked->forceFill([
                'revoked_at' => now()->utc(),
                'revoked_reason' => $reason === null || trim($reason) === '' ? null : mb_substr(trim($reason), 0, 300),
                'revoked_by_user_id' => $this->user->id(),
            ])->save();

            $intake = PatientIntake::query()->whereKey($locked->patient_intake_id)->firstOrFail();

            if ($locked->scope === 'health') {
                $this->redactHealthAnswers($intake);
            } elseif ($locked->scope === 'privacy' && $intake->status === 'pending') {
                $this->intakes->reject($intake);
            }

            $this->audit->record(new AuditEvent(
                action: 'patient_intake.consent_revoked',
                resourceType: 'intake_consents',
                resourceId: $locked->id,
                patientIdentityId: $locked->patient_identity_id,
                purpose: 'consent',
                consentGrantId: null,
                result: 'success',
                context: ['scope' => $locked->scope, 'version' => $locked->consent_version],
                actorUserId: $this->user->id(),
                actingOrganizationId: $locked->organization_id,
            ));

            return $locked;
        });
    }

    /**
     * @return list<IntakeConsent>
     */
    public function forIntake(PatientIntake $intake): array
    {
        return array_values(IntakeConsent::query()->where('patient_intake_id', $intake->id)->orderBy('scope')->get()->all());
    }

    private function redactHealthAnswers(PatientIntake $intake): void
    {
        $raw = EncryptedBinary::decrypt($intake->questionnaire_enc);
        $data = is_string($raw) ? json_decode($raw, true) : null;

        if (! is_array($data)) {
            return;
        }

        if (($data['v'] ?? 1) !== 2) {
            // Legacy (v1) zapis: zdravstveni odgovori su na vrhu.
            $data['allergies'] = '';
            $data['medications'] = '';
            $data['conditions'] = [];
            $data['pregnant'] = false;
        } elseif (is_array($data['answers'] ?? null)) {
            $kept = [];

            foreach (is_array($data['fields'] ?? null) ? $data['fields'] : [] as $field) {
                if (! is_array($field) || ! is_string($field['code'] ?? null)) {
                    continue;
                }

                if (($field['health'] ?? false) === true) {
                    unset($data['answers'][$field['code']]);

                    continue;
                }

                $kept[] = $field;
            }

            $data['fields'] = $kept;
        }

        $data['health_redacted_at'] = now()->utc()->toIso8601String();

        $intake->forceFill(['questionnaire_enc' => EncryptedBinary::encrypt(json_encode($data, JSON_THROW_ON_ERROR))])->save();
    }
}
