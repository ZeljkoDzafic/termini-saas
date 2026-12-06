<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Billing\InvoiceService;
use App\Domain\Billing\PriceItemService;
use App\Domain\Clinical\Consent\TreatmentConsentService;
use App\Domain\Clinical\Odontogram\FdiToothCode;
use App\Domain\Clinical\Odontogram\OdontogramFinding;
use App\Domain\Clinical\Odontogram\ToothEventRecorder;
use App\Domain\Clinical\Odontogram\ToothEventStatus;
use App\Domain\Clinical\Odontogram\ToothScope;
use App\Domain\Clinical\Odontogram\ToothSurface;
use App\Domain\Clinical\Patient\PatientIntakeService;
use App\Domain\Clinical\Patient\PatientRegistrar;
use App\Domain\Clinical\Record\AllergyService;
use App\Domain\Clinical\Record\AnamnesisService;
use App\Domain\Clinical\Record\ClinicalNoteService;
use App\Domain\Clinical\Record\ConditionService;
use App\Domain\Clinical\Record\EncounterService;
use App\Domain\Clinical\Record\MedicationService;
use App\Domain\Clinical\Record\ObservationService;
use App\Domain\Clinical\TreatmentPlan\ProcedureService;
use App\Domain\Clinical\TreatmentPlan\TreatmentPlanService;
use App\Domain\Scheduling\AppointmentLifecycleService;
use App\Domain\Scheduling\BookingService;
use App\Domain\Scheduling\SlotNoLongerAvailableException;
use App\Enums\ConditionClinicalStatus;
use App\Enums\MedicationStatus;
use App\Enums\ProcedureStatus;
use App\Enums\TreatmentPlanStatus;
use App\Models\Appointment;
use App\Models\Encounter;
use App\Models\LabOrder;
use App\Models\Location;
use App\Models\Organization;
use App\Models\OrganizationPatientRecord;
use App\Models\PatientIdentity;
use App\Models\PracticeRelationship;
use App\Models\PriceItem;
use App\Models\ProviderEngagement;
use App\Models\Service;
use App\Models\TreatmentConsent;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Popunjena demo ordinacija za prezentaciju: pacijenti sa kartonima, anamnezom, alergijama,
 * terapijom, dijagnozama, odontogramom, planovima terapije, laboratorijskim nalozima,
 * saglasnostima, fakturama i terminima (prosli obavljeni + naredni dani).
 *
 *     php artisan db:seed --class=DemoSeeder           (ordinacija i nalozi, ako ne postoje)
 *     php artisan db:seed --class=DemoClinicalSeeder   (ovaj seeder)
 *
 * Sigurnosne granice:
 *
 *  1. SVI PODACI SU SINTETICKI (Ustav §7, AGENTS.md pravilo 10): izmisljena imena, telefoni iz
 *     rezervisanog opsega (+387 61 000 0xx), bez JMBG-a i bez korisnickih naloga pacijenata.
 *  2. Radi SAMO nad demo ordinacijom ('Demo Osmijeh d.o.o.'); druge ordinacije ne dira.
 *  3. U produkciji odbija da radi bez DEMO_SEED_ALLOW=true (isti prekidac kao DemoSeeder):
 *     mojzubar.app je i prezentacioni sajt, gdje demo JESTE svrha.
 *  4. Sve ide kroz domenske servise koje koristi i panel (PatientRegistrar, ToothEventRecorder,
 *     ProcedureService, ...), unutar transakcije sa `dentalhub.organization_id` (RLS), pa je
 *     demo zapis isti kao rucno unesen — sa audit tragom i potpisima.
 *  5. Idempotentan po kartonu (DEMO-001, DEMO-002, ...): postojeci kartoni se ne diraju, a
 *     pacijent dodan u listu kasnije upise se uz svoje termine u slobodne slotove.
 */
final class DemoClinicalSeeder extends Seeder
{
    private const string LEGAL_NAME = 'Demo Osmijeh d.o.o.';

    private const string LOCATION_SLUG = 'demo-ordinacija-osmijeh';

    private const string RECORD_PREFIX = 'DEMO-';

    /** @var array<string, array{0: string, 1: string, 2: float}> naziv usluge => [naziv stavke, tip, cijena BAM] */
    private const array PRICES = [
        'Pregled i konsultacije' => ['Pregled i konsultacije', 'fixed', 40.0],
        'Plomba (kompozitna)' => ['Kompozitna plomba', 'fixed', 80.0],
        'Uklanjanje kamenca' => ['Uklanjanje kamenca i poliranje', 'fixed', 60.0],
        'Vadjenje zuba' => ['Vađenje zuba', 'fixed', 70.0],
    ];

    private Organization $organization;

    private Location $location;

    /** @var list<string> provider_id stomatologa demo lokacije */
    private array $dentists = [];

