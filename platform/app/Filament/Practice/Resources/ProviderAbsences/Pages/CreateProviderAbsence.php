<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderAbsences\Pages;

use App\Domain\Availability\AbsenceService;
use App\Filament\Practice\Resources\ProviderAbsences\ProviderAbsenceResource;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\ProviderEngagement;
use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * Kreiranje IDE ISKLJUČIVO kroz AbsenceService::createWithinEngagement() (nikad
 * `static::getModel()::create($data)`) — vidi klasni komentar App\Domain\Availability\
 * AbsenceService: odsustvo duže od trajanja angažmana se TIHO NE produžava, nego skraćuje na kraj
 * angažmana i servis to javlja preko `clipped` zastavice, koju ovdje pretvaramo u vidljivo
 * upozorenje osoblju umjesto da ga sakrijemo.
 *
 * `provider_engagement_id` je virtuelno polje forme (App\Filament\...\Schemas\ProviderAbsenceForm)
 * — ProviderEngagement::query()->findOrFail() je i dalje tenant-scoped (ProviderEngagement koristi
 * BelongsToTenant), pa pokušaj kreiranja odsustva na osnovu angažmana druge organizacije puca na
 * ModelNotFoundException umjesto da tiho procuri cross-tenant.
 */
class CreateProviderAbsence extends CreateRecord
{
    protected static string $resource = ProviderAbsenceResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $engagementId = $data['provider_engagement_id'] ?? null;

        /** @var ProviderEngagement $engagement */
        $engagement = ProviderEngagement::query()->findOrFail(is_string($engagementId) ? $engagementId : null);

        $absenceType = $data['absence_type'] ?? null;
        $visibility = $data['visibility'] ?? null;
        $slotStart = $data['slot_start'] ?? null;
        $slotEnd = $data['slot_end'] ?? null;
        $note = $data['note'] ?? null;

        $slot = new TimeRange(
            CarbonImmutable::parse(is_string($slotStart) ? $slotStart : null),
            CarbonImmutable::parse(is_string($slotEnd) ? $slotEnd : null),
        );

        $result = app(AbsenceService::class)->createWithinEngagement($engagement, [
            'absence_type' => is_string($absenceType) ? $absenceType : null,
            'slot' => $slot,
            'visibility' => is_string($visibility) ? $visibility : null,
            'note' => is_string($note) && $note !== '' ? $note : null,
        ]);

        if ($result['clipped']) {
            Notification::make()
                ->title(PracticeLang::t('practice.ui.odsustvo_je_skraceno_na_kraj_angazmana'))
                ->body(PracticeLang::t('practice.ui.trazeni_datum_zavrsetka_je_nakon_kraja_angazmana'))
                ->warning()
                ->send();
        }

        return $result['absence'];
    }
}
