<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Invoices\Pages;

use App\Filament\Practice\Resources\Invoices\InvoiceResource;
use App\Filament\Practice\Resources\Invoices\Tables\InvoiceActions;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Appointment;
use App\Models\PatientIdentity;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * Izdavanje racuna ISKLJUCIVO kroz InvoiceService::issue() (iznos iz fiksnih stavki cjenovnika).
 */
class CreateInvoice extends CreateRecord
{
    protected static string $resource = InvoiceResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $patientId = is_string($data['patient_identity_id'] ?? null) ? $data['patient_identity_id'] : '';
        $patient = PatientIdentity::query()->whereKey($patientId)->firstOrFail();
        $appointmentId = $data['appointment_id'] ?? null;
        $appointment = is_string($appointmentId) && $appointmentId !== '' ? Appointment::query()->find($appointmentId) : null;

        return InvoiceActions::issue($patient, $appointment, $data['price_item_ids'] ?? []);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return PracticeLang::t('practice.billing.notifications.invoice_issued');
    }

    protected function getRedirectUrl(): string
    {
        return InvoiceResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
