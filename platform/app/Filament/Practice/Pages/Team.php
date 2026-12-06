<?php

declare(strict_types=1);

namespace App\Filament\Practice\Pages;

use App\Domain\Onboarding\StaffInvitationService;
use App\Domain\Tenancy\TenantMembershipChecker;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\OrganizationMembership;
use App\Models\Provider;
use App\Models\StaffInvitation;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/**
 * Tim ordinacije (samo vlasnik): ko radi ovdje i sa kojom ulogom, pozivnice emailom i
 * zavrsetak clanstva. Clanstvo se ne brise nego mu se postavlja `active_until` (istorija
 * pristupa ostaje u auditu i u clanstvu).
 */
class Team extends Page
{
    protected string $view = 'filament.practice.pages.team';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Team;

    protected static ?string $slug = 'tim';

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.team.nav');
    }

    public function getTitle(): string
    {
        return PracticeLang::t('practice.team.nav');
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();
        $org = app(TenantContext::class)->id();

        return $user instanceof User && $org !== null
            && in_array(Role::OwnerAdmin, app(TenantMembershipChecker::class)->activeRoles($user, $org), true);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('invite')
                ->label(PracticeLang::t('practice.team.invite'))
                ->icon('heroicon-o-envelope')
                ->schema([
                    TextInput::make('email')->label(PracticeLang::t('practice.team.email'))->email()->required()->maxLength(190),
                    Select::make('role')
                        ->label(PracticeLang::t('practice.team.role'))
                        ->options(collect(StaffInvitationService::INVITABLE)->mapWithKeys(fn (Role $r): array => [$r->value => __('signup.roles.'.$r->value)])->all())
                        ->default(Role::Dentist->value)
                        ->live()
                        ->required(),
                    TextInput::make('display_name')
                        ->label(PracticeLang::t('practice.team.display_name'))
                        ->visible(fn (callable $get): bool => $get('role') === Role::Dentist->value)
                        ->maxLength(120),
                ])
                ->action(function (array $data): void {
                    $user = Auth::user();
                    $org = app(TenantContext::class)->id();
                    abort_unless($user instanceof User && $org !== null && self::canAccess(), 403);

                    $role = Role::tryFrom(is_string($data['role'] ?? null) ? $data['role'] : '') ?? Role::Dentist;
                    app(StaffInvitationService::class)->invite($org, is_string($data['email'] ?? null) ? $data['email'] : '', $role, is_string($data['display_name'] ?? null) ? $data['display_name'] : null, $user);

                    Notification::make()->title(PracticeLang::t('practice.team.invited'))->success()->send();
                }),
        ];
    }

    public function revokeInvitation(string $id): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User && self::canAccess(), 403);
        // Treci sloj izolacije (AGENTS.md): eksplicitan organization_id uz tenant scope i RLS.
        $invitation = StaffInvitation::query()->where('organization_id', app(TenantContext::class)->id())->findOrFail($id);
        app(StaffInvitationService::class)->revoke($invitation, $user);
        Notification::make()->title(PracticeLang::t('practice.team.revoked'))->success()->send();
    }

    public function endMembership(string $id): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User && self::canAccess(), 403);
        $membership = OrganizationMembership::query()->where('organization_id', app(TenantContext::class)->id())->findOrFail($id);

        // Vlasnik ne moze ukloniti sam sebe (ordinacija bi ostala bez vlasnika).
        if ($membership->user_id === $user->id) {
            Notification::make()->title(PracticeLang::t('practice.team.cannot_remove_self'))->warning()->send();

            return;
        }

        $membership->forceFill(['active_until' => now()->subDay()->toDateString()])->save();

        app(AuditLogger::class)->record(new AuditEvent(
            action: 'membership.ended',
            resourceType: 'organization_memberships',
            resourceId: $membership->id,
            patientIdentityId: null,
            purpose: 'administration',
            consentGrantId: null,
            result: 'success',
            context: ['role' => $membership->role],
            actorUserId: $user->id,
            actingOrganizationId: $membership->organization_id,
        ));

        Notification::make()->title(PracticeLang::t('practice.team.removed'))->success()->send();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $org = app(TenantContext::class)->id();
        $today = now()->toDateString();

        $members = OrganizationMembership::query()
            ->where('organization_id', $org)
            ->where(fn ($q) => $q->whereNull('active_until')->orWhere('active_until', '>=', $today))
            ->orderBy('active_from')
            ->get();
        $users = User::query()->whereIn('id', $members->pluck('user_id'))->get()->keyBy('id');
        $providers = Provider::query()->whereIn('user_id', $members->pluck('user_id'))->get()->keyBy('user_id');

        return [
            'members' => $members->map(fn (OrganizationMembership $m): array => [
                'id' => $m->id,
                'email' => $users->get($m->user_id)->email ?? '—',
                'name' => $providers->get($m->user_id)?->display_name,
                'role' => __('signup.roles.'.$m->role),
                'since' => $m->active_from->format('d.m.Y'),
                'self' => $m->user_id === Auth::id(),
            ])->all(),
            'invitations' => StaffInvitation::query()->where('organization_id', $org)->latest('created_at')->limit(30)->get()->map(fn (StaffInvitation $i): array => [
                'id' => $i->id,
                'email' => $i->email,
                'role' => __('signup.roles.'.$i->role),
                'status' => $i->accepted_at !== null ? 'accepted' : ($i->revoked_at !== null ? 'revoked' : ($i->expires_at->isPast() ? 'expired' : 'open')),
                'expires' => $i->expires_at->format('d.m.Y'),
            ])->all(),
        ];
    }
}
