<?php

namespace App\Filament\Resources\Bookings\Pages;

use App\Filament\Resources\Bookings\BookingResource;
use App\Models\BookingEvent;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditBooking extends EditRecord
{
    protected static string $resource = BookingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('confirm')
                ->label('Potvrdi')
                ->color('success')
                ->visible(fn () => in_array($this->record->status, ['requested']))
                ->action(function (): void {
                    $old = $this->record->status;
                    $this->record->update(['status' => 'confirmed']);
                    $this->logStatus($old, 'confirmed');
                    $this->refreshFormData(['status']);
                }),
            Action::make('complete')
                ->label('Završeno')
                ->color('info')
                ->visible(fn () => in_array($this->record->status, ['confirmed']))
                ->action(function (): void {
                    $old = $this->record->status;
                    $this->record->update(['status' => 'completed']);
                    $this->logStatus($old, 'completed');
                    $this->refreshFormData(['status']);
                }),
            Action::make('no_show')
                ->label('No-show')
                ->color('gray')
                ->visible(fn () => in_array($this->record->status, ['confirmed', 'requested']))
                ->action(function (): void {
                    $old = $this->record->status;
                    $this->record->update(['status' => 'no_show']);
                    $this->logStatus($old, 'no_show');
                    $this->refreshFormData(['status']);
                }),
            Action::make('cancel')
                ->label('Otkaži')
                ->color('danger')
                ->requiresConfirmation()
                ->visible(fn () => in_array($this->record->status, ['confirmed', 'requested']))
                ->action(function (): void {
                    $old = $this->record->status;
                    $this->record->update([
                        'status' => 'cancelled',
                        'cancelled_at' => now(),
                        'cancelled_by' => auth()->id(),
                    ]);
                    $this->logStatus($old, 'cancelled');
                    $this->refreshFormData(['status', 'cancelled_at', 'cancelled_by']);
                }),
            DeleteAction::make(),
        ];
    }

    private function logStatus(string $old, string $new): void
    {
        BookingEvent::create([
            'organization_id' => $this->record->organization_id,
            'booking_id' => $this->record->id,
            'actor_user_id' => auth()->id(),
            'type' => 'status_changed',
            'old_values' => ['status' => $old],
            'new_values' => ['status' => $new],
            'created_at' => now(),
        ]);
    }
}
