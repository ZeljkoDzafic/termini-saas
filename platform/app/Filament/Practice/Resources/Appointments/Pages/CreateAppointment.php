<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Appointments\Pages;

use App\Domain\Billing\Plans\PlanLimitExceededException;
use App\Domain\Scheduling\AppointmentSeriesService;
use App\Domain\Scheduling\BookingService;
use App\Domain\Scheduling\InvalidLicenseForBookingException;
use App\Domain\Scheduling\SlotNoLongerAvailableException;
use App\Filament\Practice\Resources\Appointments\AppointmentResource;
use App\Filament\Practice\Resources\Appointments\Schemas\AppointmentBookingFields;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\Location;
use App\Models\ProviderEngagement;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Zakazivanje od strane osoblja. Kreiranje ide ISKLJUCIVO kroz BookingService::confirm() — ista
 * transakcija, ponovna provjera dostupnosti i exclusion constraint kao za svaki drugi booking
 * (Ustav §5). Izvor je 'staff', pa LicenseBookingGuard ne blokira interno zakazivanje (T110).
 */
class CreateAppointment extends CreateRecord
{
    protected static string $resource = AppointmentResource::class;

    protected static bool $canCreateAnother = true;

    public function getTitle(): string
    {
        return PracticeLang::t('practice.appointment.actions.create');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $slot = AppointmentBookingFields::decodeSlot($data['slot'] ?? null);
        $location = Location::query()->find($data['location_id'] ?? null);
        $service = Service::query()->find($data['service_id'] ?? null);
        $patientId = is_string($data['patient_identity_id'] ?? null) ? $data['patient_identity_id'] : null;

        if ($slot === null || ! $location instanceof Location || ! $service instanceof Service || $patientId === null) {
            $this->fail(PracticeLang::t('practice.appointment.errors.incomplete'));
        }

        $engagement = PracticeOptions::engagementFor($slot['providerId'], (string) $location->id);

        if ($engagement === null) {
            $this->fail(PracticeLang::t('practice.appointment.errors.no_engagement'));
        }

        if (($data['repeat'] ?? false) === true) {
            return $this->createSeries($data, $service, $location, $engagement, $slot['start'], $patientId);
        }

        try {
            return app(BookingService::class)->confirm(
                $service,
                $location,
                $engagement,
                $slot['start'],
                $slot['start']->addMinutes($service->duration_min),
                $patientId,
                'staff',
            );
        } catch (SlotNoLongerAvailableException) {
            $this->fail(PracticeLang::t('practice.appointment.errors.slot_taken'));
        } catch (InvalidLicenseForBookingException) {
            $this->fail(PracticeLang::t('practice.appointment.errors.license_invalid'));
        } catch (PlanLimitExceededException $e) {
            $this->fail($e->getMessage());
        }
    }

    /**
     * Ponavljajuci termini: isti BookingService po terminu (AppointmentSeriesService); klijent dobija jednu poruku za prvi termin.
     *
     * @param  array<string, mixed>  $data
     */
    private function createSeries(array $data, Service $service, Location $location, ProviderEngagement $engagement, CarbonImmutable $start, string $patientId): Model
    {
        $count = is_numeric($data['repeat_count'] ?? null) ? (int) $data['repeat_count'] : null;
        $until = is_string($data['repeat_until'] ?? null) && $data['repeat_until'] !== '' ? CarbonImmutable::parse($data['repeat_until'], $location->timezone) : null;
        $excluded = is_array($data['repeat_excluded'] ?? null) ? array_values(array_filter($data['repeat_excluded'], 'is_string')) : [];

        try {
            $result = app(AppointmentSeriesService::class)->create(
                $service,
                $location,
                $engagement,
                $patientId,
                $start,
                is_string($data['repeat_frequency'] ?? null) ? $data['repeat_frequency'] : 'weekly',
                $count,
                $until,
                $excluded,
                ($data['repeat_on_conflict'] ?? 'skip') === 'abort' ? 'abort' : 'skip',
                Auth::id() !== null ? (string) Auth::id() : null,
            );
        } catch (\InvalidArgumentException) {
            $this->fail(PracticeLang::t('practice.series.invalid'));
        }

        if ($result['created'] === []) {
            $this->fail(PracticeLang::t('practice.series.none_created'));
        }

        Notification::make()
            ->title(PracticeLang::t('practice.series.created', ['created' => count($result['created']), 'skipped' => count($result['skipped'])]))
            ->success()
            ->send();

        return $result['created'][0];
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return PracticeLang::t('practice.appointment.notifications.booked');
    }

    protected function getRedirectUrl(): string
    {
        return AppointmentResource::getUrl('index');
    }

    private function fail(string $message): never
    {
        Notification::make()
            ->title(PracticeLang::t('practice.appointment.notifications.not_booked'))
            ->body($message)
            ->danger()
            ->send();

        throw new Halt;
    }
}