    public function run(): void
    {
        if (app()->environment('production') && ! Config::boolean('demo.allow_in_production')) {
            $this->command->error('DemoClinicalSeeder je odbio da radi: APP_ENV=production bez DEMO_SEED_ALLOW=true.');

            return;
        }

        $organization = Organization::query()->where('legal_name', self::LEGAL_NAME)->first();

        if (! $organization instanceof Organization) {
            $this->command->error('Demo ordinacija ne postoji — prvo pokreni DemoSeeder.');

            return;
        }

        $this->organization = $organization;

        app(TenantContext::class)->runFor($organization->id, function (): void {
            $location = $this->tx(fn () => Location::query()->where('public_slug', self::LOCATION_SLUG)->first());

            if (! $location instanceof Location) {
                $this->command->error('Demo lokacija ne postoji — prvo pokreni DemoSeeder.');

                return;
            }

            $this->location = $location;

            $existing = $this->tx(fn (): array => OrganizationPatientRecord::query()
                ->where('local_record_number', 'like', self::RECORD_PREFIX.'%')
                ->pluck('local_record_number')->all());

            if (count($existing) >= count(self::patients())) {
                $this->command->info('Demo ordinacija vec ima sve demo kartone — preskacem.');

                return;
            }

            // Kalendar: drugi stomatolog, stolice, usluge i raspored (isto sto pravi DemoSeeder).
            $this->tx(fn () => (new DemoSeeder)->rasporedOrdinacije($this->organization, $this->location));
            $this->dentists = array_values(array_filter(
                $this->tx(fn (): array => ProviderEngagement::query()
                    ->where('location_id', $this->location->id)
                    ->orderBy('starts_on')->orderBy('id')
                    ->pluck('provider_id')->all()),
                'is_string',
            ));

            if ($this->dentists === []) {
                $this->command->error('Demo lokacija nema stomatologa.');

                return;
            }

            $prices = $this->priceItems();

            // Po kartonu: novi pacijenti dodani u listu ulaze i u vec popunjen demo, postojeci ostaju.
            $patients = [];
            foreach (self::patients() as $i => $spec) {
                if (in_array(sprintf('%s%03d', self::RECORD_PREFIX, $i + 1), $existing, true)) {
                    continue;
                }

                $patients[] = $this->patient($i, $spec, $prices);
            }

            if ($existing === []) {
                $this->intake();
            }
            // Dopuna (demo vec ima termine): novi pacijenti dobijaju slotove izmedju postojecih.
            $booked = $this->appointments($patients, $existing === []
                ? ['08:00', '09:00', '10:30', '12:00', '13:30', '15:00']
                : ['08:45', '11:15', '14:15']);

            $this->command->info(sprintf('Demo klinicki podaci: %d pacijenata, %d termina.', count($patients), $booked));
        });

        app(AuditLogger::class)->flush();
    }

