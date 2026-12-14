<?php

namespace App\Support\MailRotation\Exceptions;

use Symfony\Component\Mailer\Exception\TransportException;

/**
 * Every provider is out of quota, circuit-open or failed. The message is NOT lost: the exception
 * propagates to the queue job, which retries it (see Concerns\RetriesWhenMailUnavailable) after
 * $retryAfterSeconds, the time until the first quota reset or circuit re-closing.
 */
class AllProvidersUnavailableException extends TransportException
{
    /** @param array<string, string> $reasons provider => reason (no addresses, no secrets) */
    public function __construct(public readonly int $retryAfterSeconds, public readonly array $reasons = [])
    {
        parent::__construct('No mail provider available (retry in '.$retryAfterSeconds.'s): '.http_build_query($reasons, '', ', '));
    }
}
