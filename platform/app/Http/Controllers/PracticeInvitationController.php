<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Consent\PracticeInvitationNotAcceptableException;
use App\Domain\Consent\PracticeInvitationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * T402 — contracts/openapi.yaml "/patients/{patientId}/practice-invitations/{token}/accept".
 * NIJE pod App\Http\Controllers\Public\* jer ugovor trazi `security: bearerAuth` (autentikovan
 * pacijent) — routes/patients.php dodaje "auth" middleware (vidi taj fajl za tacan stek i zasto).
 *
 * 401 (neautentikovan) je vec pokriven "auth" middleware-om prije nego request stigne ovdje. Sve
 * ostalo (token ne postoji, istekao, iskoristen, ILI pripada drugom pacijentu nego $patientId iz
 * putanje) namjerno vraca ISTI 410 odgovor — anti-enumeration, vidi
 * PracticeInvitationNotAcceptableException.
 */
final class PracticeInvitationController extends Controller
{
    public function __construct(private readonly PracticeInvitationService $practiceInvitationService) {}

    public function accept(Request $request, string $patientId, string $token): JsonResponse
    {
        $callerPatientIdentity = $request->user()?->patientIdentity;

        // Pacijent moze prihvatiti SAMO sopstveni poziv: putanja mora odgovarati identitetu
        // autentikovanog korisnika. Namjerno 410, ne 403/404 — ne otkriva da li $patientId uopste
        // postoji nekom drugom pozivaocu koji pogadja tudje id-jeve.
        if ($callerPatientIdentity === null || $callerPatientIdentity->id !== $patientId) {
            return $this->notAcceptableResponse();
        }

        try {
            $relationship = $this->practiceInvitationService->accept($token, $callerPatientIdentity);
        } catch (PracticeInvitationNotAcceptableException) {
            return $this->notAcceptableResponse();
        }

        return response()->json([
            'id' => $relationship->id,
            'organization_id' => $relationship->organization_id,
            'patient_identity_id' => $relationship->patient_identity_id,
            'status' => $relationship->status,
            'verification_method' => $relationship->verification_method,
            'verified_at' => $relationship->verified_at,
        ]);
    }

    private function notAcceptableResponse(): JsonResponse
    {
        return response()->json(['message' => 'Poziv nije pronadjen, istekao je ili je vec iskoristen.'], 410);
    }
}
