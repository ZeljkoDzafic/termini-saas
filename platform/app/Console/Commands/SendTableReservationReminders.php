<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Tables\TableReservationNotifier;
use App\Domain\Tables\TableWaitlistService;
use App\Enums\AppointmentStatus;
use App\Mail\TableReservationMail;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\TableReservation;
use App\Support\Tenancy\CrossTenantAccess;
use App\Support\Tenancy\RunsInTenant;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Spec 006: e-mail podsjetnik za rezervacije stolova (zadani kanal) i istek protekle liste cekanja. Podsjetnik za rezervaciju koja pocinje
 * u sljedecih `--hours` sati (zadano 24), najkasnije 2 h prije pocetka i samo ako je potvrda poslata prije bar sat vremena (bez dvostruke poruke
 * pri rezervaciji u zadnji cas). Idempotentno (`reminder_sent_at`). SMS i messaging kanali idu postojecom komandom appointments:send-reminders.
 */
final class SendTableReservationReminders extends Command
{
    protected $signature = 'tables:send-reminders {--hours=24}';

    protected $description = 'Salje e-mail podsjetnike za rezervacije stolova i zatvara protekle unose liste cekanja.';

    public function handle(TableReservationNotifier $notifier, TableWaitlistService $waitlist): int
    {
        $sent = 0;
        $hours = max(1, (int) $this->option('hours'));
        $now = CarbonImmutable::now();

        /** @var list<Location> $locations */
        // Popis svih biznisa sa rezervacijom stola (i neobjavljenih) je sistemski posao bez tenant konteksta: RLS na `locations` ga dopusta samo u platformskom kontekstu.
        $locations = CrossTenantAccess::asPlatformAdmin(static fn (): array => Location::withoutTenantScope()->where('table_booking_enabled', true)->get()->all());

        foreach ($locations as $location) {
            $sent += (int) RunsInTenant::run($location->organization_id, function () use ($location, $notifier, $waitlist, $now, $hours): int {
                $waitlist->expirePast($location);
                $count = 0;

                $due = TableReservation::query()
                    ->where('location_id', $location->id)
                    ->whereNull('reminder_sent_at')
                    ->whereHas('appointment', fn ($q) => $q
                        ->where('status', AppointmentStatus::Confirmed->value)
                        ->whereRaw('lower(slot) >= ?', [$now->addHours(2)->toIso8601String()])
                        ->whereRaw('lower(slot) < ?', [$now->addHours($hours)->toIso8601String()]))
                    ->where(fn ($q) => $q->whereNull('confirmation_sent_at')->orWhere('confirmation_sent_at', '<=', $now->subHour()))
                    ->with('appointment')
                    ->get();

                foreach ($due as $reservation) {
                    if ($reservation->appointment instanceof Appointment && $notifier->send($reservation->appointment, TableReservationMail::REMINDER)) {
                        $count++;
                    }
                }

                return $count;
            });
        }

        $this->info(sprintf('Poslato %d podsjetnika za rezervacije stolova.', $sent));

        return self::SUCCESS;
    }
}
