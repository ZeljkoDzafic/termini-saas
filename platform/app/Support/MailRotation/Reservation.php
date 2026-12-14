<?php

namespace App\Support\MailRotation;

/** Quota units taken for one send attempt; handed back with QuotaStore::release() on failure. */
final readonly class Reservation
{
    /** @param array<string, string> $keys period => cache key */
    public function __construct(public string $provider, public array $keys) {}
}
