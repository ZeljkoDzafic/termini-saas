<?php

declare(strict_types=1);

namespace App\Domain\Messaging;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Notifications\NotificationConfig;
use App\Domain\Notifications\OutboundMessage;
use App\Domain\Notifications\ReminderLocaleResolver;
use App\Models\Appointment;
use App\Models\Message;
use App\Models\MessageThread;
use App\Models\Organization;
use App\Models\PatientIdentity;
use Carbon\CarbonImmutable;
use Illuminate\Routing\UrlGenerator;
use InvalidArgumentException;

/**
 * Prepiska klijent <-> biznis uz termin. Tekst poruke se cuva sifrovan i NIKAD ne ide kroz SMS/OTT
 * kanal: klijentu stize samo obavijest sa potpisanim linkom na stranicu razgovora (kanali koje je
 * klijent odobrio, kaskada kao za podsjetnike). Klijent odgovara na toj stranici, bez prijave.
 */
final class MessageThreadService
{
    public const string TEMPLATE = 'thread_message';

    public const int MAX_LENGTH = 2000;

    /** Link na razgovor vazi 30 dana od zadnje obavijesti. */
    private const int LINK_DAYS = 30;

    public function __construct(
        private readonly ClientMessageSender $sender,
        private readonly UrlGenerator $urls,
        private readonly ReminderLocaleResolver $locales,
    ) {}

    /** Razgovor vezan za termin (jedan po terminu). */
    public function forAppointment(Appointment $appointment, ?string $subject = null): MessageThread
    {
        if ($appointment->patient_identity_id === null) {
            throw new InvalidArgumentException('Termin nema klijenta.');
        }

        $existing = MessageThread::query()->where('appointment_id', $appointment->id)->first();

        if ($existing instanceof MessageThread) {
            return $existing;
        }

        return MessageThread::create([
            'organization_id' => $appointment->organization_id,
            'patient_identity_id' => $appointment->patient_identity_id,
            'appointment_id' => $appointment->id,
            'subject' => $subject,
            'status' => 'open',
        ]);
    }

    /** Odgovor osoblja; vraca poruku (notified = da li je klijent obavijesten o njoj). */
    public function staffReply(MessageThread $thread, string $body, ?string $userId): Message
    {
        $body = $this->clean($body);
        $message = $this->store($thread, 'out', $body, $userId);

        if (! $thread->isOpen()) {
            $thread->forceFill(['status' => 'open'])->save();
        }

        $message->forceFill(['notified' => $this->notify($thread)])->save();

        return $message;
    }

    /** Poruka klijenta sa stranice razgovora. */
    public function clientReply(MessageThread $thread, string $body): Message
    {
        if (! $thread->isOpen()) {
            throw new InvalidArgumentException('Razgovor je zatvoren.');
        }

        return $this->store($thread, 'in', $this->clean($body), null);
    }

    public function close(MessageThread $thread): void
    {
        $thread->forceFill(['status' => 'closed'])->save();
    }

    /** Osoblje je pročitalo dolazne poruke. */
    public function markRead(MessageThread $thread): void
    {
        Message::query()->where('thread_id', $thread->id)->where('direction', 'in')->whereNull('read_at')->update(['read_at' => now()]);
    }

    public function link(MessageThread $thread): string
    {
        return $this->urls->temporarySignedRoute('thread.show', CarbonImmutable::now()->addDays(self::LINK_DAYS), [
            'organization' => $thread->organization_id,
            'thread' => $thread->id,
        ]);
    }

    private function store(MessageThread $thread, string $direction, string $body, ?string $userId): Message
    {
        $message = Message::create([
            'organization_id' => $thread->organization_id,
            'thread_id' => $thread->id,
            'direction' => $direction,
            'body_enc' => EncryptedBinary::encrypt($body),
            'author_user_id' => $userId,
        ]);
        $thread->forceFill(['last_message_at' => now()])->save();

        return $message;
    }

    private function clean(string $body): string
    {
        $body = trim($body);

        if ($body === '' || mb_strlen($body) > self::MAX_LENGTH) {
            throw new InvalidArgumentException('Poruka mora imati 1-'.self::MAX_LENGTH.' znakova.');
        }

        return $body;
    }

    private function notify(MessageThread $thread): bool
    {
        $patient = PatientIdentity::query()->with('user')->find($thread->patient_identity_id);
        $organization = Organization::query()->find($thread->organization_id);

        if (! $patient instanceof PatientIdentity || ! $organization instanceof Organization) {
            return false;
        }

        $locale = $this->locales->resolveFor($patient, $organization->country_code);
        $name = trim((string) ($organization->public_name ?? $organization->legal_name));
        $url = $this->link($thread);
        $text = trans('growth.messaging.notify', ['practice' => $name, 'url' => $url], $locale);
        $text = is_string($text) && ! str_starts_with($text, 'growth.') ? $text : trans('growth.messaging.notify', ['practice' => $name, 'url' => $url], NotificationConfig::string('app.locale', 'bs'));

        return $this->sender->send($thread->organization_id, $patient, new OutboundMessage(self::TEMPLATE, (string) $text, [$name, $url]), self::TEMPLATE);
    }
}
