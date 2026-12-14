<?php

declare(strict_types=1);

namespace App\Domain\Onboarding;

use App\Domain\Billing\SubscriptionService;
use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Identity\OwnerAsDentistService;
use App\Domain\Presets\PresetApplier;
use App\Domain\Presets\PresetRegistry;
use App\Domain\Presets\PresetSelection;
use App\Mail\SignupMail;
use App\Models\Location;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\PatientIdentity;
use App\Models\PendingSignup;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Authorization\Role;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Samostalna registracija ordinacije i pacijenta.
 *
 * NALOG NASTAJE TEK PO POTVRDI EMAILA: request*() samo upisuje sifrovan zahtjev i salje link;
 * complete() pravi korisnika (i ordinaciju). Tako niko ne moze registrovati tudji email, a
 * nepotvrdjeni nalozi ne postoje.
 *
 * Bez enumeracije naloga: kad email vec postoji, odgovor forme je isti, a na taj email ide
 * poruka "vec imate nalog, prijavite se".
 *
 * Nova ordinacija: status `pending`, Start proba 30 dana, lokacija NIJE javno vidljiva dok
 * platforma ne provjeri ordinaciju (lazna ordinacija u imeniku je rizik za pacijente).
 */
final class SignupService
{
    public const int TTL_HOURS = 48;

    /** Najvise zahtjeva po emailu na sat (uz route throttle po IP-u). */
    private const int MAX_PER_HOUR = 3;

