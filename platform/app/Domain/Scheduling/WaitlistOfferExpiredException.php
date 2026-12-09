<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use RuntimeException;

/** Ponuda sa liste cekanja vise ne vazi (istekla, odbijena ili vec iskoristena). */
final class WaitlistOfferExpiredException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Ponuda sa liste čekanja više ne važi.');
    }
}
