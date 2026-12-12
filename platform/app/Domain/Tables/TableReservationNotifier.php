<?php

declare(strict_types=1);

namespace App\Domain\Tables;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Mail\TableReservationMail;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\PatientIdentity;
use App\Models\TableReservation;
use App\Models\TableWaitlistEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

/**
 * Obavijesti uz rezervaciju stola (spec 006). E-mail je zadani kanal (transakciona poruka o rezervaciji); SMS i messaging kanali idu
 * postojecim podsjetnicima (AppointmentReminderService + kaskada, samo uz dokaziv opt-in za OTT kanale). Tekst je neutralan:
 * vrijeme, broj gostiju, lokal i potpisan link; nikad napomena gosta ni kontakt. Poziva se u tenant kontekstu.
 */
final class TableReservationNotifier
{
    /**
     * @return bool da li je poruka poslana (false = nema adrese ili rezervacija vise nije aktuelna)
     */
    public function send(Appointment $appointment, string $kind): bool
    {
        $reservation = TableReservation::query()->whereKey($appointment->id)->first();
        $start = $appointment->slot->start;

        if (! $reservation instanceof TableReservation || $start === null || $start->isPast()) {
            return false;
        }

        $email = $this->emailFor($reservation, $appointment);

        if ($email === null) {
            return false;
        }

        $location = Location::query()->with('organization')->find($appointment->location_id);

        if (! $location instanceof Location) {
            return false;
        }

        $local = CarbonImmutable::instance($start)->setTimezone($location->timezone);
        $local = $local->locale($reservation->language) instanceof CarbonImmutable ? $local->locale($reservation->language) : $local;

        Mail::to($email)->locale($reservation->language)->send(new TableReservationMail(
            kind: $kind,
            practice: $location->organization->public_name ?? $location->name,
            address: implode(', ', array_filter([$location->street, $location->city])),
            time: $local->translatedFormat('l, d.m.Y. H:i'),
            party: $reservation->party_size,
            manageUrl: TableReservationLinks::manageUrl($appointment),
            locale: $reservation->language,
        ));

        $reservation->forceFill($kind === TableReservationMail::REMINDER ? ['reminder_sent_at' => CarbonImmutable::now()] : ['confirmation_sent_at' => CarbonImmutable::now()])->save();

        return true;
    }

    /**
     * Obavijest sa liste cekanja: oslobodilo se mjesto, link vodi na stranicu rezervacije (bez automatske rezervacije, D12).
     */
    public function sendWaitlist(TableWaitlistEntry $entry, Location $location): bool
    {
        $email = EncryptedBinary::decrypt($entry->guest_email_enc);

        if ($email === null || $email === '') {
            return false;
        }

        $day = CarbonImmutable::parse(Row::str($entry->desired_date), $location->timezone);
        $day = $day->locale($entry->language) instanceof CarbonImmutable ? $day->locale($entry->language) : $day;
        $url = TableReservationLinks::bookUrl($location);

        Mail::to($email)->locale($entry->language)->send(new TableReservationMail(
            kind: TableReservationMail::WAITLIST,
            practice: $location->organization->public_name ?? $location->name,
            address: implode(', ', array_filter([$location->street, $location->city])),
            time: $day->translatedFormat('l, d.m.Y.'),
            party: $entry->party_size,
            manageUrl: $url !== null ? $url.'?'.http_build_query(['datum' => substr(Row::str($entry->desired_date), 0, 10), 'osoba' => $entry->party_size]) : null,
            locale: $entry->language,
        ));

        return true;
    }

    private function emailFor(TableReservation $reservation, Appointment $appointment): ?string
    {
        $email = EncryptedBinary::decrypt($reservation->guest_email_enc);

        if ($email !== null && $email !== '') {
            return $email;
        }

        $userId = $appointment->patient_identity_id !== null ? PatientIdentity::query()->find($appointment->patient_identity_id)?->user_id : null;
        $user = $userId !== null ? User::query()->find($userId) : null;

        return $user instanceof User && is_string($user->email) && $user->email !== '' ? $user->email : null;
    }
}
