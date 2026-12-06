<?php

declare(strict_types=1);

namespace Tests\Feature\Scheduling;

use App\Enums\AppointmentStatus;
use App\Enums\NotificationChannel;
use App\Models\Appointment;
use App\Models\NotificationLog;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * T306 (SMS/email podsjetnici za termine) + T1204 (notification_log bez sadrzaja poruke).
 * Komanda `appointments:send-reminders` je idempotentna, salje sms + email (whatsapp opcion po
 * config/scheduling.php) i u notification_log upisuje ISKLJUCIVO metapodatke — nikad tekst
 * poruke, anamnezu ni opis simptoma (AGENTS.md pravilo 7).
 */
final class AppointmentReminderTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    /**
     * Kolone tabele notification_log (migracija 0001_01_01_000010) — jedini dozvoljeni
     * atributi na snimljenom redu; svaka nova kolona mora proci T1204 provjeru "bez sadrzaja".
     *
     * @var list<string>
     */
    /**
     * `delivered_at` je dodat migracijom 0001_01_01_000019 (izvjestaji o dostavi) i propusten
     * ovdje, pa je ovaj test pucao od tada. Smije biti na listi: to je vremenska oznaka kad je
     * provajder potvrdio isporuku — nosi NULA sadrzaja poruke, sto je jedino sto pravilo T1204
     * zabranjuje (bez ovoga se ne zna je li podsjetnik uopste stigao pacijentu).
     */
    private const array ALLOWED_COLUMNS = [
        'id', 'organization_id', 'patient_identity_id', 'channel', 'template_key',
        'status', 'provider_message_id', 'sent_at', 'delivered_at', 'error', 'created_at',
    ];

    public function test_confirmed_appointment_in_window_gets_sms_and_email_log_entries(): void
    {
        [$organization, $patient] = $this->makeTenantWithPatient();
        $this->makeConfirmedAppointment($organization, $patient, CarbonImmutable::now()->addHours(2));

        $this->artisanCommand('appointments:send-reminders')->assertSuccessful();

        $logs = NotificationLog::query()->where('patient_identity_id', $patient->id)->get();

        $this->assertCount(2, $logs, 'Potvrdjen termin unutar prozora mora dobiti tacno sms + email zapis.');
        $this->assertEqualsCanonicalizing(
            [NotificationChannel::Sms, NotificationChannel::Email],
            $logs->pluck('channel')->all(),
        );

        foreach ($logs as $log) {
            $this->assertSame($organization->id, $log->organization_id);
            $this->assertSame($patient->id, $log->patient_identity_id);
            $this->assertSame('appointment_reminder_24h', $log->template_key);
            $this->assertSame('sent', $log->status);
            $this->assertNotNull($log->provider_message_id);
            $this->assertNotNull($log->sent_at);
            $this->assertNull($log->error);
        }
    }

    public function test_whatsapp_channel_is_added_only_when_enabled_in_config(): void
    {
        config(['scheduling.reminders.whatsapp_enabled' => true]);

        [$organization, $patient] = $this->makeTenantWithPatient();
        $this->makeConfirmedAppointment($organization, $patient, CarbonImmutable::now()->addHours(2));

        $this->artisanCommand('appointments:send-reminders')->assertSuccessful();

        $channels = NotificationLog::query()
            ->where('patient_identity_id', $patient->id)
            ->get()
            ->pluck('channel')
            ->all();

        $this->assertEqualsCanonicalizing(
            [NotificationChannel::Sms, NotificationChannel::Email, NotificationChannel::Whatsapp],
            $channels,
            'Sa ukljucenim flagom whatsapp je treci kanal, pored obaveznih sms + email.',
        );
    }

    public function test_appointment_outside_window_gets_no_log_entries(): void
    {
        [$organization, $patient] = $this->makeTenantWithPatient();
        // Prozor je 24h (config default) — termin za 48h jos nije due.
        $this->makeConfirmedAppointment($organization, $patient, CarbonImmutable::now()->addHours(48));

        $this->artisanCommand('appointments:send-reminders')->assertSuccessful();

        $this->assertSame(
            0,
            NotificationLog::query()->where('patient_identity_id', $patient->id)->count(),
            'Termin van prozora ne smije dobiti podsjetnik.',
        );
    }

    public function test_cancelled_appointment_gets_no_log_entries(): void
    {
        [$organization, $patient] = $this->makeTenantWithPatient();
        $this->makeConfirmedAppointment(
            $organization,
            $patient,
            CarbonImmutable::now()->addHours(2),
            AppointmentStatus::Cancelled,
        );

        $this->artisanCommand('appointments:send-reminders')->assertSuccessful();

        $this->assertSame(
            0,
            NotificationLog::query()->where('patient_identity_id', $patient->id)->count(),
            'Otkazan termin ne smije dobiti podsjetnik.',
        );
    }

    public function test_second_run_does_not_duplicate_log_entries(): void
    {
        [$organization, $patient] = $this->makeTenantWithPatient();
        $this->makeConfirmedAppointment($organization, $patient, CarbonImmutable::now()->addHours(2));

        $this->artisanCommand('appointments:send-reminders')->assertSuccessful();
        $this->artisanCommand('appointments:send-reminders')->assertSuccessful();

        $this->assertSame(
            2,
            NotificationLog::query()->where('patient_identity_id', $patient->id)->count(),
            'Komanda mora biti idempotentna — isti termin + template + kanal se ne upisuje dvaput.',
        );
    }

    /**
     * T1204 acceptance: nijedno polje notification_log zapisa ne sadrzi slobodan tekst poruke
     * ni anamnezu — cak i kad termin nosi trijazni sazetak sa opisom simptoma, taj tekst ne
     * smije procuriti ni u jedan atribut snimljenog reda.
     */
    public function test_no_notification_log_field_contains_message_content_or_anamnesis(): void
    {
        [$organization, $patient] = $this->makeTenantWithPatient();

        $anamnesis = 'Pacijent prijavljuje jak bol i otok u donjoj vilici vec tri dana';
        $this->makeConfirmedAppointment(
            $organization,
            $patient,
            CarbonImmutable::now()->addHours(2),
            attributes: ['triage_summary' => ['free_text' => $anamnesis]],
        );

        $this->artisanCommand('appointments:send-reminders')->assertSuccessful();

        $logs = NotificationLog::query()->where('patient_identity_id', $patient->id)->get();
        $this->assertCount(2, $logs);

        $forbiddenFragments = ['bol', 'otok', 'vilic', 'prijavljuje', 'Postovani', 'Poštovani', $anamnesis];

        foreach ($logs as $log) {
            $attributes = $log->getAttributes();

            foreach ($attributes as $column => $value) {
                $this->assertContains(
                    $column,
                    self::ALLOWED_COLUMNS,
                    sprintf('Neocekivana kolona "%s" na notification_log redu — provjeri T1204 pravilo.', $column),
                );

                if (! is_string($value)) {
                    continue;
                }

                foreach ($forbiddenFragments as $fragment) {
                    $this->assertStringNotContainsStringIgnoringCase(
                        $fragment,
                        $value,
                        sprintf('Kolona "%s" ne smije sadrzavati slobodan tekst poruke/anamneze.', $column),
                    );
                }
            }

            // Strogi oblik meta polja: template_key je slug identifikator sablona, ne recenica.
            $this->assertMatchesRegularExpression('/^[a-z0-9_]+$/', $log->template_key);
            $this->assertContains($log->status, ['queued', 'sent', 'failed']);
            $this->assertContains($log->channel->value, NotificationChannel::values());
            $this->assertNotNull($log->provider_message_id);
            $this->assertMatchesRegularExpression('/^local-[0-9a-f-]{36}$/', $log->provider_message_id);
            $this->assertNull($log->error);
        }
    }

    /**
     * Ustav §3: podsjetnici tenanta A se upisuju pod organization_id tenanta A — pod tudjim
     * tenant kontekstom se ne vide niti nastaju.
     */
    public function test_reminder_logs_are_tenant_isolated(): void
    {
        [$organizationA, $patientA] = $this->makeTenantWithPatient();
        $this->makeConfirmedAppointment($organizationA, $patientA, CarbonImmutable::now()->addHours(2));

        [$organizationB, $patientB] = $this->makeTenantWithPatient();
        $this->makeConfirmedAppointment($organizationB, $patientB, CarbonImmutable::now()->addHours(2));

        $this->artisanCommand('appointments:send-reminders')->assertSuccessful();

        $tenantContext = app(TenantContext::class);

        $tenantContext->runFor($organizationA->id, function () use ($organizationA, $patientA, $patientB): void {
            $logs = NotificationLog::query()->whereIn('patient_identity_id', [$patientA->id, $patientB->id])->get();

            $this->assertCount(2, $logs, 'Pod kontekstom tenanta A vide se samo A-ova 2 zapisa.');
            $this->assertSame([$organizationA->id], $logs->pluck('organization_id')->unique()->values()->all());
            $this->assertSame([$patientA->id], $logs->pluck('patient_identity_id')->unique()->values()->all());
        });

        $tenantContext->runFor($organizationB->id, function () use ($organizationB, $patientB): void {
            $logs = NotificationLog::query()->where('patient_identity_id', $patientB->id)->get();

            $this->assertCount(2, $logs);
            $this->assertSame([$organizationB->id], $logs->pluck('organization_id')->unique()->values()->all());
        });
    }

    /**
     * Zajednicki minimum: organizacija + globalni identitet pacijenta, tenant kontekst
     * postavljen na tu organizaciju (isti obrazac kao CancellationAndWaitlistTest).
     *
     * @return array{0: Organization, 1: PatientIdentity}
     */
    private function makeTenantWithPatient(): array
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $patient = PatientIdentity::create([]);

        return [$organization, $patient];
    }

    /**
     * Direktno kreiranje termina (isti obrazac kao BookingConcurrencyTest) — puni booking tok
     * (BookingService::confirm + resursi) je vec pokriven u CancellationAndWaitlistTest i ovdje
     * bi samo dodao boilerplate koji ne testira nista novo za podsjetnike.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function makeConfirmedAppointment(
        Organization $organization,
        PatientIdentity $patient,
        CarbonImmutable $start,
        AppointmentStatus $status = AppointmentStatus::Confirmed,
        array $attributes = [],
    ): Appointment {
        $location = $this->makeLocation($organization);

        return Appointment::create([
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'patient_identity_id' => $patient->id,
            'slot' => new TimeRange($start, $start->addMinutes(30)),
            'status' => $status,
            ...$attributes,
        ]);
    }
}
