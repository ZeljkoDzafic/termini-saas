<?php

declare(strict_types=1);

namespace App\Domain\Privacy;

use RuntimeException;

/**
 * Brisanje se ne izvrsava tiho preko tudjih obaveza (AGENTS.md pravilo 9): nadolazeci termini i
 * aktivna placena pretplata moraju se prvo rijesiti.
 */
final class AccountDeletionBlockedException extends RuntimeException
{
    public const string UPCOMING = 'upcoming_appointments';

    public const string SUBSCRIPTION = 'active_subscription';

    public const string PLATFORM_ADMIN = 'platform_admin';

    public function __construct(public readonly string $reason, public readonly int $count = 0)
    {
        parent::__construct("Brisanje naloga je blokirano: {$reason}");
    }
}
