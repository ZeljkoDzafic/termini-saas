<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Enums\NotificationChannel;
use Throwable;

/**
 * Ishod JEDNOG prolaza kroz kaskadu: koji je kanal STVARNO uspio (ne koji je prvi probani) i sta se
 * usput dogodilo.
 *
 * `attempts` je metapodatak za dijagnostiku (kljuc kanala + ishod + klasa izuzetka) i namjerno NE
 * sadrzi primaoca, tijelo odgovora provajdera ni tekst poruke (AGENTS.md pravilo 7) — smije se
 * logovati kakav je.
 */
final readonly class ChannelDispatchResult
{
    /**
     * @param  list<array{channel: string, outcome: string, exception: class-string<Throwable>|null}>  $attempts
     */
    public function __construct(
        public NotificationChannel $channel,
        public MessageDispatchReference $reference,
        public array $attempts = [],
    ) {}

    /**
     * Kljucevi kanala koji su probani i pali (bez preskocenih) — koristi se u testu i dijagnostici
     * da se dokaze da kaskada NIJE zvala kanale poslije uspjeha.
     *
     * @return list<string>
     */
    public function failedChannels(): array
    {
        $failed = [];

        foreach ($this->attempts as $attempt) {
            if ($attempt['outcome'] === 'failed') {
                $failed[] = $attempt['channel'];
            }
        }

        return $failed;
    }
}
