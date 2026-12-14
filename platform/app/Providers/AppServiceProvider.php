<?php

namespace App\Providers;

use App\Domain\Availability\AvailabilityOpenNowResolver;
use App\Domain\Billing\Fiscalization\FiscalizationRouter;
use App\Domain\Billing\Fiscalization\Ofs\FiscalOutboxService;
use App\Domain\Billing\FiscalizationAdapter;
use App\Domain\Billing\InvoiceService;
use App\Domain\Billing\NullFiscalizationAdapter;
use App\Domain\Billing\Plans\EnforcePlanLimits;
use App\Domain\Billing\Refunds\RefundGatewaySelector;
use App\Domain\Billing\Subscriptions\SubscriptionGatewaySelector;
use App\Domain\CalendarSync\ExternalCalendar;
use App\Domain\CalendarSync\GoogleCalendarAdapter;
use App\Domain\Directory\Contracts\OpenNowResolver;
use App\Domain\Documents\ClamAvScanner;
use App\Domain\Identity\CurrentUserContext;
use App\Domain\Messaging\CascadeClientMessageSender;
use App\Domain\Messaging\ClientMessageSender;
use App\Domain\Notifications\CascadingReminderChannel;
use App\Domain\Notifications\ChannelCascade;
use App\Domain\Notifications\PatientChannelDirectory;
use App\Domain\Notifications\PatientChannelIdentityDirectory;
use App\Domain\Notifications\ReminderMessageComposer;
use App\Domain\Scheduling\NullReminderChannel;
use App\Domain\Scheduling\ReminderChannel;
use App\Enums\DocumentLinkType;
use App\Http\Middleware\ResolveTenantForLivewireUpdate;
use App\Models\AccessAuditLog;
use App\Models\Appointment;
use App\Models\AppointmentDeposit;
use App\Models\ClientPackage;
use App\Models\CommissionRule;
use App\Models\ConsentGrant;
use App\Models\Document;
use App\Models\Guardianship;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\LocationClosure;
use App\Models\LocationLanguage;
use App\Models\LocationOpeningHour;
use App\Models\Organization;
use App\Models\OrganizationPatientRecord;
use App\Models\Payment;
use App\Models\PriceItem;
use App\Models\ProviderAbsence;
use App\Models\ProviderCredential;
use App\Models\ProviderEducation;
use App\Models\ProviderEngagement;
use App\Models\ProviderLanguage;
use App\Models\ProviderLicense;
use App\Models\ProviderProfile;
use App\Models\Resource;
use App\Models\Review;
use App\Models\Service;
use App\Models\ServicePackage;
use App\Models\SponsoredCampaign;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Models\Voucher;
use App\Policies\AccessAuditLogPolicy;
use App\Policies\AppointmentDepositPolicy;
use App\Policies\AppointmentPolicy;
use App\Policies\ClientPackagePolicy;
use App\Policies\CommissionRulePolicy;
use App\Policies\ConsentGrantPolicy;
use App\Policies\DocumentPolicy;
use App\Policies\GuardianshipPolicy;
use App\Policies\LocationClosurePolicy;
use App\Policies\LocationLanguagePolicy;
use App\Policies\LocationOpeningHourPolicy;
use App\Policies\LocationPolicy;
use App\Policies\OrganizationPatientRecordPolicy;
use App\Policies\OrganizationPolicy;
use App\Policies\ProviderAbsencePolicy;
use App\Policies\ProviderCredentialPolicy;
use App\Policies\ProviderEducationPolicy;
use App\Policies\ProviderEngagementPolicy;
use App\Policies\ProviderLanguagePolicy;
use App\Policies\ProviderLicensePolicy;
use App\Policies\ProviderProfilePolicy;
use App\Policies\ResourcePolicy;
use App\Policies\ReviewPolicy;
use App\Policies\ServicePackagePolicy;
use App\Policies\ServicePolicy;
use App\Policies\SponsoredCampaignPolicy;
use App\Policies\SubscriptionPaymentPolicy;
use App\Policies\SubscriptionPolicy;
use App\Policies\VoucherPolicy;
use App\Support\Audit\AuditLogger;
use App\Support\Audit\ChangeAuditObserver;
use App\Support\Audit\ReadAuditAggregator;
use App\Support\Audit\SensitiveModelObserver;
use App\Support\Localization\VendorLocaleAliasLoader;
use App\Support\Tenancy\DisplayTimezone;
use App\Support\Tenancy\TenantContext;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Osjetljivi klinički modeli (RLS-pokrivene tabele, ADR-0007) čije čitanje se automatski
     * auditira preko SensitiveModelObserver — vidi tasks.md T004 Zadatak 4 i
     * app/Support/Audit/ReadAuditAggregator za obrazloženje agregacije po upitu, ne po redu.
     *
     * @var list<class-string<Model>>
     */
    private const array AUDITED_SENSITIVE_MODELS = [
        OrganizationPatientRecord::class,
        Document::class,
        Appointment::class,
        // Spec 002 PX-17/PX-18: potpisane saglasnosti i laboratorijski nalozi (nalaz Codex #10).
    ];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(RefundGatewaySelector::class);
        $this->app->singleton(SubscriptionGatewaySelector::class);
        $this->app->bind(ClamAvScanner::class, fn (): ClamAvScanner => ClamAvScanner::fromConfig());

        // ZADATAK 5 (Availability <-> Directory spajanje): AvailabilityOpenNowResolver postaje
        // PODRAZUMIJEVANA implementacija OpenNowResolver, zamjenjujuci privremeni
        // LocationOpeningHoursOpenNowResolver — vidi napomenu za spajanje u
        // App\Domain\Directory\Contracts\OpenNowResolver. Razlika: kanonska implementacija
        // ukljucuje `public_holidays`, sto privremena verzija namjerno ne zna.
        $this->app->bind(OpenNowResolver::class, AvailabilityOpenNowResolver::class);

        // T1206 + regionalna fiskalizacija: FiscalizationRouter je produkcijski bind. Sam ne
        // govori nijedan fiskalni protokol — odredi jurisdikciju organizacije (country_code +
        // subdivision_code) i delegira na jurisdikcijski adapter (FBiH/RS/Srbija/MK), pa upise
        // fiskalni trag na fakturu. Fail-closed: nepoznata ili nekonfigurisana jurisdikcija baca
        // izuzetak, nikad tihi no-op.
        //
        // Lokalno ostaje Null: config/fiscalization.php je po defaultu sve `enabled=false`, pa bi
        // cist bind na router znacio da markPaid() u dev-u puca odmah. To je tacno ponasanje za
        // staging/produkciju, ali bi blokiralo lokalni rad.
        $this->app->bind(
            FiscalizationAdapter::class,
            $this->app->isLocal() ? NullFiscalizationAdapter::class : FiscalizationRouter::class,
        );

        // OFS (RS) outbox: InvoiceService dobija FiscalOutboxService eksplicitno (parametar je
        // opcion da `new InvoiceService($adapter)` u postojecim testovima ostane validan, a
        // kontejner opcione parametre sa default vrijednoscu ne autowire-uje).
        $this->app->bind(
            InvoiceService::class,
            fn (): InvoiceService => new InvoiceService(
                $this->app->make(FiscalizationAdapter::class),
                $this->app->make(FiscalOutboxService::class),
            ),
        );

        // T306: isti adapter obrazac kao fiskalizacija — stvarni SMS/email provajder je otvorena
        // odluka (DPIA § Records of Processing), NullReminderChannel do tada. Servis ima i
        // sopstveni fallback na Null implementaciju, bind postoji radi konzistentnosti i
        // eksplicitnosti tacke zamjene.
        $this->app->bind(PatientChannelDirectory::class, PatientChannelIdentityDirectory::class);

        // Messaging kaskada (telegram -> viber -> whatsapp -> sms) kao ReminderChannel. MORA kroz
        // closure: $delegate je tipiziran kao ReminderChannel, pa bi ga kontejner rijesio kroz
        // ovaj isti bind i upao u beskonacnu rekurziju. NullReminderChannel ostaje delegat za
        // kanale koje kaskada ne pokriva (email/push).
        $this->app->bind(ReminderChannel::class, static fn (Application $app): ReminderChannel => new CascadingReminderChannel(
            $app->make(ChannelCascade::class),
            new ReminderMessageComposer,
            new NullReminderChannel,
        ));

        // CRM i prepiska (rodjendanska cestitka, ponuda sa liste cekanja, masovna obavijest) salju
        // kroz istu kaskadu; testovi vezuju fake iza ovog interfejsa.
        $this->app->bind(ClientMessageSender::class, CascadeClientMessageSender::class);

        // Vanjski kalendar (Google); testovi vezuju fake iza interfejsa. Bez flag-a i kredencijala nema poziva.
        $this->app->bind(ExternalCalendar::class, GoogleCalendarAdapter::class);

        // Prevodi paketa za srpski (Filament ih drzi pod `sr_Latn`/`sr_Cyrl`, mi vodimo `sr` i
        // `sr-Cyrl`). Bez ovoga su oba Filament panela u produkciji bila NA ENGLESKOM — vidi
        // App\Support\Localization\VendorLocaleAliasLoader za cijelu pricu.
        //
        // `extend`, ne `singleton`: zamjena se dogadja pri prvom razrjesenju, a paketi svoje lang
        // putanje registruju kroz `callAfterResolving('translator')` — dakle poslije, na OVOJ
        // instanci. Fajl sistem i lang putanju uzima od kontejnera, isto kao Laravelov original.
        $this->app->extend(
            'translation.loader',
            static fn (mixed $loader, Application $app): VendorLocaleAliasLoader => new VendorLocaleAliasLoader(
                $app->make('files'),
                $app->langPath(),
            ),
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->registerLivewireUpdateRoute();
        // ADR T-0006: baza i aplikacija su UTC; osoblje unosi i vidi vrijeme u zoni lokacije biznisa.
        FilamentTimezone::set(fn (): string => $this->app->make(DisplayTimezone::class)->resolve());

        // ADR-0017 napomena o Sanctumovoj migraciji (namjerno bez koda ovdje):
        // Sanctum 4 svoju migraciju SAMO nudi za objavljivanje (`publishesMigrations`), ne ucitava
        // je automatski — pa `Sanctum::ignoreMigrations()` ne postoji i nije potreban. Vazno je da
        // se ta migracija NIKAD ne objavi: radi `morphs('tokenable')` sa BIGINT ID-em, a `users.id`
        // je uuid, pa se token s njom ne bi mogao vezati za korisnika. Umjesto nje koristimo
        // vlastitu (0001_01_01_000020) sa `uuidMorphs`, kako i nalaze ADR-0013 (migracije su izvor
        // istine, CI poredi db/schema.sql).

        // Ustav §3/§4: strogi Eloquent modeli u lokalnom razvoju otkrivaju greske u
        // odnosima/atributima ranije, umjesto da tiho vrate netacne podatke.
        Model::shouldBeStrict($this->app->isLocal());

        // Ustav §4: audit log i klinicki zapis su append-only. Ova komanda sprjecava
        // slucajno pokretanje destruktivnih naredbi (truncate/drop/...) u produkciji.
        DB::prohibitDestructiveCommands($this->app->isProduction());

        // T401: nakon prijave, izaberi default aktivnu organizaciju u sesiju (TenantResolver je čita).
        // NE registruje se ovdje: Laravel 12 sam otkriva listenere u app/Listeners (handle(Login $e)),
        // pa je eksplicitni Event::listen izvrsavao SelectActiveOrganizationOnLogin DVAPUT po prijavi.
        // Test: tests/Unit/Events/ListenerRegistrationTest.

        // T806 / docs/agents/RECIPES.md "Recept: novi javni endpoint" tacka 2: anonimni pristup
        // ima rate limit po IP-u; hitni endpoint dobija blazi limit jer je blokiranje hitnog
        // zahtjeva sigurnosni rizik, ne UX detalj (nikad CAPTCHA na tom putu).
        RateLimiter::for('contact', static fn (Request $request) => [Limit::perMinute(2)->by($request->ip() ?? 'unknown'), Limit::perHour(8)->by($request->ip() ?? 'unknown')]);
        RateLimiter::for('public', static fn (Request $request) => Limit::perMinute(60)->by($request->ip() ?? 'unknown'));
        RateLimiter::for('public-emergency', static fn (Request $request) => Limit::perMinute(120)->by($request->ip() ?? 'unknown'));

        // Pacijentski login i OTP korak. Kljuc je email+IP, ne samo IP: kljuc po samom IP-u bi
        // dozvolio da jedan napadac zakljuca tudji nalog (i, iza NAT-a, cijelu ordinaciju), a
        // kljuc po samom emailu bi dozvolio distribuiran napad. Zasto uopste treba: config/auth.php
        // ima jedan guard nad jednom `users` tabelom, pa /patient/login pogadja i kredencijale
        // osoblja — bez ovoga bi bio neogranicen ulaz koji obesmisljava Filamentov limit 5/min.
        RateLimiter::for('patient-login', static function (Request $request): Limit {
            $email = $request->input('email');

            return Limit::perMinute(5)->by(sprintf(
                '%s|%s',
                is_string($email) ? mb_strtolower($email) : 'no-email',
                $request->ip() ?? 'unknown',
            ));
        });

        // Javni zahtjev za brisanje naloga: po IP-u I po adresi (hash), da se ne moze ni zatrpati tudji sandučić
        // ni skenirati postojanje naloga. Odgovor je isti za svaku adresu (vidi AccountDeletionService).
        RateLimiter::for('account-deletion', static function (Request $request): array {
            $email = $request->input('email');

            return [
                Limit::perHour(10)->by('ip|'.($request->ip() ?? 'unknown')),
                Limit::perHour(3)->by('mail|'.hash('sha256', is_string($email) ? mb_strtolower(trim($email)) : 'no-email')),
            ];
        });

        // Singleton tenant konteksta koji BelongsToTenant global scope i tenancy middleware
        // dijele u toku istog requesta/joba (app/Support/Tenancy).
        $this->app->singleton(TenantContext::class, static fn (): TenantContext => new TenantContext);
        $this->app->scoped(DisplayTimezone::class);

        // tasks.md T004: isti obrazac kao TenantContext, ali za autentikovanog korisnika (vidi
        // App\Domain\Identity\CurrentUserContext za obrazloženje zašto ne koristimo Auth::user()).
        $this->app->singleton(CurrentUserContext::class, static fn (): CurrentUserContext => new CurrentUserContext);

        // AuditLogger i ReadAuditAggregator baferuju dogadjaje tokom requesta — moraju biti
        // singleton da middleware, policy sloj i observeri dijele isti bafer (Zadatak 4).
        $this->app->singleton(AuditLogger::class);
        $this->app->singleton(ReadAuditAggregator::class);

        // Ustav §4 "potpuna auditabilnost čitanja osjetljivih podataka": observer se registruje
        // ovdje (ne preko traita u modelu) jer app/Models/** nije u dosegu ovog taska.
        foreach (self::AUDITED_SENSITIVE_MODELS as $sensitiveModel) {
            $sensitiveModel::observe(SensitiveModelObserver::class);
        }

        // tasks.md T101 "promjene organizacije/lokacije se audituju": ChangeAuditObserver
        // auditira PISANJE (create/update/delete), za razliku od SensitiveModelObserver koji
        // auditira CITANJE kliničkih modela.
        Location::observe(ChangeAuditObserver::class);
        Resource::observe(ChangeAuditObserver::class);
        Organization::observe(ChangeAuditObserver::class);
        LocationOpeningHour::observe(ChangeAuditObserver::class);
        LocationLanguage::observe(ChangeAuditObserver::class);
        Service::observe(ChangeAuditObserver::class);
        // T107 "svaka izmjena licence i verifikacije se audituje": ProviderLicense nije tenant-owned
        // (globalni, vezan za Provider), pa ChangeAuditObserver ovdje upisuje acting_organization_id
        // = null (platform admin ne djeluje u ime nijedne organizacije) — isti obrazac kao Organization.
        ProviderLicense::observe(ChangeAuditObserver::class);
        LocationClosure::observe(ChangeAuditObserver::class);
        ProviderEngagement::observe(ChangeAuditObserver::class);
        ProviderProfile::observe(ChangeAuditObserver::class);
        // Spec 002 PX-04: finansijski zapisi se audituju pri svakoj izmjeni (bez klinickih podataka).
        PriceItem::observe(ChangeAuditObserver::class);
        Invoice::observe(ChangeAuditObserver::class);
        Payment::observe(ChangeAuditObserver::class);
        ProviderLanguage::observe(ChangeAuditObserver::class);
        // T108: izmjene obrazovanja/credentiala i njihove verifikacije se audituju — isti
        // obrazac kao ProviderLicense (T107, globalna provider tabela bez organization_id).
        ProviderEducation::observe(ChangeAuditObserver::class);
        ProviderCredential::observe(ChangeAuditObserver::class);
        ProviderAbsence::observe(ChangeAuditObserver::class);
        // T201: OrganizationPatientRecord je administrativni karton (record_scope: administrative,
        // ne clinical — vidi OrganizationPatientRecordPolicy klasni komentar), isti obrazac kao
        // Location/Organization, ne kao Encounter/ClinicalNote/Allergy (klinicki zapisi imaju
        // samo SensitiveModelObserver citanje, autor/vrijeme vec nose na redu, ne dupliraju se
        // ovdje pisanim audit logom).
        OrganizationPatientRecord::observe(ChangeAuditObserver::class);
        // P2-03: promjene pretplate/plana (probni period, promjena plana, istek) se audituju.
        Subscription::observe(ChangeAuditObserver::class);

        // P2-03: ogranicenja plana (clanovi tima, lokacije, termini/mjesec) su tvrda granica na
        // kreiranju, pa je ne moze zaobici nijedan ulaz (panel, javno zakazivanje, API, servisi).
        // T-10: svaka promjena depozita (uplata, povrat, zadrzavanje, istek) se audituje.
        AppointmentDeposit::observe(ChangeAuditObserver::class);
        // T-09: ponuda i prodaja paketa te izdavanje/iskoristenje bonova (stanje, rok, status) se
        // audituju; dnevnici package_redemptions/voucher_transactions su dodatno append-only u bazi.
        ServicePackage::observe(ChangeAuditObserver::class);
        CommissionRule::observe(ChangeAuditObserver::class);
        ClientPackage::observe(ChangeAuditObserver::class);
        Voucher::observe(ChangeAuditObserver::class);

        Location::observe(EnforcePlanLimits::class);
        ProviderEngagement::observe(EnforcePlanLimits::class);
        Appointment::observe(EnforcePlanLimits::class);

        // tasks.md T004 Zadatak 3: policy klase delegiraju na AccessEvaluator (app/Support/Authorization).
        // Horizon (/horizon) je u produkciji zatvoren za sve dok ovaj gate ne kaze drugacije:
        // samo platformski administrator, isto kao platformski panel.
        Gate::define('viewHorizon', fn (?User $user = null): bool => $user?->is_platform_admin === true);

        Gate::policy(OrganizationPatientRecord::class, OrganizationPatientRecordPolicy::class);
        Gate::policy(Document::class, DocumentPolicy::class);
        Gate::policy(Appointment::class, AppointmentPolicy::class);
        Gate::policy(ConsentGrant::class, ConsentGrantPolicy::class);
        Gate::policy(AccessAuditLog::class, AccessAuditLogPolicy::class);
        Gate::policy(ProviderLicense::class, ProviderLicensePolicy::class);
        Gate::policy(LocationClosure::class, LocationClosurePolicy::class);
        Gate::policy(Location::class, LocationPolicy::class);
        Gate::policy(Resource::class, ResourcePolicy::class);
        Gate::policy(Organization::class, OrganizationPolicy::class);
        Gate::policy(LocationOpeningHour::class, LocationOpeningHourPolicy::class);
        Gate::policy(LocationLanguage::class, LocationLanguagePolicy::class);
        Gate::policy(Service::class, ServicePolicy::class);
        Gate::policy(Review::class, ReviewPolicy::class);
        Gate::policy(SponsoredCampaign::class, SponsoredCampaignPolicy::class);
        Gate::policy(Subscription::class, SubscriptionPolicy::class);
        Gate::policy(SubscriptionPayment::class, SubscriptionPaymentPolicy::class);
        Gate::policy(AppointmentDeposit::class, AppointmentDepositPolicy::class);
        Gate::policy(ServicePackage::class, ServicePackagePolicy::class);
        Gate::policy(CommissionRule::class, CommissionRulePolicy::class);
        Gate::policy(ClientPackage::class, ClientPackagePolicy::class);
        Gate::policy(Voucher::class, VoucherPolicy::class);
        Gate::policy(ProviderEngagement::class, ProviderEngagementPolicy::class);
        Gate::policy(ProviderProfile::class, ProviderProfilePolicy::class);
        Gate::policy(ProviderLanguage::class, ProviderLanguagePolicy::class);
        Gate::policy(ProviderEducation::class, ProviderEducationPolicy::class);
        Gate::policy(ProviderCredential::class, ProviderCredentialPolicy::class);
        Gate::policy(ProviderAbsence::class, ProviderAbsencePolicy::class);
        // T203/T206: Encounter/ClinicalNote/Allergy vec gore registrovani; Medication/Condition
        // prate isti EvaluatesAccess obrazac (AllergyPolicy), TreatmentPlan/Procedure isto
        // (EncounterPolicy) — svi cetiri su novi u ovoj sesiji.
        // T405: Guardianship autorizacija (da li JA smijem djelovati kao staratelj OVOG pacijenta
        // upravo sada) delegira na App\Domain\Clinical\Patient\GuardianshipService::canAccess(),
        // ne duplira valid_range logiku u samoj Policy.
        Gate::policy(Guardianship::class, GuardianshipPolicy::class);

        // document_links.linked_type cuva kratke nazive (schema.sql sekcija 10 CHECK), ne FQCN
        // kako Eloquent morphTo po defaultu ocekuje — morph map prevodi izmedju njih za
        // DocumentLink::linked().
        Relation::morphMap([
            DocumentLinkType::Appointment->value => Appointment::class,
        ]);
    }

    /**
     * Livewire update ruta sa tenant kontekstom za Practice panel (spec 002). `web` grupa je ista
     * kao na Livewire-ovoj podrazumijevanoj ruti; ResolveTenantForLivewireUpdate dodaje
     * ResolveTenant + RequireTenant OKO izvrsavanja komponente, sto persistent middleware ne moze
     * (vidi obrazlozenje u toj klasi).
     */
    private function registerLivewireUpdateRoute(): void
    {
        Livewire::setUpdateRoute(
            fn (array $handle) => Route::post('/livewire/update', $handle)
                ->middleware(['web', ResolveTenantForLivewireUpdate::class]),
        );
    }
}
