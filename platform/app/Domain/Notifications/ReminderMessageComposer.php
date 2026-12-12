<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Domain\Notifications\Marketing\MarketingOptOutLink;
use App\Domain\OnlineMeetings\MeetingLinkResolver;
use App\Domain\Scheduling\PatientResponseService;
use App\Domain\Scheduling\PostVisitService;
use App\Domain\Scheduling\RecallInviteService;
use App\Domain\Tables\TableReservationLinks;
use App\Models\Appointment;
use App\Models\PracticeNotice;
use App\Models\TableReservation;

/**
 * Sastavlja tekst podsjetnika iz termina + `template_key`. Jedina klasa koja uopste zna tekst
 * poruke — i on nikad ne izlazi odavde nigdje osim u MessagingChannel::send() (nikad u
 * notification_log, nikad u log, nikad u izuzetak; AGENTS.md pravilo 7, isti zahtjev koji stoji u
 * ReminderChannel interfejsu).
 *
 * STO PORUKA NE SADRZI, i to namjerno: ime pacijenta, opis simptoma, trijazni sazetak, naziv
 * usluge/procedure. SMS/OTT poruka je vidljiva na zakljucanom ekranu i moze je procitati bilo ko sa
 * telefonom u ruci — podsjetnik zato nosi samo vrijeme (i naziv ordinacije, koji je javan podatak
 * iz direktorijuma).
 *
 * Vrijeme se formatira u vremenskoj zoni LOKACIJE, ne servera ni pacijenta: termin je fizicki
 * dogadjaj u ordinaciji (isti princip kao Availability domen).
 */
