<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Filament\Practice\Pages\Calendar;
use App\Filament\Practice\Resources\Appointments\AppointmentResource;
use App\Support\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Stvaran Livewire `POST /livewire/update` (ono sto browser salje za svaku akciju u tabeli,
 * paginaciju, filter, lijeni widget) iz Practice panela — kroz HTTP middleware, BEZ rucnog
 * postavljanja TenantContext-a. Livewire::test() u ostalim testovima zaobilazi taj put, zato
 * je bug "svaka interakcija u panelu puca sa MissingTenantContextException" godinama prolazio
 * zeleno (nalaz spec 002, App\Http\Middleware\ResolveTenantForLivewireUpdate).
 */
final class PanelLivewireUpdateTenancyTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    public function test_livewire_update_from_practice_page_runs_inside_tenant_context(): void
    {
        $practice = $this->makeBookablePractice();
        $this->bookFor($practice, $this->makePatient($practice['organization'], 'Livewire Pacijent'), $this->tomorrowAt());
        $this->forgetTenant();

        $this->actingAs($practice['user']);
        $session = ['active_organization_id' => $practice['organization']->id];

        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $page = $this->withSession($session)->get(AppointmentResource::getUrl('index', ['activeTab' => 'all']))->assertOk();
        $this->forgetTenant();

        $update = $this->livewireUpdate($page, 'appointments', 'loadTable', $session, [], ['activeTab' => 'all']);

        $update->assertOk();
        $this->assertStringContainsString('Livewire Pacijent', (string) $update->getContent());
    }

    public function test_calendar_navigation_works_over_livewire_update(): void
    {
        $practice = $this->makeBookablePractice();
        $start = $this->tomorrowAt();
        $this->bookFor($practice, $this->makePatient($practice['organization'], 'Kalendar Pacijent'), $start);
        $this->forgetTenant();

        $this->actingAs($practice['user']);
        $session = ['active_organization_id' => $practice['organization']->id];

        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $page = $this->withSession($session)->get(Calendar::getUrl(['date' => $start->subDay()->toDateString()]))->assertOk();
        $this->forgetTenant();

        $update = $this->livewireUpdate($page, 'calendar', 'next', $session);

        $update->assertOk();
        $this->assertStringContainsString('Kalendar Pacijent', (string) $update->getContent());
    }

    public function test_panel_login_form_works_over_livewire_update_without_tenant(): void
    {
        $practice = $this->makeBookablePractice();
        $practice['user']->forceFill(['password_hash' => bcrypt('tajna-lozinka')])->save();
        $this->forgetTenant();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $page = $this->get('/practice/login')->assertOk();

        // Login je gost-stranica bez ResolveTenant: update zahtjev ne smije traziti tenant.
        $this->livewireUpdate($page, 'login', 'authenticate', [], [], [
            'data.email' => $practice['user']->email,
            'data.password' => 'tajna-lozinka',
        ])->assertOk();

        $this->assertAuthenticatedAs($practice['user']);
    }

    public function test_livewire_update_for_other_tenant_member_is_denied(): void
    {
        $practiceA = $this->makeBookablePractice();
        $practiceB = $this->makeBookablePractice();
        $this->forgetTenant();

        $this->actingAs($practiceA['user']);

        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $page = $this->withSession(['active_organization_id' => $practiceA['organization']->id])
            ->get(AppointmentResource::getUrl('index'))
            ->assertOk();
        $this->forgetTenant();

        // Isti snapshot, ali sesija sada tvrdi tudju ordinaciju: ResolveTenant mora odbiti.
        $this->livewireUpdate($page, 'appointments', 'gotoPage', ['active_organization_id' => $practiceB['organization']->id], [1])
            ->assertForbidden();
    }

    /**
     * @param  TestResponse<Response>  $page
     * @param  array<string, string>  $session
     * @param  list<mixed>  $params
     * @param  array<string, mixed>  $updates
     * @return TestResponse<Response>
     */
    private function livewireUpdate(TestResponse $page, string $nameContains, string $method, array $session, array $params = [], array $updates = []): TestResponse
    {
        $snapshot = $this->snapshotFor((string) $page->getContent(), $nameContains);

        return $this->withSession($session)->postJson('/livewire/update', [
            'components' => [[
                'snapshot' => $snapshot,
                'updates' => (object) $updates,
                'calls' => [['path' => '', 'method' => $method, 'params' => $params]],
            ]],
        ], ['X-Livewire' => 'true']);
    }

    private function snapshotFor(string $html, string $nameContains): string
    {
        preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);

        foreach ($matches[1] as $encoded) {
            $snapshot = html_entity_decode($encoded, ENT_QUOTES);
            $decoded = json_decode($snapshot, true);
            $memo = is_array($decoded) && is_array($decoded['memo'] ?? null) ? $decoded['memo'] : [];
            $name = $memo['name'] ?? '';

            if (is_string($name) && str_contains($name, $nameContains)) {
                return $snapshot;
            }
        }

        $this->fail('Livewire snapshot za "'.$nameContains.'" nije pronadjen na stranici.');
    }

    /**
     * Fixture postavlja TenantContext da bi upisala podatke; HTTP zahtjev mora sam doci do
     * konteksta, kao u produkciji.
     */
    private function forgetTenant(): void
    {
        app(TenantContext::class)->forget();
    }
}
