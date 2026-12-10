<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Notifications\Marketing\MarketingConsentService;
use App\Domain\Notifications\ReminderMessageComposer;
use App\Domain\Scheduling\AppointmentLifecycleService;
use App\Domain\Scheduling\RecallInviteService;
use App\Filament\Practice\Pages\Recall;
use App\Models\MarketingConsent;
use App\Models\NotificationLog;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Spec 002 PX-20 — pozivi na kontrolu.
 */
final class PracticeRecallTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_patient_without_recent_visit_and_future_booking_is_listed_and_invited_once(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-01-12 09:00', 'Europe/Sarajevo'));
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $stari = $this->makePatient($practice['organization'], 'Stari Pacijent');
        app(MarketingConsentService::class)->grant($stari->id, MarketingConsent::SOURCE_PRACTICE, MarketingConsent::PURPOSE_RECALL);
        $old = $this->bookFor($practice, $stari, CarbonImmutable::parse('2026-01-13 10:00', 'Europe/Sarajevo'));
        $lifecycle = app(AppointmentLifecycleService::class);
        $lifecycle->start($old);
        $lifecycle->complete($old);

        $this->travelTo(CarbonImmutable::parse('2026-09-01 09:00', 'Europe/Sarajevo'));

        /** @var Testable $page */
        $page = Livewire::test(Recall::class);
        $page->assertSee('Stari Pacijent');

        $page->call('invite', $old->id);
        $this->assertSame(1, NotificationLog::query()->where('template_key', RecallInviteService::TEMPLATE)->where('patient_identity_id', $old->patient_identity_id)->count());

        // Drugi poziv u roku od 30 dana se preskace.
        $page->call('invite', $old->id);
        $this->assertSame(1, NotificationLog::query()->where('template_key', RecallInviteService::TEMPLATE)->where('patient_identity_id', $old->patient_identity_id)->count());

        $message = app(ReminderMessageComposer::class)->compose($old->load('location', 'organization'), RecallInviteService::TEMPLATE);
        $this->assertStringNotContainsString('Stari', $message->text);
        $this->assertStringNotContainsString($practice['service']->name, $message->text);
    }

    public function test_patient_with_future_booking_is_not_listed(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-01-12 09:00', 'Europe/Sarajevo'));
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $patient = $this->makePatient($practice['organization'], 'Zakazani Pacijent');
        $old = $this->bookFor($practice, $patient, CarbonImmutable::parse('2026-01-13 10:00', 'Europe/Sarajevo'));
        app(AppointmentLifecycleService::class)->start($old);
        app(AppointmentLifecycleService::class)->complete($old);

        $this->travelTo(CarbonImmutable::parse('2026-09-01 09:00', 'Europe/Sarajevo'));
        $this->bookFor($practice, $patient, CarbonImmutable::parse('2026-09-10 10:00', 'Europe/Sarajevo'));

        $this->assertSame([], app(RecallInviteService::class)->due(6));
    }
}
