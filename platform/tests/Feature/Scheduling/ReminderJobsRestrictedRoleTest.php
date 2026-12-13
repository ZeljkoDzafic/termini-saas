<?php

declare(strict_types=1);

namespace Tests\Feature\Scheduling;

use App\Models\NotificationLog;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\Support\RestrictedDatabaseRole;
use Tests\TestCase;

/**
 * Posao podsjetnika (scheduler komanda, bez HTTP-a i bez tenant middleware-a) pod PRODUKCIJSKOM DB ulogom: lokacija i usluga termina su pod RLS-om (migracija 000305),
 * pa komanda mora ostati u kontekstu biznisa. Seed kao vlasnik baze, komanda kao ograniceni korisnik.
 */
final class ReminderJobsRestrictedRoleTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;
    use RestrictedDatabaseRole;

    public function test_reminder_command_logs_reminders_under_restricted_role(): void
    {
        $this->prepareRestrictedRole();
        $practice = $this->makeBookablePractice();
        $organization = $practice['organization'];
        $patient = $this->makePatient($organization, 'Podsjetnik Klijent');
        $appointment = $this->bookFor($practice, $patient, $this->tomorrowAt('10:00'));
        DB::table('appointments')->where('id', $appointment->id)->update(['status' => 'confirmed', 'slot' => DB::raw("tstzrange(now() + interval '2 hours', now() + interval '150 minutes')")]);
        app(TenantContext::class)->forget();

        $this->asRestricted();
        $this->artisanCommand('appointments:send-reminders')->assertSuccessful();

        $this->asOwner();
        $this->assertSame(2, NotificationLog::withoutGlobalScopes()->where('patient_identity_id', $patient->id)->count(), 'sms + email podsjetnik');
        $this->assertSame(2, DB::table('notification_log')->where('organization_id', $organization->id)->count());
    }
}
