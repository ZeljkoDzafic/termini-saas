<?php

declare(strict_types=1);

namespace App\Filament\Practice\Pages;

use App\Domain\Billing\AppointmentBreakdownReport;
use App\Domain\Billing\PracticeReport;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\Invoice;
use App\Models\User;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * Izvjestaji (spec 002 PX-09). Pristup: billing.read (InvoicePolicy::viewAny) — vlasnik i
 * finansije. Izvoz je CSV sa BOM-om i `;`, sto Excel u regionu otvara ispravno (dijakritika,
 * decimalni zarez).
 */
class Reports extends Page
{
    protected string $view = 'filament.practice.pages.reports';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Billing;

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'izvjestaji';

    #[Url]
    public string $period = 'this_month';

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.reports.nav');
    }

    public function getTitle(): string
    {
        return PracticeLang::t('practice.reports.nav');
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->can('viewAny', Invoice::class);
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function range(): array
    {
        $now = CarbonImmutable::now(PracticeOptions::timezone());

        return match ($this->period) {
            'last_month' => [$now->subMonthNoOverflow()->startOfMonth(), $now->startOfMonth()],
            'this_year' => [$now->startOfYear(), $now->addYear()->startOfYear()],
            default => [$now->startOfMonth(), $now->addMonthNoOverflow()->startOfMonth()],
        };
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportBreakdown')
                ->label(PracticeLang::t('reports_detail.export'))
                ->icon('heroicon-o-table-cells')
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->exportBreakdown()),
            Action::make('export')
                ->label(PracticeLang::t('practice.reports.export'))
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->export()),
        ];
    }

    public function export(): StreamedResponse
    {
        [$from, $to] = $this->range();
        $lines = app(PracticeReport::class)->paymentLines($from, $to, PracticeOptions::timezone());
        $header = explode(';', PracticeLang::t('practice.reports.csv_header'));
        $filename = sprintf('prihod-%s-%s.csv', $from->format('Y-m-d'), $to->subDay()->format('Y-m-d'));

        return response()->streamDownload(function () use ($header, $lines): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $header, ';', '"', '');

            foreach ($lines as $line) {
                fputcsv($out, $line, ';', '"', '');
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * CSV: termini po usluzi, osoblju i lokaciji za izabrani period (agregati, bez imena klijenata).
     */
    public function exportBreakdown(): StreamedResponse
    {
        [$from, $to] = $this->range();
        $report = app(AppointmentBreakdownReport::class);
        $filename = sprintf('termini-%s-%s.csv', $from->format('Y-m-d'), $to->subDay()->format('Y-m-d'));

        return response()->streamDownload(function () use ($report, $from, $to): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, explode(';', PracticeLang::t('reports_detail.csv_header')), ';', '"', '');

            foreach (array_keys(AppointmentBreakdownReport::DIMENSIONS) as $dimension) {
                foreach ($report->for($dimension, $from, $to) as $row) {
                    fputcsv($out, [PracticeLang::t('reports_detail.dim_'.$dimension), $row['label'], $row['total'], $row['completed'], $row['cancelled'], $row['no_show'], str_replace('.', ',', $row['no_show_rate'])], ';', '"', '');
                }
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        [$from, $to] = $this->range();

        return [
            'report' => app(PracticeReport::class)->for($from, $to),
            'breakdown' => collect(array_keys(AppointmentBreakdownReport::DIMENSIONS))
                ->mapWithKeys(fn (string $dimension): array => [$dimension => app(AppointmentBreakdownReport::class)->for($dimension, $from, $to)])
                ->all(),
        ];
    }
}