    /**
     * @return list<array{name: string, dob: string, contact: string, anamnesis: string, allergies: list<array{0: string, 1: string, 2: string}>, medications: list<array{0: string, 1: string}>, conditions: list<array{0: string, 1: string, 2: string}>, findings: list<array{0: string, 1: string, 2: list<string>, 3: string}>, plan: ?array{title: string, note: string, status: string, steps: list<array{0: string, 1: string, 2: string, 3: string}>}, visits: list<array{0: int, 1: string}>, bp: ?string, lab: ?array{0: string, 1: string, 2: string, 3: string}, consent: ?array{0: string, 1: bool}, invoice: list<string>}>
     */
    private static function patients(): array
    {
        return [
            [
                'name' => 'Amar Hadžić', 'dob' => '1985-03-14', 'contact' => '+387 61 000 011',
                'anamnesis' => "Arterijska hipertenzija, redovno na terapiji. Nepušač. Alergija na penicilin (urtikarija 2019).\nZadnji stomatološki pregled prije dvije godine. Povremena osjetljivost na hladno gornje lijevo.",
                'allergies' => [['Penicilin', 'high', 'Urtikarija, otok usana']],
                'medications' => [['Lizinopril', '10 mg ujutro']],
                'conditions' => [['K02.1', 'Karijes dentina', 'active'], ['I10', 'Arterijska hipertenzija', 'active']],
                'findings' => [
                    ['16', 'caries', ['O'], 'observed'], ['26', 'caries', ['M', 'O'], 'observed'],
                    ['36', 'filling', ['O'], 'completed'], ['46', 'root_canal', [], 'completed'], ['46', 'crown', [], 'completed'],
                    ['18', 'missing', [], 'observed'], ['28', 'missing', [], 'observed'],
                ],
                'plan' => ['title' => 'Sanacija karijesa 16 i 26', 'note' => 'Dvije kompozitne plombe u dvije posjete. Pacijent upoznat sa planom i cijenom.', 'status' => 'in_progress', 'steps' => [
                    ['16', 'filling', 'O', 'completed'], ['26', 'filling', 'MO', 'planned'],
                ]],
                'visits' => [[42, 'Pregled, RTG ortopan. Karijes 16 O i 26 MO. Dogovoren plan sanacije.'], [14, 'Kompozitna plomba 16 O, anestezija lidokain bez adrenalina (hipertenzija). Bez komplikacija.']],
                'bp' => '135/85', 'lab' => null, 'consent' => ['general', true], 'invoice' => ['Pregled i konsultacije', 'Plomba (kompozitna)'],
            ],
            [
                'name' => 'Lejla Begić', 'dob' => '1992-07-02', 'contact' => '+387 61 000 012',
                'anamnesis' => "Zdrava, bez hronične terapije. Bez poznatih alergija.\nŽeli estetsku korekciju zbijenih donjih sjekutića.",
                'allergies' => [],
                'medications' => [],
                'conditions' => [['K07.3', 'Nepravilan položaj zuba (zbijenost donjih sjekutića)', 'active']],
                'findings' => [['37', 'sealant', ['O'], 'completed'], ['47', 'sealant', ['O'], 'completed'], ['25', 'filling', ['D'], 'completed']],
                'plan' => ['title' => 'Ortodontska terapija folijama', 'note' => 'Procjena 12–14 mjeseci, kontrola svakih 6 sedmica. Uzeti otisci za folije.', 'status' => 'accepted', 'steps' => []],
                'visits' => [[30, 'Ortodontska konsultacija, fotografije i otisci. Pacijentkinja prihvatila terapiju folijama.']],
                'bp' => null, 'lab' => ['Zubotehnički laboratorij Dent-Art', 'aligner', '33-43', 'in_progress'], 'consent' => ['general', true], 'invoice' => ['Pregled i konsultacije'],
            ],
            [
                'name' => 'Nikola Petrović', 'dob' => '1978-11-23', 'contact' => '+387 61 000 013',
                'anamnesis' => "Dijabetes melitus tip 2 (HbA1c 7,1 %). Pušač, 10 cigareta dnevno.\nKrvarenje desni pri pranju. Izvađen 36 prije godinu dana, želi implantat.",
                'allergies' => [],
                'medications' => [['Metformin', '850 mg dva puta dnevno']],
                'conditions' => [['K05.3', 'Hronični parodontitis', 'active'], ['E11', 'Dijabetes melitus tip 2', 'active']],
                'findings' => [['36', 'extraction', [], 'completed'], ['38', 'missing', [], 'observed'], ['17', 'filling', ['M', 'O'], 'completed']],
                'plan' => ['title' => 'Implantat 36 i parodontalna terapija', 'note' => 'Prvo parodontalna terapija i kontrola glikemije, zatim implantat 36 i krunica.', 'status' => 'accepted', 'steps' => [
                    ['36', 'implant', '', 'planned'], ['36', 'crown', '', 'planned'],
                ]],
                'visits' => [[60, 'Parodontalni status, dubina džepova do 5 mm. Uklanjanje kamenca. Savjet: prestanak pušenja.'], [21, 'Kontrola nakon terapije, krvarenje smanjeno. Dogovoren implantat 36.']],
                'bp' => '128/82', 'lab' => ['Zubotehnički laboratorij Dent-Art', 'implant_crown', '36', 'sent'], 'consent' => ['implant', false], 'invoice' => ['Pregled i konsultacije', 'Uklanjanje kamenca'],
            ],
            [
                'name' => 'Sara Kovač', 'dob' => '2015-05-09', 'contact' => '+387 61 000 014 (majka)',
                'anamnesis' => "Dijete, 11 godina. Zdrava, bez alergija.\nRoditelj prisutan na pregledu. Mliječni zubi u smjeni.",
                'allergies' => [],
                'medications' => [],
                'conditions' => [['K02.1', 'Karijes mliječnog zuba 75', 'active']],
                'findings' => [
                    ['16', 'sealant', ['O'], 'completed'], ['26', 'sealant', ['O'], 'completed'], ['36', 'sealant', ['O'], 'completed'], ['46', 'sealant', ['O'], 'completed'],
                    ['75', 'caries', ['O'], 'observed'],
                ],
                'plan' => ['title' => 'Plomba 75 i preventiva', 'note' => 'Plomba na mliječnom zubu 75, fluoridacija za 6 mjeseci.', 'status' => 'proposed', 'steps' => [['75', 'filling', 'O', 'planned']]],
                'visits' => [[20, 'Sistematski pregled. Zalivanje fisura 16, 26, 36, 46. Karijes 75.']],
                'bp' => null, 'lab' => null, 'consent' => null, 'invoice' => ['Pregled i konsultacije'],
            ],
            [
                'name' => 'Emir Mehić', 'dob' => '1969-01-30', 'contact' => '+387 61 000 015',
                'anamnesis' => "Stanje nakon infarkta (2021), na antiagregacionoj terapiji (Aspirin). Alergija na lateks (kontaktni dermatitis).\nNedostaje 45, želi fiksni nadomjestak.",
                'allergies' => [['Lateks', 'low', 'Kontaktni dermatitis']],
                'medications' => [['Aspirin', '100 mg dnevno (ne prekidati bez kardiologa)'], ['Atorvastatin', '20 mg uveče']],
                'conditions' => [['K08.1', 'Gubitak zuba 45', 'active'], ['I25.2', 'Stanje nakon infarkta miokarda', 'active']],
                'findings' => [['45', 'missing', [], 'observed'], ['44', 'crown', [], 'completed'], ['46', 'crown', [], 'completed'], ['14', 'filling', ['D'], 'completed']],
                'plan' => ['title' => 'Most 44–46', 'note' => 'Metal-keramički most 44–46. Rad bez lateks rukavica.', 'status' => 'in_progress', 'steps' => [
                    ['44', 'crown', '', 'completed'], ['46', 'crown', '', 'completed'],
                ]],
                'visits' => [[50, 'Brušenje 44 i 46, otisak za most. Privremeni most.'], [9, 'Cementiranje mosta 44–46. Okluzija provjerena.']],
                'bp' => '140/90', 'lab' => ['Zubotehnički laboratorij Dent-Art', 'bridge', '44-46', 'delivered'], 'consent' => ['general', true], 'invoice' => ['Pregled i konsultacije'],
            ],
            [
                'name' => 'Ivana Marić', 'dob' => '1990-09-17', 'contact' => '+387 61 000 016',
                'anamnesis' => "Zdrava, bez terapije. Bez alergija.\nŽeli estetsko poboljšanje prednjih zuba.",
                'allergies' => [],
                'medications' => [],
                'conditions' => [['K03.7', 'Diskoloracija gornjih sjekutića', 'active']],
                'findings' => [['11', 'filling', ['M'], 'completed'], ['21', 'filling', ['M'], 'completed']],
                'plan' => ['title' => 'Estetske fasete 11 i 21', 'note' => 'Keramičke fasete na 11 i 21, prethodno izbjeljivanje.', 'status' => 'proposed', 'steps' => [['11', 'crown', '', 'planned'], ['21', 'crown', '', 'planned']]],
                'visits' => [[12, 'Estetska konsultacija, fotografije, izbor boje A1.']],
                'bp' => null, 'lab' => ['Zubotehnički laboratorij Dent-Art', 'veneer', '11, 21', 'accepted'], 'consent' => ['general', false], 'invoice' => [],
            ],
            [
                'name' => 'Dino Softić', 'dob' => '2001-04-05', 'contact' => '+387 61 000 017',
                'anamnesis' => "Zdrav. Bez alergija.\nPad sa bicikla prije tri dana, odlomljen gornji lijevi centralni sjekutić.",
                'allergies' => [],
                'medications' => [['Ibuprofen', '400 mg po potrebi, najviše 3 puta dnevno']],
                'conditions' => [['S02.5', 'Fraktura krune zuba 21', 'active']],
                'findings' => [['21', 'fracture', ['I'], 'observed'], ['21', 'root_canal', [], 'planned']],
                'plan' => ['title' => 'Liječenje kanala i nadogradnja 21', 'note' => 'Hitno: devitalizacija 21, zatim kompozitna nadogradnja.', 'status' => 'accepted', 'steps' => [['21', 'root_canal', '', 'planned']]],
                'visits' => [[3, 'Hitni prijem. Fraktura krune 21 sa otvorenom pulpom. Prva intervencija, privremeni ispun.']],
                'bp' => null, 'lab' => null, 'consent' => ['anesthesia', true], 'invoice' => ['Pregled i konsultacije'],
            ],
            [
                'name' => 'Ajla Delić', 'dob' => '1996-12-12', 'contact' => '+387 61 000 018',
                'anamnesis' => "Trudnoća, 22. sedmica. Bez alergija.\nRTG odložen do poroda. Pojačano krvarenje desni.",
                'allergies' => [],
                'medications' => [['Folna kiselina', '0,4 mg dnevno']],
                'conditions' => [['O26.8', 'Gingivitis u trudnoći', 'active']],
                'findings' => [['47', 'caries', ['O'], 'observed'], ['15', 'filling', ['O'], 'completed']],
                'plan' => ['title' => 'Plomba 47 u drugom trimestru', 'note' => 'Bez RTG snimanja; lokalna anestezija artikain dozvoljena.', 'status' => 'accepted', 'steps' => [['47', 'filling', 'O', 'planned']]],
                'visits' => [[7, 'Pregled, uklanjanje kamenca, upute za oralnu higijenu u trudnoći.']],
                'bp' => '110/70', 'lab' => null, 'consent' => null, 'invoice' => ['Uklanjanje kamenca'],
            ],
            [
                'name' => 'Milica Jovanović', 'dob' => '1987-06-21', 'contact' => '+387 65 000 021',
                'anamnesis' => "Hipotireoza, na terapiji levotiroksinom. Alergija na ibuprofen (bronhospazam).\nDolazi na redovnu kontrolu svakih šest mjeseci.",
                'allergies' => [['Ibuprofen', 'high', 'Bronhospazam']],
                'medications' => [['Levotiroksin', '75 mcg ujutro natašte']],
                'conditions' => [['K02.1', 'Karijes dentina 24', 'active'], ['E03.9', 'Hipotireoza', 'active']],
                'findings' => [['24', 'caries', ['D'], 'observed'], ['35', 'filling', ['O'], 'completed'], ['45', 'filling', ['O'], 'completed'], ['16', 'crown', [], 'completed']],
                'plan' => ['title' => 'Plomba 24 i kontrola', 'note' => 'Za bol paracetamol, NE ibuprofen (alergija).', 'status' => 'accepted', 'steps' => [['24', 'filling', 'D', 'planned']]],
                'visits' => [[35, 'Redovna kontrola, uklanjanje kamenca. Karijes 24 distalno.']],
                'bp' => '120/80', 'lab' => null, 'consent' => ['general', true], 'invoice' => ['Pregled i konsultacije', 'Uklanjanje kamenca'],
            ],
            [
                'name' => 'Stefan Nikolić', 'dob' => '1999-02-11', 'contact' => '+387 65 000 022',
                'anamnesis' => "Zdrav, sportista (košarka). Bez alergija.\nUmnjak dolje desno povremeno boli i otiče.",
                'allergies' => [],
                'medications' => [['Amoksicilin', '500 mg tri puta dnevno, 7 dana']],
                'conditions' => [['K01.1', 'Impaktiran umnjak 48', 'active'], ['K05.2', 'Perikoronitis 48', 'resolved']],
                'findings' => [['48', 'extraction', [], 'planned'], ['38', 'missing', [], 'observed'], ['36', 'sealant', ['O'], 'completed']],
                'plan' => ['title' => 'Hirurško vađenje umnjaka 48', 'note' => 'Nakon smirivanja upale; štitnik za zube za košarku.', 'status' => 'accepted', 'steps' => [['48', 'extraction', '', 'planned']]],
                'visits' => [[16, 'Perikoronitis 48, ispiranje, antibiotik. Dogovoreno vađenje.'], [4, 'Kontrola, upala smirena. RTG ortopan: 48 impaktiran.']],
                'bp' => null, 'lab' => ['Zubotehnički laboratorij Dent-Art', 'night_guard', 'gornja vilica', 'ready'], 'consent' => ['extraction', false], 'invoice' => ['Pregled i konsultacije'],
            ],
            [
                'name' => 'Jelena Popović', 'dob' => '1975-10-03', 'contact' => '+387 65 000 023',
                'anamnesis' => "Osteoporoza, prima bisfosfonate (alendronat) tri godine. Bez alergija.\nOprez kod hirurških zahvata (rizik osteonekroze vilice).",
                'allergies' => [],
                'medications' => [['Alendronat', '70 mg jednom sedmično'], ['Vitamin D3', '1000 IU dnevno']],
                'conditions' => [['M81.0', 'Postmenopauzalna osteoporoza', 'active'], ['K08.1', 'Gubitak zuba 36 i 37', 'active']],
                'findings' => [['36', 'missing', [], 'observed'], ['37', 'missing', [], 'observed'], ['35', 'crown', [], 'completed'], ['14', 'root_canal', [], 'completed'], ['14', 'crown', [], 'completed']],
                'plan' => ['title' => 'Parcijalna proteza donje vilice', 'note' => 'Implantati se ne preporučuju zbog bisfosfonata; mobilna parcijalna proteza.', 'status' => 'in_progress', 'steps' => []],
                'visits' => [[45, 'Protetska konsultacija. Zbog bisfosfonata bez implantata.'], [18, 'Otisak za parcijalnu protezu.']],
                'bp' => '130/80', 'lab' => ['Zubotehnički laboratorij Dent-Art', 'partial_denture', '36, 37', 'in_progress'], 'consent' => ['general', true], 'invoice' => ['Pregled i konsultacije'],
            ],
            [
                'name' => 'Dragan Marković', 'dob' => '1958-08-15', 'contact' => '+387 65 000 024',
                'anamnesis' => "Penzioner. Atrijalna fibrilacija, na varfarinu (INR kontrola). Bez alergija.\nPrije vađenja obavezno svjež INR nalaz.",
                'allergies' => [],
                'medications' => [['Varfarin', 'prema INR-u (ciljno 2–3)'], ['Bisoprolol', '5 mg ujutro']],
                'conditions' => [['I48', 'Atrijalna fibrilacija', 'active'], ['K05.3', 'Hronični parodontitis', 'active']],
                'findings' => [['17', 'missing', [], 'observed'], ['27', 'missing', [], 'observed'], ['46', 'implant', [], 'completed'], ['46', 'crown', [], 'completed'], ['31', 'caries', ['L'], 'observed'], ['44', 'extraction', [], 'planned']],
                'plan' => ['title' => 'Vađenje 44 uz INR kontrolu', 'note' => 'INR na dan zahvata do 3,0; lokalna hemostaza, šavovi.', 'status' => 'proposed', 'steps' => [['44', 'extraction', '', 'planned'], ['31', 'filling', 'L', 'planned']]],
                'visits' => [[28, 'Pregled, parodontalni status. Zub 44 rasklaćen III stepen.']],
                'bp' => '145/90', 'lab' => null, 'consent' => ['extraction', false], 'invoice' => ['Pregled i konsultacije'],
            ],
        ];
    }

