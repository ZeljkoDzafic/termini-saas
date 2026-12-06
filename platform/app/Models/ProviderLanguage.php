<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LanguageProficiency;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 02. language_code je globalni atribut stomatologa (ISO 639-1),
 * nije tenant-owned (vidi napomena u schema.sql).
 *
 * @property string $id
 * @property string $provider_id
 * @property string $language_code
 * @property LanguageProficiency $proficiency
 * @property bool $verified
 * @property string|null $evidence_object_key
 * @property bool $public
 * @property-read Provider|null $provider
 */
class ProviderLanguage extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'provider_id',
        'language_code',
        'proficiency',
        'verified',
        'evidence_object_key',
        'public',
    ];

    protected function casts(): array
    {
        return [
            'proficiency' => LanguageProficiency::class,
            'verified' => 'boolean',
            'public' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }
}