final readonly class ReminderMessageComposer
{
    public function __construct(private ReminderLocaleResolver $localeResolver = new ReminderLocaleResolver) {}

    public function compose(Appointment $appointment, string $templateKey): OutboundMessage
    {
        $start = $appointment->slot->start;

        // Relacija se dohvata u varijablu i null se provjerava eksplicitno, umjesto
        // `$appointment->location?->timezone ?? ...`: `??` koristi isset() semantiku, a Eloquent
        // __isset nad NEUCITANOM relacijom vraca false — sa `->` unutar `??` lazy load se nikad ne bi
        // izvrsio i podsjetnik bi tiho pao na serversku zonu za svaki termin bez eager-loadovane
        // lokacije. Vrijeme u pogresnoj zoni je propusten termin, ne kozmeticka greska.
        $location = $appointment->location;
        $timezone = $location === null
            ? NotificationConfig::string('app.timezone', 'UTC')
            : $location->timezone;
        $practice = $appointment->organization?->public_name;

        $formattedStart = $start?->setTimezone($timezone)->format('d.m.Y. u H:i') ?? '';

        // Spec 002 PX-20: poziv na kontrolu nije podsjetnik za termin — nosi samo ordinaciju i link
        // na njen javni profil (zakazivanje), nikad datum zadnje posjete ni ono sto je radjeno.
        if ($templateKey === RecallInviteService::TEMPLATE) {
            return $this->recallInvite($appointment, $practice);
        }

        if ($templateKey === PostVisitService::TEMPLATE) {
            return $this->postVisit($appointment, $practice);
        }

        if (str_starts_with($templateKey, PracticeNoticeService::TEMPLATE.':')) {
            return $this->practiceNotice($appointment, $practice, substr($templateKey, strlen(PracticeNoticeService::TEMPLATE) + 1));
        }

        // Jezik PACIJENTA, ne servera: podsjetnik na jeziku koji primalac ne razumije je isto sto
        // i nedostavljen podsjetnik. Prevodi su u lang/*/notifications.php (odvojeno od ui.php jer
        // ovo nije tekst interfejsa nego sadrzaj koji izlazi kroz treceg procesora).
        $locale = $this->localeResolver->resolve($appointment);
        $hasPractice = $practice !== null && trim($practice) !== '';

        // Spec 006: rezervacija stola ima vlastiti neutralan tekst i link za izmjenu/otkaz (ostalo ostaje isto, ukljucujuci sablon kanala).
        $isTable = TableReservation::withoutTenantScope()->whereKey($appointment->id)->exists();
        $textKey = $isTable ? 'tables.reminder' : 'notifications.appointment_reminder';
        $textKey .= $hasPractice ? '_with_practice' : '';
        $prefix = $isTable ? 'tables.' : 'notifications.';

        $text = trans(
            $textKey,
            $hasPractice ? ['time' => $formattedStart, 'practice' => trim((string) $practice)] : ['time' => $formattedStart],
            $locale,
        );

        // trans() vraca sam kljuc kad prevod fali — takav "tekst" bi otisao pacijentu kao
        // "notifications.appointment_reminder". Fail-safe na bosanski umjesto slanja kljuca.
        if (! is_string($text) || str_starts_with($text, $prefix)) {
            $text = trans(
                $textKey,
                $hasPractice ? ['time' => $formattedStart, 'practice' => trim((string) $practice)] : ['time' => $formattedStart],
                'bs',
            );
        }

        /** @var string $text */

        // Spec 002 PX-14: potpisan link za potvrdu/otkaz (rok = pocetak termina). Link ne nosi ime
        // ni uslugu; ko ga otvori vidi samo vrijeme i ordinaciju, isto kao i sama poruka.
        $respondUrl = $isTable ? TableReservationLinks::manageUrl($appointment) : app(PatientResponseService::class)->link($appointment);

        if ($respondUrl !== null) {
            $respond = trans($isTable ? 'tables.reminder_manage' : 'notifications.appointment_respond', ['url' => $respondUrl], $locale);
            $text .= ' '.(is_string($respond) && ! str_starts_with($respond, $prefix) ? $respond : $respondUrl);
        }

        // Online usluga: link video-sastanka uz podsjetnik. Poruka i dalje ne nosi naziv usluge.
        $meetingUrl = app(MeetingLinkResolver::class)->urlFor($appointment);

        if ($meetingUrl !== null) {
            $join = trans('growth.meeting.reminder', ['url' => $meetingUrl], $locale);
            $text .= ' '.(is_string($join) && ! str_starts_with($join, 'growth.') ? $join : $meetingUrl);
        }

        // Pozicioni parametri odobrenog WhatsApp sablona ({{1}} = vrijeme, {{2}} = ordinacija).
        // Redoslijed je dio SABLONA odobrenog kod Mete — ne mijenjati bez novog odobrenja.
        $parameters = [$formattedStart];

        // Sablon sa linkom za potvrdu/otkaz ({{3}}) trazi novo Meta odobrenje, pa se ukljucuje
        // konfiguracijom tek kad je novi sablon odobren. Tada su pozicije fiksne: {{2}} je uvijek
        // ordinacija (ili ime platforme), {{3}} link (nalaz Codex review-a na PR #8).
        $withLink = $respondUrl !== null && NotificationConfig::bool('notifications.channels.whatsapp.template_has_response_link');

        if ($hasPractice) {
            $parameters[] = trim((string) $practice);
        } elseif ($withLink) {
            $parameters[] = NotificationConfig::string('app.name', 'NađiTermin');
        }

        if ($withLink) {
            $parameters[] = (string) $respondUrl;
        }

        return new OutboundMessage(
            templateKey: $templateKey,
            text: $text,
            parameters: $parameters,
        );
    }

    /**
     * Tekst pise vlasnik ordinacije; poruka nosi samo ime ordinacije i taj tekst.
     */
    private function practiceNotice(Appointment $appointment, ?string $practice, string $noticeId): OutboundMessage
    {
        $notice = PracticeNotice::query()->find($noticeId);
        $name = $practice !== null && trim($practice) !== '' ? trim($practice) : NotificationConfig::string('app.name', 'NađiTermin');
        $body = $notice instanceof PracticeNotice ? $notice->body : '';

        return new OutboundMessage(
            templateKey: PracticeNoticeService::TEMPLATE,
            text: $name.': '.$body,
            parameters: [$name, $body],
        );
    }

    private function postVisit(Appointment $appointment, ?string $practice): OutboundMessage
    {
        $locale = $this->localeResolver->resolve($appointment);
        $url = app(PostVisitService::class)->link($appointment);
        $name = $practice !== null && trim($practice) !== '' ? trim($practice) : NotificationConfig::string('app.name', 'NađiTermin');

        $text = trans('notifications.post_visit', ['practice' => $name, 'url' => $url], $locale);

        if (! is_string($text) || str_starts_with($text, 'notifications.')) {
            $text = trans('notifications.post_visit', ['practice' => $name, 'url' => $url], 'bs');
        }

        return new OutboundMessage(
            templateKey: PostVisitService::TEMPLATE,
            text: is_string($text) ? $text : $url,
            parameters: [$name, $url],
        );
    }

    private function recallInvite(Appointment $appointment, ?string $practice): OutboundMessage
    {
        $locale = $this->localeResolver->resolve($appointment);
        $slug = $appointment->location?->public_slug;
        $url = $slug !== null && $slug !== '' ? route('public.practice-profile', ['slug' => $slug]) : url('/');
        $name = $practice !== null && trim($practice) !== '' ? trim($practice) : NotificationConfig::string('app.name', 'NađiTermin');

        $text = trans('notifications.recall_invite', ['practice' => $name, 'url' => $url], $locale);

        if (! is_string($text) || str_starts_with($text, 'notifications.')) {
            $text = trans('notifications.recall_invite', ['practice' => $name, 'url' => $url], 'bs');
        }

        // Marketinska poruka: nosi link za odjavu (potpisan, POST opoziva pristanak).
        $optout = $appointment->patient_identity_id !== null
            ? MarketingOptOutLink::url($appointment->organization_id, $appointment->patient_identity_id)
            : null;
        $body = is_string($text) ? $text : $url;

        if ($optout !== null) {
            $body .= ' '.MarketingOptOutLink::line($appointment->organization_id, $appointment->patient_identity_id ?? '', $locale);
        }

        // WhatsApp: odobreni sablon ima samo {{1}} (biznis) i {{2}} (link) i nema reda za odjavu; izmjena sablona bi
        // trazila novo odobrenje Mete. Zato {{2}} nosi potpisanu stranicu sa odjavom (i linkom za zakazivanje).
        return new OutboundMessage(
            templateKey: RecallInviteService::TEMPLATE,
            text: $body,
            parameters: [$name, $optout ?? $url],
        );
    }
}
