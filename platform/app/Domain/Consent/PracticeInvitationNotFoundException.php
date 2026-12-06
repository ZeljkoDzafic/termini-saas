<?php

declare(strict_types=1);

namespace App\Domain\Consent;

/**
 * Token ne postoji, ili postoji ali pripada drugom pacijentu nego onom koji pokusava da ga
 * iskoristi (namjerno ISTA klasa za oba slucaja — vidi PracticeInvitationNotAcceptableException).
 */
final class PracticeInvitationNotFoundException extends PracticeInvitationNotAcceptableException {}
