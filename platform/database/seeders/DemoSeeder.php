<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\LanguageProficiency;
use App\Enums\SubscriptionStatus;
use App\Models\EngagementSchedule;
use App\Models\Location;
use App\Models\LocationLanguage;
use App\Models\LocationOpeningHour;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Provider;
use App\Models\ProviderEngagement;
use App\Models\ProviderLanguage;
use App\Models\ProviderProfile;
use App\Models\Resource;
use App\Models\Service;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Database\Values\DateRange;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Demo biznisi + osoblje + klijent, za prezentaciju i za prvi klik kroz aplikaciju: frizerski salon
 * (glavni demo), kozmetički studio i fizioterapija, svaki sa vlastitim katalogom usluga.
 *
 * Pokretanje:
 *
 *     php artisan db:seed --class=DemoSeeder
 *
 * Na kraju ispisuje tabelu sa svim nalozima i lozinkom. Lozinka se uzima iz `DEMO_SEED_PASSWORD`;
 * ako te varijable nema, generise se nasumicna i ispise JEDNOM (nigdje se ne cuva u citljivom
 * obliku, kao ni jedna druga lozinka u sistemu).
 *
 * IDEMPOTENTAN: sve ide kroz `updateOrCreate` po prirodnom kljucu (email, slug), pa se moze
 * pokrenuti vise puta bez duplikata. Ponovno pokretanje resetuje lozinke — sto je i namjera kad
 * se demo dijeli dalje.
 *
 * ─── Sigurnosne granice ───────────────────────────────────────────────────────────────────────
 *
 * 1. SVI PODACI SU SINTETICKI (Ustav §7, AGENTS.md pravilo 10). Imena su izmisljena, adrese
 *    priblizne, telefoni iz rezervisanog opsega. Nikad ne dodavati stvarnog klijenta, stvarnu
 *    licencu ni stvarni kontakt — ni ovdje ni "samo za demo".
 *
 * 2. U produkciji odbija da radi bez `DEMO_SEED_ALLOW=true`. Demo biznis je javno vidljiv u
 *    imeniku (`public_listed`), a nalozi imaju poznate email adrese — na pravoj produkciji sa
 *    pravim biznisima to je i smetnja u imeniku i sest naloga koje niko ne ocekuje. Prekidac
 *    postoji jer je demo okruzenje prezentacioni sajt, gdje demo JESTE svrha.
 *
 * 3. Osjetljivi podaci klijenata (historija, biljeske, tretmani) se NAMJERNO ne seeduju. Te tabele su pod RLS
 *    politikama koje traze `termini.organization_id` u DB sesiji (vidi
 *    App\Support\Tenancy\SetsPostgresTenantVariable), a seeder ne prolazi kroz tenant middleware.
 *    Vaznije: prazna historija je posten demo — izmisljeni podaci na ekranu umeju da se procitaju kao
 *    stvarni podatak. Sve sto je ovdje su podaci ORGANIZACIJE, ne klijenta.
 */
final class DemoSeeder extends Seeder
{
    /**
     * Slug demo lokacije — ujedno prirodni kljuc za idempotentnost i URL u imeniku
     * (`/biznisi/demo-salon-glow`).
     */
    private const string LOCATION_SLUG = 'demo-salon-glow';

