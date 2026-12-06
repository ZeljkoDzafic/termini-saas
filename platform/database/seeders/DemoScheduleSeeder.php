<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Scheduling\AppointmentLifecycleService;
use App\Domain\Scheduling\BookingService;
use App\Domain\Scheduling\IndirectBookingService;
use App\Domain\Scheduling\SlotNoLongerAvailableException;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Models\PracticeRelationship;
use App\Models\ProviderEngagement;
use App\Models\Service;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * OPCIONI demo termini za kalendar (spec 002): sinteticki pacijenti i termini za danas i
 * narednih 5 radnih dana u demo ordinaciji iz DemoSeeder-a.
 *
 *     php artisan db:seed --class=DemoSeeder
 *     php artisan db:seed --class=DemoScheduleSeeder
 *
 * Odvojeno od DemoSeeder-a namjerno: DemoSeeder pravi SAMO podatke organizacije (njegova tacka 3).
 * Ovdje postoje pacijenti, pa:
 *
 *  1. SVI PODACI SU SINTETICKI (Ustav §7, AGENTS.md pravilo 10) — izmisljena imena, bez kontakta,
 *     bez ijednog klinickog zapisa (nema anamneze, kartona ni triage_summary).
 *  2. U produkciji odbija da radi BEZ IZUZETKA (nema prekidaca kao kod DemoSeeder-a).
 *  3. Termini idu kroz BookingService/IndirectBookingService, kao i stvarni — demo nikad ne
 *     upisuje termin mimo rezervacije resursa (Ustav §5).
 *  4. `appointments` ima FORCE ROW LEVEL SECURITY: svaki upis je u transakciji koja prvo postavi
 *     `dentalhub.organization_id` (isto sto radi ResolveTenant za HTTP zahtjev).
 *  5. Idempotentan na nivou cijelog seta: ako demo ordinacija vec ima buduce termine, ne radi nista.
 */
class DemoScheduleSeeder extends Seeder
{
    /** @var list<string> */
    private const array PATIENTS = [
        'Amar Hadzic', 'Lejla Begic', 'Nikola Petrovic', 'Sara Kovac',
        'Emir Mehic', 'Ivana Maric', 'Dino Softic', 'Ajla Delic',
    ];

    /**
     * Dnevni obrazac po stomatologu: [vrijeme, indeks usluge (direktne), indeks pacijenta].
     *
     * @var list<list<array{0: string, 1: int, 2: int}>>
     */
    private const array DAY_PLAN = [
        [['08:00', 0, 0], ['08:30', 1, 1], ['09:30', 2, 2], ['11:00', 0, 3], ['13:00', 1, 4], ['14:30', 0, 5]],
        [['09:00', 2, 6], ['10:00', 0, 7], ['10:30', 1, 0], ['12:00', 0, 1], ['14:00', 2, 2]],
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command->error('DemoScheduleSeeder ne radi u produkciji (sinteticki pacijenti).');

            return;
        }

        $organization = Organization::query()->where('legal_name', 'Demo Osmijeh d.o.o.')->first();

        if (! $organization instanceof Organization) {
            $this->command->error('Prvo pokreni DemoSeeder (demo ordinacija ne postoji).');

            return;
        }

        app(TenantContext::class)->runFor($organization->id, fn () => $this->seed($organization));

