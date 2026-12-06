<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\Domain\Consent\PatientExportService;
use App\Models\PatientIdentity;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Preuzimanje kopije vlastitih podataka iz portala (GDPR cl. 15/20). Isti servis kao API
 * `/patients/{id}/export`, ali za prijavljenog pacijenta bez ID-a u URL-u: identitet se uzima
 * iskljucivo iz sesije, pa se ne moze zatraziti tudji izvoz.
 */
final class PatientDataDownloadController
{
    public function __invoke(Request $request, PatientExportService $exports): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $patient = PatientIdentity::query()->where('user_id', $user->id)->first();
        abort_if($patient === null, 404);

        $bundle = $exports->export($patient);
        $json = (string) json_encode([
            'exported_at' => now()->toIso8601String(),
            'identity' => $bundle->identity,
            'organization_records' => $bundle->organizationRecords,
            'access_log' => $bundle->accessLog,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return response($json, 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="moji-podaci-'.now()->format('Y-m-d').'.json"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
