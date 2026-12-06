<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Channels;

use App\Domain\Notifications\Exceptions\ChannelDeliveryFailedException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;

/**
 * Sve cetiri implementacije MessagingChannel-a dijele istu obavezu: iz `send()` smije izaci SAMO
 * ChannelDeliveryFailedException (ili ChannelNotConfiguredException), nikad sirov izuzetak HTTP
 * klijenta.
 *
 * Razlog nije estetika nego AGENTS.md pravilo 7: `ConnectionException` i `RequestException` u poruci
 * nose puni URL i (kod RequestException-a) tijelo odgovora — a URL Telegram Bot API-ja sadrzi TOKEN,
 * dok tijela odgovora messaging API-ja rutinski sadrze broj telefona primaoca. Takav izuzetak koji
 * procuri do `report()`-a upisao bi i token i primaoca u aplikacioni log.
 */
trait GuardsHttpTransport
{
    /**
     * @param  callable(): Response  $send
     *
     * @throws ChannelDeliveryFailedException
     */
    private function guardTransport(string $channelKey, callable $send): Response
    {
        try {
            return $send();
        } catch (ConnectionException|RequestException $failure) {
            throw ChannelDeliveryFailedException::forTransportFailure($channelKey, $failure::class);
        }
    }
}
