<?php

namespace App\Filament\Platform\Pages;

use App\Models\User;
use App\Support\MailRotation\CircuitBreaker;
use App\Support\MailRotation\MessagePriority;
use App\Support\MailRotation\ProviderRegistry;
use App\Support\MailRotation\RotationStatus;
use App\Support\MailRotation\StatsReader;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;

/**
 * Pošta: iskorištenost kvota po provajderu, stanje circuit breakera, ručno isključivanje i testna
 * poruka na vlastitu adresu. Access = platform administrators (User::is_platform_admin), like the other platform pages. Optional part of the mail rotation port (needs Filament 4). Passwords
 * never reach the view (RotationStatus returns masked values only).
 */
class MailRotationPage extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-envelope';

    protected string $view = 'filament.platform.pages.mail-rotation';

    protected static ?string $slug = 'mail-rotation';

    protected static ?string $title = 'Pošta';

    protected static ?string $navigationLabel = 'Pošta';

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && (bool) $user->is_platform_admin;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $status = app(RotationStatus::class);

        try {
            $history = app(StatsReader::class)->history(30);
        } catch (\Throwable) {
            $history = null; // stats table not migrated yet
        }

        return ['providers' => $status->providers(), 'summary' => $status->summary(), 'history' => $history];
    }

    public function toggleProvider(string $name): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless(app(ProviderRegistry::class)->find($name) !== null, 404);

        $breaker = app(CircuitBreaker::class);
        $disable = ! $breaker->isManuallyDisabled($name);
        $breaker->setManuallyDisabled($name, $disable);

        Notification::make()->title(__($disable ? 'platform.mail_rotation_provider_off' : 'platform.mail_rotation_provider_on', ['name' => $name]))->success()->send();
    }

    public function sendTest(): void
    {
        abort_unless(static::canAccess(), 403);
        $user = Auth::user();
        $address = is_object($user) && is_string($user->email ?? null) ? $user->email : '';
        if ($address === '') {
            Notification::make()->title(__('platform.mail_rotation_no_email'))->danger()->send();

            return;
        }

        try {
            Mail::mailer('rotating')->raw('Testna poruka sa stranice Pošta. Nema potrebe za odgovorom.', function (Message $m) use ($address) {
                $m->to($address)->subject('NađiTermin: test rotacije pošte');
                $m->getSymfonyMessage()->getHeaders()->addTextHeader(MessagePriority::HEADER, MessagePriority::Critical->value);
            });
            Notification::make()->title(__('platform.mail_rotation_test_sent'))->success()->send();
        } catch (\Throwable $e) {
            // Class name only: exception text may contain addresses.
            Notification::make()->title(__('platform.mail_rotation_test_failed', ['error' => class_basename($e)]))->danger()->send();
        }
    }
}
