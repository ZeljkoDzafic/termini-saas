<?php

declare(strict_types=1);

namespace App\Filament\Practice\Pages;

use App\Domain\Privacy\AccountDeletionBlockedException;
use App\Domain\Privacy\AccountDeletionService;
use App\Domain\Privacy\BusinessExportService;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\AccountDeletionRequest;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/**
 * Podaci i privatnost za prijavljenog clana tima: izvoz podataka biznisa (samo vlasnik) i zahtjev za
 * brisanje vlastitog naloga sa grace periodom (otkazivo). Servisi su isti kao na javnoj stranici.
 */
class DataPrivacy extends Page
{
    protected string $view = 'filament.practice.pages.data-privacy';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Practice;

    protected static ?int $navigationSort = 90;

    protected static ?string $slug = 'podaci-i-privatnost';

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('privacy.panel_nav');
    }

    public function getTitle(): string
    {
        return PracticeLang::t('privacy.panel_title');
    }

    public static function canAccess(): bool
    {
        return Auth::user() instanceof User;
    }

    public function pending(): ?AccountDeletionRequest
    {
        $user = Auth::user();

        return $user instanceof User ? app(AccountDeletionService::class)->open($user) : null;
    }

    public function isOwner(): bool
    {
        $user = Auth::user();
        $organizationId = app(TenantContext::class)->id();

        return $user instanceof User && $organizationId !== null && app(BusinessExportService::class)->isOwner($user, $organizationId);
    }

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label(PracticeLang::t('privacy.panel_export_button'))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->visible(fn (): bool => $this->isOwner())
                ->action(function () {
                    $user = Auth::user();
                    abort_unless($user instanceof User && $this->isOwner(), 403);

                    $json = (string) json_encode(app(BusinessExportService::class)->export($user), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                    return response()->streamDownload(static function () use ($json): void {
                        echo $json;
                    }, 'podaci-biznisa-'.now()->format('Y-m-d').'.json', ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store']);
                }),
            Action::make('requestDeletion')
                ->label(PracticeLang::t('privacy.portal_delete_submit'))
                ->color('danger')
                ->icon(Heroicon::OutlinedTrash)
                ->visible(fn (): bool => $this->pending()?->status !== AccountDeletionRequest::SCHEDULED)
                ->modalDescription(fn (): string => PracticeLang::t('privacy.portal_delete_intro', ['days' => AccountDeletionService::graceDays()]))
                ->schema([
                    TextInput::make('confirmation')
                        ->label(PracticeLang::t('privacy.portal_delete_phrase', ['phrase' => AccountDeletionService::CONFIRMATION_PHRASE]))
                        ->required()
                        ->in([AccountDeletionService::CONFIRMATION_PHRASE])
                        ->validationMessages(['in' => PracticeLang::t('privacy.portal_delete_wrong_phrase', ['phrase' => AccountDeletionService::CONFIRMATION_PHRASE])]),
                ])
                ->action(function (): void {
                    $user = Auth::user();

                    if (! $user instanceof User) {
                        return;
                    }

                    try {
                        $request = app(AccountDeletionService::class)->scheduleForUser($user, 'panel');
                    } catch (AccountDeletionBlockedException $blocked) {
                        Notification::make()->danger()->title(PracticeLang::t('privacy.blocked_title'))->body(PracticeLang::t('privacy.blocked_'.$blocked->reason))->send();

                        return;
                    }

                    Notification::make()->success()->title(PracticeLang::t('privacy.portal_delete_scheduled', ['date' => (string) $request->scheduled_for?->timezone(config()->string('app.display_timezone', 'UTC'))->format('d.m.Y.')]))->send();
                }),
            Action::make('cancelDeletion')
                ->label(PracticeLang::t('privacy.portal_delete_cancel'))
                ->visible(fn (): bool => $this->pending()?->status === AccountDeletionRequest::SCHEDULED)
                ->action(function (): void {
                    $open = $this->pending();

                    if ($open !== null && app(AccountDeletionService::class)->cancel($open->id)) {
                        Notification::make()->success()->title(PracticeLang::t('privacy.portal_delete_cancelled'))->send();
                    }
                }),
        ];
    }
}
