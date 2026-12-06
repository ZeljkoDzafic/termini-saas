<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Staff;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Models\OrganizationPatientRecord;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * `GET /staff/patients` i `GET /staff/patients/{record}` — lista kartona i sazetak (ADR-0018).
 *
 * TENANT IZOLACIJA IMA DVIJE NEZAVISNE LINIJE, obje su nuzne:
 *  1. `ResolveApiTenant` je vec dokazao aktivno clanstvo i postavio `TenantContext`, pa
 *     `BelongsToTenant` global scope filtrira upit na tu organizaciju;
 *  2. `Gate::authorize` na svakom redu — jer global scope stiti od SLUCAJNOG curenja, ne od
 *     namjernog (raw upit, zaboravljen scope). Ustav §3 i ADR-0007 traze oba.
 *
 * Autorizacija ide kroz POSTOJECE policy klase (`OrganizationPatientRecordPolicy`), koje same
 * pozivaju `AccessEvaluator` formulu — API namjerno nema vlastitu autorizacionu granu.
 *
 * SAZETAK, NE KARTON: vraca se `alerts_summary` (alergije/dijagnoze koje je klinicki sloj vec
 * sazeo) i osnovni podaci, nikad sadrzaj biljeski. Puni karton ostaje na webu — ADR-0018 v1
 * namjerno ne izvozi klinicki sadrzaj na uredjaj.
 */
final class StaffPatientController
{
    private const int PER_PAGE = 25;

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', OrganizationPatientRecord::class);

        $search = $request->query('search');

        $query = OrganizationPatientRecord::query()->with('patientIdentity');

        if (is_string($search) && trim($search) !== '') {
            // Pretraga IDE SAMO po lokalnom broju kartona: ime pacijenta je u `legal_name_enc`
            // (nedeterministicki sifrat) pa se po njemu ne moze pretrazivati u SQL-u, a
            // dekriptovanje cijele tabele radi pretrage bi bilo i sporo i curenje.
            $query->where('local_record_number', 'ilike', '%'.trim($search).'%');
        }

        $records = $query->orderByDesc('created_at')->paginate(self::PER_PAGE);

        return response()->json([
            'data' => array_map(
                fn (OrganizationPatientRecord $record): array => $this->summarize($record),
                $records->items(),
            ),
            'pagination' => [
                'page' => $records->currentPage(),
                'per_page' => $records->perPage(),
                'total' => $records->total(),
            ],
        ]);
    }

    public function show(string $record): JsonResponse
    {
        /** @var OrganizationPatientRecord|null $model */
        $model = OrganizationPatientRecord::query()->with('patientIdentity')->find($record);

        // Uniformna 404 i za nepostojeci i za tudji karton — 403 bi otkrila da red postoji.
        abort_if($model === null, 404);

        Gate::authorize('view', $model);

        return response()->json(['data' => $this->summarize($model, detailed: true)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function summarize(OrganizationPatientRecord $record, bool $detailed = false): array
    {
        $data = [
            'id' => $record->id,
            'local_record_number' => $record->local_record_number,
            'status' => $record->status,
            // Ime se dekriptuje TEK ovdje, po redu koji je vec prosao policy provjeru.
            'patient_name' => EncryptedBinary::decrypt($record->patientIdentity?->legal_name_enc),
            'alerts_count' => count($record->alerts_summary ?? []),
        ];

        if ($detailed) {
            // Upozorenja su vec sazeta u klinickom sloju (PatientAlertsSummary) — ovdje se samo
            // prosljedjuju, bez ijednog dodatnog upita nad klinickim tabelama.
            $data['alerts'] = $record->alerts_summary ?? [];
        }

        return $data;
    }
}
