<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Domain\Notifications\DeliveryReceiptRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Infobip delivery report (DLR) webhook — zatvara razliku izmedju "provajder je primio zahtjev"
 * i "pacijent je poruku dobio". Bez ovoga `notification_log.status='sent'` znaci samo ono prvo,
 * pa SMS na ugasen telefon izgleda kao uspjeh.
 *
 * REGISTRACIJA: Infobip salje DLR na URL koji se zada pri slanju poruke (`notifyUrl`) ili
 * podesi u portalu. Operativni korak je u docs/operations/NOTIFICATIONS-SETUP.md.
 *
 * AUTENTIKACIJA: deljena tajna u zaglavlju `X-Callback-Secret` (Infobip dozvoljava proizvoljna
 * `callbackData`/zaglavlja pri slanju). Bez konfigurisane tajne endpoint je ISKLJUCEN (404) —
 * isti fail-closed obrazac kao Telegram/Viber webhookovi. Poredjenje ide kroz hash_equals.
 *
 * OBLIK TIJELA (Infobip SMS DLR): {"results":[{"messageId":"...","status":{"groupName":"DELIVERED",
 * "name":"DELIVERED_TO_HANDSET"},"error":{"name":"NO_ERROR"}}, ...]} — jedan poziv nosi VISE
 * izvjestaja, pa se svi obradjuju u petlji.
 *
 * Uvijek vraca 200 osim na autentikacionu gresku: Infobip ponavlja isporuku dok ne dobije 2xx,
 * pa bi ne-200 na nepoznat messageId znacilo beskonacno ponavljanje istog izvjestaja.
 */
final class InfobipDeliveryReportController
{
    /**
     * Infobip grupise statuse u `groupName`. Samo DELIVERED znaci stvarnu isporuku; PENDING i
     * ostalo se ignorise (poruka je jos u prolazu), a EXPIRED/REJECTED/UNDELIVERABLE su neuspjeh.
     */
    private const string GROUP_DELIVERED = 'DELIVERED';

    private const string GROUP_PENDING = 'PENDING';

    public function __construct(private readonly DeliveryReceiptRecorder $recorder) {}

    public function __invoke(Request $request): JsonResponse
    {
        $secret = trim($this->configString('notifications.channels.sms.callback_secret'));

        abort_if($secret === '', 404);

        $provided = (string) $request->header('X-Callback-Secret', '');

        abort_unless($provided !== '' && hash_equals($secret, $provided), 403);

        $results = $request->input('results');

        if (! is_array($results)) {
            return response()->json(['accepted' => 0]);
        }

        $accepted = 0;

        foreach ($results as $result) {
            if (! is_array($result)) {
                continue;
            }

            $messageId = $result['messageId'] ?? null;
            $groupName = data_get($result, 'status.groupName');

            if (! is_string($messageId) || ! is_string($groupName)) {
                continue;
            }

            $group = strtoupper(trim($groupName));

            if ($group === self::GROUP_PENDING) {
                // Poruka je jos u prolazu — nije ni uspjeh ni neuspjeh, ne dira se red.
                continue;
            }

            $outcome = $group === self::GROUP_DELIVERED
                ? DeliveryReceiptRecorder::DELIVERED
                : DeliveryReceiptRecorder::UNDELIVERED;

            // Sifra razloga, nikad slobodan tekst: Infobip `error.description` zna sadrzavati
            // broj primaoca, a `notification_log.error` ne smije nositi licni podatak.
            $reasonCode = data_get($result, 'error.name');

            if ($this->recorder->record($messageId, $outcome, is_string($reasonCode) ? $reasonCode : null)) {
                $accepted++;
            }
        }

        return response()->json(['accepted' => $accepted]);
    }

    private function configString(string $key): string
    {
        $value = config($key);

        return is_string($value) ? $value : '';
    }
}
