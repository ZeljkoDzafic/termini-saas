<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Domain\Notifications\Exceptions\AllChannelsFailedException;
use App\Domain\Scheduling\NullReminderChannel;
use App\Domain\Scheduling\ReminderChannel;
use App\Domain\Scheduling\ReminderDispatchReference;
use App\Enums\NotificationChannel;
use App\Models\Appointment;

/**
 * Adapter koji messaging kaskadu izlaze kao App\Domain\Scheduling\ReminderChannel — jedina tacka
 * gdje se Notifications i Scheduling domen spajaju. Potpis ReminderChannel-a se NE MIJENJA (koristi
 * ga AppointmentReminderService), pa orkestrator samo zamijeni bind u AppServiceProvider::register():
 *
 *   $this->app->bind(PatientChannelDirectory::class, PatientChannelIdentityDirectory::class);
 *   $this->app->bind(ReminderChannel::class, static fn ($app): ReminderChannel => new CascadingReminderChannel(
 *       $app->make(ChannelCascade::class),
 *       new ReminderMessageComposer,
 *       new NullReminderChannel,
 *   ));
 *
 * BIND MORA BITI KROZ CLOSURE, ne `bind(ReminderChannel::class, CascadingReminderChannel::class)`:
 * `$delegate` je tipiziran kao ReminderChannel, pa bi ga kontejner rijesio kroz taj isti bind i
 * upao u beskonacnu rekurziju. Closure eksplicitno daje NullReminderChannel kao delegata.
 *
 * TRIGGER KANALI — zasto kaskada ne reaguje na svaki zahtjev: AppointmentReminderService trazi
 * slanje po kanalu (sms + email obavezno, whatsapp opcion po config/scheduling.php). Kad bi kaskada
 * odgovarala na SVAKI od tih zahtjeva, pacijent bi za isti termin dobio dvije-tri poruke kroz isti
 * OTT kanal. Zato:
 *
 *  - zahtjev za kanalom iz `notifications.cascade.trigger_channels` (default: samo `sms`) pokrece
 *    CIJELU kaskadu (telegram -> viber -> whatsapp -> sms) i vraca kanal koji je stvarno uspio;
 *  - svaki drugi zahtjev (email, push, whatsapp kad je odvojeno ukljucen) ide na `$delegate`, koji
 *    je po defaultu NullReminderChannel — dakle email podsjetnik OSTAJE nepromijenjen i ne prolazi
 *    kroz messaging kaskadu.
 *
 * `sms` je default trigger jer je to kanal koji AppointmentReminderService uvijek zatrazi (FR-008
 * ga ne dozvoljava iskljuciti), pa je jedina garantovana ulazna tacka.
 *
 * Kanal koji je STVARNO uspio se vraca kroz ReminderDispatchReference::$deliveredChannel —
 * AppointmentReminderService time u notification_log upise `telegram` kad je uspio Telegram, a ne
 * `sms` koji je bio samo zahtjev.
 */
final readonly class CascadingReminderChannel implements ReminderChannel
{
    /**
     * @var list<string>
     */
    public const array DEFAULT_TRIGGER_CHANNELS = ['sms'];

    public function __construct(
        private ChannelCascade $cascade,
        private ReminderMessageComposer $composer,
        private ?ReminderChannel $delegate = null,
    ) {}

    /**
     * @throws AllChannelsFailedException nijedan messaging kanal nije uspio — namjerno izuzetak, da
     *                                    AppointmentReminderService upise status='failed' umjesto da
     *                                    tiho evidentira poslat podsjetnik
     */
    public function dispatch(Appointment $appointment, NotificationChannel $channel, string $templateKey): ReminderDispatchReference
    {
        if (! in_array($channel->value, $this->triggerChannels(), true)) {
            return $this->delegate()->dispatch($appointment, $channel, $templateKey);
        }

        // NIJEDAN kanal nije ni konfigurisan -> to je stanje OKRUZENJA (lokalni razvoj, CI, ili
        // produkcija prije nego se ugovori prvi provajder), ne neuspjela isporuka. Razlika je
        // vazna: kad kanal POSTOJI a poruka ne prodje, notification_log mora reci `failed` i to
        // treba nekoga probuditi; kad kanala uopste nema, `failed` bi bio sum koji svako
        // pokretanje komande upisuje u bazu. U tom slucaju posao preuzima delegat
        // (NullReminderChannel), isto ponasanje kao prije uvodjenja kaskade.
        if (! $this->cascade->hasAnyUsableChannel()) {
            return $this->delegate()->dispatch($appointment, $channel, $templateKey);
        }

        $patient = $appointment->patientIdentity;

        if ($patient === null) {
            throw AllChannelsFailedException::withoutRecipient();
        }

        $result = $this->cascade->dispatch($patient, $this->composer->compose($appointment, $templateKey));

        return new ReminderDispatchReference(
            providerMessageId: $result->reference->providerMessageId,
            sentAt: $result->reference->sentAt,
            deliveredChannel: $result->channel,
        );
    }

    /**
     * @return list<string>
     */
    private function triggerChannels(): array
    {
        return NotificationConfig::stringList('notifications.cascade.trigger_channels', self::DEFAULT_TRIGGER_CHANNELS);
    }

    private function delegate(): ReminderChannel
    {
        return $this->delegate ?? new NullReminderChannel;
    }
}
