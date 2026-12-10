<?php

declare(strict_types=1);

namespace App\Domain\Crm;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Models\ClientNote;
use App\Models\OrganizationPatientRecord;
use InvalidArgumentException;

/**
 * Interne biljeske o klijentu. Tekst se cuva sifrovan i nikad ne ide u log ni u audit kontekst.
 */
final class ClientNoteService
{
    public function add(OrganizationPatientRecord $record, string $body, ?string $userId, bool $pinned = false, ?string $appointmentId = null): ClientNote
    {
        $body = trim($body);

        if ($body === '' || mb_strlen($body) > 4000) {
            throw new InvalidArgumentException('Bilješka mora imati 1-4000 znakova.');
        }

        return ClientNote::create([
            'organization_id' => $record->organization_id,
            'patient_identity_id' => $record->patient_identity_id,
            'appointment_id' => $appointmentId,
            'author_user_id' => $userId,
            'body_enc' => EncryptedBinary::encrypt($body),
            'pinned' => $pinned,
        ]);
    }
}
