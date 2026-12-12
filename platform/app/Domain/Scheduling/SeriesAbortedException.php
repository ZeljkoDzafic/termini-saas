<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use RuntimeException;

/** Interno: serija se ne cuva (nijedan termin se nije mogao rezervisati, ili je trazeno `abort` pa je bar jedan preskocen). */
final class SeriesAbortedException extends RuntimeException {}
