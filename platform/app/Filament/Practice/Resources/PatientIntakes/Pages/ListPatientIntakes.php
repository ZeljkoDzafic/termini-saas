<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\PatientIntakes\Pages;

use App\Filament\Practice\Resources\PatientIntakes\PatientIntakeResource;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeOptions;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Routing\UrlGenerator;

class ListPatientIntakes extends ListRecords
{
    protected static string $resource = PatientIntakeResource::class;

    public ?string $qrLocation = null;

    public function getTabs(): array
    {
        return [
            'pending' => Tab::make(PracticeLang::t('practice.intake.status.pending'))
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'pending')),
            'all' => Tab::make(PracticeLang::t('practice.intake.tab_all')),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('qr')
                ->label(PracticeLang::t('practice.intake.qr_action'))
                ->icon('heroicon-o-qr-code')
                ->color('gray')
                ->schema([
                    Select::make('location')
                        ->label(PracticeLang::t('practice.ui.lokacija'))
                        ->options(fn (): array => PracticeOptions::locations())
                        ->default(fn (): ?string => PracticeOptions::defaultLocationId())
                        ->required(),
                ])
                ->modalSubmitActionLabel(PracticeLang::t('practice.intake.qr_show'))
                ->action(function (array $data): void {
                    $location = is_string($data['location'] ?? null) ? $data['location'] : null;
                    $this->qrLocation = $location !== null && array_key_exists($location, PracticeOptions::locations()) ? $location : null;
                    $this->replaceMountedAction('qrShow');
                }),
        ];
    }

    public function qrShowAction(): Action
    {
        return Action::make('qrShow')
            ->modalHeading(PracticeLang::t('practice.intake.qr_heading'))
            ->modalDescription(PracticeLang::t('practice.intake.qr_hint'))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(PracticeLang::t('practice.intake.qr_close'))
            ->modalContent(fn () => view('filament.practice.intake-qr', ['url' => $this->intakeUrl(), 'svg' => $this->intakeQr()]));
    }

    public function intakeUrl(): ?string
    {
        if ($this->qrLocation === null || ! array_key_exists($this->qrLocation, PracticeOptions::locations())) {
            return null;
        }

        // Potpis bez isteka: QR je odstampan i stoji na recepciji.
        return app(UrlGenerator::class)->signedRoute('public.intake', ['location' => $this->qrLocation]);
    }

    private function intakeQr(): ?string
    {
        $url = $this->intakeUrl();

        if ($url === null) {
            return null;
        }

        $svg = (new QRCode(new QROptions(['outputBase64' => false, 'svgAddXmlHeader' => false, 'addQuietzone' => true])))->render($url);

        return is_string($svg) ? $svg : null;
    }
}
