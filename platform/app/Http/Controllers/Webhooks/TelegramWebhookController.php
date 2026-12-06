<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Domain\Directory\Languages\UiLocale;
use App\Domain\Notifications\OptIn\ChannelOptInService;
use App\Enums\NotificationChannel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Telegram Bot API webhook — jedini nacin da nastane `patient_channel_identities` red za Telegram:
 * bot ne moze inicirati razgovor, pacijent mora prvi poslati `/start <token>` (deep-link
 * t.me/<bot>?start=<token> to radi umjesto njega — vidi ChannelOptInService).
 *
 * AUTENTIKACIJA: `X-Telegram-Bot-Api-Secret-Token` zaglavlje. Vrijednost se ZADAJE pri
 * registraciji webhooka (Bot API `setWebhook`, parametar `secret_token` — operativni korak u
 * docs/operations/NOTIFICATIONS-SETUP.md) i Telegram je od tada salje uz svaki update. Bez
 * konfigurisanog secreta endpoint je ISKLJUCEN (404) — fail-closed, niko ne moze upisivati
 * identifikatore dok operater svjesno ne ukljuci tok.
 *
 * ODGOVORI IDU U TIJELU HTTP ODGOVORA (Bot API "webhook reply": {"method":"sendMessage",...}) —
 * nema odlaznog HTTP poziva, pa nema ni tajmauta ni retry logike prema Telegramu iz ovog toka.
 *
 * Sve osim autentikacione greske vraca 200: Telegram ponavlja isporuku update-a dok ne dobije
 * 200, pa bi ne-200 na nevazeci token znacio beskonacno ponavljanje istog update-a.
 *
 * Ni token ni chat_id se NIKAD ne loguju (AGENTS.md pravilo 7).
 */
final class TelegramWebhookController
{
    public function __construct(private readonly ChannelOptInService $optIn) {}

    public function __invoke(Request $request): JsonResponse
    {
        $secret = trim($this->configString('notifications.channels.telegram.webhook_secret'));

        abort_if($secret === '', 404);

        $provided = (string) $request->header('X-Telegram-Bot-Api-Secret-Token', '');

        abort_unless(hash_equals($secret, $provided), 403);

        $message = $request->input('message');

        if (! is_array($message)) {
            // Druge vrste update-a (edited_message, callback_query, ...) nas ne zanimaju.
            return response()->json([]);
        }

        $chatId = data_get($message, 'chat.id');
        $text = data_get($message, 'text');

        if (! is_scalar($chatId) || ! is_string($text)) {
            return response()->json([]);
        }

        $chatId = (string) $chatId;
        $this->applyPatientLocale(data_get($message, 'from.language_code'));

        if (preg_match('#^/start\s+([A-Za-z0-9_-]{8,64})$#', trim($text), $matches) === 1) {
            return $this->handleStart($chatId, $matches[1]);
        }

        if (trim($text) === '/stop') {
            $this->optIn->revokeOptInByIdentifier(NotificationChannel::Telegram, $chatId);

            return $this->reply($chatId, __('ui.optin_stopped'));
        }

        // /start bez tokena ili bilo koji drugi tekst: objasni da treba link od ordinacije.
        return $this->reply($chatId, __('ui.optin_link_invalid'));
    }

    private function handleStart(string $chatId, string $token): JsonResponse
    {
        $redeemed = $this->optIn->redeem($token);

        if ($redeemed === null || ! $redeemed->allowsChannel(NotificationChannel::Telegram)) {
            return $this->reply($chatId, __('ui.optin_link_invalid'));
        }

        // /start sa vazecim tokenom JESTE opt-in: pacijent je svjesno kliknuo link koji je dobio
        // od svoje ordinacije/portala i pokrenuo razgovor — dokaziv, korisnicki iniciran cin.
        $this->optIn->recordOptIn($redeemed->patient_identity_id, NotificationChannel::Telegram, $chatId);

        return $this->reply($chatId, __('ui.optin_connected'));
    }

    /**
     * Bot API "webhook reply" — sendMessage kao tijelo odgovora, bez odlaznog poziva.
     */
    private function reply(string $chatId, string $text): JsonResponse
    {
        return response()->json([
            'method' => 'sendMessage',
            'chat_id' => $chatId,
            'text' => $text,
        ]);
    }

    /**
     * Odgovor pacijentu na njegovom jeziku kad je poznat (Telegram salje IETF language_code
     * korisnikove aplikacije), inace 'bs'. Ovdje nema SetUiLocale-a — webhook nije web ruta.
     */
    private function applyPatientLocale(mixed $languageCode): void
    {
        if (! is_string($languageCode)) {
            return;
        }

        $base = strtolower(explode('-', str_replace('_', '-', trim($languageCode)))[0]);

        if (in_array($base, UiLocale::values(), true)) {
            app()->setLocale($base);
        }
    }

    private function configString(string $key): string
    {
        $value = config($key);

        return is_string($value) ? $value : '';
    }
}
