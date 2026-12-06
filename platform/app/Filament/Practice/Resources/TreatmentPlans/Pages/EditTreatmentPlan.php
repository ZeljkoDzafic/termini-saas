<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\TreatmentPlans\Pages;

use App\Domain\Clinical\Record\Exceptions\SignedRecordImmutableException;
use App\Domain\Clinical\Record\VersionedRecordService;
use App\Domain\Clinical\TreatmentPlan\PlanEstimate;
use App\Filament\Practice\Resources\TreatmentPlans\Schemas\TreatmentPlanForm;
use App\Filament\Practice\Resources\TreatmentPlans\TreatmentPlanResource;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\TreatmentPlan;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

/**
 * tasks.md T206. Izmjena ide ISKLJUČIVO preko
 * App\Domain\Clinical\Record\VersionedRecordService::update() (generičan servis za bilo koji
 * model sa `record_status`/`supersedes_id`, vidi njegov klasni komentar) — dozvoljeno SAMO dok
 * je `record_status='draft'` (Ustav §4). Nakon što je plan potpisan, direktan update baca
 * SignedRecordImmutableException, hvatano ovdje i prikazano kao notifikacija (nikad tih 500) —
 * dalji put je "Revidiraj" akcija (Tables\TreatmentPlansTable::reviseAction(),
 * TreatmentPlanService::revise()). Pacijent/autor/workflow status se ovdje NE mijenjaju
 * (Schemas\TreatmentPlanForm::configureEdit ima samo sadržajna polja).
 */
class EditTreatmentPlan extends EditRecord
{
    protected static string $resource = TreatmentPlanResource::class;

    public function form(Schema $schema): Schema
    {
        return TreatmentPlanForm::configureEdit($schema);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var TreatmentPlan $record */
        $record = $this->getRecord();

        unset($data['description']);
        $note = $record->description['note'] ?? null;
        $data['description_note'] = is_string($note) ? $note : null;
        $estimate = $record->description['estimate'] ?? null;
        $data['estimate'] = is_string($estimate) ? $estimate : null;

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var TreatmentPlan $record */
        $title = $data['title'] ?? null;
        $note = $data['description_note'] ?? null;

        try {
            return app(VersionedRecordService::class)->update($record, [
                'title' => is_string($title) ? $title : $record->title,
                'description' => ['note' => is_string($note) && $note !== '' ? $note : null, 'estimate' => PlanEstimate::normalize($data['estimate'] ?? null)],
            ]);
        } catch (SignedRecordImmutableException $e) {
            Notification::make()
                ->title(PracticeLang::t('practice.ui.plan_terapije_se_ne_moze_direktno_izmijeniti'))
                ->body($e->getMessage())
                ->danger()
                ->send();

            throw new Halt;
        }
    }
}
