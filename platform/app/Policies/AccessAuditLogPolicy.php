<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\AccessAuditLog;
use App\Models\User;
use App\Policies\Concerns\EvaluatesAccess;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Purpose;

/**
 * db/schema.sql sekcija 11. Ustav §4: audit log je append-only — update/delete se odbijaju
 * BEZOBZIRNO, bez delegiranja na AccessEvaluator (nijedna dozvola to ne smije zaobići; baza to
 * dodatno garantuje sa REVOKE UPDATE, DELETE ... FROM PUBLIC, a AccessAuditLog model baca
 * LogicException — ovo je treća, policy linija odbrane).
 *
 * viewAny/view zahtijevaju audit.read — auditor/DPO ga ima, ali NEMA clinical.read (tasks.md
 * T004: "auditor/DPO smije čitati audit ali ne klinički sadržaj"), pa se ova policy namjerno NE
 * prosljeđuje patient_identity_id kao care_relationship faktor: audit.read nije u
 * Permission::isPatientScoped() skupu, dakle care_relationship faktor je trivijalno zadovoljen
 * i ne zavisi od odnosa sa pacijentom — ispravno, jer auditor mora moći pratiti PRISTUP bilo kog
 * pacijenta, ne samo onih sa kojima ordinacija ima odnos.
 */
final class AccessAuditLogPolicy
{
    use EvaluatesAccess;

    public function viewAny(User $user): bool
    {
        return $this->decide($user, Permission::AuditRead, Purpose::Audit);
    }

    public function view(User $user, AccessAuditLog $log): bool
    {
        return $this->decide($user, Permission::AuditRead, Purpose::Audit);
    }

    // Spec 002 PX-12: eksplicitne zabrane, jer panel radi sa strictAuthorization (metoda koja fali
    // baca izuzetak). Audit log je append-only (Ustav §4, AGENTS.md pravilo 3).
    public function create(User $user): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function update(User $user, AccessAuditLog $log): bool
    {
        return false;
    }

    public function delete(User $user, AccessAuditLog $log): bool
    {
        return false;
    }
}
