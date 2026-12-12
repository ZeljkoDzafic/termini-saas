<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Domain\Billing\Plans\EntitlementService;
use App\Enums\AppointmentStatus;
use App\Enums\NotificationChannel;
use App\Models\Appointment;
use App\Models\AppointmentAttendee;
use App\Models\NotificationLog;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

/**
 * T306 + T1204: podsjetnik se salje SMS-om i email-om prije termina (WhatsApp opcion po
 * config/scheduling.php), a slanje se evidentira u `notification_log` SAMO metapodacima —
 * kanal, template_key, status, referenca pacijenta — NIKAD sadrzaj poruke, anamneza ili opis
 * simptoma (AGENTS.md pravilo 7). Sam tekst poruke sastavlja ReminderChannel implementacija i
 * on nikad ne dolazi u ovu klasu ni u bazu.
 *
 * Poziva se po organizaciji (TenantContext mora biti postavljen — BelongsToTenant scope na
 * Appointment i NotificationLog to i garantuje) iz komande `appointments:send-reminders`.
 *
 * Deduplikacija: tabela notification_log NEMA appointment_id kolonu (migracija
 * 0001_01_01_000010), pa je kljuc deduplikacije (pacijent, kanal, template_key) unutar
 * reminder prozora — podsjetnik za termin koji pocinje u S moze nastati samo u [S - prozor, S),
 * pa postojeci red istog pacijenta/kanala/templatea sa created_at >= S - prozor znaci "vec
 * podsjeceno". Posljedica: dva termina ISTOG pacijenta u istom prozoru dobijaju jedan podsjetnik
 * (svjesno prihvaceno — sprjecava spam); tacna per-termin deduplikacija trazi appointment_id
 * kolonu, tj. novu migraciju, sto je van dosega ovog taska.
 *
 * Kad je bindovana messaging kaskada (App\Domain\Notifications\CascadingReminderChannel), "kanal" u
 * tom kljucu nije jedan kanal nego cijeli redoslijed kaskade — vidi deduplicationChannels().
 */
final class AppointmentReminderService
{
    private readonly ReminderChannel $channel;

    public function __construct(?ReminderChannel $channel = null)
    {
        // Fallback dok bind ReminderChannel -> NullReminderChannel ne postoji u
        // AppServiceProvider (fajl je van dosega ovog taska): container za opcion parametar
        // bez binda proslijedi null, pa se ovdje pada na Null implementaciju — isti efekat
        // kao FiscalizationAdapter bind, samo bez izmjene providera.
        $this->channel = $channel ?? new NullReminderChannel;
    }

    /**
     * Nadje potvrdjene termine unutar prozora i za svaki upise po jedan notification_log red
     * po kanalu (sms + email obavezno, whatsapp po podesavanju). Idempotentno po pozivu —
     * ponovljeni poziv unutar istog prozora ne duplira zapise.
     *
     * @return list<NotificationLog> zapisi upisani u OVOM pozivu (bez preskocenih duplikata)
     */
    public function sendDueReminders(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();

        // config() vraca mixed po Laravel-ovom stubu; tipove garantuje config/scheduling.php
        // (env() cast na int/bool tamo) — isti @var obrazac kao TriageRules::classify().
        /** @var int $windowMinutes */
        $windowMinutes = config('scheduling.reminders.window_minutes', 1440);
        /** @var string $templateKey */
        $templateKey = config('scheduling.reminders.template_key', 'appointment_reminder_24h');
        /** @var bool $whatsappEnabled */
        $whatsappEnabled = config('scheduling.reminders.whatsapp_enabled', false);

        // FR-008: sms i email su obavezni kanali, whatsapp opcion — namjerno nije moguce
        // konfiguracijom iskljuciti sms/email.
        $channels = [NotificationChannel::Sms, NotificationChannel::Email];
        if ($whatsappEnabled) {
            $channels[] = NotificationChannel::Whatsapp;
        }

        $written = [];

        foreach ($this->dueForReminder($now, $windowMinutes) as $appointment) {
            foreach ($this->recipients($appointment) as $recipient) {
                foreach ($channels as $channel) {
                    $log = $this->remindOnce($recipient, $channel, $templateKey, $windowMinutes);

                    if ($log !== null) {
                        $written[] = $log;
                    }
                }
            }
        }

        return $written;
    }

    /**
     * Potvrdjeni termini ciji pocetak pada unutar [$now, $now + $windowMinutes) — kandidati za
     * podsjetnik. Termini bez pacijenta (npr. interne blokade) se preskacu jer nema koga
     * podsjetiti. Filtrira se u SQL-u po lower(slot), ne u PHP-u, da upit ostane jeftin i na
     * velikom kalendaru; tenant scope (BelongsToTenant) dodaje organization_id.
     *
     * @return Collection<int, Appointment>
     */
    public function dueForReminder(CarbonImmutable $now, int $windowMinutes): Collection
    {
        return Appointment::query()
            ->where('status', AppointmentStatus::Confirmed->value)
            // Grupni termin (sesija) nema jednog klijenta, ali ima aktivne polaznike koje treba podsjetiti.
            ->where(fn ($query) => $query
                ->whereNotNull('patient_identity_id')
                ->orWhereHas('attendees', fn ($attendees) => $attendees->where('status', AppointmentAttendee::BOOKED)))
            ->whereRaw('lower(slot) >= ?', [$now->toIso8601String()])
            ->whereRaw('lower(slot) < ?', [$now->addMinutes($windowMinutes)->toIso8601String()])
            ->get();
    }

