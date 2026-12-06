<?php

declare(strict_types=1);

namespace App\Domain\Consent;

/**
 * Token postoji ali je `used_at` vec postavljen — T402 acceptance "poziv ... moze se iskoristiti
 * tacno jednom".
 */
final class PracticeInvitationAlreadyUsedException extends PracticeInvitationNotAcceptableException {}
