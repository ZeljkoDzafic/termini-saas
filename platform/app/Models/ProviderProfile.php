<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Database\ArrayOfStringsCast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 02. Primarni kljuc je provider_id (1:1 sa providers), ne generise se
 * samostalno, pa NEMA HasUuids — vrijednost dolazi iz relacije pri kreiranju.
 *
 * @property string $provider_id
 * @property string|null $portrait_document_id
 * @property array<string, string> $short_bio
 * @property array<string, string> $full_bio
 * @property list<string> $languages
 * @property list<string> $professional_interests
 * @property array<string, mixed> $public_links
 * @property array<string, mixed> $field_visibility
 * @property bool $verified_identity
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable $updated_at
 * @property-read Provider|null $provider
 * @property-read Document|null $portraitDocument
 */
class ProviderProfile extends Model
{
    protected $table = 'provider_profiles';

    protected $primaryKey = 'provider_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'provider_id',
        'portrait_document_id',
        'short_bio',
        'full_bio',
        'languages',
        'professional_interests',
        'public_links',
        'field_visibility',
        'verified_identity',
        'published_at',
        'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'short_bio' => 'array',
            'full_bio' => 'array',
            'languages' => ArrayOfStringsCast::class,
            'professional_interests' => ArrayOfStringsCast::class,
            'public_links' => 'array',
            'field_visibility' => 'array',
            'verified_identity' => 'boolean',
            'published_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    // portrait_document_id nema DB FK (dokument moze biti uploadovan nakon profila), pa je
    // ova relacija najbolji napor bez referencijalnog integriteta na nivou baze.
    /**
     * @return BelongsTo<Document, $this>
     */
    public function portraitDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'portrait_document_id');
    }
}
