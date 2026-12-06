<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domain\Consent\ShareableOrganizations;
use App\Models\ConsentGrant;
use App\Models\PatientIdentity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /patient/me — sta mobilna aplikacija treba za ekran "Moj portal": vlastiti
 * patient_identity_id (bez njega klijent ne moze pozvati /patients/{id}/... rute), saglasnosti
 * koje je pacijent dao i ordinacije kojima smije dati novu (ShareableOrganizations).
 *
 * Samo metapodaci saglasnosti; nikakav klinicki sadrzaj. Nalog bez pacijentskog identiteta
 * (npr. osoblje) dobija patient_identity_id=null i prazne liste.
 */
final class PatientMeController
{
    public function __invoke(Request $request, ShareableOrganizations $shareable): JsonResponse
    {
        $user = $request->user();
        $patient = $user === null ? null : PatientIdentity::query()->where('user_id', $user->getAuthIdentifier())->first();

        if (! $patient instanceof PatientIdentity) {
            return response()->json(['patient_identity_id' => null, 'consents' => [], 'share_options' => []]);
        }

        // Svaka jos neopozvana saglasnost mora biti vidljiva (inace je pacijent ne moze opozvati);
        // opozvane su samo istorija, pa ih ide najvise 50 najnovijih.
        $base = ConsentGrant::query()->with('recipientOrganization')->where('patient_identity_id', $patient->id);
        $consents = (clone $base)->whereNull('revoked_at')->orderByDesc('created_at')->get()
            ->concat((clone $base)->whereNotNull('revoked_at')->orderByDesc('created_at')->limit(50)->get())
            ->map(fn (ConsentGrant $grant): array => [
                'id' => $grant->id,
                'organization' => $grant->recipientOrganization->public_name ?? '',
                'scopes' => $grant->scopes,
                'status' => $grant->status->value,
                'valid_from' => $grant->valid_from->toIso8601String(),
                'valid_until' => $grant->valid_until?->toIso8601String(),
                'revoked' => $grant->revoked_at !== null,
            ])
            ->values()
            ->all();

        $options = [];

        foreach ($shareable->forPatient($patient->id) as $id => $name) {
            $options[] = ['id' => $id, 'name' => $name];
        }

        return response()->json([
            'patient_identity_id' => $patient->id,
            'consents' => $consents,
            'share_options' => $options,
        ]);
    }
}
