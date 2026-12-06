<?php

declare(strict_types=1);

namespace App\Filament\Platform\Pages;

use App\Domain\Platform\SystemStatus;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;

/**
 * Jedno mjesto gdje platformski administrator vidi da li sistem radi: servisi, kanali poruka,
 * isporuka obavjestenja, neuspjeli poslovi i rast. Podaci dolaze iz App\Domain\Platform\SystemStatus
 * (samo brojevi i tehnicki podaci, bez pacijenata).
 */
class SystemOverview extends Page
{
    protected string $view = 'filament.platform.pages.system-overview';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedServerStack;

    protected static ?int $navigationSort = -10;

    protected static ?string $slug = 'sistem';

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('platform.sistem');
    }

    public function getTitle(): string
    {
        return PracticeLang::t('platform.sistem');
    }

    public function getSubheading(): string
    {
        return PracticeLang::t('platform.sistem_opis');
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->is_platform_admin;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('horizon')
                ->label(PracticeLang::t('platform.horizon'))
                ->icon('heroicon-o-queue-list')
                ->color('gray')
                ->url(url(is_string($path = config('horizon.path')) ? $path : 'horizon'), shouldOpenInNewTab: true),
            Action::make('retryFailed')
                ->label(PracticeLang::t('platform.ponovi_poslove'))
                ->icon('heroicon-o-arrow-path')
                ->requiresConfirmation()
                ->visible(fn (): bool => app(SystemStatus::class)->failedJobsLastDay() > 0)
                ->action(function (): void {
                    abort_unless(self::canAccess(), 403);
                    Artisan::call('queue:retry', ['id' => ['all']]);
                    $user = Auth::user();
                    app(AuditLogger::class)->record(new AuditEvent(
                        action: 'system.failed_jobs_retried',
                        resourceType: 'failed_jobs',
                        resourceId: null,
                        patientIdentityId: null,
                        purpose: 'administration',
                        consentGrantId: null,
                        result: 'success',
                        actorUserId: $user instanceof User ? (string) $user->id : null,
                    ));
                    Notification::make()->success()->title(PracticeLang::t('platform.poslovi_ponovljeni'))->send();
                }),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $status = app(SystemStatus::class);

        return [
            'health' => $status->health(),
            'channels' => $status->channels(),
            'day' => $status->deliveries(24),
            'week' => $status->deliveries(24 * 7),
            'failures' => $status->recentFailures(),
            'growth' => $status->growth(),
        ];
    }
}