    public function run(): void
    {
        if (app()->environment('production') && ! Config::boolean('demo.allow_in_production')) {
            $this->command->error('DemoSeeder je odbio da radi: APP_ENV=production bez DEMO_SEED_ALLOW=true.');
            $this->command->line('Demo biznis se pojavljuje u javnom imeniku i pravi sest naloga sa poznatim adresama.');
            $this->command->line('Ako je ovo prezentaciona instanca, postavi DEMO_SEED_ALLOW=true pa ponovi.');

            return;
        }

        $lozinka = $this->lozinka();

        $organizacija = Organization::query()->updateOrCreate(
            ['legal_name' => 'Demo Salon Glow d.o.o.'],
            [
                'public_name' => 'Salon Glow',
                'country_code' => 'BA',
                // BA-BIH = Federacija BiH. Cita je fiskalizacija (FiscalizationRouter) i
                // entitetski praznici — bez nje demo biznis nema jurisdikciju.
                'subdivision_code' => 'BA-BIH',
                'status' => 'active',
            ],
        );

        $this->demoPretplata($organizacija);

        // Sve ispod organizacije je tenant-owned (`BelongsToTenant`), a taj trait BACA izuzetak
        // ako TenantContext nije postavljen — i na citanju i na upisu. Seeder ne prolazi kroz
        // `ResolveTenant` middleware (nema HTTP zahtjeva), pa kontekst mora postaviti sam.
        // `runFor` ga uredno vraca na prethodnu vrijednost i kad callback baci izuzetak.
        [$lokacija, $nalozi] = app(TenantContext::class)->runFor(
            $organizacija->id,
            function () use ($organizacija, $lozinka): array {
                $lokacija = $this->lokacija($organizacija);
                $this->radnoVrijeme($organizacija, $lokacija);
                $this->jeziciLokacije($organizacija, $lokacija);
                $nalozi = $this->nalozi($organizacija, $lokacija, $lozinka);
                $this->rasporedBiznisa($organizacija, $lokacija);

                return [$lokacija, $nalozi];
            },
        );

        // Imenik i pocetna stranica sa jednim biznisom izgledaju prazno. Dodatni
        // biznisi su iskljucivo podaci ORGANIZACIJA (tacka 3 gore i dalje vazi) i nemaju
        // nijedan nalog: sluze imeniku, profilu i "istaknutim biznisima" na pocetnoj.
        foreach (self::DODATNI_BIZNISI as $spec) {
            $this->dodatniBiznis($spec);
        }

        $this->ispis($nalozi, $lozinka, $lokacija);
    }

    /**
     * Sinteticki biznisi za imenik: izmisljeni nazivi i ljudi, priblizne koordinate centra
     * grada, telefoni iz rezervisanog opsega (+387 xx 000 0xx).
     *
     * @var list<array{legal: string, public: string, slug: string, city: string, municipality: string, street: string, postal: string, subdivision: string, lat: float, lng: float, phone: string, emergency: bool, languages: list<string>, katalog: string, team: list<array{0: string, 1: string}>}>
     */
    private const array DODATNI_BIZNISI = [
        [
            'legal' => 'Demo Studio Glow BL d.o.o.', 'public' => 'Studio Glow Banja Luka', 'slug' => 'demo-studio-glow-banja-luka',
            'city' => 'Banja Luka', 'municipality' => 'Banja Luka', 'street' => 'Kralja Petra I Karađorđevića 15', 'postal' => '78000',
            'subdivision' => 'BA-SRP', 'lat' => 44.772182, 'lng' => 17.191000, 'phone' => '+387 51 000 001', 'emergency' => true,
            'languages' => ['sr', 'en'], 'katalog' => 'frizer', 'team' => [['Jelena Marković', 'stilista'], ['Nemanja Savić', 'barber']],
        ],
        [
            'legal' => 'Demo Studio Neretva d.o.o.', 'public' => 'Studio Neretva', 'slug' => 'demo-studio-neretva-mostar',
            'city' => 'Mostar', 'municipality' => 'Mostar', 'street' => 'Maršala Tita 120', 'postal' => '88000',
            'subdivision' => 'BA-BIH', 'lat' => 43.343033, 'lng' => 17.807894, 'phone' => '+387 36 000 002', 'emergency' => false,
            'languages' => ['bs', 'hr', 'en', 'de'], 'katalog' => 'kozmetika', 'team' => [['Ivana Kovačević', 'kozmetičar'], ['Adnan Hadžić', 'maser']],
        ],
        [
            'legal' => 'Demo Studio Tuzla d.o.o.', 'public' => 'Studio Tuzla', 'slug' => 'demo-studio-tuzla',
            'city' => 'Tuzla', 'municipality' => 'Tuzla', 'street' => 'Turalibegova 8', 'postal' => '75000',
            'subdivision' => 'BA-BIH', 'lat' => 44.538483, 'lng' => 18.676540, 'phone' => '+387 35 000 003', 'emergency' => true,
            'languages' => ['bs', 'en'], 'katalog' => 'fizioterapija', 'team' => [['Lejla Mujić', 'fizioterapeut']],
        ],
        [
            'legal' => 'Demo Studio Centar d.o.o.', 'public' => 'Studio Centar', 'slug' => 'demo-studio-centar-zenica',
            'city' => 'Zenica', 'municipality' => 'Zenica', 'street' => 'Masarykova 22', 'postal' => '72000',
            'subdivision' => 'BA-BIH', 'lat' => 44.203882, 'lng' => 17.907816, 'phone' => '+387 32 000 004', 'emergency' => false,
            'languages' => ['bs', 'de'], 'katalog' => 'frizer', 'team' => [['Haris Zubić', 'stilista'], ['Selma Begić', 'kozmetičar']],
        ],
        [
            'legal' => 'Demo Studio Una d.o.o.', 'public' => 'Studio Una', 'slug' => 'demo-studio-una-bihac',
            'city' => 'Bihać', 'municipality' => 'Bihać', 'street' => 'Bosanska 5', 'postal' => '77000',
            'subdivision' => 'BA-BIH', 'lat' => 44.816667, 'lng' => 15.870000, 'phone' => '+387 37 000 005', 'emergency' => false,
            'languages' => ['bs', 'en', 'de'], 'katalog' => 'frizer', 'team' => [['Emir Kurtović', 'stilista']],
        ],
    ];

