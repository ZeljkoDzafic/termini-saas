<?php

declare(strict_types=1);

namespace App\Filament\Practice\Pages;

use App\Domain\Tables\TableReport;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Filament\Practice\Support\TableBookingScope;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\User;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Izvjestaj popunjenosti i no-show stope za rezervacije stolova (spec 006). Pristup kao ostali izvjestaji (billing.read: vlasnik i finansije).
 */
class TableReports extends Page
{
    protected string $view = 'filament.practice.pages.table-reports';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartPie;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Billing;

    protected static ?string $slug = 'izvjestaj-stolova';

    protected static ?int $navigationSort = 4;

    #[Url]
    public ?string $location = null;

    #[Url]
    public ?string $from = null;

    #[Url]
    public ?string $to = null;

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('tables.report.nav');
    }

    public function getTitle(): string
    {
        return PracticeLang::t('tables.report.title');
    }

    public static function shouldRegisterNavigation(): bool
    {
        return self::canAccess() && TableBookingScope::enabled();
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->can('viewAny', Invoice::class);
    }

    public function mount(): void
    {
        $locations = TableBookingScope::locations();

        if ($this->location === null || ! array_key_exists($this->location, $locations)) {
            $this->location = array_key_first($locations);
        }

        $now = CarbonImmutable::now();
        $this->to = $this->valid($this->to) ?? $now->toDateString();
        $this->from = $this->valid($this->from) ?? $now->subDays(29)->toDateString();
    }

    private function valid(?string $date): ?string
    {
        return $date !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? $date : null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $locations = TableBookingScope::locations();
        $location = $this->location !== null && array_key_exists($this->location, $locations) ? Location::query()->find($this->location) : null;

        return [
            'locations' => $locations,
            'report' => $location instanceof Location ? app(TableReport::class)->build($location, $this->valid($this->from) ?? CarbonImmutable::now()->subDays(29)->toDateString(), $this->valid($this->to) ?? CarbonImmutable::now()->toDateString()) : null,
        ];
    }
}