    /**
     * Cjenovnik za demo usluge (ako ga nema).
     *
     * @return array<string, string> naziv usluge => price_item id
     */
    private function priceItems(): array
    {
        return $this->tx(function (): array {
            $out = [];

            foreach (Service::query()->get() as $service) {
                $spec = self::PRICES[$service->name] ?? null;

                if ($spec === null) {
                    continue;
                }

                $item = PriceItem::query()->where('service_id', $service->id)->first()
                    ?? app(PriceItemService::class)->create($this->organization, [
                        'service_id' => $service->id,
                        'name' => $spec[0],
                        'price_type' => $spec[1],
                        'amount_min' => $spec[2],
                        'currency' => 'BAM',
                        'active' => true,
                    ]);

                $out[$service->name] = $item->id;
            }

            return $out;
        });
    }

    /**
     * @param  array{name: string, dob: string, contact: string, anamnesis: string, allergies: list<array{0: string, 1: string, 2: string}>, medications: list<array{0: string, 1: string}>, conditions: list<array{0: string, 1: string, 2: string}>, findings: list<array{0: string, 1: string, 2: list<string>, 3: string}>, plan: ?array{title: string, note: string, status: string, steps: list<array{0: string, 1: string, 2: string, 3: string}>}, visits: list<array{0: int, 1: string}>, bp: ?string, lab: ?array{0: string, 1: string, 2: string, 3: string}, consent: ?array{0: string, 1: bool}, invoice: list<string>}  $spec
     * @param  array<string, string>  $prices
     */
    private function patient(int $index, array $spec, array $prices): PatientIdentity
    {
        $org = $this->organization->id;
        $dentist = $this->dentists[$index % count($this->dentists)];
        $now = CarbonImmutable::now();

        return $this->tx(function () use ($org, $dentist, $now, $index, $spec, $prices): PatientIdentity {
            $record = app(PatientRegistrar::class)->register(
                ['legal_name' => $spec['name'], 'date_of_birth' => $spec['dob'], 'contact' => $spec['contact']],
                $org,
                null,
                sprintf('%s%03d', self::RECORD_PREFIX, $index + 1),
            );
            $patient = $record->patientIdentity;
            assert($patient instanceof PatientIdentity);

            PracticeRelationship::query()->firstOrCreate(
                ['organization_id' => $org, 'patient_identity_id' => $patient->id],
                ['status' => 'active'],
            );

            $visits = $spec['visits'];
            $firstAt = $now->subDays($visits[0][0])->setTime(9 + $index % 6, 0);

            // Anamneza i alergije se biljeze na prvoj posjeti.
            $anamnesis = app(AnamnesisService::class)->record($org, $patient->id, $dentist, $spec['anamnesis']);
            app(AnamnesisService::class)->sign($anamnesis);
            $record->forceFill(['anamnesis_reviewed_at' => $firstAt])->save();

            foreach ($spec['allergies'] as [$substance, $criticality, $reaction]) {
                app(AllergyService::class)->record($org, $patient->id, $substance, $dentist, null, $criticality, $reaction, 'confirmed', $firstAt);
            }

            $encounters = [];
            foreach ($visits as [$daysAgo, $text]) {
                $at = $now->subDays($daysAgo)->setTime(9 + $index % 6, 0);
                $encounter = app(EncounterService::class)->open($org, $patient->id, $dentist, $this->location->id, $at);
                $note = app(ClinicalNoteService::class)->draft($org, $patient->id, $dentist, 'progress', $text, $encounter->id);
                app(ClinicalNoteService::class)->sign($note);
                app(EncounterService::class)->close($encounter, $at->addMinutes(40));
                $encounters[] = app(EncounterService::class)->sign($encounter->refresh());
            }
            $first = $encounters[0];

            foreach ($spec['medications'] as [$text, $dosage]) {
                app(MedicationService::class)->sign(app(MedicationService::class)->record($org, $patient->id, $dentist, $text, $first->id, null, $dosage, MedicationStatus::Active, $firstAt));
            }

            foreach ($spec['conditions'] as [$code, $text, $status]) {
                app(ConditionService::class)->sign(app(ConditionService::class)->record($org, $patient->id, $dentist, $text, $first->id, $code, ConditionClinicalStatus::from($status), null, $firstAt));
            }

            if ($spec['bp'] !== null) {
                app(ObservationService::class)->sign(app(ObservationService::class)->record($org, $patient->id, $dentist, $first->id, '85354-9', 'Krvni pritisak', $spec['bp'], null, 'mmHg', $firstAt));
            }

            // Odontogram: zateceno stanje i nalazi (kao "Dodaj nalaz" u panelu).
            foreach ($spec['findings'] as [$tooth, $finding, $surfaces, $status]) {
                $this->finding($patient, $dentist, $first, $tooth, OdontogramFinding::from($finding), $surfaces, ToothEventStatus::from($status), $firstAt);
            }

            if ($spec['plan'] !== null) {
                $this->plan($patient, $dentist, $encounters, $spec['plan']);
            }

            if ($spec['lab'] !== null) {
                [$lab, $workType, $teeth, $status] = $spec['lab'];
                LabOrder::query()->create([
                    'organization_id' => $org,
                    'patient_identity_id' => $patient->id,
                    'provider_id' => $dentist,
                    'lab_name' => $lab,
                    'lab_contact' => '+387 51 000 099',
                    'work_type' => $workType,
                    'teeth' => $teeth,
                    'shade' => in_array($workType, ['veneer', 'bridge', 'implant_crown'], true) ? 'A2' : null,
                    'instructions' => 'Demo nalog za laboratoriju.',
                    'due_date' => $now->addDays(7 + $index)->toDateString(),
                    'status' => $status,
                    'lab_price' => $workType === 'aligner' ? 1200 : 250,
                    'currency' => 'BAM',
                ]);
            }

            if ($spec['consent'] !== null) {
                $this->consent($patient, $dentist, $spec['name'], $spec['consent'][0], $spec['consent'][1]);
            }

            $items = array_values(array_filter(array_map(fn (string $s): ?string => $prices[$s] ?? null, $spec['invoice'])));
            if ($items !== []) {
                app(InvoiceService::class)->issue($this->organization, $patient, null, $items);
            }

            return $patient;
        });
    }