    /**
     * Katalozi usluga po djelatnosti. `tip` je ResourceType (chair/room/equipment); kategorija je
     * kod iz App\Support\Catalog\ServiceCategory (prikazuje se prevedena). Cijene se ne seeduju:
     * demo cjenovnik se puni akcijom "Učitaj standardni cjenovnik" (stavke "nakon pregleda").
     *
     * @var array<string, array{resursi: list<string>, tip: string, usluge: list<array{0: string, 1: string, 2: int, 3: string}>}>
     */
    private const array KATALOZI = [
        'frizer' => [
            'resursi' => ['Radno mjesto 1', 'Radno mjesto 2'],
            'tip' => 'chair',
            'usluge' => [
                ['Žensko šišanje', 'general', 45, 'direct'],
                ['Muško šišanje i brada', 'general', 30, 'direct'],
                ['Farbanje kose', 'restorative', 90, 'direct'],
                ['Konsultacije', 'general', 30, 'indirect'],
            ],
        ],
        'kozmetika' => [
            'resursi' => ['Kabina 1', 'Kabina 2'],
            'tip' => 'room',
            'usluge' => [
                ['Tretman lica', 'cosmetic', 60, 'direct'],
                ['Manikir', 'hygiene', 45, 'direct'],
                ['Depilacija voskom', 'hygiene', 30, 'direct'],
                ['Obrve i trepavice', 'cosmetic', 45, 'indirect'],
            ],
        ],
        'fizioterapija' => [
            'resursi' => ['Kabinet 1', 'Kabinet 2'],
            'tip' => 'room',
            'usluge' => [
                ['Fizioterapija (tretman)', 'periodontics', 45, 'direct'],
                ['Masaža 30 min', 'hygiene', 30, 'direct'],
                ['Masaža 60 min', 'hygiene', 60, 'direct'],
                ['Prvi pregled i konsultacije', 'general', 30, 'indirect'],
            ],
        ],
    ];

    /**
     * @param  array{legal: string, public: string, slug: string, city: string, municipality: string, street: string, postal: string, subdivision: string, lat: float, lng: float, phone: string, emergency: bool, languages: list<string>, katalog: string, team: list<array{0: string, 1: string}>}  $spec
     */
    /**
     * Demo biznisi rade na najvecem planu (aktivna pretplata bez kraja perioda): bez toga bi
     * dobili `free` ogranicenja (jedan clan tima) i seeder bi pukao na drugom clanu tima.
     */
    private function demoPretplata(Organization $organizacija): void
    {
        app(TenantContext::class)->runFor($organizacija->id, fn () => Subscription::query()->updateOrCreate(
            ['organization_id' => $organizacija->id],
            ['plan_code' => 'pro', 'status' => SubscriptionStatus::Active, 'seats' => 10],
        ));
    }

