<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 06 (client_tag_assignments): oznaka dodijeljena klijentu u jednom biznisu.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $patient_identity_id
 * @property string $tag_id
 * @property CarbonImmutable $created_at
 * @property-read ClientTag|null $tag
 */
class ClientTagAssignment extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'patient_identity_id', 'tag_id'];

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<ClientTag, $this>
     */
    public function tag(): BelongsTo
    {
        return $this->belongsTo(ClientTag::class, 'tag_id');
    }
}
