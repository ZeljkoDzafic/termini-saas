<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Invoices\Schemas;

use App\Enums\AppointmentStatus;
use App\Filament\Practice\Resources\Appointments\Schemas\AppointmentInfolist;
use App\Filament\Practice\Support\BillingPresenter;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\Appointment;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

final class InvoiceForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->columns(2)
                ->schema([
                    Select::make('patient_identity_id')
                        ->label(PracticeLang::t('practice.billing.fields.patient'))
                        ->options(fn (): array => PracticeOptions::patients())
                        ->searchable()
                        ->required()
                        ->live(),
                    Select::make('appointment_id')
                        ->label(PracticeLang::t('practice.billing.fields.appointment'))
                        ->options(fn (Get $get): array => self::appointmentOptions($get('patient_identity_id')))
                        ->placeholder('—'),
                    self::itemsField()->columnSpanFull(),
                ]),
        ]);
    }

    public static function itemsField(): CheckboxList
    {
        return CheckboxList::make('price_item_ids')
            ->label(PracticeLang::t('practice.billing.fields.items'))
            ->options(fn (): array => BillingPresenter::invoiceablePriceItems())
            ->helperText(PracticeLang::t('practice.billing.helpers.items'))
            ->columns(2)
            ->required();
    }

    /**
     * @return array<string, string>
     */
    private static function appointmentOptions(mixed $patientId): array
    {
        if (! is_string($patientId) || $patientId === '') {
            return [];
        }

        $options = [];

        foreach (Appointment::query()
            ->with(['service', 'location'])
            ->where('patient_identity_id', $patientId)
            ->whereIn('status', [AppointmentStatus::Completed->value, AppointmentStatus::InProgress->value])
            ->orderByRaw('lower(slot) desc')
            ->limit(20)
            ->get() as $appointment) {
            $options[(string) $appointment->id] = AppointmentInfolist::when($appointment).' · '.($appointment->service->name ?? '—');
        }

        return $options;
    }
}
