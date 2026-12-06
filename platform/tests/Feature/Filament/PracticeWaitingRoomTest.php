<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Scheduling\AppointmentLifecycleService;
use App\Enums\AppointmentStatus;
use App\Filament\Practice\Pages\WaitingRoom;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\URL;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Spec 002 PX-15 — cekaonica uzivo i TV ekran.
 */
final class PracticeWaitingRoomTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $this->travelTo(CarbonImmutable::parse('today 08:00', 'Europe/Sarajevo'));
    }

    public function test_board_groups_todays_patients_and_advances_through_lifecycle(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $appointment = $this->bookFor($practice, $this->makePatient($practice['organization'], 'Amina Hodzic'), CarbonImmutable::parse('today 10:00', 'Europe/Sarajevo'));

        /** @var Testable $page */
        $page = Livewire::test(WaitingRoom::class);
        $page->assertSee('Amina Hodzic');
        $page->assertSee('10:00');

        $page->call('advance', $appointment->id, 'checked_in');
        $this->assertSame(AppointmentStatus::CheckedIn, $appointment->refresh()->status);

        $page->call('advance', $appointment->id, 'in_progress');
        $this->assertSame(AppointmentStatus::InProgress, $appointment->refresh()->status);
    }

    public function test_tv_screen_shows_only_initials_and_requires_signature(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $appointment = $this->bookFor($practice, $this->makePatient($practice['organization'], 'Amina Hodzic'), CarbonImmutable::parse('today 10:00', 'Europe/Sarajevo'));
        app(AppointmentLifecycleService::class)->checkIn($appointment);
        app(TenantContext::class)->forget();

        $url = URL::temporarySignedRoute('waiting-room.screen', now()->addDay(), ['location' => $practice['location']->id]);

        $this->get($url)
            ->assertOk()
            ->assertSee('A. H.')
            ->assertSee('10:00')
            ->assertDontSee('Amina')
            ->assertDontSee('Hodzic')
            ->assertDontSee($practice['service']->name)
            ->assertDontSee($practice['provider']->display_name);

        $this->get(route('waiting-room.screen', ['location' => $practice['location']->id]))->assertForbidden();
    }

    public function test_tv_link_is_never_signed_for_another_practices_location(): void
    {
        $theirs = $this->makeBookablePractice();
        $mine = $this->makeBookablePractice();
        $this->actAs($mine);

        $forged = Livewire::test(WaitingRoom::class)->set('location', $theirs['location']->id)->instance();
        $own = Livewire::test(WaitingRoom::class)->instance();
        $this->assertInstanceOf(WaitingRoom::class, $forged);
        $this->assertInstanceOf(WaitingRoom::class, $own);

        $this->assertNull($forged->tvUrl());
        $this->assertNotNull($own->tvUrl());
    }
}
