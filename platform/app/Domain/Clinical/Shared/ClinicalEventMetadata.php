<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Shared;

use Carbon\CarbonImmutable;

/**
 * spec.md US-03 acceptance: "svaki klinički događaj ima autora, ordinaciju, vrijeme i izvor."
 *
 * Tumacenje "izvora": data-model.md sekcija "Odontogram" nabraja tacno ova dva podatka zajedno
 * — "source organization i author" — pa `organization_id` sluzi ISTOVREMENO kao ordinacija
 * (vlasnik zapisa) i kao izvorna organizacija (odakle podatak potice). Nema posebne "source"
 * kolone u schema.sql sekciji 05 osim organization_id, pa se ne izmislja dodatno polje.
 *
 * Ovo je NAMJERNA duplirana provjera pored NOT NULL kolona u bazi: servisni sloj mora eksplicitno
 * odbiti nepotpun dogadjaj PRIJE upisa, ne osloniti se samo na DB constraint (AGENTS.md "Obavezni
 * checklist" — pravilo autorizacije/audit ne smije zavisiti iskljucivo od sheme).
 */
final class ClinicalEventMetadata
{
    public static function assertComplete(
        ?string $organizationId,
        ?string $authorId,
        ?CarbonImmutable $occurredAt,
    ): void {
        $missing = [];

        if ($organizationId === null || trim($organizationId) === '') {
            $missing[] = 'organization_id (ordinacija/izvor)';
        }

        if ($authorId === null || trim($authorId) === '') {
            $missing[] = 'author (autor)';
        }

        if ($occurredAt === null) {
            $missing[] = 'vrijeme (occurred_at/effective_at)';
        }

        if ($missing !== []) {
            throw new MissingClinicalEventMetadataException($missing);
        }
    }
}
