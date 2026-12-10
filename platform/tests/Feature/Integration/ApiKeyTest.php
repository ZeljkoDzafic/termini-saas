<?php

declare(strict_types=1);

namespace Tests\Feature\Integration;

use App\Domain\Integration\ApiKeyService;
use App\Models\AccessAuditLog;
use App\Models\ApiKey;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Provider;
use App\Models\ProviderEngagement;
use App\Models\Service;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * PX-43: API kljucevi po ordinaciji (hash, scope, istek, rotacija, opoziv, audit, rate limit,
 * tenant izolacija).
 */
final class ApiKeyTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /**
     * @param  list<string>  $scopes
     * @return array{0: array{organization: Organization, user: User, location: Location, provider: Provider, engagement: ProviderEngagement, service: Service}, 1: array{key: ApiKey, secret: string}}
     */
    private function practiceWithKey(array $scopes = [ApiKeyService::SCOPE_LOCATIONS, ApiKeyService::SCOPE_APPOINTMENTS]): array
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);

        return [$practice, app(ApiKeyService::class)->issue('Web sajt', $scopes, null)];
    }

    /** @return TestResponse<JsonResponse> */
    private function call_(string $url, string $secret): TestResponse
    {
        app(TenantContext::class)->forget();

        return $this->withHeader('Authorization', 'Bearer '.$secret)->getJson($url);
    }

    public function test_secret_is_shown_once_and_only_hash_is_stored(): void
    {
        [, $issued] = $this->practiceWithKey();
        $secret = explode('.', $issued['secret'])[3];

        $row = DB::table('api_keys')->where('id', $issued['key']->id)->first();
        $this->assertNotNull($row);
        $this->assertSame(hash('sha256', $secret), $row->key_hash);
        $this->assertStringNotContainsString($secret, json_encode($row, JSON_THROW_ON_ERROR));
        $this->assertSame(substr($secret, 0, 8), $row->prefix);
        $this->assertArrayNotHasKey('key_hash', $issued['key']->toArray());
    }

    public function test_valid_key_reads_own_locations_and_appointments_without_patient_data(): void
    {
        [$practice, $issued] = $this->practiceWithKey();
        $patient = $this->makePatient($practice['organization'], 'Tajni Pacijent');
        $this->bookFor($practice, $patient, $this->tomorrowAt('10:00'));

        $this->call_('/integration/locations', $issued['secret'])->assertOk()->assertJsonCount(1, 'data');

        $response = $this->call_('/integration/appointments?date='.$this->tomorrowAt('10:00')->toDateString(), $issued['secret'])->assertOk();
        $response->assertJsonCount(1, 'data');
        $this->assertStringNotContainsString('Tajni', (string) $response->getContent());
        $first = $response->json('data.0');
        $this->assertIsArray($first);
        $this->assertArrayNotHasKey('patient_name', $first);
    }

    public function test_missing_wrong_tampered_expired_and_revoked_keys_get_the_same_401(): void
    {
        [, $issued] = $this->practiceWithKey();
        $parts = explode('.', $issued['secret']);
        $tampered = implode('.', [$parts[0], $parts[1], $parts[2], str_repeat('a', 48)]);

        $this->getJson('/integration/locations')->assertUnauthorized();
        $this->call_('/integration/locations', 'ntk.garbage')->assertUnauthorized();
        $this->call_('/integration/locations', $tampered)->assertUnauthorized();

        $this->call_('/integration/locations', $issued['secret'])->assertOk();
        $this->travelTo(CarbonImmutable::now()->addDays(ApiKeyService::DEFAULT_LIFETIME_DAYS + 1));
        $this->call_('/integration/locations', $issued['secret'])->assertUnauthorized();
        $this->travelBack();

        $this->actAs($this->makeBookablePractice());
    }

    public function test_scope_is_enforced(): void
    {
        [, $issued] = $this->practiceWithKey([ApiKeyService::SCOPE_LOCATIONS]);

        $this->call_('/integration/locations', $issued['secret'])->assertOk();
        $this->call_('/integration/appointments', $issued['secret'])->assertForbidden();
    }

    public function test_key_of_practice_a_never_reads_practice_b_and_b_cannot_see_the_key_row(): void
    {
        [$practiceA, $issuedA] = $this->practiceWithKey();
        $practiceB = $this->makeBookablePractice();
        $this->actAs($practiceB);

        $this->assertNull(ApiKey::query()->find($issuedA['key']->id), 'Tenant B ne vidi kljuc tenanta A.');

        // Kljuc A sa organizacijom B u formatu ne prolazi (hash i red pripadaju A).
        $parts = explode('.', $issuedA['secret']);
        $forged = implode('.', [$parts[0], $practiceB['organization']->id, $parts[2], $parts[3]]);
        $this->call_('/integration/locations', $forged)->assertUnauthorized();

        // Kljuc A vraca samo lokacije A.
        $data = $this->call_('/integration/locations', $issuedA['secret'])->assertOk()->json('data');
        $this->assertIsArray($data);
        $ids = array_column($data, 'id');
        $this->assertNotContains($practiceB['location']->id, $ids);
    }

    public function test_rotation_issues_new_key_and_old_expires_after_grace_revocation_is_immediate(): void
    {
        [, $issued] = $this->practiceWithKey();
        $service = app(ApiKeyService::class);

        $new = $service->rotate($issued['key'], null);
        $this->assertSame($issued['key']->id, $new['key']->rotated_from_id);
        // Tolerancija zbog zone: bitno je da je rok sveden na dane-grace, ne na 90 dana.
        $this->assertTrue($issued['key']->refresh()->expires_at->lessThan(CarbonImmutable::now()->addHours(ApiKeyService::ROTATION_GRACE_HOURS + 3)));

        $this->call_('/integration/locations', $new['secret'])->assertOk();
        $this->call_('/integration/locations', $issued['secret'])->assertOk();

        app(TenantContext::class)->set($new['key']->organization_id);
        $service->revoke($issued['key']->refresh(), null);
        $this->call_('/integration/locations', $issued['secret'])->assertUnauthorized();

        foreach (['api_key.created', 'api_key.rotated', 'api_key.revoked'] as $action) {
            $this->assertTrue(AccessAuditLog::query()->where('action', $action)->exists(), $action);
        }
        $this->assertStringNotContainsString(explode('.', $issued['secret'])[3], json_encode(AccessAuditLog::query()->where('action', 'like', 'api_key.%')->get()->toArray(), JSON_THROW_ON_ERROR));
    }

    public function test_rate_limit_is_per_key(): void
    {
        [, $issued] = $this->practiceWithKey();
        $issued['key']->forceFill(['rate_limit_per_minute' => 2])->save();
        RateLimiter::clear('api-key:'.$issued['key']->id);

        $this->call_('/integration/locations', $issued['secret'])->assertOk();
        $this->call_('/integration/locations', $issued['secret'])->assertOk();
        $this->call_('/integration/locations', $issued['secret'])->assertStatus(429)->assertHeader('Retry-After');
    }

    public function test_invalid_issue_input_is_rejected(): void
    {
        $this->practiceWithKey();
        $this->expectException(\InvalidArgumentException::class);
        app(ApiKeyService::class)->issue('x', ['patients:write'], null);
    }
}