    /**
     * @param  list<string>  $surfaces
     */
    private function finding(PatientIdentity $patient, string $dentist, Encounter $encounter, string $tooth, OdontogramFinding $finding, array $surfaces, ToothEventStatus $status, CarbonImmutable $at): void
    {
        $code = FdiToothCode::fromString($tooth);
        $scope = $finding->isSurfaceLevel() && $surfaces !== []
            ? ToothScope::surfaces($code, array_map(fn (string $s): ToothSurface => ToothSurface::from($s), $surfaces))
            : ToothScope::tooth($code);

        app(ToothEventRecorder::class)->record(
            organizationId: $this->organization->id,
            patientIdentityId: $patient->id,
            authorProviderId: $dentist,
            scope: $scope,
            eventType: $finding->eventType(),
            status: $status,
            encounterId: $encounter->id,
            clinicalCode: $finding->value,
            effectiveAt: $at,
        );
    }

    /**
     * @param  list<Encounter>  $encounters
     * @param  array{title: string, note: string, status: string, steps: list<array{0: string, 1: string, 2: string, 3: string}>}  $spec
     */
    private function plan(PatientIdentity $patient, string $dentist, array $encounters, array $spec): void
    {
        $plans = app(TreatmentPlanService::class);
        $plan = $plans->propose($this->organization->id, $patient->id, $dentist, $spec['title'], ['note' => $spec['note']], $encounters[0]->id);

        $target = TreatmentPlanStatus::from($spec['status']);
        if (in_array($target, [TreatmentPlanStatus::Accepted, TreatmentPlanStatus::InProgress], true)) {
            $plan = $plans->transition($plan, TreatmentPlanStatus::Accepted);
            $plan->forceFill(['patient_accepted_at' => $encounters[0]->started_at])->save();
        }
        if ($target === TreatmentPlanStatus::InProgress) {
            $plan = $plans->transition($plan, TreatmentPlanStatus::InProgress);
        }

        $last = $encounters[count($encounters) - 1];

        foreach ($spec['steps'] as [$tooth, $finding, $surfaces, $status]) {
            $code = FdiToothCode::fromString($tooth);
            $findingEnum = OdontogramFinding::from($finding);
            $scope = $surfaces !== '' && $findingEnum->isSurfaceLevel()
                ? ToothScope::surfaces($code, array_map(fn (string $s): ToothSurface => ToothSurface::from($s), str_split($surfaces)))
                : ToothScope::tooth($code);
            $done = $status === 'completed';

            app(ProcedureService::class)->createForScope(
                organizationId: $this->organization->id,
                patientIdentityId: $patient->id,
                authorProviderId: $dentist,
                scope: $scope,
                procedureText: $findingEnum->label().' '.$tooth.($surfaces !== '' ? ' '.$surfaces : ''),
                status: $done ? ProcedureStatus::Completed : ProcedureStatus::Planned,
                encounterId: $done ? $last->id : null,
                treatmentPlanId: $plan->id,
                procedureCode: $findingEnum->value,
                performedAt: $done ? $last->started_at : null,
                effectiveAt: $done ? $last->started_at : CarbonImmutable::now(),
            );
        }
    }

