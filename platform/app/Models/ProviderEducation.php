<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\VerificationStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 02. Tabela je jednina ("provider_education"), Eloquent bi je po
 * konvenciji trazio kao "provider_educations" pa je $table eksplicitan.
 *
 * @property string $id
 * @property string $provider_id
 * @property string $education_type
 * @property string $institution
 * @property string $qualification
 * @property string|null $country_code
 * @property CarbonImmutable|null $started_on
 * @property CarbonImmutable|null $completed_on
 * @property VerificationStatus $verification_status
 * @property string|null $evidence_object_key
 * @property int $display_order
 * @property-read Provider|null $provider
 */
class ProviderEducation extends Model
{
    use HasUuids;

    protected $table = 'provider_education';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'provider_id',
        'education_type',
        'institution',
        'qualification',
        'country_code',
        'started_on',
        'completed_on',
        'verification_status',
        'evidence_object_key',
        'display_order',
    ];

    protected function casts(): array
    {
        return [
            'started_on' => 'immutable_date',
            'completed_on' => 'immutable_date',
            'verification_status' => VerificationStatus::class,
            'display_order' => 'integer',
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
