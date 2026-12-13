<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Domain\Identity\PatientApiTokenService;
use App\Domain\Privacy\AccountDeletionService;
use App\Models\AccountDeletionRequest;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Brisanje naloga iz mobilne aplikacije (Google Play): zahtjev uz frazu potvrde zakazuje brisanje sa grace periodom,
 * moze se otkazati, a nadolazeci termini ga blokiraju.
 */
final class StaffAccountDeletionApiTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    private function token(User $user): string
    {
        return app(PatientApiTokenService::class)->issue($user, 'Test', PatientApiTokenService::ABILITY_STAFF)->plainTextToken;
    }

    public function test_requires_a_staff_token(): void
    {
        $this->getJson(route('staff.account.deletion.show'))->assertUnauthorized();
        $this->postJson(route('staff.account.deletion.store'), ['confirmation' => 'OBRISI'])->assertUnauthorized();
    }

    public function test_wrong_phrase_is_rejected_and_nothing_is_scheduled(): void
    {
        $practice = $this->makeBookablePractice();
        app(TenantContext::class)->forget();
        $token = $this->token($practice['user']);

        $this->withToken($token)->postJson(route('staff.account.deletion.store'), ['confirmation' => 'nesto'])
            ->assertStatus(422)->assertJsonPath('message', 'wrong_confirmation');
        $this->withToken($token)->postJson(route('staff.account.deletion.store'), [])->assertStatus(422);

        $this->assertSame(0, AccountDeletionRequest::query()->where('user_id', $practice['user']->id)->count());
    }

    public function test_upcoming_appointments_block_the_request(): void
    {
        $practice = $this->makeBookablePractice();
        $this->bookFor($practice, $this->makePatient($practice['organization'], 'Klijent'), $this->tomorrowAt('10:00'));
        app(TenantContext::class)->forget();

        $response = $this->withToken($this->token($practice['user']))
            ->postJson(route('staff.account.deletion.store'), ['confirmation' => AccountDeletionService::CONFIRMATION_PHRASE]);

        $response->assertStatus(422);
        $message = $response->json('message');
        $this->assertIsString($message);
        $this->assertStringStartsWith('blocked_', $message);
    }

    public function test_schedules_with_grace_period_and_can_be_cancelled(): void
    {
        $practice = $this->makeBookablePractice();
        app(TenantContext::class)->forget();
        $token = $this->token($practice['user']);

        $this->withToken($token)->getJson(route('staff.account.deletion.show'))
            ->assertOk()->assertJsonPath('data.scheduled', false)->assertJsonPath('data.phrase', 'OBRISI');

        $created = $this->withToken($token)->postJson(route('staff.account.deletion.store'), ['confirmation' => 'OBRISI'])
            ->assertCreated()->assertJsonPath('data.scheduled', true);
        $this->assertNotNull($created->json('data.scheduled_for'));

        $request = AccountDeletionRequest::query()->where('user_id', $practice['user']->id)->sole();
        $this->assertSame('mobile_app', $request->source);
        $this->assertSame(AccountDeletionRequest::SCHEDULED, $request->status);

        $this->withToken($token)->deleteJson(route('staff.account.deletion.destroy'))
            ->assertOk()->assertJsonPath('data.scheduled', false);
        $this->assertSame(AccountDeletionRequest::CANCELLED, $request->refresh()->status);
    }
}