    /** @var array<string, array{currency: string, timezone: string}> */
    public const array COUNTRIES = [
        'BA' => ['currency' => 'BAM', 'timezone' => 'Europe/Sarajevo'],
        'RS' => ['currency' => 'RSD', 'timezone' => 'Europe/Belgrade'],
        'HR' => ['currency' => 'EUR', 'timezone' => 'Europe/Zagreb'],
        'ME' => ['currency' => 'EUR', 'timezone' => 'Europe/Podgorica'],
        'MK' => ['currency' => 'MKD', 'timezone' => 'Europe/Skopje'],
        'SI' => ['currency' => 'EUR', 'timezone' => 'Europe/Ljubljana'],
    ];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly OwnerAsDentistService $ownerAsDentist,
        private readonly SubscriptionService $subscriptions,
        private readonly PresetApplier $presets,
        private readonly PresetRegistry $presetRegistry,
    ) {}

    /**
     * @param  array{practice_name: string, city: string, country_code: string, owner_name: string, phone?: ?string, email: string, password: string, is_dentist: bool, preset_key?: ?string}  $data
     */
    public function requestPractice(array $data, string $locale): void
    {
        $this->request('practice', $data['email'], [
            'practice_name' => trim($data['practice_name']),
            'city' => trim($data['city']),
            'country_code' => $data['country_code'],
            'owner_name' => trim($data['owner_name']),
            'phone' => isset($data['phone']) ? trim((string) $data['phone']) : null,
            'is_dentist' => $data['is_dentist'],
            // Samo ugradjeni, ukljuceni preset; ostalo se tiho ignorise (primjena je opcionalna).
            'preset_key' => isset($data['preset_key']) && in_array($data['preset_key'], $this->presetRegistry->enabledBuiltinKeys(), true) ? $data['preset_key'] : null,
        ], $data['password'], $locale);
    }

    /**
     * @param  array{name: string, phone?: ?string, email: string, password: string}  $data
     */
    public function requestPatient(array $data, string $locale): void
    {
        $this->request('patient', $data['email'], [
            'name' => trim($data['name']),
            'phone' => isset($data['phone']) ? trim((string) $data['phone']) : null,
        ], $data['password'], $locale);
    }

    /**
     * @return array{user: User, kind: string, organization_id: ?string}
     */
    public function complete(string $token): array
    {
        return DB::transaction(function () use ($token): array {
            $signup = PendingSignup::query()->where('token_hash', hash('sha256', $token))->lockForUpdate()->first();

            if (! $signup instanceof PendingSignup || $signup->consumed_at !== null || $signup->expires_at->isPast()) {
                throw new SignupException('invalid');
            }

            $signup->forceFill(['consumed_at' => now()])->save();

            if (User::query()->where('email', $signup->email)->exists()) {
                throw new SignupException('exists');
            }

            /** @var array<string, mixed> $payload */
            $payload = (array) json_decode((string) EncryptedBinary::decrypt($signup->payload_enc), true);
            $passwordHash = is_string($payload['password_hash'] ?? null) ? $payload['password_hash'] : throw new SignupException('invalid');

            $user = User::create([
                'email' => $signup->email,
                'password_hash' => $passwordHash,
                'locale' => $signup->locale,
            ]);

            $organizationId = null;

            if ($signup->kind === 'practice') {
                $organizationId = $this->createPractice($user, $payload, $signup->locale);
            } else {
                $this->createPatient($user, $payload);
            }

            $this->audit->record(new AuditEvent(
                action: $signup->kind === 'practice' ? 'signup.practice_completed' : 'signup.patient_completed',
                resourceType: $signup->kind === 'practice' ? 'organizations' : 'users',
                resourceId: $organizationId ?? $user->id,
                patientIdentityId: null,
                purpose: 'administration',
                consentGrantId: null,
                result: 'success',
                context: [
                    'terms_accepted_at' => is_string($payload['terms_accepted_at'] ?? null) ? $payload['terms_accepted_at'] : '',
                    'terms_version' => is_string($payload['terms_version'] ?? null) ? $payload['terms_version'] : '',
                ],
                actorUserId: $user->id,
                actingOrganizationId: $organizationId,
            ));

            return ['user' => $user, 'kind' => $signup->kind, 'organization_id' => $organizationId];
        });
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function request(string $kind, string $email, array $fields, string $password, string $locale): void
    {
        $email = mb_strtolower(trim($email));

        $recent = PendingSignup::query()->where('email', $email)->where('created_at', '>', now()->subHour())->count();

        if ($recent >= self::MAX_PER_HOUR) {
            return;
        }

        if (User::query()->where('email', $email)->exists()) {
            Mail::to($email)->send((new SignupMail(kind: $kind, url: null))->locale($locale));

            return;
        }

        $token = Str::random(48);

        PendingSignup::create([
            'kind' => $kind,
            'email' => $email,
            'payload_enc' => EncryptedBinary::encrypt((string) json_encode([
                ...$fields,
                'password_hash' => Hash::make($password),
                'terms_accepted_at' => now()->toIso8601String(),
                // Verzija paketa pravnih dokumenata koji su prihvaćeni (config/legal.php; docs/LEGAL.md).
                'terms_version' => (string) config('legal.version'),
            ])),
            'token_hash' => hash('sha256', $token),
            'locale' => $locale,
            'expires_at' => now()->addHours(self::TTL_HOURS),
        ]);

        Mail::to($email)->send((new SignupMail(kind: $kind, url: route('signup.verify', ['token' => $token])))->locale($locale));
    }

    /**
     * @param  array<string, mixed>  $p
     */
    private function createPractice(User $user, array $p, string $locale): string
    {
        $country = is_string($p['country_code'] ?? null) && isset(self::COUNTRIES[$p['country_code']]) ? $p['country_code'] : 'BA';
        $name = is_string($p['practice_name'] ?? null) ? $p['practice_name'] : 'Ordinacija';

        $organization = new Organization(['legal_name' => $name, 'public_name' => $name, 'country_code' => $country, 'status' => 'pending']);
        $organization->forceFill(['default_currency' => self::COUNTRIES[$country]['currency']])->save();

        app(TenantContext::class)->set($organization->id);
        app(SetsPostgresTenantVariable::class)->set($organization->id);

        try {
            OrganizationMembership::create([
                'organization_id' => $organization->id,
                'user_id' => $user->id,
                'role' => Role::OwnerAdmin->value,
                'active_from' => now()->toDateString(),
            ]);

            // Pretplata (probni period iz config/plans.php) prije prve lokacije i osoblja: ogranicenja
            // plana vaze od prvog reda (EnforcePlanLimits).
            $this->subscriptions->startTrial($organization);

            $location = Location::create([
                'organization_id' => $organization->id,
                'name' => $name,
                'city' => is_string($p['city'] ?? null) ? $p['city'] : null,
                'country_code' => $country,
                'timezone' => self::COUNTRIES[$country]['timezone'],
                'public_listed' => false,
            ]);

            if (($p['is_dentist'] ?? false) === true) {
                $this->ownerAsDentist->enable($user, $location, is_string($p['owner_name'] ?? null) ? $p['owner_name'] : $name);
            }

            $this->applyPreset($organization->id, $user->id, $p, $locale);
        } finally {
            app(TenantContext::class)->forget();
        }

        return $organization->id;
    }

    /**
     * Opcioni preset djelatnosti izabran pri registraciji (spec 005). Greska u presetu nikad ne smije
     * srusiti registraciju (savepoint ponistava samo preset), a biznis ga moze primijeniti kasnije.
     *
     * @param  array<string, mixed>  $p
     */
    private function applyPreset(string $organizationId, string $userId, array $p, string $locale): void
    {
        $key = $p['preset_key'] ?? null;

        if (! is_string($key) || ! in_array($key, $this->presetRegistry->enabledBuiltinKeys(), true)) {
            return;
        }

        $sections = array_values(array_filter((array) config('business_presets.signup_sections'), 'is_string'));

        try {
            $this->presets->apply($organizationId, $key, PresetSelection::of($sections, null, null, $locale), $userId);
        } catch (\Throwable $e) {
            Log::warning('Preset pri registraciji nije primijenjen.', ['preset' => $key, 'exception' => $e::class]);
        }
    }

    /**
     * @param  array<string, mixed>  $p
     */
    private function createPatient(User $user, array $p): void
    {
        PatientIdentity::create([
            'user_id' => $user->id,
            'legal_name_enc' => EncryptedBinary::encrypt(is_string($p['name'] ?? null) ? $p['name'] : null),
            'contact_enc' => EncryptedBinary::encrypt(is_string($p['phone'] ?? null) && $p['phone'] !== '' ? $p['phone'] : null),
        ]);
    }
}
