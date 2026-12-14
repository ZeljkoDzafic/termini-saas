<?php

namespace App\Support\MailRotation\Concerns;

use App\Support\MailRotation\Exceptions\AllProvidersUnavailableException;

/**
 * Job middleware for jobs/notifications that send mail synchronously inside handle():
 * `public function middleware(): array { return [new ReleaseWhenMailUnavailable]; }`.
 * Releases the job until the first quota reset / circuit re-close instead of failing it.
 */
class ReleaseWhenMailUnavailable
{
    public function handle(object $job, callable $next): mixed
    {
        try {
            return $next($job);
        } catch (AllProvidersUnavailableException $e) {
            if (method_exists($job, 'release')) {
                $job->release($e->retryAfterSeconds);

                return null;
            }

            throw $e;
        }
    }
}
