<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Domain\Notifications\PracticeNoticeService;
use App\Domain\Notifications\ReminderMessageComposer;
use App\Filament\Practice\Pages\PatientNotices;
use App\Models\Appointment;
use App\Models\NotificationLog;
use App\Models\PracticeNotice;
use App\Support\Authorization\Role;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Obavjestenje ordinacije pacijentima: jedan zapis po pacijentu, samo vlasnik salje.
 */
final class PracticeNoticeTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    public function test_owner_sends_notice_once_per_patient_with_practice_name(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $practice = $this->makeBookablePractice(Role::OwnerAdmin);
        $this->actAs($practice);
        $patient = $this->makePatient($practice['organization'], 'Obavijest Pacijent');
        $this->bookFor($practice, $patient, $this->tomorrowAt('09:00'));
        $this->bookFor($practice, $patient, $this->tomorrowAt('13:00'));
        $this->bookFor($practice, $this->makePatient($practice['organization'], 'Drugi'), $this->tomorrowAt('10:00'));

        $page = Livewire::test(PatientNotices::class);
        $page->set('body', 'Ordinacija ne radi 24.12.');
        $page->assertSee(__('practice.notices.recipients', ['count' => 2]));
        $page->call('send');

        $notice = PracticeNotice::query()->sole();
        $this->assertSame('done', $notice->refresh()->status);
        $this->assertSame(2, $notice->recipients);
        $this->assertSame(2, NotificationLog::query()->where('template_key', PracticeNoticeService::TEMPLATE)->count());

        $appointment = Appointment::query()->firstOrFail()->load('organization', 'location');
        $text = app(ReminderMessageComposer::class)->compose($appointment, PracticeNoticeService::TEMPLATE.':'.$notice->id)->text;
        $this->assertStringContainsString('Ordinacija ne radi 24.12.', $text);
        $this->assertStringNotContainsString('Obavijest Pacijent', $text);
    }

    public function test_reception_cannot_open_notices(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $practice = $this->makeBookablePractice(Role::Reception);
        $this->actAs($practice);

        $this->assertFalse(PatientNotices::canAccess());
    }
}