    private function dodatniBiznis(array $spec): void
    {
        $organizacija = Organization::query()->updateOrCreate(
            ['legal_name' => $spec['legal']],
            ['public_name' => $spec['public'], 'country_code' => 'BA', 'subdivision_code' => $spec['subdivision'], 'status' => 'active'],
        );

        $this->demoPretplata($organizacija);

        app(TenantContext::class)->runFor($organizacija->id, function () use ($organizacija, $spec): void {
            $lokacija = Location::query()->updateOrCreate(
                ['public_slug' => $spec['slug']],
                [
                    'organization_id' => $organizacija->id,
                    'name' => $spec['public'].' — '.$spec['city'],
                    'timezone' => 'Europe/Sarajevo',
                    'street' => $spec['street'],
                    'city' => $spec['city'],
                    'municipality' => $spec['municipality'],
                    'postal_code' => $spec['postal'],
                    'country_code' => 'BA',
                    'subdivision_code' => $spec['subdivision'],
                    'address' => ['street' => $spec['street'], 'city' => $spec['city'], 'country' => 'BA'],
                    'latitude' => $spec['lat'],
                    'longitude' => $spec['lng'],
                    'geocode_status' => 'manual',
                    'active' => true,
                    'public_listed' => true,
                    'emergency_capable' => $spec['emergency'],
                    'emergency_phone' => $spec['emergency'] ? $spec['phone'] : null,
                ],
            );

            $this->radnoVrijeme($organizacija, $lokacija);

            foreach ($spec['languages'] as $jezik) {
                LocationLanguage::query()->updateOrCreate(
                    ['location_id' => $lokacija->id, 'language_code' => $jezik],
                    ['organization_id' => $organizacija->id, 'staff_available' => true],
                );
            }

            foreach ($spec['team'] as [$ime, $zvanje]) {
                $provider = Provider::query()->updateOrCreate(
                    ['display_name' => $ime, 'user_id' => null],
                    [
                        'professional_title' => $zvanje,
                        'years_experience' => 6 + (abs(crc32($ime)) % 15),
                        'profile_status' => 'published',
                        'accepting_new_patients' => true,
                        'specialties' => [$zvanje],
                    ],
                );

                ProviderEngagement::query()->updateOrCreate(
                    ['provider_id' => $provider->id, 'organization_id' => $organizacija->id, 'location_id' => $lokacija->id],
                    [
                        'relationship_type' => 'employed',
                        'role' => 'dentist',
                        'starts_on' => now()->subYear()->toDateString(),
                        'booking_enabled' => true,
                        'accepting_new_patients' => true,
                        'age_groups' => ['adult', 'child'],
                    ],
                );
            }

            $this->rasporedLokacije($organizacija, $lokacija, $spec['katalog']);
        });
    }

    /**
     * Lozinka iz env-a, ili nasumicna. Namjerno NEMA zakucanog defaulta tipa "demo1234":
     * zakucana lozinka u repou je zakucana lozinka na svakoj instanci koja ikad pokrene seeder.
     */
    private function lozinka(): string
    {
        $podesena = Config::get('demo.password');

        return is_string($podesena) && $podesena !== ''
            ? $podesena
            : Str::password(16, symbols: false);
    }

