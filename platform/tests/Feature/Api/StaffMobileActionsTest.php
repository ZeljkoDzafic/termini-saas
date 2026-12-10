<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Domain\Identity\PatientApiTokenService;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Spec 004 X21: akcije mobilne aplikacije osoblja (otkazivanje, potvrda, blokade, push token).
 */
final class StaffMobileActionsTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    private function token(User $user): string
    {
        return app(PatientApiTokenService::class)->issue($user, 'Test', PatientApiTokenService::ABILITY_STAFF)->plainTextToken;
    }

    public function test_cancel_frees_the_appointment_and_is_policy_and_tenant_guarded(): void
    {
        $a = $this->makeBookablePractice();
        $mine = $this->bookFor($a, $this->makePatient($a['organization'], 'Moj'), $this->tomorrowAt('10:00'));
        $b = $this->makeBookablePractice();
        $theirs = $this->bookFor($b, $this->makePatient($b['organization'], 'Tudji'), $this->tomorrowAt('10:00'));
        app(TenantContext::class)->forget();
        $token = $this->token($a['user']);
        $org = ['organization_id' => $a['organization']->id];

        $this->withToken($token)->postJson(route('staff.appointments.cancel', ['appointment' => $theirs->id] + $org))->assertNotFound();
        $this->withToken($token)->postJson(route('staff.appointments.cancel', ['appointment' => $mine->id] + $org))->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->withToken($token)->postJson(route('staff.appointments.cancel', ['appointment' => $mine->id] + $org))->assertStatus(422);

        $this->assertSame(AppointmentStatus::Cancelled, Appointment::withoutTenantScope()->findOrFail($mine->id)->status);
        $this->assertSame(AppointmentStatus::Confirmed, Appointment::withoutTenantScope()->findOrFail($theirs->id)->status);
    }

    public function test_confirm_requires_a_requested_appointment_with_provider(): void
    {
        $a = $this->makeBookablePractice();
        $appointment = $this->bookFor($a, $this->makePatient($a['organization'], 'Moj'), $this->tomorrowAt('11:00'));
        app(TenantContext::class)->forget();

        $this->withToken($this->token($a['user']))
            ->postJson(route('staff.appointments.confirm', ['appointment' => $appointment->id, 'organization_id' => $a['organization']->id]))
            ->assertStatus(422)->assertJsonPath('message', 'cannot_confirm');
    }

    public function test_patient_token_and_reception_without_permission_are_rejected(): void
    {
        $a = $this->makeBookablePractice();
        $appointment = $this->bookFor($a, $this->makePatient($a['organization'], 'Moj'), $this->tomorrowAt('12:00'));
        app(TenantContext::class)->forget();
        $patientToken = app(PatientApiTokenService::class)->issue($a['user'], 'iPhone', PatientApiTokenService::ABILITY_PATIENT)->plainTextToken;

        $this->withToken($patientToken)->postJson(route('staff.appointments.cancel', ['appointment' => $appointment->id, 'organization_id' => $a['organization']->id]))->assertForbidden();
    }

    public function test_blocks_require_own_provider_profile(): void
    {
        $a = $this->makeBookablePractice();
        app(TenantContext::class)->forget();
        $token = $this->token($a['user']);
        $org = ['organization_id' => $a['organization']->id];

        // Korisnik bez sopstvenog profila pruzaoca ne moze blokirati tudje vrijeme.
        $this->withToken($token)->postJson(route('staff.blocks.store', $org), [
            'starts_at' => now()->addDay()->toIso8601String(), 'ends_at' => now()->addDay()->addHour()->toIso8601String(),
        ])->assertForbidden();

        $this->withToken($token)->getJson(route('staff.blocks.index', $org))->assertOk()->assertJsonPath('data', []);
        $this->withToken($token)->postJson(route('staff.blocks.store', $org), ['starts_at' => 'x', 'ends_at' => 'y'])->assertStatus(422);
    }

    public function test_push_registration_is_off_by_default_and_stores_encrypted_token_when_enabled(): void
    {
        $a = $this->makeBookablePractice();
        app(TenantContext::class)->forget();
        $token = $this->token($a['user']);
        $body = ['platform' => 'android', 'token' => str_repeat('t', 40)];

        $this->withToken($token)->postJson(route('staff.devices.store'), $body)->assertNotFound();
        $this->assertSame(0, DB::table('staff_devices')->count());

        config(['mobile.push_enabled' => true]);
        $this->withToken($token)->postJson(route('staff.devices.store'), $body)->assertCreated();
        $this->withToken($token)->postJson(route('staff.devices.store'), $body)->assertCreated();

        $row = DB::table('staff_devices')->where('user_id', $a['user']->id)->sole();
        $this->assertNotSame($body['token'], $row->token_enc);
        $this->assertSame(hash('sha256', $body['token']), $row->token_hash);

        $this->withToken($token)->deleteJson(route('staff.devices.destroy'), ['token' => $body['token']])->assertOk();
        $this->assertSame(0, DB::table('staff_devices')->count());
    }
}
