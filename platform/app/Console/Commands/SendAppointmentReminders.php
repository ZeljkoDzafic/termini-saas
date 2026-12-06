<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Scheduling\AppointmentReminderService;
use App\Models\Organization;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * T306: prolazi kroz sve organizacije i za svaku (u njenom tenant kontekstu — BelongsToTenant
 * scope tada vazi za Appointment i NotificationLog) evidentira podsjetnike za potvrdjene
 * termine koji pocinju unutar config('scheduling.reminders.window_minutes') prozora.
 *
 * Idempotentna po pozivu (deduplikacija u AppointmentReminderService), pa je bezbjedna za
 * cesto pokretanje. Registracija u scheduler ide u routes/console.php (van dosega ovog taska):
 * Schedule::command('appointments:send-reminders')->hourly().
 */
final class SendAppointmentReminders extends Command
{
    protected $signature = 'appointments:send-reminders';

    protected $description = 'Evidentira SMS/email (i opcione WhatsApp) podsjetnike za potvrdjene termine u notification_log — samo metapodaci, nikad sadrzaj poruke.';

    public function handle(AppointmentReminderService $reminders, TenantContext $tenantContext, SetsPostgresTenantVariable $variable): int
    {
        $written = 0;

        /** @var list<string> $organizationIds */
        $organizationIds = Organization::query()->pluck('id')->all();

        foreach ($organizationIds as $organizationId) {
            // Komanda nema HTTP middleware: RLS varijabla u transakciji, po ordinaciji.
            $written += count(DB::transaction(function () use ($organizationId, $reminders, $tenantContext, $variable): array {
                $variable->set((string) $organizationId);

                return $tenantContext->runFor((string) $organizationId, static fn (): array => $reminders->sendDueReminders());
            }));
        }

        $this->info(sprintf('Upisano %d podsjetnika u notification_log.', $written));

        return self::SUCCESS;
    }
}