    /**
     * Primaoci podsjetnika za termin: sam termin (jedan klijent) ili, za grupnu sesiju, po jedna kopija termina u memoriji
     * za svakog aktivnog polaznika (`patient_identity_id` polaznika; nikad se ne cuva). Kanal i sastavljac poruke citaju
     * samo klijenta i vrijeme termina, pa rade nepromijenjeno.
     *
     * @return list<Appointment>
     */
    private function recipients(Appointment $appointment): array
    {
        if ($appointment->patient_identity_id !== null) {
            return [$appointment];
        }

        $recipients = [];

        foreach ($appointment->attendees()->where('status', AppointmentAttendee::BOOKED)->orderBy('created_at')->get() as $attendee) {
            $copy = $appointment->replicate();
            $copy->id = $appointment->id;
            $copy->exists = true;
            $copy->patient_identity_id = $attendee->patient_identity_id;
            $recipients[] = $copy;
        }

        return $recipients;
    }

    /**
     * Upise jedan notification_log red za (termin, kanal) i posalje kroz ReminderChannel;
     * vraca null ako je podsjetnik za taj kljuc vec evidentiran (deduplikacija — vidi klasni
     * komentar). U red idu ISKLJUCIVO metapodaci: nikakav slobodan tekst ne ulazi ni u jedno
     * polje, ukljucujuci `error` (klasa izuzetka, nikad message — poruka izuzetka provajdera
     * moze sadrzavati broj telefona ili dio sadrzaja).
     */
    private function remindOnce(
        Appointment $appointment,
        NotificationChannel $channel,
        string $templateKey,
        int $windowMinutes,
    ): ?NotificationLog {
        $start = $appointment->slot->start;

        if ($start === null || $appointment->patient_identity_id === null) {
            return null;
        }

        // P2-03: kanal mora biti u planu biznisa i stati u mjesecnu kvotu poruka (e-mail nije ogranicen).
        // Preskocen podsjetnik ne pravi red u dnevniku, pa se ne broji ni kao poslan.
        if (! app(EntitlementService::class)->allowsReminder($appointment->organization_id, $channel)) {
            return null;
        }

        $alreadyReminded = NotificationLog::query()
            ->where('patient_identity_id', $appointment->patient_identity_id)
            ->whereIn('channel', $this->deduplicationChannels($channel))
            ->where('template_key', $templateKey)
            ->where('created_at', '>=', $start->subMinutes($windowMinutes)->toIso8601String())
            ->exists();

        if ($alreadyReminded) {
            return null;
        }

        $log = NotificationLog::create([
            'organization_id' => $appointment->organization_id,
            'patient_identity_id' => $appointment->patient_identity_id,
            'channel' => $channel,
            'template_key' => $templateKey,
            'status' => 'queued',
        ]);

        try {
            $reference = $this->channel->dispatch($appointment, $channel, $templateKey);

            $log->status = 'sent';
            $log->provider_message_id = $reference->providerMessageId;
            $log->sent_at = $reference->sentAt;

            // Kaskadno slanje (App\Domain\Notifications\ChannelCascade): zatrazen je jedan kanal, a
            // uspio je onaj koji je prvi prosao — u notification_log mora ici kanal koji je STVARNO
            // isporucio poruku, inace evidencija tvrdi da je SMS poslat kad je poslata Telegram
            // poruka. Jednokanalne implementacije vracaju null i red ostaje na zatrazenom kanalu.
            if ($reference->deliveredChannel !== null) {
                $log->channel = $reference->deliveredChannel;
            }
        } catch (Throwable $failure) {
            $log->status = 'failed';
            $log->error = $failure::class;
        }

        $log->save();

        return $log;
    }

    /**
     * Kanali koji za deduplikaciju vaze kao ISTA poruka. Bez kaskade to je samo zatrazeni kanal.
     * Sa kaskadom (config/notifications.php) zatrazeni `sms` moze biti isporucen kao `telegram`, pa
     * bi provjera samo po `sms` red iz prvog pokretanja promasila i pacijent bi dobio DRUGU poruku
     * pri sljedecem pokretanju komande — zato zahtjev za trigger kanalom kaskade dedupliramo protiv
     * cijelog redoslijeda kaskade.
     *
     * Citanje ide kroz config, ne kroz Notifications klase: ovaj servis ne smije zavisiti od
     * messaging domena (kaskada je opcion bind, ne obavezan dio Scheduling-a).
     *
     * @return list<string>
     */
    private function deduplicationChannels(NotificationChannel $channel): array
    {
        // config() vraca mixed po Laravel-ovom stubu — provjera tipa umjesto casta, jer pogresno
        // tipizirana konfiguracija ovdje smije samo suziti deduplikaciju na zatrazeni kanal
        // (staro ponasanje), nikad srusiti slanje podsjetnika.
        $triggers = config('notifications.cascade.trigger_channels', []);

        if (! is_array($triggers) || ! in_array($channel->value, $triggers, true)) {
            return [$channel->value];
        }

        $order = config('notifications.cascade.order', []);
        $channels = [$channel->value];

        foreach (is_array($order) ? $order : [] as $candidate) {
            // Samo vrijednosti koje `notification_log.channel` CHECK constraint uopste dozvoljava —
            // nepoznat kljuc u configu ne smije usloviti upit (db/schema.sql sekcija 10).
            if (is_string($candidate) && in_array($candidate, NotificationChannel::values(), true)) {
                $channels[] = $candidate;
            }
        }

        return array_values(array_unique($channels));
    }
}
