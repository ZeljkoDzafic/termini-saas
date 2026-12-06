<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Mail\AppointmentConfirmedMail;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Spec 002 PX-13 — email potvrda termina: samo pacijentu sa nalogom, bez usluge u poruci.
 */
final class AppointmentConfirmationEmailTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    public function test_patient_with_account_gets_confirmation_without_service_name(): void
    {
        Mail::fake();
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $user = User::query()->create(['email' => 'potvrda-'.uniqid().'@example.test'])->refresh();
        $patient = $this->makePatient($practice['organization'], 'Mail Pacijent');
        $patient->forceFill(['user_id' => $user->id])->save();

        $this->bookFor($practice, $patient, $this->tomorrowAt('10:00'));

        Mail::assertSent(AppointmentConfirmedMail::class, function (AppointmentConfirmedMail $mail) use ($user, $practice): bool {
            $html = $mail->render();

            return $mail->hasTo((string) $user->email)
                && $mail->respondUrl !== null
                && str_contains($html, $mail->practice)
                && ! str_contains($html, $practice['service']->name)
                && ! str_contains($html, 'Mail Pacijent');
        });
    }

    public function test_patient_without_account_gets_no_email(): void
    {
        Mail::fake();
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);

        $this->bookFor($practice, $this->makePatient($practice['organization'], 'Bez Naloga'), $this->tomorrowAt('10:00'));

        Mail::assertNothingSent();
    }
}
