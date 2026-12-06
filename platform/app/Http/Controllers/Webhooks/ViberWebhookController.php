<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Domain\Notifications\OptIn\ChannelOptInService;
use App\Enums\NotificationChannel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Viber Business Messages webhook — jedini nacin da nastane `patient_channel_identities` red za
 * Viber: `receiver` na chatapi.viber.com/pa/* je subscriber ID koji postoji tek kad pacijent sam
 * otvori razgovor (deep-link viber://pa?chatURI=...&context=<token> — `context` stigne u
 * conversation_started eventu; vidi ChannelOptInService).
 *
 * AUTENTIKACIJA: `X-Viber-Content-Signature` = HMAC-SHA256(hex) sirovog tijela zahtjeva sa
 * VIBER_AUTH_TOKEN kao kljucem — isti token kojim ViberChannel salje poruke. Bez konfigurisanog
 * tokena endpoint je ISKLJUCEN (404), fail-closed. Verifikacija ide preko hash_equals (isti
 * obrazac kao PaymentCallbackController) i PRIJE ijedne izmjene stanja.
 *
 * ZASTO DVOSTEPENI OPT-IN (za razliku od Telegrama): conversation_started znaci "pacijent je
 * otvorio razgovor", NE "pretplacen je" — a Viber dozvoljava slanje poruka samo pretplacenim
 * korisnicima. Zato: conversation_started sa subscribed=false upisuje identifikator BEZ opt-ina
 * (isSendable() false), a tek `subscribed` event (pacijent pritisnuo "Prati") daje opt_in_at.
 * conversation_started sa subscribed=true (vec pretplacen) daje opt-in odmah.
 *
 * Eventi se biraju pri registraciji webhooka (set_webhook, operativni korak u
 * docs/operations/NOTIFICATIONS-SETUP.md): webhook (validacioni ping), conversation_started,
 * subscribed, unsubscribed. Sve ostalo se ignorise sa 200 — Viber iskljuci webhook koji
 * uporno vraca ne-200.
 *
 * Ni token ni subscriber ID se NIKAD ne loguju (AGENTS.md pravilo 7).
 */
final class ViberWebhookController
{
    public function __construct(private readonly ChannelOptInService $optIn) {}

    public function __invoke(Request $request): JsonResponse
    {
        $authToken = trim($this->configString('notifications.channels.viber.auth_token'));

        abort_if($authToken === '', 404);

        $computed = hash_hmac('sha256', $request->getContent(), $authToken);
        $provided = strtolower(trim((string) $request->header('X-Viber-Content-Signature', '')));

        abort_unless($provided !== '' && hash_equals($computed, $provided), 403);

        $event = $request->input('event');

        return match ($event) {
            'conversation_started' => $this->handleConversationStarted($request),
            'subscribed' => $this->handleSubscribed($request),
            'unsubscribed' => $this->handleUnsubscribed($request),
            // 'webhook' je validacioni ping pri set_webhook registraciji; ostalo nas ne zanima.
            default => response()->json(['status' => 0]),
        };
    }

    private function handleConversationStarted(Request $request): JsonResponse
    {
        $subscriberId = data_get($request->input('user'), 'id');
        $context = $request->input('context');

        if (! is_string($subscriberId) || trim($subscriberId) === '' || ! is_string($context)) {
            return response()->json(['status' => 0]);
        }

        $redeemed = $this->optIn->redeem($context);

        if ($redeemed === null || ! $redeemed->allowsChannel(NotificationChannel::Viber)) {
            return $this->welcome(__('ui.optin_link_invalid'));
        }

        if ($request->boolean('subscribed')) {
            $this->optIn->recordOptIn($redeemed->patient_identity_id, NotificationChannel::Viber, $subscriberId);

            return $this->welcome(__('ui.optin_connected'));
        }

        // Identifikator je vezan za pacijenta, ali opt-in stize tek kroz `subscribed` event.
        $this->optIn->recordIdentity($redeemed->patient_identity_id, NotificationChannel::Viber, $subscriberId);

        return $this->welcome(__('ui.optin_viber_subscribe_prompt'));
    }

    private function handleSubscribed(Request $request): JsonResponse
    {
        $subscriberId = data_get($request->input('user'), 'id');

        if (is_string($subscriberId) && trim($subscriberId) !== '') {
            $this->optIn->grantOptInByIdentifier(NotificationChannel::Viber, $subscriberId);
        }

        return response()->json(['status' => 0]);
    }

    private function handleUnsubscribed(Request $request): JsonResponse
    {
        // unsubscribed event nosi top-level `user_id`, ne `user.id` (Viber API asimetrija).
        $subscriberId = $request->input('user_id');

        if (is_string($subscriberId) && trim($subscriberId) !== '') {
            $this->optIn->revokeOptInByIdentifier(NotificationChannel::Viber, $subscriberId);
        }

        return response()->json(['status' => 0]);
    }

    /**
     * Odgovor na conversation_started moze nositi dobrodoslicu — poruka se prikaze u razgovoru
     * bez odlaznog HTTP poziva (isti princip kao Telegram webhook reply). `sender.name` je
     * obavezan i mora odgovarati odobrenom imenu naloga; bez njega samo status.
     */
    private function welcome(string $text): JsonResponse
    {
        $senderName = trim($this->configString('notifications.channels.viber.sender_name'));

        if ($senderName === '') {
            return response()->json(['status' => 0]);
        }

        return response()->json([
            'status' => 0,
            'sender' => ['name' => $senderName],
            'type' => 'text',
            'text' => $text,
        ]);
    }

    private function configString(string $key): string
    {
        $value = config($key);

        return is_string($value) ? $value : '';
    }
}
