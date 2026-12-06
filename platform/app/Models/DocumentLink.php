<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DocumentLinkType;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * db/schema.sql sekcija 10. linked_id je polimorfna referenca bez FK ka tabeli odredjenoj sa
 * linked_type. Eloquent morphTo ocekuje FQCN u tipskoj koloni po defaultu; ovdje su vrijednosti
 * kratki nazivi (npr. "encounter"), pa je morph map registrovan u
 * AppServiceProvider::boot() (DocumentLinkType::values() -> model klase).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $document_id
 * @property DocumentLinkType $linked_type
 * @property string $linked_id
 * @property CarbonImmutable $created_at
 * @property-read Document|null $document
 * @property-read Model|null $linked
 * @property-read Organization|null $organization
 */
class DocumentLink extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'document_id',
        'linked_type',
        'linked_id',
    ];

    protected function casts(): array
    {
        return [
            'linked_type' => DocumentLinkType::class,
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function linked(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'linked_type', 'linked_id');
    }
}
