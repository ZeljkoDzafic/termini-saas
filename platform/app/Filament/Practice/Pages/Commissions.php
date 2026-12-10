<?php

declare(strict_types=1);

namespace App\Filament\Practice\Pages;

use App\Domain\Billing\Commissions\CommissionCalculator;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\CommissionRule;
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
 * Obracun provizija osoblja po periodu (spec 004 X14) sa CSV izvozom (BOM + `;`, kao Izvjestaji).
 * Pristup: CommissionRulePolicy (billing.manage).
 */
class Commissions extends Page
{
    protected string $view = 'filament.practice.pages.commissions';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Billing;

    protected static ?int $navigationSort = 7;

    protected static ?string $slug = 'provizije';

    #[Url]
    public string $period = 'this_month';

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('commissions.nav');
    }

    public function getTitle(): string
    {
        return PracticeLang::t('commissions.nav');
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->can('viewAny', CommissionRule::class);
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
                ->label(PracticeLang::t('commissions.export'))
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->export()),
        ];
    }

    public function export(): StreamedResponse
    {
        abort_unless(self::canAccess(), 403);
        [$from, $to] = $this->range();
        $report = app(CommissionCalculator::class)->report($from, $to, null, PracticeOptions::timezone());
        $header = explode(';', PracticeLang::t('commissions.csv_header'));
        $filename = sprintf('provizije-%s-%s.csv', $from->format('Y-m-d'), $to->subDay()->format('Y-m-d'));

        return response()->streamDownload(function () use ($header, $report): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $header, ';', '"', '');

            foreach ($report['lines'] as $line) {
                // Zastita od CSV injekcije u tekstualnim poljima (ime osoblja, usluga).
                $text = static fn (string $v): string => preg_match('/^[=+\-@\t\r]/', $v) === 1 ? "'".$v : $v;
                fputcsv($out, [$line['date'], $text($line['provider']), $text($line['service']), $line['currency'], str_replace('.', ',', $line['base']), $line['rule'], str_replace('.', ',', $line['commission'])], ';', '"', '');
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

        return ['report' => app(CommissionCalculator::class)->report($from, $to, null, PracticeOptions::timezone())];
    }
}