    private function lokacija(Organization $organizacija): Location
    {
        return Location::query()->updateOrCreate(
            ['public_slug' => self::LOCATION_SLUG],
            [
                'organization_id' => $organizacija->id,
                'name' => 'Salon Glow — Centar',
                'timezone' => 'Europe/Sarajevo',
                'street' => 'Zmaja od Bosne 4',
                'city' => 'Sarajevo',
                'municipality' => 'Centar',
                'postal_code' => '71000',
                'country_code' => 'BA',
                'subdivision_code' => 'BA-BIH',
                'address' => ['street' => 'Zmaja od Bosne 4', 'city' => 'Sarajevo', 'country' => 'BA'],
                // Priblizne koordinate centra Sarajeva. `manual` a ne `geocoded`: vrijednost nije
                // prosla kroz geokoder, pa bi `geocoded` lagalo o porijeklu podatka.
                'latitude' => 43.856430,
                'longitude' => 18.413029,
                'geocode_status' => 'manual',
                'active' => true,
                // Bez ovoga lokacija NE postoji u javnom imeniku — `/biznisi` filtrira po
                // `public_listed = true`, pa bi demo bio nevidljiv bas na ekranu koji se pokazuje.
                'public_listed' => true,
                'emergency_capable' => true,
                // Rezervisan opseg za primjere (ITU-T E.164 / BiH pozivni broj + 000 000).
                'emergency_phone' => '+387 33 000 000',
            ],
        );
    }

    /**
     * Radno vrijeme pon-pet 08-16, subota 09-13.
     *
     * NIJE kozmetika: upit javnog imenika trazi `EXISTS (SELECT 1 FROM location_opening_hours ...)`,
     * pa je lokacija BEZ ijednog reda radnog vremena namjerno nevidljiva u `/biznisi`. Demo bez
     * ovoga izgleda kao da imenik ne radi.
     */
    private function radnoVrijeme(Organization $organizacija, Location $lokacija): void
    {
        // Kljuc je weekday (0 = nedjelja, PostgreSQL CHECK 0..6), vrijednost [otvara, zatvara].
        $raspored = [
            1 => ['08:00', '16:00'],
            2 => ['08:00', '16:00'],
            3 => ['08:00', '16:00'],
            4 => ['08:00', '16:00'],
            5 => ['08:00', '16:00'],
            6 => ['09:00', '13:00'],
        ];

        foreach ($raspored as $dan => [$otvara, $zatvara]) {
            LocationOpeningHour::query()->updateOrCreate(
                ['location_id' => $lokacija->id, 'weekday' => $dan],
                [
                    'organization_id' => $organizacija->id,
                    'opens_at' => $otvara,
                    'closes_at' => $zatvara,
                ],
            );
        }
    }

    private function jeziciLokacije(Organization $organizacija, Location $lokacija): void
    {
        foreach (['bs', 'en', 'de'] as $jezik) {
            LocationLanguage::query()->updateOrCreate(
                ['location_id' => $lokacija->id, 'language_code' => $jezik],
                ['organization_id' => $organizacija->id, 'staff_available' => true],
            );
        }
    }

    /**
     * Pet persona iz quickstart.md, plus provider zapis za glavnog člana tima.
     *
     * @return list<array{uloga: string, email: string, panel: string}>
     */
    private function nalozi(Organization $organizacija, Location $lokacija, string $lozinka): array
    {
        $hash = Hash::make($lozinka);

        // Platformski administrator — NEMA clanstvo ni u jednoj organizaciji. To je namjerno:
        // platform admin radi PREKO biznisa, ne unutar jednog (vidi PlatformPanelProvider).
        $this->korisnik('platform.admin@example.test', $hash, ['is_platform_admin' => true]);

        $vlasnik = $this->korisnik('owner@example.test', $hash);
        $this->clanstvo($organizacija, $vlasnik, Role::OwnerAdmin);

        $providerUser = $this->korisnik('dentist@example.test', $hash);
        $this->clanstvo($organizacija, $providerUser, Role::Dentist);
        $this->providerZapis($organizacija, $lokacija, $providerUser);

        $recepcija = $this->korisnik('reception@example.test', $hash);
        $this->clanstvo($organizacija, $recepcija, Role::Reception);

        // Klijent nema clanstvo u organizaciji — prijavljuje se na klijentski portal
        // (`/klijent/prijava`, `web` guard), ne na panel osoblja.
        $this->korisnik('patient@example.test', $hash);

        return [
            ['uloga' => 'Platformski administrator', 'email' => 'platform.admin@example.test', 'panel' => '/platform'],
            ['uloga' => 'Vlasnik biznisa', 'email' => 'owner@example.test', 'panel' => '/practice'],
            ['uloga' => 'Član tima', 'email' => 'dentist@example.test', 'panel' => '/practice'],
            ['uloga' => 'Recepcija', 'email' => 'reception@example.test', 'panel' => '/practice'],
            ['uloga' => 'Klijent', 'email' => 'patient@example.test', 'panel' => '/klijent/prijava'],
        ];
    }

