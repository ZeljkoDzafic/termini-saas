<?php

declare(strict_types=1);

namespace App\Enums;

// db/schema.sql sekcija 02 — provider_education.verification_status i
// provider_credentials.verification_status. Ove dvije kolone nemaju eksplicitan CHECK u
// bazi, ali dijele isti default ('pending') i semantiku provjere dokaza; vrijednosti su
// namjerno ogranicene na najuzi skup koji ne pretpostavlja iznad onoga sto DB garantuje.
// allergies.verification_status ima drugaciji default ('unconfirmed') i NIJE ovaj enum —
// ta kolona ostaje plain string cast dok joj semantika ne bude eksplicitno definisana.
enum VerificationStatus: string
{
    case Pending = 'pending';
    case Verified = 'verified';
    case Rejected = 'rejected';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
