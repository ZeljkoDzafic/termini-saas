<?php

declare(strict_types=1);

namespace App\Filament\Practice\Pages;

use App\Domain\Notifications\PracticeNoticeService;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\Location;
use App\Models\PracticeNotice;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/**
 * Obavjestenje pacijentima (npr. promjena radnog vremena, neradni dan). Samo vlasnik
 * ordinacije (isto pravo kao upravljanje lokacijama), jer poruka ide svim pacijentima.
 */
class PatientNotices extends Page
{
    protected string $view = 'filament.practice.pages.patient-notices';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Patients;

    protected static ?int $navigationSort = 90;

    protected static ?string $slug = 'obavjestenja';

    public string $body = '';

    public string $audience = 'all';

    public ?string $from = null;

    public ?string $to = null;

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.notices.nav');
    }

    public function getTitle(): string
    {
        return PracticeLang::t('practice.notices.nav');
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->can('create', Location::class);
    }

    public function recipientCount(): int
    {
        return app(PracticeNoticeService::class)->recipients($this->audience, $this->date($this->from), $this->date($this->to))->count();
    }

    public function send(): void
    {
        abort_unless(self::canAccess(), 403);

        $this->validate([
            'body' => ['required', 'string', 'min:5', 'max:320'],
            'audience' => ['required', 'in:all,upcoming'],
            'from' => ['required_if:audience,upcoming', 'nullable', 'date'],
            'to' => ['required_if:audience,upcoming', 'nullable', 'date', 'after_or_equal:from'],
        ]);

        $org = app(TenantContext::class)->id();
        $count = $this->recipientCount();

        if ($org === null || $count === 0) {
            Notification::make()->title(PracticeLang::t('practice.notices.no_recipients'))->warning()->send();

            return;
        }

        $notice = PracticeNotice::query()->create([
            'organization_id' => $org,
            'body' => trim($this->body),
            'audience' => $this->audience,
            'range_from' => $this->audience === 'upcoming' ? $this->from : null,
            'range_to' => $this->audience === 'upcoming' ? $this->to : null,
            'created_by_user_id' => Auth::id(),
            'recipients' => $count,
        ]);

        app(PracticeNoticeService::class)->queue($notice);
        $this->reset(['body']);
        Notification::make()->title(PracticeLang::t('practice.notices.queued', ['count' => $count]))->success()->send();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'count' => $this->recipientCount(),
            'history' => PracticeNotice::query()->orderByDesc('created_at')->limit(20)->get(),
        ];
    }

    private function date(?string $value): ?CarbonImmutable
    {
        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value) : null;
    }
}
