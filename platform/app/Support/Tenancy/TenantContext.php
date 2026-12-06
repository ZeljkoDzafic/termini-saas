<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Closure;

/**
 * Drzi aktivni organization_id za trajanje requesta/joba. Registrovan kao singleton
 * (vidi AppServiceProvider::boot()) tako da svi pozivi unutar istog izvrsnog konteksta
 * dijele isto stanje.
 *
 * Ovo je aplikacioni kontekst, ne sigurnosna granica — vidi BelongsToTenant za ADR-0007 napomenu.
 */
final class TenantContext
{
    private ?string $organizationId = null;

    public function set(string $organizationId): void
    {
        $this->organizationId = $organizationId;
    }

    public function id(): ?string
    {
        return $this->organizationId;
    }

    public function has(): bool
    {
        return $this->organizationId !== null;
    }

    public function forget(): void
    {
        $this->organizationId = null;
    }

    /**
     * Privremeno mijenja kontekst za trajanje callbacka, pa vraca prethodnu vrijednost —
     * i u slucaju izuzetka iz callbacka.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public function runFor(string $organizationId, Closure $callback): mixed
    {
        $previous = $this->organizationId;
        $this->organizationId = $organizationId;

        try {
            return $callback();
        } finally {
            $this->organizationId = $previous;
        }
    }
}