    /**
     * @param  array<string, mixed>  $dodatno
     */
    private function korisnik(string $email, string $hash, array $dodatno = []): User
    {
        return User::query()->updateOrCreate(
            ['email' => $email],
            [
                'password_hash' => $hash,
                'locale' => 'sr',
                // Bez MFA: demo mora proci sa jednim ekranom prijave. Na pravim nalozima ovo
                // ostaje na politici organizacije.
                'mfa_required' => false,
                ...$dodatno,
            ],
        );
    }

    private function clanstvo(Organization $organizacija, User $korisnik, Role $uloga): void
    {
        OrganizationMembership::query()->updateOrCreate(
            [
                'organization_id' => $organizacija->id,
                'user_id' => $korisnik->id,
                'role' => $uloga->value,
            ],
            [
                // Prazno = "uzmi podrazumijevana prava uloge" iz RolePermissionMap. Nabrajanje
                // prava ovdje bi zaobislo tu mapu i demo bi imao drugaciju autorizaciju od
                // stvarnog naloga sa istom ulogom — tacno ono sto demo ne smije.
                'permissions' => [],
                'active_from' => now()->toDateString(),
            ],
        );
    }

    private function providerZapis(Organization $organizacija, Location $lokacija, User $korisnik): void
    {
        $provider = Provider::query()->updateOrCreate(
            ['user_id' => $korisnik->id],
            [
                'display_name' => 'Amina Demirovic',
                'professional_title' => 'glavni stilista',
                'years_experience' => 12,
                'profile_status' => 'published',
                'accepting_new_patients' => true,
                'specialties' => ['šišanje', 'styling'],
            ],
        );

        ProviderProfile::query()->updateOrCreate(
            ['provider_id' => $provider->id],
            [
                // jsonb po jeziku — isti oblik koji koristi i ostatak imenika.
                'short_bio' => ['sr' => 'Demo profil. Šišanje i styling.'],
                'full_bio' => ['sr' => 'Ovo je sinteticki demo profil, ne stvarna osoba.'],
                'languages' => ['bs', 'en', 'de'],
                'professional_interests' => ['styling', 'njega kose'],
                'verified_identity' => false,
                'published_at' => now(),
            ],
        );

        foreach (['bs' => LanguageProficiency::Native, 'en' => LanguageProficiency::Professional] as $jezik => $nivo) {
            ProviderLanguage::query()->updateOrCreate(
                ['provider_id' => $provider->id, 'language_code' => $jezik],
                ['proficiency' => $nivo->value, 'verified' => false],
            );
        }

        // Angazman spaja providera sa organizacijom I lokacijom. Bez njega imenik prikazuje
        // biznis bez ijednog člana tima, a `accepting_new_patients` u listi je uvijek false.
        ProviderEngagement::query()->updateOrCreate(
            [
                'provider_id' => $provider->id,
                'organization_id' => $organizacija->id,
                'location_id' => $lokacija->id,
            ],
            [
                'relationship_type' => 'employed',
                'role' => 'dentist',
                'starts_on' => now()->subYear()->toDateString(),
                'booking_enabled' => true,
                'accepting_new_patients' => true,
                'age_groups' => ['adult', 'child'],
            ],
        );
    }

