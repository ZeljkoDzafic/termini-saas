<?php

declare(strict_types=1);

namespace App\Domain\CalendarSync;

use App\Domain\OnlineMeetings\MeetingLinkResolver;
use App\Models\Appointment;
use Carbon\CarbonImmutable;

/**
 * Gradi ICS (RFC 5545) feed termina jednog pruzaoca. Zajednicki za potpisani feed (stari URL-ovi) i
 * feed iza tokena. MINIMIZACIJA: vrijeme, naziv usluge (javni cjenovnik), naziv lokacije i, za online
 * uslugu, link sastanka — NIKAD ime klijenta, telefon ni drugi identifikator.
 */
final class ProviderIcsBuilder
{
    public function __construct(private readonly MeetingLinkResolver $meetings) {}

    /**
     * @param  list<Appointment>  $appointments
     */
    public function build(array $appointments, string $calendarName = 'NađiTermin'): string
    {
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//NadjiTermin//Calendar Feed//BS',
            'CALSCALE:GREGORIAN',
            'X-WR-CALNAME:'.$this->escape($calendarName),
        ];

        $stamp = CarbonImmutable::now()->utc()->format('Ymd\THis\Z');

        foreach ($appointments as $appointment) {
            $start = $appointment->slot->start;
            $end = $appointment->slot->end;

            if ($start === null || $end === null) {
                continue;
            }

            $summary = 'Termin';

            if ($appointment->service !== null) {
                $summary .= ' — '.$appointment->service->name;
            }

            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:appointment-'.$appointment->id.'@nadjitermin.com';
            $lines[] = 'DTSTAMP:'.$stamp;
            $lines[] = 'DTSTART:'.$start->utc()->format('Ymd\THis\Z');
            $lines[] = 'DTEND:'.$end->utc()->format('Ymd\THis\Z');
            $lines[] = 'SUMMARY:'.$this->escape($summary);

            if ($appointment->location !== null) {
                $lines[] = 'LOCATION:'.$this->escape($appointment->location->name);
            }

            $meeting = $this->meetings->urlFor($appointment);

            if ($meeting !== null) {
                $lines[] = 'URL:'.$meeting;
            }

            $lines[] = 'END:VEVENT';
        }

        $lines[] = 'END:VCALENDAR';

        // RFC 5545: CRLF izmedju linija. Folding dugih linija se preskace (kratki sadrzaji).
        return implode("\r\n", $lines)."\r\n";
    }

    private function escape(string $value): string
    {
        return str_replace(
            ['\\', ';', ',', "\n"],
            ['\\\\', '\\;', '\\,', '\\n'],
            str_replace("\r\n", "\n", $value),
        );
    }
}
