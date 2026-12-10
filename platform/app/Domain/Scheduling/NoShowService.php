<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Enums\AppointmentStatus;
use App\Events\AppointmentNoShow;
use App\Models\Appointment;
use App\Models\AppointmentResource;
use App\Models\ProviderBusyInterval;
use App\Models\WaitlistEntry;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * T305: pacijent koji ne dodje na potvrdjen termin oslobadja resurs (isto kao otkazivanje) i po
 * zelji ponudi prvi slot listi cekanja — jedina razlika prema CancellationService je status
 * ('no_show' umjesto 'cancelled') i sto se moze primijeniti samo na termine koji su vec bili
 * potvrdjeni (ne-dosli zahtjev/hold nije "no-show" u klinickom smislu, samo istekao/odbijen).
 */
final class NoShowService
{
    public function __construct(private readonly WaitlistService $waitlist, private readonly ?WaitlistOfferService $offers = null) {}

    public function markNoShow(Appointment $appointment): ?WaitlistEntry
    {
        if ($appointment->status !== AppointmentStatus::Confirmed && $appointment->status !== AppointmentStatus::CheckedIn) {
            throw new RuntimeException(sprintf(
                'Samo potvrdjen ili prijavljen termin moze biti oznacen kao no-show (appointment %s ima status %s).',
                $appointment->id,
                $appointment->status->value,
            ));
        }

        DB::transaction(function () use ($appointment): void {
            $appointment->status = AppointmentStatus::NoShow;
            $appointment->save();

            ProviderBusyInterval::query()
                ->where('appointment_id', $appointment->id)
                ->where('active', true)
                ->update(['active' => false]);

            AppointmentResource::query()
                ->where('appointment_id', $appointment->id)
                ->where('active', true)
                ->update(['active' => false]);
        });

        event(new AppointmentNoShow((string) $appointment->id));

        $serviceId = $appointment->service_id;

        if ($serviceId === null) {
            return null;
        }

        $offers = $this->offers ?? app(WaitlistOfferService::class);

        // Buduci termin se nudi sa konkretnim slotom, rokom i linkom; proslost zadrzava stari tok
        // (samo status `offered`, osoblje zove klijenta).
        return WaitlistOfferService::isOfferable($appointment)
            ? $offers->offerFreedSlot($appointment)
            : $this->waitlist->offerFirstMatch($serviceId, $appointment->location_id);
    }
}
