<?php

declare(strict_types=1);

namespace Tests\Feature\Marketplace;

use App\Domain\Marketplace\ReviewService;
use App\Domain\Marketplace\UnverifiedReviewException;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * T504 / `spec.md` US-09 acceptance: "recenziju ostavlja samo pacijent sa zavrsenom posjetom."
 */
final class ReviewTest extends TestCase
{
    use DatabaseTransactions;

    public function test_patient_without_completed_appointment_cannot_leave_review(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        $patient = PatientIdentity::create([]);

        $appointment = $this->makeAppointment($organization, $location, $patient, AppointmentStatus::Requested);

        $service = new ReviewService;

        $this->expectException(UnverifiedReviewException::class);

        $service->submit(
            patientIdentityId: $patient->id,
            appointmentId: $appointment->id,
            rating: 5,
            comment: 'Odlicno iskustvo.',
        );
    }

    public function test_patient_with_cancelled_appointment_cannot_leave_review(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        $patient = PatientIdentity::create([]);

        $appointment = $this->makeAppointment($organization, $location, $patient, AppointmentStatus::Cancelled);

        $service = new ReviewService;

        $this->expectException(UnverifiedReviewException::class);

        $service->submit($patient->id, $appointment->id, 4);
    }

    public function test_another_patients_appointment_cannot_be_used_for_review(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        $actualPatient = PatientIdentity::create([]);
        $otherPatient = PatientIdentity::create([]);

        $appointment = $this->makeAppointment($organization, $location, $actualPatient, AppointmentStatus::Completed);

        $service = new ReviewService;

        $this->expectException(UnverifiedReviewException::class);

        // otherPatient pokusava da iskoristi tudji zavrseni appointment_id.
        $service->submit($otherPatient->id, $appointment->id, 5);
    }

    public function test_patient_with_completed_appointment_can_leave_verified_review(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        $patient = PatientIdentity::create([]);

        $appointment = $this->makeAppointment($organization, $location, $patient, AppointmentStatus::Completed);

        $service = new ReviewService;

        $review = $service->submit(
            patientIdentityId: $patient->id,
            appointmentId: $appointment->id,
            rating: 5,
            comment: 'Sve pohvale.',
        );

        $this->assertTrue($review->verified_visit, 'verified_visit mora biti true nakon prolaska provjere zavrsene posjete (T504).');
        $this->assertSame($patient->id, $review->patient_identity_id);
        $this->assertSame($appointment->id, $review->appointment_id);
        $this->assertSame($organization->id, $review->organization_id);

        $persisted = DB::table('reviews')->where('id', $review->id)->first();
        $this->assertNotNull($persisted);
        $this->assertTrue((bool) $persisted->verified_visit);
    }

    private function makeOrganization(): Organization
    {
        return Organization::create([
            'legal_name' => 'Ordinacija Recenzije d.o.o.',
            'public_name' => 'Ordinacija Recenzije',
            'country_code' => 'BA',
        ]);
    }

    private function makeLocation(Organization $organization): Location
    {
        return Location::create([
            'organization_id' => $organization->id,
            'name' => 'Ordinacija Recenzije',
            'timezone' => 'Europe/Sarajevo',
            'public_listed' => true,
        ]);
    }

    private function makeAppointment(
        Organization $organization,
        Location $location,
        PatientIdentity $patient,
        AppointmentStatus $status,
    ): Appointment {
        return Appointment::create([
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'patient_identity_id' => $patient->id,
            'status' => $status,
            'source' => 'staff',
            'slot' => new TimeRange(
                CarbonImmutable::parse('2026-01-10T10:00:00Z'),
                CarbonImmutable::parse('2026-01-10T10:30:00Z'),
            ),
        ]);
    }
}
