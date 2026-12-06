<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Document;
use App\Models\User;
use App\Policies\Concerns\EvaluatesAccess;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Purpose;

/**
 * db/schema.sql sekcija 10. Dokumenti (nalazi, RTG, saglasnosti u PDF-u) su prilog kartonu, ne
 * strukturirani klinički narativ — čitanje ide kroz ClinicalRead (isti nivo osjetljivosti kao
 * bilješke/nalazi), a upload/izmjena metapodataka kroz PatientWrite jer specifikacija (tasks.md
 * T004) ne navodi zasebnu "document.write" dozvolu.
 */
final class DocumentPolicy
{
    use EvaluatesAccess;

    public function view(User $user, Document $document): bool
    {
        return $this->decide($user, Permission::ClinicalRead, Purpose::Treatment, $document->patientIdentity);
    }

    public function create(User $user): bool
    {
        return $this->decide($user, Permission::PatientWrite, Purpose::Treatment);
    }

    public function update(User $user, Document $document): bool
    {
        return $this->decide($user, Permission::PatientWrite, Purpose::Treatment, $document->patientIdentity);
    }

    public function delete(User $user, Document $document): bool
    {
        return $this->decide($user, Permission::PatientWrite, Purpose::Treatment, $document->patientIdentity);
    }
}
