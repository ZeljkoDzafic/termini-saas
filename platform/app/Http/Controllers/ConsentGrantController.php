<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Consent\ConsentGrantService;
use App\Domain\Consent\ShareableOrganizations;
use App\Models\ConsentGrant;
use App\Models\PatientIdentity;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * T403, contracts/openapi.yaml "/patients/{patientId}/consents" i ".../consents/{consentId}/revoke".
 * Registrovan u routes/patients.php iza "auth" middleware-a — pacijent smije upravljati
 * ISKLJUCIVO sopstvenim saglasnostima, provjereno preko PatientIdentity.user_id (isti obrazac
 * kao ostale pacijentske rute, npr. practice-invitations accept).
 */
final class ConsentGrantController extends Controller
{
    public function __construct(private readonly ConsentGrantService $consentGrantService) {}

    public function store(Request $request, string $patientId): JsonResponse
    {
        $patient = $this->ownedPatient($request, $patientId);

        /**
         * @var array{
         *     recipient_organization_id: string,
         *     source_organization_ids?: list<string>,
         *     scopes: list<string>,
         *     purpose: string,
         *     notice_version: string,
         *     valid_until?: string|null,
         * } $data
         */
        $data = $request->validate([
            'recipient_organization_id' => ['required', 'uuid'],
            'source_organization_ids' => ['sometimes', 'array'],
            'source_organization_ids.*' => ['uuid'],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => ['string'],
            'purpose' => ['required', 'string', 'in:treatment'],
            'notice_version' => ['required', 'string'],
            'valid_until' => ['nullable', 'date'],
        ]);

        // Ista lista kao u web portalu: samo aktivne ordinacije iz imenika ili one sa kojima
        // pacijent vec ima odnos (ShareableOrganizations).
        abort_unless(
            app(ShareableOrganizations::class)->allows($patient->id, $data['recipient_organization_id']),
            422,
            'Ordinacija nije dostupna za dijeljenje.',
        );

        $grant = $this->consentGrantService->grant(
            patient: $patient,
            recipientOrganizationId: $data['recipient_organization_id'],
            sourceOrganizationIds: $data['source_organization_ids'] ?? [],
            scopes: $data['scopes'],
            purpose: $data['purpose'],
            noticeVersion: $data['notice_version'],
            validUntil: isset($data['valid_until']) ? CarbonImmutable::parse($data['valid_until']) : null,
        );

        return response()->json($this->present($grant), 201);
    }

    public function revoke(Request $request, string $patientId, string $consentId): JsonResponse
    {
        $patient = $this->ownedPatient($request, $patientId);

        $grant = ConsentGrant::query()
            ->where('patient_identity_id', $patient->id)
            ->findOrFail($consentId);

        $grant = $this->consentGrantService->revoke($grant);

        return response()->json([
            'id' => $grant->id,
            'status' => $grant->status->value,
        ]);
    }

    /**
     * Ista provjera vlasnistva potrebna svugdje u ovom kontroleru: autentikovani korisnik mora
     * biti TACNO onaj kome pripada ovaj globalni pacijentski identitet (PatientIdentity.user_id),
     * ne bilo koji autentikovani korisnik.
     */
    private function ownedPatient(Request $request, string $patientId): PatientIdentity
    {
        $patient = PatientIdentity::query()->findOrFail($patientId);

        $user = $request->user();

        if ($user === null || $patient->user_id === null || $patient->user_id !== $user->getAuthIdentifier()) {
            abort(403, 'Nemate pravo da upravljate saglasnostima ovog pacijenta.');
        }

        return $patient;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(ConsentGrant $grant): array
    {
        return [
            'id' => $grant->id,
            'patient_identity_id' => $grant->patient_identity_id,
            'recipient_organization_id' => $grant->recipient_organization_id,
            'source_organization_ids' => $grant->source_organization_ids,
            'scopes' => $grant->scopes,
            'purpose' => $grant->purpose,
            'status' => $grant->status->value,
            'valid_from' => $grant->valid_from->toIso8601String(),
            'valid_until' => $grant->valid_until?->toIso8601String(),
            'notice_version' => $grant->notice_version,
        ];
    }
}
