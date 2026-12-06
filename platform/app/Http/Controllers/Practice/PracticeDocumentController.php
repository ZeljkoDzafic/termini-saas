<?php

declare(strict_types=1);

namespace App\Http\Controllers\Practice;

use App\Models\Document;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Prikaz dokumenta iz kartona u panelu (fotografije sa telefona). Ruta je u Practice panelu, pa
 * prolazi Authenticate + ResolveTenant (RLS); DocumentPolicy::view trazi odnos liječenja.
 * Fajl se servira kroz aplikaciju (ne javni URL storage-a), bez kesiranja, sa nosniff.
 * Inline samo za slike; ostalo kao prilog.
 */
final class PracticeDocumentController
{
    public function __invoke(string $document): Response
    {
        $model = Document::query()->where('organization_id', app(TenantContext::class)->id())->find($document);
        abort_if($model === null, 404);
        Gate::authorize('view', $model);

        // Servira se samo ono sto je provjereno: `clean` od skenera, ili slika koju je server sam
        // ponovo kodirao (PatientPhotoService, `sanitized`). Sve ostalo (pending bez sanitizacije,
        // infected, ...) se ne isporucuje.
        $sanitized = ($model->metadata['sanitized'] ?? false) === true && in_array($model->mime_type, ['image/jpeg', 'image/png'], true);
        abort_unless($model->malware_status === 'clean' || ($model->malware_status === 'pending' && $sanitized), 404);

        $disk = Storage::disk('s3');
        abort_unless($disk->exists($model->object_key), 404);

        $inline = in_array($model->mime_type, ['image/jpeg', 'image/png'], true);
        // makeDisposition odbija '/' i '\\' u imenu, a ASCII rezervno ime ni '%'.
        $name = (string) preg_replace('/[\x00-\x1F\x7F]/u', '', str_replace(['/', '\\'], '_', $model->filename)) ?: 'dokument';
        $ascii = str_replace(['/', '\\', '%'], '_', Str::ascii($name)) ?: 'dokument';

        return response((string) $disk->get($model->object_key), 200, [
            'Content-Type' => $model->mime_type,
            // HeaderUtils pravilno kodira ime fajla (navodnici, UTF-8, bez prelaza u novi red).
            'Content-Disposition' => HeaderUtils::makeDisposition(
                $inline ? HeaderUtils::DISPOSITION_INLINE : HeaderUtils::DISPOSITION_ATTACHMENT,
                $name,
                $ascii,
            ),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            // Fajl otvoren direktno u pregledniku ne smije izvrsiti skriptu (npr. SVG/HTML prilog).
            'Content-Security-Policy' => "sandbox; default-src 'none'; img-src 'self'; style-src 'unsafe-inline'",
        ]);
    }
}
