<?php

declare(strict_types=1);

namespace App\Domain\Billing\Subscriptions;

/**
 * Provajder-neutralan dogadjaj naplate pretplate.
 *
 * `type`: `activated` (prva uspjesna naplata, nosi organizaciju i plan), `renewed` (obnova),
 * `payment_failed`, `cancelled`. Dogadjaji koji nisu `activated` pronalaze pretplatu preko
 * `providerReference`.
 */
final readonly class SubscriptionEvent
{
    public const string ACTIVATED = 'activated';

    public const string RENEWED = 'renewed';

    public const string PAYMENT_FAILED = 'payment_failed';

    public const string CANCELLED = 'cancelled';

    public function __construct(
        public string $provider,
        public string $eventId,
        public string $type,
        public ?string $organizationId,
        public ?string $planCode,
        public ?string $providerReference,
    ) {}
}
