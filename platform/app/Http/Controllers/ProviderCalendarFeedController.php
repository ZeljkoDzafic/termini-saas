<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\CalendarSync\ProviderIcsBuilder;
use App\Support\Tenancy\CrossTenantAccess;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Provider;
use App\Models\ProviderEngagement;
use App\Support\Tenancy\RunsInTenant;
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

    public function __construct(private readonly ProviderIcsBuilder $builder) {}

    public function __invoke(string $providerId): Response
    {
        /** @var Provider $provider */
        $provider = Provider::query()->findOrFail($providerId);

        $from = CarbonImmutable::now()->subDays(self::DAYS_BACK);
        $to = CarbonImmutable::now()->addDays(self::DAYS_AHEAD);

        // Provider je GLOBALNI entitet koji radi u vise biznisa, a feed je njegov licni kalendar preko svih angazmana — nema sesije ni tenant konteksta (kalendarski
        // klijent). Pristup ogranicava potpis URL-a vezan za provider ID, a sadrzaj je minimizovan (bez ijednog podatka klijenta). `appointments`, `locations` i
        // `services` su pod RLS-om: umjesto jednog cross-tenant upita feed ide biznis po biznis (angazmani providera), svaki u svom kontekstu.
        /** @var list<string> $organizationIds */
        $organizationIds = CrossTenantAccess::asPlatformAdmin(static fn (): array => ProviderEngagement::withoutTenantScope()->where('provider_id', $provider->id)->distinct()->pluck('organization_id')->all());

        /** @var list<Appointment> $appointments */
        $appointments = [];

        foreach ($organizationIds as $organizationId) {
            $rows = RunsInTenant::run($organizationId, static fn (): array => Appointment::withoutTenantScope()
                ->with([
                    // Eager-constraint callback prima Relation objekat (ne Builder) — poziv se prosljedjuje na builder kroz __call (larastan to modelira).
                    'location' => static function (Relation $query): void {
                        $query->withoutGlobalScope('tenant');
                    },
                    'service' => static function (Relation $query): void {
                        $query->withoutGlobalScope('tenant');
                    },
                ])
                ->where('organization_id', $organizationId)
                ->where('provider_id', $provider->id)
                ->where('status', AppointmentStatus::Confirmed)
                ->whereRaw('lower(slot) >= ?', [$from->toIso8601String()])
                ->whereRaw('lower(slot) < ?', [$to->toIso8601String()])
                ->orderByRaw('lower(slot)')
                ->get()
                ->all());

            array_push($appointments, ...$rows);
        }

        usort($appointments, static fn (Appointment $x, Appointment $y): int => $x->slot->start <=> $y->slot->start);

        return response($this->builder->build($appointments), 200, [
            'Content-Type' => 'text/calendar; charset=UTF-8',
            // Feed je personalizovan po provideru — ne smije zavrsiti u dijeljenom kesu.
            'Cache-Control' => 'private, max-age=300',
        ]);
    }
}