    private function consent(PatientIdentity $patient, string $dentist, string $name, string $template, bool $signed): void
    {
        $consent = TreatmentConsent::query()->create([
            'organization_id' => $this->organization->id,
            'patient_identity_id' => $patient->id,
            'provider_id' => $dentist,
            'template_key' => $template,
            'title' => self::text('practice.consent.'.$template.'_title'),
            'body' => self::text('practice.consent.'.$template.'_body'),
            'status' => 'pending',
        ]);

        $png = $signed ? self::signaturePng() : null;
        if ($png !== null) {
            app(TreatmentConsentService::class)->sign($this->organization->id, $consent->id, $name, 'data:image/png;base64,'.base64_encode($png));
        }
    }

    /**
     * Jedan novi upitnik na cekanju ("Upitnici pacijenata") — pacijent koji tek dolazi.
     */
    private function intake(): void
    {
        app(PatientIntakeService::class)->submit($this->location, 'Mirza Kapetanović', '1988-02-20', '+387 61 000 019', [
            'reason' => 'Bol gore desno pri žvakanju, traje sedam dana.',
            'allergies' => 'Nema',
            'medications' => 'Nema',
            'conditions' => ['asthma'],
            'pregnant' => false,
            'notes' => 'Može dolaziti poslije 15h.',
        ]);
    }

