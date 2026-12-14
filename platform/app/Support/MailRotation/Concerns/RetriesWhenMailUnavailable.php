<?php

namespace App\Support\MailRotation\Concerns;

/**
 * For queued Mailables: when every provider is out of quota the job throws and is retried later
 * instead of being lost. Backoff steps are tuned to hourly / daily quota resets; after `$tries`
 * the job lands in failed_jobs (still not lost; `queue:retry` re-sends it).
 */
trait RetriesWhenMailUnavailable
{
    public int $tries = 12;

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 900, 1800, 3600, 3600, 7200, 14400, 21600, 43200, 43200];
    }
}
