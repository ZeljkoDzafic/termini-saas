<?php

declare(strict_types=1);

namespace App\Domain\Consent;

use RuntimeException;

/**
 * Zajednicki predak za sve razloge zbog kojih `PracticeInvitationService::accept()` ne moze
 * potvrditi poziv. Http sloj (izvan naseg opsega ovdje, vidi PracticeInvitationController) hvata
 * OVAJ tip (ne konkretne podklase) i uvijek vraca 410 bez razlikovanja razloga u odgovoru —
 * isti anti-enumeration princip kao App\Domain\Directory\Search\LocationNotPubliclyListedException:
 * "istekao", "vec iskoristen", "ne postoji" i "pripada drugom pacijentu" moraju izgledati identicno
 * spolja, inace poziv postaje orakl za nagadjanje tudjih tokena/identiteta.
 */
abstract class PracticeInvitationNotAcceptableException extends RuntimeException {}
