<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Filament\Auth\MultiFactor\Email\Contracts\HasEmailAuthentication;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Access\Authorizable as AuthorizableContract;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\Access\Authorizable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * db/schema.sql sekcija 02 — login identitet. Globalna tabela, bez organization_id: jedan
 * korisnik moze imati clanstva u vise organizacija (organization_memberships).
 *
 * @property string $id
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $password_hash
 * @property string $locale
 * @property bool $mfa_required
 * @property bool $mfa_exempt
 * @property bool $is_platform_admin
 * @property bool $has_email_authentication
 * @property CarbonImmutable $created_at
 * @property-read Collection<int, OrganizationMembership> $organizationMemberships
 * @property-read Provider|null $provider
 * @property-read PatientIdentity|null $patientIdentity
 * @property-read Collection<int, ProviderLicense> $verifiedProviderLicenses
 * @property-read Collection<int, LocationClosure> $createdLocationClosures
 * @property-read Collection<int, ResourceBlock> $createdResourceBlocks
 * @property-read Collection<int, TriageAssessment> $reviewedTriageAssessments
 * @property-read Collection<int, Document> $uploadedDocuments
 * @property-read Collection<int, Guardianship> $guardianshipsAsGuardian
 * @property-read Collection<int, AccessAuditLog> $actedAccessAuditLogs
 */
class User extends Model implements AuthenticatableContract, AuthorizableContract, FilamentUser, HasEmailAuthentication, HasName
{
    use Authenticatable;
    use Authorizable;

    // ADR-0017: API tokeni za pacijentskog mobilnog klijenta. Trait stoji na `User` jer je to
    // jedini autentikabilni model — ali tokeni se izdaju ISKLJUCIVO kroz
    // App\Domain\Identity\PatientApiTokenService, koji namece rok, oznaku uredjaja i audit trag.
    // Direktan `createToken()` zaobilazi te tri garancije i ne smije se koristiti.
    use HasApiTokens;
    use HasUuids;
    use Notifiable;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $hidden = [
        'password_hash',
    ];

    /** @var list<string> */
    protected $fillable = [
        'email',
        'phone',
        'password_hash',
        'locale',
        'mfa_required',
        'mfa_exempt',
        'is_platform_admin',
    ];

    protected function casts(): array
    {
        return [
            'mfa_required' => 'boolean',
            'mfa_exempt' => 'boolean',
            'is_platform_admin' => 'boolean',
            'has_email_authentication' => 'boolean',
            'created_at' => 'immutable_datetime',
        ];
    }

    public const MFA_DEFAULT = 'default';

    public const MFA_ALWAYS = 'always';

    public const MFA_OFF = 'off';

    /**
     * Dvostepena prijava po korisniku (migracija 000039): `default` = globalno pravilo,
     * `always` = kod uvijek, `off` = bez koda ni kad je globalno pravilo ukljuceno.
     */
    public function mfaMode(): string
    {
        return match (true) {
            $this->mfa_required === true => self::MFA_ALWAYS,
            $this->mfa_exempt === true => self::MFA_OFF,
            default => self::MFA_DEFAULT,
        };
    }

    public function setMfaMode(string $mode): void
    {
        if (! in_array($mode, [self::MFA_DEFAULT, self::MFA_ALWAYS, self::MFA_OFF], true)) {
            throw new \InvalidArgumentException("Nepoznat MFA mod: {$mode}");
        }

        $this->forceFill([
            'mfa_required' => $mode === self::MFA_ALWAYS,
            'mfa_exempt' => $mode === self::MFA_OFF,
        ])->save();
    }

    /**
     * Filament EmailAuthentication (dvostepena prijava osoblja, migracija 000038).
     */
    /**
     * Da li prijava van Filament panela (pacijentski web login, mobilni token za pacijenta ili
     * osoblje) mora traziti jednokratni kod. Sesija je zajednicka (`web` guard), pa bi nalog
     * osoblja prijavljen samo lozinkom preko pacijentske prijave inace usao i u panel mimo
     * dvostepene prijave panela.
     */
    public function requiresLoginOtp(): bool
    {
        if ($this->mfa_required) {
            return true;
        }

        if ($this->mfa_exempt) {
            return false;
        }

        return (bool) config('auth.staff_mfa_required')
            && ($this->is_platform_admin || $this->hasActiveOrganizationMembership());
    }

