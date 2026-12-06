<?php

declare(strict_types=1);

namespace Tests\Feature\Consent;

use App\Domain\Clinical\Patient\GuardianshipService;
use App\Models\Guardianship;
use App\Models\PatientIdentity;
use App\Models\User;
use App\Policies\GuardianshipPolicy;
use App\Support\Database\Values\DateRange;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * T405 acceptance (tasks.md): staratelj (`guardian_patient_identity_id` ili `guardian_user_id`)
 * moze djelovati u ime zavisnog pacijenta SAMO unutar `valid_range`; promjena starateljstva ne
 * brise prethodni odnos, samo zatvara `valid_range`.
 *
 * `App\Domain\Clinical\Patient\GuardianshipService` (grant/transfer/canAccess) vec postoji i ima
 * sopstvenu odgovornost za datumsku logiku — ovaj fajl dokazuje `App\Policies\GuardianshipPolicy`
 * novododati sloj koji (a) provjerava da je pozivalac STVARNO staratelj na datom redu i (b)
 * delegira `canAccess()` umjesto da duplira vremensku provjeru. `Gate::policy()` se registruje
 * ovdje lokalno (u testu), ne u AppServiceProvider — taj fajl je van dosega ovog agenta.
 */
final class GuardianshipPolicyTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Gate::policy(Guardianship::class, GuardianshipPolicy::class);
    }

    public function test_guardian_user_within_valid_range_can_act(): void
    {
        $guardianUser = $this->makeUser();
        $ward = PatientIdentity::create([]);

        $guardianship = app(GuardianshipService::class)->grant(
            wardPatientIdentityId: $ward->id,
            relationship: 'parent',
            guardianUserId: $guardianUser->id,
            validRange: new DateRange(CarbonImmutable::now()->subDay(), null),
        );

        $this->assertTrue(Gate::forUser($guardianUser)->allows('view', $guardianship));
    }

    public function test_guardian_whose_valid_range_has_ended_cannot_act(): void
    {
        $guardianUser = $this->makeUser();
        $ward = PatientIdentity::create([]);

        $guardianship = app(GuardianshipService::class)->grant(
            wardPatientIdentityId: $ward->id,
            relationship: 'parent',
            guardianUserId: $guardianUser->id,
            validRange: new DateRange(
                CarbonImmutable::now()->subYear(),
                CarbonImmutable::now()->subDay(),
            ),
        );

        $this->assertFalse(Gate::forUser($guardianUser)->allows('view', $guardianship));
        $this->assertTrue(Gate::forUser($guardianUser)->denies('view', $guardianship));
    }

    public function test_guardian_before_valid_range_starts_cannot_act_yet(): void
    {
        $guardianUser = $this->makeUser();
        $ward = PatientIdentity::create([]);

        $guardianship = app(GuardianshipService::class)->grant(
            wardPatientIdentityId: $ward->id,
            relationship: 'parent',
            guardianUserId: $guardianUser->id,
            validRange: new DateRange(CarbonImmutable::now()->addYear(), null),
        );

        $this->assertFalse(Gate::forUser($guardianUser)->allows('view', $guardianship));
    }

    /**
     * Staratelj preko drugog patient_identity (npr. roditelj koji je i sam pacijent), ne
     * guardian_user_id — GuardianshipPolicy mora pratiti guardianPatientIdentity->user_id.
     */
    public function test_guardian_linked_via_patient_identity_within_valid_range_can_act(): void
    {
        $guardianUser = $this->makeUser();
        $guardianIdentity = PatientIdentity::create(['user_id' => $guardianUser->id]);
        $ward = PatientIdentity::create([]);

        $guardianship = app(GuardianshipService::class)->grant(
            wardPatientIdentityId: $ward->id,
            relationship: 'parent',
            guardianPatientIdentityId: $guardianIdentity->id,
            validRange: new DateRange(CarbonImmutable::now()->subDay(), null),
        );

        $this->assertTrue(Gate::forUser($guardianUser)->allows('view', $guardianship));
    }

    /**
     * Nepovezan korisnik (nije naveden na ovom redu ni kao guardian_user_id ni preko
     * guardian_patient_identity_id) ne smije djelovati kao staratelj, cak i unutar valid_range.
     */
    public function test_unrelated_user_cannot_act_even_within_valid_range(): void
    {
        $guardianUser = $this->makeUser();
        $stranger = $this->makeUser();
        $ward = PatientIdentity::create([]);

        $guardianship = app(GuardianshipService::class)->grant(
            wardPatientIdentityId: $ward->id,
            relationship: 'parent',
            guardianUserId: $guardianUser->id,
            validRange: new DateRange(CarbonImmutable::now()->subDay(), null),
        );

        $this->assertFalse(Gate::forUser($stranger)->allows('view', $guardianship));
    }

    /**
     * T405 acceptance, druga polovina: promjena starateljstva ne brise prethodni odnos, samo
     * zatvara valid_range — stari staratelj gubi pristup (kroz policy) OD trenutka prenosa, ali
     * njegov red ostaje u bazi kao istorijski trag.
     */
    public function test_transfer_closes_previous_guardianship_range_without_deleting_it(): void
    {
        $oldGuardian = $this->makeUser();
        $newGuardian = $this->makeUser();
        $ward = PatientIdentity::create([]);

        $original = app(GuardianshipService::class)->grant(
            wardPatientIdentityId: $ward->id,
            relationship: 'parent',
            guardianUserId: $oldGuardian->id,
            validRange: new DateRange(CarbonImmutable::now()->subYear(), null),
        );

        $effectiveFrom = CarbonImmutable::now();

        $new = app(GuardianshipService::class)->transfer(
            current: $original,
            newRelationship: 'legal_guardian',
            newGuardianPatientIdentityId: null,
            newGuardianUserId: $newGuardian->id,
            effectiveFrom: $effectiveFrom,
        );

        $original->refresh();

        // Stari red i dalje postoji (nije obrisan) i njegov valid_range je sad zatvoren.
        $this->assertDatabaseHas('guardianships', ['id' => $original->id]);
        $this->assertFalse(app(GuardianshipService::class)->canAccess($original, $effectiveFrom->addSecond()));

        // Novi staratelj vec moze djelovati preko policy sloja.
        $this->assertTrue(Gate::forUser($newGuardian)->allows('view', $new));
        // Stari vise ne moze (nakon prenosa).
        $this->assertFalse(Gate::forUser($oldGuardian)->allows('view', $original->fresh()));
    }

    private function makeUser(): User
    {
        return User::create(['email' => 'guardian-'.uniqid().'@example.test']);
    }
}
