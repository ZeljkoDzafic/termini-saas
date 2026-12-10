<?php

declare(strict_types=1);

namespace App\Domain\OnlineMeetings;

use App\Domain\Notifications\NotificationConfig;
use App\Models\Appointment;
use App\Models\Service;

/**
 * Link video-sastanka za termin online usluge. Stalni link usluge (Zoom, Meet, Teams, drugi) ide
 * kakav je; za `jitsi` bez stalnog linka soba je jedinstvena po terminu: ime sobe je HMAC ID-a
 * termina kljucem aplikacije, pa je ne moze pogoditi neko ko nema link, a stabilna je (isti link u
 * potvrdi, podsjetniku i .ics). Termini koji nisu u statusu potvrdjen/prijavljen/u toku nemaju link.
 */
final class MeetingLinkResolver
{
    public function urlFor(Appointment $appointment): ?string
    {
        if ($appointment->service_id === null) {
            return null;
        }

        // Bez tenant konteksta (portal klijenta, javne stranice): eksplicitan filter po organizaciji termina.
        $service = $appointment->relationLoaded('service')
            ? $appointment->service
            : Service::withoutTenantScope()->where('organization_id', $appointment->organization_id)->whereKey($appointment->service_id)->first();

        return $service instanceof Service ? $this->urlForService($service, $appointment->id) : null;
    }

    public function urlForService(Service $service, string $appointmentId): ?string
    {
        if ($service->online_meeting_provider === null) {
            return null;
        }

        if ($service->online_meeting_url !== null && $service->online_meeting_url !== '') {
            return MeetingUrlValidator::isValid($service->online_meeting_provider, $service->online_meeting_url) ? $service->online_meeting_url : null;
        }

        if ($service->online_meeting_provider !== 'jitsi') {
            return null;
        }

        $base = rtrim(NotificationConfig::string('meetings.jitsi_base_url', 'https://meet.jit.si'), '/');
        $key = NotificationConfig::string('app.key', '');
        $room = 'termini-'.substr(hash_hmac('sha256', 'meeting|'.$appointmentId, $key), 0, 24);

        return $base.'/'.$room;
    }
}