    /**
     * Spec 002: bez ovoga demo kalendar ne moze zakazati nista — engine trazi raspored
     * člana tima, slobodno radno mjesto i uslugu. Sve je podatak ORGANIZACIJE (tacka 3 gore ostaje):
     * drugi član tima (bez naloga, da kalendar ima dvije kolone), dva radna mjesta, cetiri usluge
     * i sedmicni raspored jednak radnom vremenu lokacije.
     *
     * Klijenti i termini NISU ovdje — za njih postoji opcioni DemoScheduleSeeder.
     */
    public function rasporedBiznisa(Organization $organizacija, Location $lokacija): void
    {
        $drugi = Provider::query()->updateOrCreate(
            ['display_name' => 'Marko Kovačević', 'user_id' => null],
            [
                'professional_title' => 'barber',
                'years_experience' => 8,
                'profile_status' => 'published',
                'accepting_new_patients' => true,
                'specialties' => ['brijanje', 'muško šišanje'],
            ],
        );

        ProviderEngagement::query()->updateOrCreate(
            ['provider_id' => $drugi->id, 'organization_id' => $organizacija->id, 'location_id' => $lokacija->id],
            [
                'relationship_type' => 'contractor',
                'role' => 'dentist',
                'starts_on' => now()->subYear()->toDateString(),
                'booking_enabled' => true,
                'accepting_new_patients' => true,
                'age_groups' => ['adult', 'child'],
            ],
        );

        $this->rasporedLokacije($organizacija, $lokacija, 'frizer');
    }

    /**
     * Sedmicni raspored svih angazmana jednak radnom vremenu lokacije, dva radna mjesta i katalog
     * usluga za datu djelatnost (KATALOZI) — minimum da engine nadje slobodne termine (spec 002).
     */
    private function rasporedLokacije(Organization $organizacija, Location $lokacija, string $katalog): void
    {
        $radno = LocationOpeningHour::query()->where('location_id', $lokacija->id)->get();

        foreach (ProviderEngagement::query()->where('location_id', $lokacija->id)->get() as $angazman) {
            foreach ($radno as $dan) {
                EngagementSchedule::query()->updateOrCreate(
                    ['engagement_id' => $angazman->id, 'location_id' => $lokacija->id, 'weekday' => $dan->weekday],
                    [
                        'organization_id' => $organizacija->id,
                        'starts_at' => $dan->opens_at,
                        'ends_at' => $dan->closes_at,
                        'effective_range' => new DateRange(null, null),
                    ],
                );
            }
        }

        ['resursi' => $resursi, 'tip' => $tip, 'usluge' => $usluge] = self::KATALOZI[$katalog];

        foreach ($resursi as $naziv) {
            Resource::query()->updateOrCreate(
                ['location_id' => $lokacija->id, 'name' => $naziv],
                ['organization_id' => $organizacija->id, 'resource_type' => $tip],
            );
        }

        foreach ($usluge as [$naziv, $kategorija, $trajanje, $nacin]) {
            Service::query()->updateOrCreate(
                ['organization_id' => $organizacija->id, 'name' => $naziv],
                [
                    'category' => $kategorija,
                    'duration_min' => $trajanje,
                    'buffer_before_min' => 0,
                    'buffer_after_min' => 0,
                    'booking_mode' => $nacin,
                    'required_capabilities' => [],
                    'public' => true,
                    'emergency' => false,
                    'emergency_reserve_slots_per_day' => 0,
                ],
            );
        }
    }

    /**
     * @param  list<array{uloga: string, email: string, panel: string}>  $nalozi
     */
    private function ispis(array $nalozi, string $lozinka, Location $lokacija): void
    {
        $this->command->newLine();
        $this->command->info('Demo podaci su upisani.');
        $this->command->newLine();

        $this->command->table(
            ['Uloga', 'Email', 'Prijava na'],
            array_map(static fn (array $r): array => [$r['uloga'], $r['email'], $r['panel']], $nalozi),
        );

        $this->command->line('  Lozinka za SVE naloge:  '.$lozinka);
        $this->command->line('  Demo biznis:            /biznisi/'.$lokacija->public_slug);
        $this->command->newLine();
        $this->command->warn('Lozinka se ispisuje samo sada. Postavi DEMO_SEED_PASSWORD da bude stalna.');
    }
}
