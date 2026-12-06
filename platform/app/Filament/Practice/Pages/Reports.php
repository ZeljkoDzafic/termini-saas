<?php

declare(strict_types=1);

namespace App\Filament\Practice\Pages;

use App\Domain\Billing\PracticeReport;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\Condition;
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
            Action::make('export')
                ->label(PracticeLang::t('practice.reports.export'))
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->export()),
            Action::make('exportDiagnoses')
                ->label(PracticeLang::t('practice.reports.export_diagnoses'))
                ->icon('heroicon-o-document-chart-bar')
                ->color('gray')
                ->visible(fn (): bool => $this->canSeeDiagnoses())
                ->action(fn (): StreamedResponse => $this->exportDiagnoses()),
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

    /** Dijagnoze su klinicki podatak: vidi ih samo uloga sa klinickim citanjem. */
    public function canSeeDiagnoses(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->can('viewAny', Condition::class);
    }

    public function exportDiagnoses(): StreamedResponse
    {
        abort_unless($this->canSeeDiagnoses(), 403);
        [$from, $to] = $this->range();
        $rows = app(PracticeReport::class)->diagnoses($from, $to);
        $filename = sprintf('dijagnoze-mkb10-%s-%s.csv', $from->format('Y-m-d'), $to->subDay()->format('Y-m-d'));

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, explode(';', PracticeLang::t('practice.reports.diagnoses_csv_header')), ';', '"', '');

            foreach ($rows as $row) {
                fputcsv($out, [$row['code'], $row['label'], (string) $row['count'], (string) $row['patients']], ';', '"', '');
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
            'diagnoses' => $this->canSeeDiagnoses() ? app(PracticeReport::class)->diagnoses($from, $to) : null,
        ];
    }
}
