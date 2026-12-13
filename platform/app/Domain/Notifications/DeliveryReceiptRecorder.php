<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Models\NotificationLog;
use App\Support\Tenancy\CrossTenantAccess;
use App\Support\Tenancy\RunsInTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * Upisuje izvjestaj o dostavi (delivery receipt) koji provajder salje asinhrono, nakon sto je
 * poruka vec prihvacena.
 *
 * ZASTO POSTOJI: `status='sent'` znaci samo "provajder je primio zahtjev". SMS na ugasen telefon,
 * blokiran Telegram bot ili broj koji vise ne postoji — sve to danas izgleda kao uspjeh, pa
 * ordinacija misli da je pacijent obavijesten a nije. Ovo je jedina tacka koja tu razliku upisuje.
 *
 * NIKAD ne mijenja `status` unazad iz `failed` u nesto blaze: ako je slanje vec zabiljezeno kao
 * neuspjeh, zakasnjeli "delivered" izvjestaj za istu poruku je kontradikcija koju treba vidjeti u
 * logu, ne tiho prepisati.
 *
 * Log NIKAD ne nosi broj primaoca ni tekst poruke (AGENTS.md pravilo 7) — samo kanal i ishod.
 */
final class DeliveryReceiptRecorder
{
    /**
     * Ishodi koje razlikujemo. Provajderi imaju svaki svoju terminologiju — mapiranje u ovaj
     * skup radi adapter (npr. App\Http\Controllers\Webhooks\InfobipDeliveryReportController).
     */
    public const string DELIVERED = 'delivered';

    public const string UNDELIVERED = 'undelivered';

    /**
     * @param  string  $providerMessageId  identifikator koji je provajder vratio pri slanju
     * @return bool je li red pronadjen i azuriran
     */
    public function record(string $providerMessageId, string $outcome, ?string $reasonCode = null): bool
    {
        $identifier = trim($providerMessageId);

        if ($identifier === '') {
            return false;
        }

        // `notification_log` je pod RLS-om (migracija 000307), a izvjestaj stize bez biznisa: trazenje po identifikatoru ide kao platforma.
        // withoutTenantScope: izvjestaj stize iz vanjskog sistema, bez sesije i bez tenant
        // konteksta. Granicu ovdje cuva to sto je provider_message_id neprobojan identifikator
        // koji je izdao sam provajder — webhook ne moze "pogoditi" tudji red, a i da pogodi,
        // jedino sto moze je promijeniti status isporuke, nikad sadrzaj ni primaoca.
        /** @var NotificationLog|null $log */
        $log = CrossTenantAccess::asPlatformAdmin(static fn (): ?NotificationLog => NotificationLog::withoutTenantScope()
            ->where('provider_message_id', $identifier)
            ->first());

        if ($log === null) {
            $this->note('unknown_provider_message_id', null, $outcome);

            return false;
        }

        if ($log->status === 'failed') {
            // Slanje je vec zabiljezeno kao neuspjeh — zakasnjeli izvjestaj se ne prepisuje.
            $this->note('receipt_after_failure_ignored', $log->channel->value, $outcome);

            return false;
        }

        if ($outcome === self::DELIVERED) {
            $log->status = 'delivered';
            $log->delivered_at = CarbonImmutable::now();
        } else {
            $log->status = 'undelivered';
            // `error` nosi SAMO sifru/klasu razloga od provajdera — nikad slobodan tekst poruke,
            // koji zna sadrzavati broj telefona (isti razlog kao u AppointmentReminderService).
            $log->error = $reasonCode;
        }

        // Izmjena ide u kontekstu biznisa tog reda: sistemski (platformski) kontekst ostaje samo za trazenje po identifikatoru provajdera.
        RunsInTenant::run($log->organization_id, static fn (): bool => $log->save());
        $this->note('receipt_recorded', $log->channel->value, $outcome);

        return true;
    }

    private function note(string $result, ?string $channel, string $outcome): void
    {
        Log::info('notifications.delivery_receipt', array_filter([
            'result' => $result,
            'channel' => $channel,
            'outcome' => $outcome,
        ], static fn (?string $value): bool => $value !== null));
    }
}
