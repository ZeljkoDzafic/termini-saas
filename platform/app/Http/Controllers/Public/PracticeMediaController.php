<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Models\Location;
use App\Models\PracticeMedia;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Javne slike profila ordinacije. Isporucuju se SAMO kad je lokacija javno vidljiva: slika
 * ordinacije na cekanju ili sakrivene lokacije daje 404, kao i sam profil. Slike su vec
 * ponovo kodirane pri uploadu (PracticeMediaService), pa se smiju kesirati.
 */
final class PracticeMediaController
{
    public function __invoke(string $media): Response
    {
        $model = PracticeMedia::withoutTenantScope()->find($media);
        abort_if($model === null || $model->location_id === null, 404);

        $listed = Location::withoutTenantScope()->whereKey($model->location_id)->where('public_listed', true)->exists();
        abort_unless($listed, 404);

        $disk = Storage::disk('s3');
        abort_unless($disk->exists($model->object_key), 404);

        return response((string) $disk->get($model->object_key), 200, [
            'Content-Type' => $model->mime_type,
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }
}
