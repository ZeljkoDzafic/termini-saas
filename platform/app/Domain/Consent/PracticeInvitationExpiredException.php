<?php

declare(strict_types=1);

namespace App\Domain\Consent;

/**
 * Token postoji i nije iskoristen, ali `expires_at` je u proslosti.
 */
final class PracticeInvitationExpiredException extends PracticeInvitationNotAcceptableException {}
