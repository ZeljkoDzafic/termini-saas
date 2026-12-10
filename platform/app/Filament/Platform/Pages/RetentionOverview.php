<?php

declare(strict_types=1);

namespace App\Filament\Platform\Pages;

use App\Domain\Documents\RetentionReport;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\User;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

/**
 * Pregled retention stanja dokumenata po biznisu za platformskog administratora (samo
 * brojevi). Pregled je samo citanje: oznacavanje radi `documents:retention-review` (dry-run dok
 * RETENTION_APPLY nije ukljucen), a fizicko uklanjanje je rucni, odobren proces.
 */
class RetentionOverview extends Page
{
    protected string $view = 'filament.platform.pages.retention-overview';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static ?string $slug = 'retention';

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('retention.nav');
    }

    public function getTitle(): string
    {
        return PracticeLang::t('retention.nav');
    }

    public function getSubheading(): string
    {
        return PracticeLang::t('retention.opis');
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->is_platform_admin;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'rows' => app(RetentionReport::class)->rows(),
            'applying' => (bool) config('retention.apply'),
        ];
    }
}
