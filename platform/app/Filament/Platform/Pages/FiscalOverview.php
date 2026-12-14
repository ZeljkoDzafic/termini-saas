<?php

declare(strict_types=1);

namespace App\Filament\Platform\Pages;

use App\Domain\Billing\Fiscalization\Ofs\FiscalPlatformOverview;
use App\Domain\Billing\Fiscalization\Ofs\FiscalRouting;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\User;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

/**
 * Pregled fiskalizacije (OFS) po biznisu za platformskog administratora. Samo citanje.
 */
class FiscalOverview extends Page
{
    protected string $view = 'filament.platform.pages.fiscal-overview';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static ?string $slug = 'fiskalizacija';

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('platform.fiscal_nav');
    }

    public function getTitle(): string
    {
        return PracticeLang::t('platform.fiscal_nav');
    }

    public function getSubheading(): string
    {
        return PracticeLang::t('platform.fiscal_opis');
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
            'rows' => app(FiscalPlatformOverview::class)->rows(),
            'enabled' => FiscalRouting::globallyEnabled(),
        ];
    }
}
