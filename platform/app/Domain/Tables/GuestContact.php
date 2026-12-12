<?php

declare(strict_types=1);

namespace App\Domain\Tables;

/**
 * Kontakt gosta za rezervaciju stola. E-mail je zadani kanal za potvrdu i podsjetnik; telefon sluzi osoblju i SMS-u (po postojecim pravilima kanala).
 */
final readonly class GuestContact
{
    public function __construct(
        public string $name,
        public string $phone,
        public ?string $email = null,
        public string $language = 'sr',
    ) {}
}
