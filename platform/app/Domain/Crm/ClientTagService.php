<?php

declare(strict_types=1);

namespace App\Domain\Crm;

use App\Models\ClientTag;
use App\Models\ClientTagAssignment;
use App\Models\OrganizationPatientRecord;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Oznake klijenata (VIP, alergija na boju, "dolazi sa djetetom"...). Oznake i dodjele pripadaju
 * biznisu; tuda oznaka se ne moze dodijeliti jer su ID-ovi oznaka tenant-scoped.
 */
final class ClientTagService
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function create(string $name, string $color = 'gray'): ClientTag
    {
        $name = trim($name);

        if ($name === '' || mb_strlen($name) > 40 || ! in_array($color, ClientTag::COLORS, true)) {
            throw new InvalidArgumentException('Neispravna oznaka.');
        }

        $organizationId = $this->tenant->id() ?? throw new InvalidArgumentException('Nema tenant konteksta.');

        return ClientTag::query()->firstOrCreate(['organization_id' => $organizationId, 'name' => $name], ['color' => $color]);
    }

    /**
     * Postavlja tacno ovaj skup oznaka klijentu (ID-ovi koji ne pripadaju biznisu se ignorisu).
     *
     * @param  list<string>  $tagIds
     */
    public function sync(OrganizationPatientRecord $record, array $tagIds): void
    {
        $valid = ClientTag::query()->whereIn('id', $tagIds)->pluck('id')->all();

        DB::transaction(function () use ($record, $valid): void {
            ClientTagAssignment::query()
                ->where('patient_identity_id', $record->patient_identity_id)
                ->whereNotIn('tag_id', $valid)
                ->delete();

            foreach ($valid as $tagId) {
                ClientTagAssignment::query()->firstOrCreate([
                    'organization_id' => $record->organization_id,
                    'patient_identity_id' => $record->patient_identity_id,
                    'tag_id' => $tagId,
                ]);
            }
        });
    }

    /**
     * @return list<string>
     */
    public function tagIdsFor(OrganizationPatientRecord $record): array
    {
        return array_values(ClientTagAssignment::query()->where('patient_identity_id', $record->patient_identity_id)->get()->map(fn (ClientTagAssignment $a): string => $a->tag_id)->all());
    }
}
