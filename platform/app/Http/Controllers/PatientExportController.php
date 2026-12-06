<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Consent\PatientExportService;
use App\Models\PatientIdentity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * T406 — nema poseban put u contracts/openapi.yaml (provjereno: export nije ugovoren nigdje u
 * tom fajlu), pa je "/patients/{patientId}/export" izabrana da prati isti obrazac kao ugovoreni
 * "/patients/{patientId}/consents". Registrovan u routes/patients.php iza "auth" middleware-a —
 * ista provjera vlasnistva kao ConsentGrantController.
 */
final class PatientExportController extends Controller
{
    public function __construct(private readonly PatientExportService $patientExportService) {}

    public function show(Request $request, string $patientId): JsonResponse
    {
        $patient = PatientIdentity::query()->findOrFail($patientId);

        $user = $request->user();

        if ($user === null || $patient->user_id === null || $patient->user_id !== $user->getAuthIdentifier()) {
            abort(403, 'Nemate pravo da izvezete zapis ovog pacijenta.');
        }

        $bundle = $this->patientExportService->export($patient);

        return response()->json([
            'identity' => $bundle->identity,
            'organization_records' => $bundle->organizationRecords,
            'access_log' => $bundle->accessLog,
        ]);
    }
}