    /**
     * Obavljeni termini u prethodne dvije sedmice i zakazani za narednih pet radnih dana.
     *
     * @param  list<PatientIdentity>  $patients
     * @param  list<string>  $slots
     */
    private function appointments(array $patients, array $slots): int
    {
        $services = $this->tx(fn () => Service::query()->where('booking_mode', 'direct')->orderBy('name')->get()->values());
        $engagements = $this->tx(fn () => ProviderEngagement::query()->where('location_id', $this->location->id)->orderBy('starts_on')->orderBy('id')->get()->values());

        if ($patients === [] || $services->isEmpty() || $engagements->isEmpty()) {
            return 0;
        }

        $tz = $this->location->timezone;
        $today = CarbonImmutable::now($tz)->startOfDay();
        $booked = 0;

        foreach (range(-12, 6) as $offset) {
            $day = $today->addDays($offset);

            if ($day->dayOfWeek === CarbonImmutable::SUNDAY || $day->dayOfWeek === CarbonImmutable::SATURDAY) {
                continue;
            }

            foreach ($engagements as $e => $engagement) {
                // U proslosti po 2 termina dnevno po stomatologu, danas i ubuduce po 4.
                $perDay = min($offset < 0 ? 2 : 4, count($slots));

                for ($k = 0; $k < $perDay; $k++) {
                    $slot = $slots[($k * 2 + $e) % count($slots)];
                    $service = $services->get(($k + $e + $offset + 20) % $services->count());
                    $patient = $patients[($k + $e * 3 + $offset + 40) % count($patients)];

                    if (! $service instanceof Service) {
                        continue;
                    }

                    $start = CarbonImmutable::parse($day->toDateString().' '.$slot, $tz);
                    $booked += $this->book($service, $engagement, $start, $patient) ? 1 : 0;
                }
            }
        }

        return $booked;
    }

