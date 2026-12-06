<?php

declare(strict_types=1);

namespace App\Http\Controllers\Practice;

use App\Models\PracticeMedia;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pregled slika javnog profila u panelu (radi i dok ordinacija jos nije javno vidljiva). Panel
 * ruta: Authenticate + ResolveTenant, pa tenant scope i RLS vec ogranicavaju na svoju ordinaciju.
 */
final class PracticeMediaPreviewController
{
    public function __invoke(string $media): Response
    {
        $model = PracticeMedia::query()->where('organization_id', app(TenantContext::class)->id())->find($media);
        abort_if($model === null, 404);

        $disk = Storage::disk('s3');
        abort_unless($disk->exists($model->object_key), 404);

        return response((string) $disk->get($model->object_key), 200, [
            'Content-Type' => $model->mime_type,
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
