<?php

namespace App\Support\MailRotation;

/** A provider could not take the message now; retryAfter is seconds until it may be able to. */
final readonly class Denial
{
    public function __construct(public string $reason, public ?int $retryAfter) {}
}