    private function book(Service $service, ProviderEngagement $engagement, CarbonImmutable $start, PatientIdentity $patient): bool
    {
        try {
            $appointment = $this->tx(fn (): Appointment => app(BookingService::class)->confirm(
                $service, $this->location, $engagement, $start, $start->addMinutes($service->duration_min), $patient->id,
            ));
        } catch (SlotNoLongerAvailableException) {
            return false;
        }

        $now = CarbonImmutable::now();
        $end = $start->addMinutes($service->duration_min);
        $lifecycle = app(AppointmentLifecycleService::class);

        $this->tx(function () use ($appointment, $lifecycle, $now, $start, $end): void {
            if ($end->lessThanOrEqualTo($now)) {
                $lifecycle->start($appointment);
                $lifecycle->complete($appointment);
            } elseif ($start->lessThanOrEqualTo($now)) {
                $lifecycle->start($appointment);
            }
        });

        return true;
    }

    /**
     * Sinteticki potpis (krivulja) za potpisane demo saglasnosti; null bez GD ekstenzije.
     */
    private static function signaturePng(): ?string
    {
        if (! function_exists('imagecreatetruecolor')) {
            return null;
        }

        $img = imagecreatetruecolor(400, 120);
        imagefill($img, 0, 0, (int) imagecolorallocate($img, 255, 255, 255));
        $ink = (int) imagecolorallocate($img, 20, 40, 90);
        imagesetthickness($img, 3);
        $prev = null;
        for ($x = 20; $x <= 380; $x += 4) {
            $y = (int) (60 + 30 * sin($x / 18) * cos($x / 70));
            if ($prev !== null) {
                imageline($img, $prev[0], $prev[1], $x, $y, $ink);
            }
            $prev = [$x, $y];
        }

        ob_start();
        imagepng($img);
        $png = (string) ob_get_clean();

        return $png !== '' ? $png : null;
    }

    private static function text(string $key): string
    {
        $value = __($key, [], 'bs');

        return is_string($value) ? $value : $key;
    }

    /**
     * Upis i citanje tenant tabela su pod FORCE RLS: svaka transakcija prvo postavi
     * `dentalhub.organization_id` (isto sto radi ResolveTenant za HTTP zahtjev).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function tx(callable $callback): mixed
    {
        try {
            return DB::transaction(function () use ($callback): mixed {
                app(SetsPostgresTenantVariable::class)->set($this->organization->id);

                return $callback();
            });
        } catch (SlotNoLongerAvailableException $e) {
            throw $e;
        } catch (Throwable $e) {
            $this->command->error('DemoClinicalSeeder: '.$e->getMessage());

            throw $e;
        }
    }
}
