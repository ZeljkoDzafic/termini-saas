<?php

use App\Domain\Platform\SystemStatus;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// T306: podsjetnici za termine — komanda je idempotentna po pozivu (deduplikacija u
// AppointmentReminderService), pa je hourly bezbjedan interval za 24h prozor.
//
// withoutOverlapping je OBAVEZAN dok je slanje sinhrono (bez queue/backoff — poznato
// ogranicenje, vidi NOTIFICATIONS-SETUP.md): kaskada po pacijentu u najgorem slucaju trosi
// ~40s (4 kanala × timeout 10s), pa ordinacija sa nekoliko desetina podsjetnika po prolazu
// lako premasi sat vremena. Bez ovoga bi se sljedeci hourly prolaz pokrenuo NAD ISTIM
// terminima dok prethodni jos salje — dedup u AppointmentReminderService radi nad vec
// UPISANIM notification_log redom, pa dva paralelna prolaza mogu oba proci provjeru prije
// nego ijedan upise i pacijent dobije duplu poruku. Lock se drzi najvise 2h (ako proces
// pukne, lock istekne i sljedeci prolaz nastavi umjesto da stane zauvijek).
Schedule::command('appointments:send-reminders')->hourly()->withoutOverlapping(120);
// Spec 006: e-mail podsjetnici za rezervacije stolova + istek liste cekanja (idempotentno po `reminder_sent_at`).
Schedule::command('tables:send-reminders')->hourly()->withoutOverlapping(120);
// Zahvalnica i link za ocjenu poslije posjete (samo izmedju 9 i 20 h, da ne budi pacijente).
Schedule::command('appointments:post-visit')->hourly()->between('9:00', '20:00')->withoutOverlapping(120);

// T110: upozorenja o skorom isteku licence — jednom dnevno je dovoljno (prozor je u danima),
// komanda je idempotentna (dedup po licenci+datumu isteka u notification_log).
Schedule::command('licenses:notify-expiring')->dailyAt('06:00')->withoutOverlapping(120);

// Ustav §4 / DEPLOYMENT.md § Release gate: mjesecne particije access_audit_logs moraju
// postojati UNAPRIJED (tekuci + sljedeci mjesec) — dnevno jer je idempotentna, a dnevni ritam
// tolerise i visednevni ispad schedulera prije kraja mjeseca.
Schedule::command('audit:ensure-partitions')->dailyAt('03:00');

// Otkucaj schedulera za platformski pregled sistema (App\Domain\Platform\SystemStatus): ako
// cron/scheduler kontejner stane, podsjetnici tiho prestaju — ovo to cini vidljivim.
Schedule::call(fn () => Cache::forever(SystemStatus::HEARTBEAT_KEY, now()->toIso8601String()))
    ->everyMinute()
    ->name('platform-scheduler-heartbeat');

// Antivirus: dokumenti koji su ostali `pending` (skener bio nedostupan) idu ponovo na skeniranje.
Schedule::command('documents:scan-pending')->everyTenMinutes()->withoutOverlapping(30);

// CRM: rodjendanska cestitka klijentima sa pristankom za marketing (po biznisu, jednom godisnje).
Schedule::command('crm:birthday-greetings')->dailyAt('09:00')->withoutOverlapping(120);

// Lista cekanja: istekle ponude oslobodjenog termina prelaze na sljedeceg kandidata.
Schedule::command('waitlist:expire-offers')->everyFiveMinutes()->withoutOverlapping(10);

// Kalendar: uvoz zauzeca iz Google kalendara pruzaoca (radi samo uz feature flag i kredencijale).
Schedule::command('calendar:sync-pull')->everyTenMinutes()->withoutOverlapping(10);
// P2-03: istekao probni period -> Free plan (idempotentno, jednom dnevno je dovoljno).
Schedule::command('subscriptions:expire-trials')->dailyAt('02:30')->withoutOverlapping(60);

// T-10: termin koji ceka depozit se oslobadja kad istekne rok za uplatu (idempotentno).
Schedule::command('deposits:expire-unpaid')->everyFiveMinutes()->withoutOverlapping(10);

// T-09: bonovi i paketi kojima je istekao rok prelaze u `expired` (idempotentno).
Schedule::command('billing:expire-vouchers-and-packages')->dailyAt('03:30')->withoutOverlapping(60);

// Brisanje naloga: po isteku grace perioda (config/privacy.php) nalog se anonimizira; idempotentno.
Schedule::command('accounts:process-deletions')->dailyAt('04:10')->withoutOverlapping(60);

// Ponovni termin (recall): sedmicno, samo klijenti s marketinskim pristankom za namjenu `recall` (port iz dental-saas PX-32).
Schedule::command('clients:recall-invites')->weeklyOn(2, '10:00')->withoutOverlapping(120);

// Retention pregled dokumenata: nalazi dokumente oznacene za uklanjanje kojima je retain_until istekao. Dry-run dok
// RETENTION_APPLY nije ukljucen (vlasnik/DPO potvrdio raspored); cak ni --apply nikad ne brise, samo oznaci i auditira
// (App\Console\Commands\ReviewDocumentRetention). Rokovi cuvanja po drzavi su NEPOTVRDJENI (advokat).
Schedule::command('documents:retention-review', config('retention.apply') ? ['--apply'] : [])
    ->dailyAt('04:00')
    ->withoutOverlapping(120);

// Fiskalizacija (OFS, RS): slanje dospjelih zahtjeva i razrjesavanje nepoznatog ishoda. Komande ne
// rade nista dok je platformski prekidac fiscalization.jurisdictions.ba-srp.enabled iskljucen.
Schedule::command('fiscal:process')->everyMinute()->withoutOverlapping(10);
Schedule::command('fiscal:reconcile')->everyFiveMinutes()->withoutOverlapping(10);

// Naplata pretplate (PAYMENTS_DRIVER=manual): podsjetnik za rucne naloge kojima rok placanja istice.
Schedule::command('subscription-payments:remind')->dailyAt('09:00')->withoutOverlapping(30);
