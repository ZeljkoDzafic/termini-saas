<?php

declare(strict_types=1);

namespace Tests\Unit\Events;

use App\Events\AppointmentCancelled;
use App\Events\AppointmentConfirmed;
use App\Events\AppointmentNoShow;
use App\Events\PaymentCompleted;
use App\Listeners\ConfirmDepositOnPayment;
use App\Listeners\ForfeitDepositOnNoShow;
use App\Listeners\ResolveDepositOnCancellation;
use App\Listeners\SelectActiveOrganizationOnLogin;
use App\Listeners\SendAppointmentConfirmationEmail;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Laravel 12 otkriva listenere u app/Listeners automatski. Ako se isti listener JOS i eksplicitno
 * registruje (Event::listen), izvrsava se dvaput (dupla potvrda/otkaz, dvostruki audit).
 */
final class ListenerRegistrationTest extends TestCase
{
    public function test_login_listener_is_registered_exactly_once(): void
    {
        $this->assertSame(1, $this->countFor(Login::class, SelectActiveOrganizationOnLogin::class));
    }

    public function test_appointment_confirmed_listener_is_registered_exactly_once(): void
    {
        $this->assertSame(1, $this->countFor(AppointmentConfirmed::class, SendAppointmentConfirmationEmail::class));
    }

    public function test_other_event_listeners_are_registered_exactly_once(): void
    {
        $this->assertSame(1, $this->countFor(PaymentCompleted::class, ConfirmDepositOnPayment::class));
        $this->assertSame(1, $this->countFor(AppointmentNoShow::class, ForfeitDepositOnNoShow::class));
        $this->assertSame(1, $this->countFor(AppointmentCancelled::class, ResolveDepositOnCancellation::class));
    }

    public function test_no_app_listener_is_registered_twice_for_any_event(): void
    {
        $listeners = collect(File::files(app_path('Listeners')))
            ->map(fn ($file): string => 'App\\Listeners\\'.$file->getFilenameWithoutExtension());

        $registry = app('events')->getRawListeners();

        foreach ($registry as $event => $entries) {
            foreach ($listeners as $class) {
                $count = $this->occurrences($entries, $class);
                $this->assertLessThanOrEqual(1, $count, "{$class} is registered {$count}x for {$event}");
            }
        }
    }

    private function countFor(string $event, string $class): int
    {
        return $this->occurrences(app('events')->getRawListeners()[$event] ?? [], $class);
    }

    private function occurrences(mixed $entries, string $class): int
    {
        if (! is_array($entries)) {
            return 0;
        }

        return count(array_filter($entries, static function (mixed $entry) use ($class): bool {
            return is_string($entry) && ($entry === $class || str_starts_with($entry, $class.'@'));
        }));
    }
}
