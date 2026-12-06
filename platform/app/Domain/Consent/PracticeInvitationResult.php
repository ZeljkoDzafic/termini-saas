<?php

declare(strict_types=1);

namespace App\Domain\Consent;

use App\Models\PracticeInvitation;

/**
 * Povratna vrijednost `PracticeInvitationService::create()` — jedino mjesto u cijeloj aplikaciji
 * gdje sirov (neahesiran) token ikad postoji u memoriji. Pozivalac ga odmah salje pacijentu
 * (email/link) i baca; NIKAD ga ne loguje niti persistuje (AGENTS.md pravilo o logovima).
 */
final readonly class PracticeInvitationResult
{
    public function __construct(
        public PracticeInvitation $invitation,
        public string $rawToken,
    ) {}
}