    public function hasEmailAuthentication(): bool
    {
        // Izuzet korisnik ne dobija izazov za kod ni ako ga je ranije sam ukljucio.
        return $this->has_email_authentication === true && $this->mfa_exempt !== true;
    }

    public function toggleEmailAuthentication(bool $condition): void
    {
        $this->forceFill(['has_email_authentication' => $condition])->save();
    }

    /**
     * Kolona se zove `password_hash`, ne `password` (db/schema.sql sekcija 02).
     */
    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    /**
     * `remember_token` kolona ne postoji u schema.sql — "zapamti me" namjerno nije podržan.
     * Prazan string je Laravel-ov dokumentovan način da se remember-token tok potpuno isključi.
     */
    public function getRememberTokenName(): string
    {
        return '';
    }

    /**
     * @return HasMany<OrganizationMembership, $this>
     */
    public function organizationMemberships(): HasMany
    {
        return $this->hasMany(OrganizationMembership::class);
    }

    /**
     * Filament\Models\Contracts\FilamentUser: bez ovoga, SVAKI autentikovan korisnik smije u
     * panel čim APP_ENV nije 'local' (Filament-ova sopstvena napomena u interfejsu) — ovo NIJE
     * opciono ojačanje, produkcijski je blocker bez njega.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return match ($panel->getId()) {
            'practice' => $this->hasActiveOrganizationMembership(),
            // (bool) cast je namjeran, ne kozmetika: ako model nije osvježen nakon create() bez
            // eksplicitno postavljenog is_platform_admin, atribut je u memoriji null (DB default
            // se ne materijalizuje bez SELECT-a) — bez cast-a bi ovo bacilo TypeError umjesto da
            // se fail-closed ponaša kao "nije platform admin".
            'platform' => (bool) $this->is_platform_admin,
            default => false,
        };
    }

    /**
     * Filament\Models\Contracts\HasName: koristi se za prikaz u panelu (npr. account widget).
     * `users` nema kolonu za ime (samo email/telefon, db/schema.sql sekcija 02) — profesionalno
     * ime osoblja živi na `providers.display_name`, ne ovdje, i namjerno nije duplirano.
     */
    public function getFilamentName(): string
    {
        return $this->email ?? $this->phone ?? 'Korisnik';
    }

    private function hasActiveOrganizationMembership(): bool
    {
        $today = CarbonImmutable::now()->toDateString();

        return $this->organizationMemberships()
            ->where('active_from', '<=', $today)
            ->where(function ($query) use ($today): void {
                $query->whereNull('active_until')->orWhere('active_until', '>=', $today);
            })
            ->exists();
    }

    /**
     * @return HasOne<Provider, $this>
     */
    public function provider(): HasOne
    {
        return $this->hasOne(Provider::class);
    }

    /**
     * @return HasOne<PatientIdentity, $this>
     */
    public function patientIdentity(): HasOne
    {
        return $this->hasOne(PatientIdentity::class);
    }

    /**
     * @return HasMany<ProviderLicense, $this>
     */
    public function verifiedProviderLicenses(): HasMany
    {
        return $this->hasMany(ProviderLicense::class, 'verified_by');
    }

    /**
     * @return HasMany<LocationClosure, $this>
     */
    public function createdLocationClosures(): HasMany
    {
        return $this->hasMany(LocationClosure::class, 'created_by');
    }

    /**
     * @return HasMany<ResourceBlock, $this>
     */
    public function createdResourceBlocks(): HasMany
    {
        return $this->hasMany(ResourceBlock::class, 'created_by');
    }

    /**
     * @return HasMany<TriageAssessment, $this>
     */
    public function reviewedTriageAssessments(): HasMany
    {
        return $this->hasMany(TriageAssessment::class, 'reviewed_by');
    }

    /**
     * @return HasMany<Document, $this>
     */
    public function uploadedDocuments(): HasMany
    {
        return $this->hasMany(Document::class, 'uploaded_by');
    }

    /**
     * @return HasMany<Guardianship, $this>
     */
    public function guardianshipsAsGuardian(): HasMany
    {
        return $this->hasMany(Guardianship::class, 'guardian_user_id');
    }

    /**
     * @return HasMany<AccessAuditLog, $this>
     */
    public function actedAccessAuditLogs(): HasMany
    {
        return $this->hasMany(AccessAuditLog::class, 'actor_user_id');
    }
}
