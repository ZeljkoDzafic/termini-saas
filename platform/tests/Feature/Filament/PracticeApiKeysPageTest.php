<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Integration\ApiKeyService;
use App\Filament\Practice\Pages\ApiKeys;
use App\Models\ApiKey;
use App\Support\Authorization\Role;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * PX-43: upravljanje API kljucevima iz panela (samo vlasnik; tajna se prikazuje jednom).
 */
final class PracticeApiKeysPageTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_owner_creates_rotates_and_revokes_keys_and_secret_is_shown_once(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);

        /** @var Testable $page */
        $page = Livewire::test(ApiKeys::class);
        $page->callAction('create', ['name' => 'Web sajt', 'scopes' => [ApiKeyService::SCOPE_LOCATIONS], 'lifetime' => 30]);
        $page->assertSet('revealedSecret', fn ($v) => is_string($v) && str_starts_with($v, 'ntk.'));

        $key = ApiKey::query()->sole();
        /** @var ApiKeys $instance */
        $instance = $page->instance();
        $secret = $instance->revealedSecret;
        $this->assertIsString($secret);
        $page->assertSee('Web sajt');
        $page->assertSee($secret);
        $page->call('dismissSecret');
        $page->assertSet('revealedSecret', null);
        $page->assertDontSee(substr($secret, -12));

        $page->call('rotate', $key->id);
        $page->assertSet('revealedSecret', fn ($v) => is_string($v));
        $this->assertSame(2, ApiKey::query()->count());

        $page->call('revoke', $key->id);
        $this->assertNotNull($key->refresh()->revoked_at);
    }

    public function test_only_owner_can_open_the_page_and_other_tenant_keys_are_invisible(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $issued = app(ApiKeyService::class)->issue('Tudji', [ApiKeyService::SCOPE_LOCATIONS], null);

        $receptionist = $this->makeMember($practice['organization'], Role::Reception);
        $this->actingAs($receptionist, 'web');
        $this->assertFalse(ApiKeys::canAccess());

        $other = $this->makeBookablePractice();
        $this->actAs($other);
        Livewire::test(ApiKeys::class)->assertDontSee('Tudji');
        $this->expectException(ModelNotFoundException::class);
        Livewire::test(ApiKeys::class)->call('revoke', $issued['key']->id);
    }
}
