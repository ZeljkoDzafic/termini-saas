<?php

declare(strict_types=1);

namespace App\Support\Fiscal\Exceptions;

use RuntimeException;

/**
 * Osnova za fiskalne greske. Poruke NIKAD ne nose URL, kljuc ni tijelo zahtjeva/odgovora.
 */
class FiscalException extends RuntimeException {}
