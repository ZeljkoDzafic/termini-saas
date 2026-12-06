<?php

declare(strict_types=1);

namespace App\Domain\Identity;

/**
 * Drži id trenutno autentikovanog korisnika za trajanje requesta, po istom obrascu kao
 * App\Support\Tenancy\TenantContext (singleton, vidi AppServiceProvider::boot()).
 *
 * Zašto ovo postoji umjesto Auth::user(): T004 (tenant middleware/policy/audit) namjerno NE
 * gradi pravu autentikaciju — login/OTP/MFA je zaseban, kasniji task (tasks.md T401). App\Models\User
 * trenutno NE implementira Illuminate\Contracts\Auth\Authenticatable (provjereno reflekcijom), a
 * User.php je van dosega ovog taska (NE DIRAJ app/Models/**), pa Laravel Auth/SessionGuard::login()
 * ne može raditi sa ovim modelom bez izmjene tog fajla — pozivi bi pucali na TypeError jer
 * SessionGuard::login(Authenticatable $user) ima nativan type-hint. CurrentUserContext je most:
 * ResolveTenant middleware ga puni nakon što CurrentUserResolver nađe korisnika, ostatak koda
 * (AccessEvaluator, audit) ga čita bez zavisnosti od HTTP requesta. Kad T401 uvede pravi guard,
 * ovaj razred ostaje koristan kao request-scoped cache, samo se izvor punjenja mijenja.
 */
final class CurrentUserContext
{
    private ?string $userId = null;

    public function set(string $userId): void
    {
        $this->userId = $userId;
    }

    public function id(): ?string
    {
        return $this->userId;
    }

    public function has(): bool
    {
        return $this->userId !== null;
    }

    public function forget(): void
    {
        $this->userId = null;
    }
}
