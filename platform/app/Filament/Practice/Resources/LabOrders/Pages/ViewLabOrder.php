<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\LabOrders\Pages;

use App\Domain\Clinical\Lab\LabOrderService;
use App\Filament\Practice\Resources\LabOrders\LabOrderResource;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\LabOrder;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use RuntimeException;

class ViewLabOrder extends ViewRecord
{
    protected static string $resource = LabOrderResource::class;

    protected string $view = 'filament.practice.pages.lab-order';

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return [];
    }

    public function getTitle(): string
    {
        return $this->order()->code().' · '.$this->order()->lab_name;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('delivered')
                ->label(PracticeLang::t('practice.lab.mark_delivered'))
                ->icon('heroicon-o-check-badge')
                ->color('success')
                ->authorize('update')
                ->requiresConfirmation()
                ->action(fn () => $this->setStatus('delivered')),
            Action::make('cancel')
                ->label(PracticeLang::t('practice.lab.cancel'))
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->authorize('update')
                ->requiresConfirmation()
                ->action(fn () => $this->setStatus('cancelled')),
        ];
    }

    private function setStatus(string $status): void
    {
        $this->order()->forceFill(['status' => $status])->save();
        Notification::make()->title(PracticeLang::t('practice.lab.status.'.$status))->success()->send();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $order = $this->order();
        $open = ! in_array($order->status, ['delivered', 'cancelled'], true);
        $link = $open ? app(LabOrderService::class)->labLink($order) : null;
        $qr = $link !== null ? (new QRCode(new QROptions(['outputBase64' => false, 'svgAddXmlHeader' => false])))->render($link) : null;

        return [
            'order' => $order,
            'patient' => PracticeOptions::patientLabel($order->patientIdentity),
            'link' => $link,
            'qr' => is_string($qr) ? $qr : null,
        ];
    }

    private function order(): LabOrder
    {
        $record = $this->getRecord();

        if (! $record instanceof LabOrder) {
            throw new RuntimeException('Ocekivan nalog.');
        }

        return $record->loadMissing('patientIdentity');
    }
}
