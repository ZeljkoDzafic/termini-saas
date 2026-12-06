<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Procedures\Pages;

use App\Domain\Clinical\Record\Exceptions\SignedRecordImmutableException;
use App\Domain\Clinical\Record\VersionedRecordService;
use App\Filament\Practice\Resources\Procedures\ProcedureResource;
use App\Filament\Practice\Resources\Procedures\Schemas\ProcedureForm;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Procedure;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

/**
 * tasks.md T206. Izmjena ide ISKLJUČIVO preko
 * App\Domain\Clinical\Record\VersionedRecordService::update() — dozvoljeno SAMO dok je
 * `record_status='draft'` (Ustav §4), isti obrazac kao
 * App\Filament\Practice\Resources\TreatmentPlans\Pages\EditTreatmentPlan. Nakon što je
 * procedura potpisana, direktan update baca SignedRecordImmutableException, hvatano ovdje i
 * prikazano kao notifikacija (nikad tih 500). ProcedureService nema revise()/correct() metodu
 * (samo create/createForScope/transition, vidi klasni komentar tog servisa) — VersionedRecordService
 * je i dalje ispravan put jer je generičan za bilo koji model sa record_status/supersedes_id.
 * Pacijent/autor/referenca (zub/plan) i status se ovdje NE mijenjaju
 * (Schemas\ProcedureForm::configureEdit ima samo sadržajna polja).
 */
class EditProcedure extends EditRecord
{
    protected static string $resource = ProcedureResource::class;

    public function form(Schema $schema): Schema
    {
        return ProcedureForm::configureEdit($schema);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Procedure $record */
        $procedureText = $data['procedure_text'] ?? null;
        $procedureCode = $data['procedure_code'] ?? null;
        $performedAt = $data['performed_at'] ?? null;

        try {
            return app(VersionedRecordService::class)->update($record, [
                'procedure_text' => is_string($procedureText) ? $procedureText : $record->procedure_text,
                'procedure_code' => is_string($procedureCode) && $procedureCode !== '' ? $procedureCode : null,
                'performed_at' => is_string($performedAt) && $performedAt !== '' ? $performedAt : null,
            ]);
        } catch (SignedRecordImmutableException $e) {
            Notification::make()
                ->title(PracticeLang::t('practice.ui.procedura_se_ne_moze_direktno_izmijeniti'))
                ->body($e->getMessage())
                ->danger()
                ->send();

            throw new Halt;
        }
    }
}
