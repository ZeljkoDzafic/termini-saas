<?php

declare(strict_types=1);

namespace App\Domain\Onboarding;

use App\Domain\Identity\OwnerAsDentistService;
use App\Mail\StaffInvitationMail;
use App\Models\Location;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\StaffInvitation;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Authorization\Role;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Pozivnice za tim ordinacije: vlasnik poziva stomatologa ili osoblje emailom i ulogom.
 *
 * - u bazi je samo hash tokena; link je /pozivnica/{organizacija}/{token}, pa javna ruta zna
 *   organizaciju i postavlja RLS kontekst prije citanja;
 * - pozivnica vazi 7 dana i koristi se jednom;
 * - prihvata je samo vlasnik emaila na koji je poslana: novi korisnik postavlja lozinku, a
 *   postojeci se mora prijaviti istim emailom (nema preuzimanja tudjeg naloga);
 * - stomatolog po prihvatanju dobija profil i angazman na prvoj lokaciji, pa odmah moze imati
 *   termine.
 */
final class StaffInvitationService
{
    public const int TTL_DAYS = 7;

    /** @var list<Role> */
    public const array INVITABLE = [Role::Dentist, Role::HygienistAssistant, Role::Reception, Role::Finance, Role::OwnerAdmin];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly OwnerAsDentistService $providers,
    ) {}

    public function invite(string $organizationId, string $email, Role $role, ?string $displayName, User $inviter): StaffInvitation
    {
        abort_unless(in_array($role, self::INVITABLE, true), 422);
        $email = mb_strtolower(trim($email));
        $token = Str::random(48);

        $invitation = StaffInvitation::create([
            'organization_id' => $organizationId,
            'email' => $email,
            'role' => $role->value,
            'display_name' => $displayName !== null && trim($displayName) !== '' ? trim($displayName) : null,
            'token_hash' => hash('sha256', $token),
            'invited_by_user_id' => $inviter->id,
            'expires_at' => now()->addDays(self::TTL_DAYS),
        ]);

        $organization = Organization::query()->find($organizationId);

        Mail::to($email)->send((new StaffInvitationMail(
            practice: $organization instanceof Organization ? $organization->public_name : '',
            role: $role,
            url: route('staff-invitation.show', ['organization' => $organizationId, 'token' => $token]),
        ))->locale(app()->getLocale()));

        $this->record('staff_invitation.sent', $invitation, $inviter->id, ['role' => $role->value]);

        return $invitation;
    }

    public function revoke(StaffInvitation $invitation, User $actor): void
    {
        if ($invitation->isOpen()) {
            $invitation->forceFill(['revoked_at' => now()])->save();
            $this->record('staff_invitation.revoked', $invitation, $actor->id, []);
        }
    }

    /**
     * Otvorena pozivnica za javnu stranicu, ili null (nepostojeca, istekla, iskoristena, opozvana).
     */
    public function findOpen(string $organizationId, string $token): ?StaffInvitation
    {
        return $this->inTenant($organizationId, function () use ($token): ?StaffInvitation {
            $invitation = StaffInvitation::query()->where('token_hash', hash('sha256', $token))->first();

            return $invitation instanceof StaffInvitation && $invitation->isOpen() ? $invitation : null;
        });
    }

    /**
     * Prihvatanje: `$signedIn` je prijavljeni korisnik (mora imati isti email), inace se pravi
     * novi nalog sa `$password`. Vraca korisnika koji je dobio clanstvo.
     */
    public function accept(string $organizationId, string $token, ?User $signedIn, ?string $password, ?string $displayName): User
    {
        return $this->inTenant($organizationId, function () use ($token, $signedIn, $password, $displayName): User {
            $invitation = StaffInvitation::query()->where('token_hash', hash('sha256', $token))->lockForUpdate()->first();

            if (! $invitation instanceof StaffInvitation || ! $invitation->isOpen()) {
                throw new SignupException('invalid');
            }

            $existing = User::query()->where('email', $invitation->email)->first();

            if ($signedIn instanceof User) {
                if (mb_strtolower((string) $signedIn->email) !== mb_strtolower($invitation->email)) {
                    throw new SignupException('email_mismatch');
                }
                $user = $signedIn;
            } elseif ($existing instanceof User) {
                // Nalog postoji: mora se prijaviti, ne moze se preuzeti postavljanjem lozinke.
                throw new SignupException('login_required');
            } else {
                if ($password === null || mb_strlen($password) < 10) {
                    throw new SignupException('password');
                }
                $user = User::create(['email' => $invitation->email, 'password_hash' => Hash::make($password), 'locale' => app()->getLocale()]);
            }

            $membership = OrganizationMembership::query()->firstOrNew([
                'organization_id' => $invitation->organization_id,
                'user_id' => $user->id,
                'role' => $invitation->role,
            ]);
            $membership->forceFill(['active_from' => now()->toDateString(), 'active_until' => null])->save();

            if ($invitation->role === Role::Dentist->value) {
                $location = Location::query()->where('active', true)->orderBy('name')->first();
                $name = $displayName ?? $invitation->display_name;

                if ($location instanceof Location && $name !== null && trim($name) !== '') {
                    $this->providers->enable($user, $location, trim($name), null, 'employed');
                }
            }

            $invitation->forceFill(['accepted_at' => now(), 'accepted_user_id' => $user->id])->save();
            $this->record('staff_invitation.accepted', $invitation, $user->id, ['role' => $invitation->role]);

            return $user;
        });
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function inTenant(string $organizationId, Closure $callback): mixed
    {
        return DB::transaction(fn () => app(TenantContext::class)->runFor($organizationId, function () use ($organizationId, $callback) {
            app(SetsPostgresTenantVariable::class)->set($organizationId);

            return $callback();
        }));
    }

    /**
     * @param  array<string, scalar>  $context
     */
    private function record(string $action, StaffInvitation $invitation, ?string $actor, array $context): void
    {
        $this->audit->record(new AuditEvent(
            action: $action,
            resourceType: 'staff_invitations',
            resourceId: $invitation->id,
            patientIdentityId: null,
            purpose: 'administration',
            consentGrantId: null,
            result: 'success',
            context: $context,
            actorUserId: $actor,
            actingOrganizationId: $invitation->organization_id,
        ));
    }
}
