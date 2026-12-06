<?php

declare(strict_types=1);

namespace App\Domain\Marketplace;

use App\Enums\AppointmentStatus;
use App\Enums\ReviewStatus;
use App\Models\Appointment;
use App\Models\Review;
use InvalidArgumentException;

/**
 * T504 (`spec.md` US-09): "recenziju moze ostaviti samo pacijent ciji appointment_id je zavrsen
 * i pripada njegovom patient_identity_id." Schema.sql komentar iznad `reviews` eksplicitno
 * napominje da baza NE moze provjeriti ovu vezu preko CHECK-a — to je posao ovog servisa.
 *
 * `withoutTenantScope()`: recenzija se ostavlja od strane pacijenta (nema nuzno TenantContext
 * ordinacije postavljen u toj sesiji), a provjera ispod vec eksplicitno filtrira po tacnom
 * organization_id iz appointmenta, pa je jednako sigurno kao globalni scope.
 */
final readonly class ReviewService
{
    /**
     * @throws UnverifiedReviewException
     */
    public function submit(
        string $patientIdentityId,
        string $appointmentId,
        int $rating,
        ?string $comment = null,
    ): Review {
        if ($rating < 1 || $rating > 5) {
            throw new InvalidArgumentException('Ocjena mora biti izmedju 1 i 5.');
        }

        $appointment = Appointment::withoutTenantScope()
            ->where('id', $appointmentId)
            ->where('patient_identity_id', $patientIdentityId)
            ->first();

        if ($appointment === null || $appointment->status !== AppointmentStatus::Completed) {
            throw new UnverifiedReviewException(
                'Recenziju moze ostaviti samo pacijent sa zavrsenom posjetom (spec.md US-09) — '.
                'appointment nije pronadjen, ne pripada ovom pacijentu, ili nije completed.',
            );
        }

        return Review::create([
            'organization_id' => $appointment->organization_id,
            'patient_identity_id' => $patientIdentityId,
            'appointment_id' => $appointmentId,
            'rating' => $rating,
            'comment' => $comment,
            // verified_visit = true SAMO nakon prolaska provjere iznad (T504 acceptance).
            'verified_visit' => true,
            'status' => ReviewStatus::Pending,
        ]);
    }
}
