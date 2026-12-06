<?php

declare(strict_types=1);

namespace App\Domain\Consent;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Models\PracticeInvitation;
use App\Models\PracticeRelationship;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * T402 (`tasks.md`, spec.md US-08): poziv ordinacije pacijentu da potvrdi practice_relationships,
 * sa tokenom koji istice i moze se iskoristiti tacno jednom.
 *
 * `withoutTenantScope()` u accept(): pacijent prihvata poziv iz sopstvene, ne ordinacijske sesije
 * — nema TenantContext postavljen (isti razlog kao App\Domain\Marketplace\ReviewService i
 * App\Support\Authorization\AccessEvaluator::evaluateCareRelationship() koji vec query-ju
 * PracticeRelationship na isti nacin). practice_relationships/practice_invitations namjerno NISU
 * pokrivene RLS-om (db/schema.sql sekcija 13 komentar "RLS namjerno NE pokriva cross-tenant
 * citanje kroz consent_grants" — ista logika vazi i ovdje), pa je escape hatch bezbjedan sve dok
 * upit eksplicitno filtrira po tacnom identitetu, sto accept() radi ispod.
 */
final readonly class PracticeInvitationService
{
    private const TOKEN_TTL_DAYS = 14;

    public function create(Organization $organization, PatientIdentity $patientIdentity): PracticeInvitationResult
    {
        $rawToken = Str::random(64);

        $invitation = PracticeInvitation::withoutTenantScope()->create([
            'organization_id' => $organization->id,
            'patient_identity_id' => $patientIdentity->id,
            'token_hash' => EncryptedBinary::deterministicHash($rawToken),
            'expires_at' => CarbonImmutable::now()->addDays(self::TOKEN_TTL_DAYS),
        ]);

        return new PracticeInvitationResult($invitation, $rawToken);
    }

    /**
     * @throws PracticeInvitationNotFoundException poziv ne postoji ili pripada drugom pacijentu
     * @throws PracticeInvitationAlreadyUsedException poziv je vec iskoristen
     * @throws PracticeInvitationExpiredException poziv je istekao
     */
    public function accept(string $rawToken, PatientIdentity $actingPatientIdentity): PracticeRelationship
    {
        $tokenHash = EncryptedBinary::deterministicHash($rawToken);

        $invitation = PracticeInvitation::withoutTenantScope()
            ->where('token_hash', $tokenHash)
            ->first();

        // Namjerno ista exception klasa za "ne postoji" i "pripada drugom pacijentu" — vidi
        // PracticeInvitationNotAcceptableException (anti-enumeration).
        if ($invitation === null || $invitation->patient_identity_id !== $actingPatientIdentity->id) {
            throw new PracticeInvitationNotFoundException;
        }

        if ($invitation->used_at !== null) {
            throw new PracticeInvitationAlreadyUsedException;
        }

        if ($invitation->expires_at->isPast()) {
            throw new PracticeInvitationExpiredException;
        }

        $invitation->used_at = CarbonImmutable::now();
        $invitation->save();

        // Drugi argument popunjava "status" (NOT NULL, bez DB defaulta) za slucaj da red jos ne
        // postoji — firstOrCreate() inace insertuje SAMO prvi argument pa bi upit pukao na
        // not-null constraint prije nego stignemo da postavimo status ispod.
        $relationship = PracticeRelationship::withoutTenantScope()->firstOrCreate([
            'organization_id' => $invitation->organization_id,
            'patient_identity_id' => $actingPatientIdentity->id,
        ], [
            'status' => 'pending',
        ]);

        $relationship->status = 'active';
        $relationship->verification_method = 'invitation_token';
        $relationship->verified_at = CarbonImmutable::now();
        $relationship->save();

        return $relationship;
    }
}
