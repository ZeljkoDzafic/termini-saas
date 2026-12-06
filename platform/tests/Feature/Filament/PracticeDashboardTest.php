<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Scheduling\IndirectBookingService;
use App\Enums\AppointmentStatus;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Widgets\PendingRequestsWidget;
use App\Filament\Practice\Widgets\PracticeStatsOverview;
use App\Filament\Practice\Widgets\TodayScheduleWidget;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Spec 002 UX-03 / PX-03 — dashboard ordinacije.
 */
final class PracticeDashboardTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));

        // Isti strogi mod kao APP_ENV=local (AppServiceProvider): lijeno ucitavanje relacije u
        // UI-ju bi inace proslo testove, a srusilo panel svakom developeru lokalno.
        Model::shouldBeStrict();
    }

    protected function tearDown(): void
    {
        Model::shouldBeStrict(false);

        parent::tearDown();
    }

    public function test_today_schedule_shows_only_todays_own_appointments_with_check_in_action(): void
    {
        $this->travelTo(CarbonImmutable::parse('today 07:00', 'Europe/Sarajevo'));

        $practiceA = $this->makeBookablePractice();
        $today = $this->bookFor($practiceA, $this->makePatient($practiceA['organization'], 'Danas Pacijent'), CarbonImmutable::parse('today 10:00', 'Europe/Sarajevo'));
        $tomorrow = $this->bookFor($practiceA, $this->makePatient($practiceA['organization'], 'Sutra Pacijent'), $this->tomorrowAt());

        $practiceB = $this->makeBookablePractice();
        $other = $this->bookFor($practiceB, $this->makePatient($practiceB['organization'], 'Tudji Pacijent'), CarbonImmutable::parse('today 10:00', 'Europe/Sarajevo'));

        $this->actAs($practiceA);

        Livewire::test(TodayScheduleWidget::class)
            ->assertCanSeeTableRecords([$today])
            ->assertCanNotSeeTableRecords([$tomorrow, $other])
            ->callTableAction('checkIn', $today);

        $this->assertSame(AppointmentStatus::CheckedIn, $today->fresh()?->status);
    }

    public function test_stats_count_only_own_organization(): void
    {
        $this->travelTo(CarbonImmutable::parse('today 07:00', 'Europe/Sarajevo'));

        $practiceA = $this->makeBookablePractice();
        $this->bookFor($practiceA, $this->makePatient($practiceA['organization'], 'A1'), CarbonImmutable::parse('today 10:00', 'Europe/Sarajevo'));
        $this->bookFor($practiceA, $this->makePatient($practiceA['organization'], 'A2'), CarbonImmutable::parse('today 11:00', 'Europe/Sarajevo'));

        $practiceB = $this->makeBookablePractice();
        foreach (['09:00', '10:00', '11:00', '12:00', '13:00'] as $time) {
            $this->bookFor($practiceB, $this->makePatient($practiceB['organization'], 'B '.$time), CarbonImmutable::parse('today '.$time, 'Europe/Sarajevo'));
        }

        $this->actAs($practiceA);

        $stats = Livewire::test(PracticeStatsOverview::class);
        $stats->assertSee(PracticeLang::t('practice.dashboard.today'));
        $html = (string) $stats->html();

        preg_match_all('/fi-wi-stats-overview-stat-value[^>]*>\s*([^<]+?)\s*</', $html, $values);

        // Redoslijed kartica: termina danas, zahtjevi, zavrseno danas, nedolasci.
        $this->assertSame(['2', '0', '0', '0 %'], $values[1]);
    }

    public function test_pending_requests_widget_is_visible_only_when_requests_exist(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);

        $this->assertFalse(PendingRequestsWidget::canView());

        $start = $this->tomorrowAt('09:00');
        $request = app(IndirectBookingService::class)->request($practice['service'], $practice['location'], $start, $start->addMinutes(30), null);

        $this->assertTrue(PendingRequestsWidget::canView());

        Livewire::test(PendingRequestsWidget::class)
            ->assertCanSeeTableRecords([$request])
            ->callTableAction('reject', $request);

        $this->assertSame(AppointmentStatus::Cancelled, $request->fresh()?->status);
    }

    public function test_widgets_are_hidden_for_role_without_appointment_permission(): void
    {
        $practice = $this->makeBookablePractice(Role::AuditorDpo);
        $this->actAs($practice);

        $this->assertFalse(PracticeStatsOverview::canView());
        $this->assertFalse(TodayScheduleWidget::canView());
        $this->assertFalse(PendingRequestsWidget::canView());
    }

    public function test_dashboard_page_renders(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);

        $this->withSession(['active_organization_id' => $practice['organization']->id])
            ->get('/practice')
            ->assertOk()->assertSee(PracticeLang::t('practice.nav.schedule'));
    }
}
