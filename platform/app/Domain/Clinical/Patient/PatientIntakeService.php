<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Patient;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Forms\IntakeConsentService;
use App\Domain\Identity\CurrentUserContext;
use App\Models\IntakeConsent;
use App\Models\Location;
use App\Models\PatientIdentity;
use App\Models\PatientIntake;
use App\Models\PracticeRelationship;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Samoprijava novog pacijenta (spec 002 PX-16): javna forma -> zahtjev -> osoblje prihvata
 * (novi ili postojeci karton) ili odbija.
 *
 * Provjera duplikata gleda SAMO pacijente koji vec imaju odnos sa ovom ordinacijom: globalni
 * identiteti drugih ordinacija se nikad ne nude (to bi otkrilo tudje pacijente).
 *
 * @phpstan-type Answers array{reason: string, allergies: string, medications: string, conditions: list<string>, pregnant: bool, notes: string}
 * @phpstan-type Intake array{form: list<array{label: string, value: string, health: bool}>, name: string, date_of_birth: ?string, contact: ?string, answers: Answers}
 */
final class PatientIntakeService
{
    /** Stanja iz upitnika koja recepcija i stomatolog moraju vidjeti prije zahvata. */
    public const array CONDITIONS = ['heart', 'blood_thinners', 'diabetes', 'hypertension', 'asthma', 'epilepsy', 'infectious', 'bisphosphonates'];

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly SetsPostgresTenantVariable $variable,
        private readonly PatientRegistrar $registrar,
        private readonly PatientDeduplicator $deduplicator,
        private readonly AuditLogger $audit,
        private readonly CurrentUserContext $currentUser,
    ) {}

    /**
     * @param  Answers  $answers
     */
    public function submit(Location $location, string $name, ?string $dateOfBirth, ?string $contact, array $answers): PatientIntake
    {
        return DB::transaction(function () use ($location, $name, $dateOfBirth, $contact, $answers): PatientIntake {
            $this->variable->set($location->organization_id);

            return $this->tenant->runFor($location->organization_id, fn (): PatientIntake => PatientIntake::query()->create([
                'organization_id' => $location->organization_id,
                'location_id' => $location->id,
                'legal_name_enc' => EncryptedBinary::encrypt($name),
                'date_of_birth_enc' => EncryptedBinary::encrypt($dateOfBirth),
                'contact_enc' => EncryptedBinary::encrypt($contact),
                'questionnaire_enc' => EncryptedBinary::encrypt(json_encode($answers, JSON_THROW_ON_ERROR)),
                'status' => 'pending',
            ]));
        });
    }

    /**
     * Samoprijava po generickoj formi (spec 004 X15): odgovori su snapshot sa labelama; saglasnosti
     * (opseg => prikazani tekst) se upisuju uz verziju i hash teksta.
     *
     * @param  array<string, mixed>  $snapshot  rezultat IntakeFormService::snapshot()
     * @param  array<string, string>  $consents  opseg => tekst saglasnosti koji je klijent vidio
     */
    public function submitForm(Location $location, string $name, ?string $dateOfBirth, ?string $contact, array $snapshot, array $consents, string $locale): PatientIntake
    {
        return DB::transaction(function () use ($location, $name, $dateOfBirth, $contact, $snapshot, $consents, $locale): PatientIntake {
            $this->variable->set($location->organization_id);

            return $this->tenant->runFor($location->organization_id, function () use ($location, $name, $dateOfBirth, $contact, $snapshot, $consents, $locale): PatientIntake {
                $intake = PatientIntake::query()->create([
                    'organization_id' => $location->organization_id,
                    'location_id' => $location->id,
                    'legal_name_enc' => EncryptedBinary::encrypt($name),
                    'date_of_birth_enc' => EncryptedBinary::encrypt($dateOfBirth),
                    'contact_enc' => EncryptedBinary::encrypt($contact),
                    'questionnaire_enc' => EncryptedBinary::encrypt(json_encode($snapshot, JSON_THROW_ON_ERROR)),
                    'status' => 'pending',
                ]);

                foreach ($consents as $scope => $text) {
                    app(IntakeConsentService::class)->grant($intake, $scope, $text, $locale);
                }

                return $intake;
            });
        });
    }

    /**
     * Desifrovan zahtjev za prikaz osoblju; svako citanje se auditira.
     *
     * @return Intake
     */
    public function read(PatientIntake $intake): array
    {
        $this->record($intake, 'patient_intake.viewed');

        return self::decrypt($intake);
    }

    /**
     * Samo ime, bez audita (za listu; ime je vec u kartonu kao legal_name).
     */
    public static function name(PatientIntake $intake): string
    {
        return EncryptedBinary::decrypt($intake->legal_name_enc) ?? '—';
    }

    /**
     * @return Intake
     */
    public static function decrypt(PatientIntake $intake): array
    {
        $raw = EncryptedBinary::decrypt($intake->questionnaire_enc);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        $answers = is_array($decoded) ? $decoded : [];
        $conditions = is_array($answers['conditions'] ?? null) ? array_values(array_filter($answers['conditions'], 'is_string')) : [];

        $form = [];

        if (($answers['v'] ?? 1) === 2 && is_array($answers['fields'] ?? null) && is_array($answers['answers'] ?? null)) {
            foreach ($answers['fields'] as $field) {
                if (! is_array($field) || ! is_string($field['code'] ?? null)) {
                    continue;
                }

                $value = $answers['answers'][$field['code']] ?? null;

                if (is_string($value) || is_bool($value)) {
                    $form[] = [
                        'label' => is_string($field['label'] ?? null) ? $field['label'] : $field['code'],
                        'value' => is_bool($value) ? ($value ? '✓' : '—') : $value,
                        'health' => ($field['health'] ?? false) === true,
                    ];
                }
            }
        }

        return [
            'form' => $form,
            'name' => self::name($intake),
            'date_of_birth' => EncryptedBinary::decrypt($intake->date_of_birth_enc),
            'contact' => EncryptedBinary::decrypt($intake->contact_enc),
            'answers' => [
                'reason' => is_string($answers['reason'] ?? null) ? $answers['reason'] : '',
                'allergies' => is_string($answers['allergies'] ?? null) ? $answers['allergies'] : '',
                'medications' => is_string($answers['medications'] ?? null) ? $answers['medications'] : '',
                'conditions' => $conditions,
                'pregnant' => ($answers['pregnant'] ?? false) === true,
                'notes' => is_string($answers['notes'] ?? null) ? $answers['notes'] : '',
            ],
        ];
    }

    /**
     * Mogući postojeci pacijenti OVE ordinacije (ime + datum rodjenja).
     *
     * @return list<PatientIdentity>
     */
    public function candidates(PatientIntake $intake): array
    {
        $data = self::decrypt($intake);

        if ($data['date_of_birth'] === null) {
            return [];
        }

        $ids = array_map(fn (PatientMatchCandidate $c): string => $c->patientIdentityId, $this->deduplicator->findCandidates(null, $data['name'], $data['date_of_birth']));

        if ($ids === []) {
            return [];
        }

        $own = PracticeRelationship::query()->whereIn('patient_identity_id', $ids)->pluck('patient_identity_id')->all();

        return array_values(PatientIdentity::query()->whereIn('id', $own)->get()->all());
    }

    public function accept(PatientIntake $intake, ?string $existingPatientIdentityId = null): PatientIdentity
    {
        return DB::transaction(function () use ($intake, $existingPatientIdentityId): PatientIdentity {
            $locked = PatientIntake::query()->whereKey($intake->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'pending') {
                throw new RuntimeException('Zahtjev je vec obradjen.');
            }

            $data = self::decrypt($locked);

            if ($existingPatientIdentityId !== null) {
                $allowed = array_map(fn (PatientIdentity $p): string => $p->id, $this->candidates($locked));

                if (! in_array($existingPatientIdentityId, $allowed, true)) {
                    throw new RuntimeException('Izabrani pacijent nije kandidat ove ordinacije.');
                }

                $identity = PatientIdentity::query()->findOrFail($existingPatientIdentityId);
            } else {
                $identity = $this->registrar->registerGlobalIdentity([
                    'legal_name' => $data['name'],
                    'date_of_birth' => $data['date_of_birth'],
                    'contact' => $data['contact'],
                ]);
            }

            PracticeRelationship::query()->firstOrCreate(
                ['organization_id' => $locked->organization_id, 'patient_identity_id' => $identity->id],
                ['status' => 'active', 'verification_method' => 'intake_reviewed', 'verified_at' => now()],
            );
            $record = $this->registrar->registerAtOrganization($identity, $locked->organization_id);
            // Zdravstveni upitnik (opcioni, samo physio/massage_spa/tattoo ili stariji zapisi) pregledan od osoblja.
            $hasHealth = array_filter($data['form'], static fn (array $f): bool => $f['health']) !== []
                || ($data['form'] === [] && ($data['answers']['allergies'] !== '' || $data['answers']['conditions'] !== [] || $data['answers']['medications'] !== ''));

            if ($hasHealth) {
                $record->forceFill(['anamnesis_reviewed_at' => now()])->save();
            }

            $locked->forceFill([
                'status' => 'accepted',
                'patient_identity_id' => $identity->id,
                'reviewed_by_user_id' => $this->currentUser->id(),
                'reviewed_at' => now(),
            ])->save();

            IntakeConsent::query()->where('patient_intake_id', $locked->id)->update(['patient_identity_id' => $identity->id]);
            $this->record($locked, 'patient_intake.accepted', $identity->id);

            return $identity;
        });
    }

    /**
     * Odbijanje brise zdravstvene i kontakt podatke (minimizacija); ostaje samo ime radi traga.
     */
    public function reject(PatientIntake $intake): void
    {
        DB::transaction(function () use ($intake): void {
            $locked = PatientIntake::query()->whereKey($intake->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'pending') {
                return;
            }

            $locked->forceFill([
                'status' => 'rejected',
                'date_of_birth_enc' => null,
                'contact_enc' => null,
                'questionnaire_enc' => null,
                'reviewed_by_user_id' => $this->currentUser->id(),
                'reviewed_at' => now(),
            ])->save();

            $this->record($locked, 'patient_intake.rejected');
        });
    }

    private function record(PatientIntake $intake, string $action, ?string $patientIdentityId = null): void
    {
        $this->audit->record(new AuditEvent(
            action: $action,
            resourceType: 'patient_intakes',
            resourceId: (string) $intake->id,
            patientIdentityId: $patientIdentityId ?? $intake->patient_identity_id,
            purpose: 'treatment',
            consentGrantId: null,
            result: 'success',
            context: [],
            actorUserId: $this->currentUser->id(),
            actingOrganizationId: $intake->organization_id,
        ));
    }
}
