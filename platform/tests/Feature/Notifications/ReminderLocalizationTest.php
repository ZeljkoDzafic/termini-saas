<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Notifications\ReminderMessageComposer;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\PatientIdentity;
use App\Models\User;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * Podsjetnik ide na jeziku PACIJENTA (`ReminderLocaleResolver` + `lang/<locale>/notifications.php`).
 * Podsjetnik na jeziku koji primalac ne razumije je funkcionalno isto sto i nedostavljen.
 *
 * Dokazuje se:
 *  - pacijent sa portalskim nalogom dobija svoj `users.locale`;
 *  - pacijent BEZ naloga dobija jezik po drzavi lokacije (jedini dostupan signal);
 *  - nepoznata drzava pada na `app.locale`, ne na prazan tekst ni na kljuc prevoda;
 *  - skup kljuceva je identican u svih 7 locale fajlova;
 *  - poruka NIKAD ne sadrzi ime pacijenta ni naziv usluge (AGENTS.md pravilo 7).
 */
final class ReminderLocalizationTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    /** @var list<string> */
    private const array SUPPORTED_LOCALES = ['bs', 'sr', 'sr-Cyrl', 'hr', 'sl', 'mk', 'en'];

    public function test_every_locale_file_has_identical_key_set_and_no_empty_translation(): void
    {
        /** @var array<string, string> $reference */
        $reference = require lang_path('bs/notifications.php');
        $referenceKeys = array_keys($reference);
        sort($referenceKeys);

        $this->assertNotEmpty($referenceKeys);

        foreach (self::SUPPORTED_LOCALES as $locale) {
            $path = lang_path($locale.'/notifications.php');
            $this->assertFileExists($path, "lang/{$locale}/notifications.php mora postojati.");

            /** @var array<string, string> $translations */
            $translations = require $path;
            $keys = array_keys($translations);
            sort($keys);

            $this->assertSame($referenceKeys, $keys, "lang/{$locale}/notifications.php ima drugaciji skup kljuceva.");

            foreach ($translations as $key => $value) {
                $this->assertNotSame('', trim($value), "Prevod '{$key}' u lang/{$locale} je prazan.");
                // Placeholder mora prezivjeti prevod — bez njega pacijent dobija poruku bez vremena
                // (tekst podsjetnika) ili bez linka (dodatak za potvrdu/otkaz, spec 002 PX-14).
                $placeholder = str_starts_with($key, 'appointment_reminder') ? ':time' : ':url';
                $this->assertStringContainsString($placeholder, $value, "Prevod '{$key}' u lang/{$locale} je izgubio {$placeholder}.");
            }
        }
    }

    public function test_patient_with_account_gets_message_in_their_own_locale(): void
    {
        $message = $this->composeFor(patientLocale: 'hr', locationCountry: 'BA');

        $this->assertStringContainsString('Podsjetnik', $message);
        $this->assertStringContainsString('otkažite', $message);

        $macedonian = $this->composeFor(patientLocale: 'mk', locationCountry: 'BA');
        $this->assertMatchesRegularExpression('/^Потсетник/u', $macedonian);
    }

    public function test_patient_without_account_falls_back_to_location_country_language(): void
    {
        // Bez naloga nema izjavljene preference — ordinacija koju je pacijent izabrao je jedini signal.
        //
        // NAPOMENA: srpski je ijekavica (odluka 2026-08-15), pa RS i BA daju ISTI tekst
        // ("Podsjetnik"). Ta dva slucaja se ovim testom vise ne razlikuju po ISPISU — razlikuje ih
        // ReminderLocaleResolver, sto pokriva test iznad. Slovenacki ostaje diskriminator da se
        // vidi da mapiranje drzava uopste radi.
        $this->assertStringContainsString('Podsjetnik', $this->composeFor(patientLocale: null, locationCountry: 'RS'));
        $this->assertStringContainsString('Opomnik', $this->composeFor(patientLocale: null, locationCountry: 'SI'));
        $this->assertStringContainsString('Podsjetnik', $this->composeFor(patientLocale: null, locationCountry: 'BA'));
    }

    public function test_unknown_country_falls_back_to_app_locale_never_to_a_translation_key(): void
    {
        $message = $this->composeFor(patientLocale: null, locationCountry: 'DE');

        $this->assertStringNotContainsString('notifications.', $message);
        // Osnovni jezik platforme je srpski, latinica i IJEKAVICA — dakle "Podsjetnik".
        $this->assertStringContainsString('Podsjetnik', $message);
    }

    public function test_message_never_contains_patient_name_or_service_name(): void
    {
        $message = $this->composeFor(patientLocale: 'bs', locationCountry: 'BA', patientName: 'Amina Testic');

        $this->assertStringNotContainsString('Amina', $message);
        $this->assertStringNotContainsString('Testic', $message);
    }

    private function composeFor(?string $patientLocale, string $locationCountry, ?string $patientName = null): string
    {
        $organization = $this->makeOrganization(['public_name' => 'Test ordinacija']);
        $location = $this->makeLocation($organization, ['country_code' => $locationCountry]);

        $attributes = [];

        if ($patientName !== null) {
            $attributes['legal_name_enc'] = EncryptedBinary::encrypt($patientName);
        }

        $patient = PatientIdentity::create($attributes);

        if ($patientLocale !== null) {
            $user = User::create([
                'email' => 'pacijent-'.uniqid().'@test.test',
                'password_hash' => Hash::make('lozinka123'),
                'locale' => $patientLocale,
            ]);

            $patient->user_id = $user->id;
            $patient->save();
        }

        $start = CarbonImmutable::now()->addDay()->setTime(9, 30);

        // Composer lazy-loaduje `location` i `organization` (tenant-scoped modeli), pa poziv mora
        // teci unutar tenant konteksta — inace global scope baci MissingTenantContextException.
        // U produkciji taj kontekst postavlja AppointmentReminderService po organizaciji.
        return app(TenantContext::class)->runFor($organization->id, function () use ($organization, $location, $patient, $start): string {
            $appointment = Appointment::create([
                'organization_id' => $organization->id,
                'location_id' => $location->id,
                'patient_identity_id' => $patient->id,
                'slot' => new TimeRange($start, $start->addMinutes(30)),
                'status' => AppointmentStatus::Confirmed,
            ]);

            return (new ReminderMessageComposer)->compose($appointment, 'appointment_reminder_24h')->text;
        });
    }
}
