<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Provider;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Response;

/**
 * ICS kalendarski feed po provideru (docs/product/MOBILE-STRATEGY.md Faza 1): zubar jednom
 * doda URL u Google/Apple/Outlook kalendar i potvrdjeni termini mu se pojavljuju u alatu koji
 * vec koristi — bez OAuth verifikacije aplikacije i bez two-way sync konflikata.
 *
 * AUTENTIKACIJA: Laravel `signed` middleware — stabilan potpisan URL (bez isteka; pretplata u
 * kalendaru mora zivjeti mjesecima). Potpis vezuje provider ID, pa se URL ne moze "presloziti"
 * na tudji kalendar. Opoziv pojedinacnog URL-a ne postoji (samo rotacija APP_KEY) — svjesna
 * v1 granica, zabiljezena u komandi `calendar:feed-link`.
 *
 * MINIMIZACIJA (feed zivi na serverima Googlea/Apple-a — tretira se kao da je JAVAN):
 * salje se SAMO vrijeme, naziv usluge (javno objavljen cjenovnik, ne dijagnoza) i naziv
 * lokacije. NIKAD ime pacijenta, inicijali, telefon ni bilo koji identifikator — dokazano
 * testom ProviderCalendarFeedTest::test_feed_never_contains_patient_identifiers.
 */
final class ProviderCalendarFeedController
{
    /**
     * Prozor: 7 dana unazad (pomjeren/otkazan juceranji termin i dalje vidljiv) + 90 unaprijed.
     */
    private const int DAYS_BACK = 7;

    private const int DAYS_AHEAD = 90;

    public function __invoke(string $providerId): Response
    {
        /** @var Provider $provider */
        $provider = Provider::query()->findOrFail($providerId);

        $from = CarbonImmutable::now()->subDays(self::DAYS_BACK);
        $to = CarbonImmutable::now()->addDays(self::DAYS_AHEAD);

        // withoutTenantScope (i na eager-load relacijama): provider je GLOBALNI entitet koji radi
        // u vise ordinacija, a feed je njegov licni kalendar preko svih angazmana — nema sesije
        // ni tenant konteksta (kalendarski klijent). Pristup ogranicava potpis URL-a vezan za
        // provider ID, a sadrzaj je minimizovan (bez ijednog podatka pacijenta) — isti obrazac
        // kao PublicProfileService za javne cross-tenant upite.
        /** @var list<Appointment> $appointments */
        $appointments = Appointment::withoutTenantScope()
            ->with([
                // Eager-constraint callback prima Relation objekat (ne Builder) — poziv se
                // prosljedjuje na builder kroz __call (larastan to modelira).
                'location' => static function (Relation $query): void {
                    $query->withoutGlobalScope('tenant');
                },
                'service' => static function (Relation $query): void {
                    $query->withoutGlobalScope('tenant');
                },
            ])
            ->where('provider_id', $provider->id)
            ->where('status', AppointmentStatus::Confirmed)
            ->whereRaw('lower(slot) >= ?', [$from->toIso8601String()])
            ->whereRaw('lower(slot) < ?', [$to->toIso8601String()])
            ->orderByRaw('lower(slot)')
            ->get()
            ->all();

        return response($this->buildCalendar($appointments), 200, [
            'Content-Type' => 'text/calendar; charset=UTF-8',
            // Feed je personalizovan po provideru — ne smije zavrsiti u dijeljenom kesu.
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    /**
     * @param  list<Appointment>  $appointments
     */
    private function buildCalendar(array $appointments): string
    {
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//DentalHub//Calendar Feed//BS',
            'CALSCALE:GREGORIAN',
            'X-WR-CALNAME:DentalHub termini',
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
            $lines[] = 'UID:appointment-'.$appointment->id.'@dentalhub';
            $lines[] = 'DTSTAMP:'.$stamp;
            $lines[] = 'DTSTART:'.$start->utc()->format('Ymd\THis\Z');
            $lines[] = 'DTEND:'.$end->utc()->format('Ymd\THis\Z');
            $lines[] = 'SUMMARY:'.$this->escape($summary);

            if ($appointment->location !== null) {
                $lines[] = 'LOCATION:'.$this->escape($appointment->location->name);
            }

            $lines[] = 'END:VEVENT';
        }

        $lines[] = 'END:VCALENDAR';

        // RFC 5545: CRLF izmedju linija. Folding dugih linija se preskace — nasi sadrzaji su
        // kratki (naziv usluge/lokacije), a vecina klijenata toleriše duze linije.
        return implode("\r\n", $lines)."\r\n";
    }

    /**
     * RFC 5545 escaping za TEXT vrijednosti (zarez, tacka-zarez, backslash, novi red).
     */
    private function escape(string $value): string
    {
        return str_replace(
            ['\\', ';', ',', "\n"],
            ['\\\\', '\\;', '\\,', '\\n'],
            str_replace("\r\n", "\n", $value),
        );
    }
}
