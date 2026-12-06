<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Staff;

use App\Domain\Documents\PatientPhotoService;
use App\Models\Document;
use App\Models\OrganizationPatientRecord;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

/**
 * `POST /staff/patients/{record}/photos` — fotografija uz karton (ADR-0018 upload).
 * Isti dvostruki uslov kao web: smije pisati dokumente (DocumentPolicy::create) i vidi taj
 * karton (OrganizationPatientRecordPolicy::view, sa odnosom liječenja).
 */
final class StaffPhotoController
{
    public function __invoke(Request $request, string $record, PatientPhotoService $photos): JsonResponse
    {
        $model = OrganizationPatientRecord::query()->find($record);
        abort_if($model === null, 404);

        Gate::authorize('view', $model);
        Gate::authorize('create', Document::class);

        $request->validate([
            'photo' => ['required', 'file', 'max:'.intdiv(PatientPhotoService::MAX_BYTES, 1024)],
            'note' => ['sometimes', 'nullable', 'string', 'max:300'],
        ]);

        $file = $request->file('photo');
        abort_unless($file instanceof UploadedFile, 422);

        try {
            $user = $request->user();
            $document = $photos->store($model, $file, $user instanceof User ? $user->id : null, is_string($request->input('note')) ? $request->input('note') : null);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => ['id' => $document->id, 'created_at' => $document->refresh()->created_at->toIso8601String()]], 201);
    }
}
