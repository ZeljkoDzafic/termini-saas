<?php

declare(strict_types=1);

namespace App\Domain\Privacy;

use RuntimeException;

/** Link je vec iskoristen, otkazan ili zamijenjen novijim zahtjevom. */
final class AccountDeletionInvalidLinkException extends RuntimeException {}