        app(AuditLogger::class)->flush();
    }

    private function seed(Organization $organization): void
    {
        $location = Location::query()->where('public_slug', 'demo-ordinacija-osmijeh')->first();

        if (! $location instanceof Location) {
            $this->command->error('Demo lokacija ne postoji — pokreni DemoSeeder.');

            return;
        }

        $tz = $location->timezone;
        $today = CarbonImmutable::now($tz)->startOfDay();

        if ($this->inTenantTransaction($organization, fn (): bool => Appointment::query()->whereRaw('lower(slot) >= ?', [$today->utc()])->exists())) {
            $this->command->info('Demo ordinacija vec ima buduce termine — preskacem.');

            return;
        }

        $patients = $this->patients($organization);
        $engagements = ProviderEngagement::query()->where('location_id', $location->id)->orderBy('starts_on')->orderBy('id')->get()->values();
        $direct = Service::query()->where('booking_mode', 'direct')->orderBy('name')->get()->values();
        $indirect = Service::query()->where('booking_mode', 'indirect')->first();

        if ($engagements->isEmpty() || $direct->isEmpty()) {
            $this->command->error('Demo ordinacija nema stomatologe ili usluge — pokreni ponovo DemoSeeder.');

            return;
        }

        $booked = 0;
        $day = $today;

        for ($workday = 0; $workday < 6; $day = $day->addDay()) {
            if ($day->dayOfWeek === CarbonImmutable::SUNDAY) {
                continue;
            }

            foreach ($engagements as $e => $engagement) {
                foreach (self::DAY_PLAN[$e % count(self::DAY_PLAN)] as [$time, $serviceIndex, $patientIndex]) {
                    $service = $direct->get($serviceIndex % $direct->count());

                    if (! $service instanceof Service) {
                        continue;
                    }

                    $start = CarbonImmutable::parse($day->toDateString().' '.$time, $tz);
                    $patient = $patients[($patientIndex + $workday) % count($patients)];

                    $booked += $this->book($organization, $service, $location, $engagement, $start, $patient) ? 1 : 0;
                }
            }

            $workday++;
        }

        if ($indirect instanceof Service) {
            foreach ([['09:30', 3], ['12:30', 5]] as [$time, $patientIndex]) {
                $start = CarbonImmutable::parse($today->addDay()->toDateString().' '.$time, $tz);
                $this->inTenantTransaction($organization, fn () => app(IndirectBookingService::class)->request(
                    $indirect, $location, $start, $start->addMinutes($indirect->duration_min), $patients[$patientIndex]->id, null, 'public_web',
                ));
            }
        }

        $this->command->info(sprintf('Demo termini: %d zakazanih + 2 zahtjeva na cekanju.', $booked));
    }

    private function book(Organization $organization, Service $service, Location $location, ProviderEngagement $engagement, CarbonImmutable $start, PatientIdentity $patient): bool
    {
        try {
            $appointment = $this->inTenantTransaction($organization, fn (): Appointment => app(BookingService::class)->confirm(
                $service, $location, $engagement, $start, $start->addMinutes($service->duration_min), $patient->id,
            ));
        } catch (SlotNoLongerAvailableException) {
            return false;
        }

        // Prosli termini danasnjeg dana su vec obavljeni; onaj koji upravo traje je "u toku".
        $now = CarbonImmutable::now();
        $end = $start->addMinutes($service->duration_min);
        $lifecycle = app(AppointmentLifecycleService::class);

        $this->inTenantTransaction($organization, function () use ($appointment, $lifecycle, $now, $start, $end): void {
            if ($end->lessThanOrEqualTo($now)) {
                $lifecycle->start($appointment);
                $lifecycle->complete($appointment);
            } elseif ($start->lessThanOrEqualTo($now)) {
                $lifecycle->start($appointment);
            } elseif ($start->diffInMinutes($now, true) <= 20) {
                $lifecycle->checkIn($appointment);
            }
        });

        return true;
    }

    /**
     * @return list<PatientIdentity>
     */
    private function patients(Organization $organization): array
    {
        $patients = [];

        foreach (self::PATIENTS as $name) {
            $patient = PatientIdentity::create(['legal_name_enc' => EncryptedBinary::encrypt($name)]);

            PracticeRelationship::create([
                'organization_id' => $organization->id,
                'patient_identity_id' => $patient->id,
                'status' => 'active',
            ]);

            $patients[] = $patient;
        }

        return $patients;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function inTenantTransaction(Organization $organization, callable $callback): mixed
    {
        return DB::transaction(function () use ($organization, $callback): mixed {
            app(SetsPostgresTenantVariable::class)->set($organization->id);

            return $callback();
        });
    }
}
