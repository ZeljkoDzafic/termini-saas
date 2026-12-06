<?php

declare(strict_types=1);

namespace App\Enums;

// db/schema.sql sekcija 02 — provider_credentials.credential_type CHECK constraint.
enum CredentialType: string
{
    case Certificate = 'certificate';
    case Membership = 'membership';
    case Course = 'course';
    case Publication = 'publication';
    case Award = 'award';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
