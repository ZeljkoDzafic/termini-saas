<?php

declare(strict_types=1);

namespace App\Enums;

enum ChannelIdentityProvider: string
{
    case Telegram = 'telegram';
    case Viber = 'viber';
    case Whatsapp = 'whatsapp';
    case Sms = 'sms';
}
