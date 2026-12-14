<?php

namespace App\Support\MailRotation;

use Symfony\Component\Mime\Email;

/**
 * Message class used by the rotation quota policy. Set it with the X-Mail-Priority header
 * (see Concerns\HasMailPriority). The header is stripped before the message leaves for a provider.
 */
enum MessagePriority: string
{
    case Critical = 'critical'; // OTP codes, password reset, security notices
    case Normal = 'normal';     // reminders, confirmations
    case Bulk = 'bulk';         // marketing: off by default, spare quota only

    public const HEADER = 'X-Mail-Priority';

    public static function fromEmail(Email $email): self
    {
        $header = $email->getHeaders()->get(self::HEADER);

        return self::tryFrom(strtolower(trim((string) $header?->getBodyAsString()))) ?? self::Normal;
    }
}
