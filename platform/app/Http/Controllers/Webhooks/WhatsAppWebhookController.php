<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Domain\Notifications\OptIn\WhatsAppStopHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * WhatsApp Cloud API webhook (Meta) — trenutno samo odjava odgovorom "STOP" (spec 004 X41).
 *
 * GET: verifikacija pretplate (`hub.mode=subscribe`, `hub.verify_token`, `hub.challenge`); odgovara se challenge-om
 * samo ako se verify token poklapa (hash_equals). POST: tijelo potpisuje Meta zaglavljem `X-Hub-Signature-256`
 * (`sha256=` + HMAC-SHA256 sirovog tijela sa APP SECRET-om); provjera ide PRIJE ijedne izmjene stanja.
 * Bez konfigurisanog secreta/tokena endpoint je ISKLJUCEN (404), fail-closed. Meta ponavlja isporuku dok ne dobije 200,
 * pa je obrada idempotentna, a sve sto nije tekst "STOP" se ignorise sa 200.
 *
 * NIJE provjereno protiv zivog Meta naloga (treca strana): oblik tijela je iz javne dokumentacije Cloud API-ja.
 */
final class WhatsAppWebhookController
{
    public function __construct(private readonly WhatsAppStopHandler $handler) {}

    public function verify(Request $request): Response
    {
        $token = $this->configString('notifications.channels.whatsapp.verify_token');

        abort_if($token === '', 404);

        $provided = $request->query('hub_mode') === 'subscribe' ? $request->query('hub_verify_token') : null;
        $challenge = $request->query('hub_challenge');

        abort_unless(is_string($provided) && hash_equals($token, $provided) && is_string($challenge), 403);

        return response($challenge, 200)->header('Content-Type', 'text/plain');
    }

    public function receive(Request $request): JsonResponse
    {
        $secret = $this->configString('notifications.channels.whatsapp.app_secret');

        abort_if($secret === '', 404);

        $header = (string) $request->header('X-Hub-Signature-256', '');
        $computed = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);

        abort_unless($header !== '' && hash_equals($computed, strtolower(trim($header))), 403);

        $entries = $request->input('entry');

        foreach (is_array($entries) ? $entries : [] as $entry) {
            foreach ((array) data_get($entry, 'changes', []) as $change) {
                foreach ((array) data_get($change, 'value.messages', []) as $message) {
                    $from = data_get($message, 'from');
                    $body = data_get($message, 'text.body');

                    if (data_get($message, 'type') === 'text' && is_string($from) && is_string($body) && WhatsAppStopHandler::isStopMessage($body)) {
                        $this->handler->handle($from);
                    }
                }
            }
        }

        return response()->json(['status' => 'ok']);
    }

    private function configString(string $key): string
    {
        $value = config($key);

        return is_string($value) ? trim($value) : '';
    }
}
