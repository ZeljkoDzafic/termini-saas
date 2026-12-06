<?php

declare(strict_types=1);

namespace App\Models;

use App\Jobs\ScanDocument;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * db/schema.sql sekcija 10. malware_status nema CHECK u bazi (default 'pending') i ostaje
 * plain string dok skener ne definise konacan skup stanja.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $patient_identity_id
 * @property string|null $uploaded_by
 * @property string $object_key
 * @property string $filename
 * @property string $mime_type
 * @property int $size_bytes
 * @property string $sha256
 * @property string $malware_status
 * @property array<string, mixed> $metadata
 * @property CarbonImmutable $created_at
 * @property-read PatientIdentity|null $patientIdentity
 * @property-read User|null $uploadedBy
 * @property-read Collection<int, DocumentLink> $links
 * @property-read Organization|null $organization
 */
class Document extends Model
{
    use BelongsToTenant, HasUuids;

    /**
     * Svaki novi dokument ide na antivirus skeniranje poslije commita (App\Jobs\ScanDocument),
     * kad je ClamAV ukljucen. Do tada ostaje `pending` i ne isporucuje se.
     */
    protected static function booted(): void
    {
        static::created(function (Document $document): void {
            if (config('services.clamav.enabled') && $document->malware_status === 'pending') {
                ScanDocument::dispatch($document->id, $document->organization_id)->afterCommit();
            }
        });
    }

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'patient_identity_id',
        'uploaded_by',
        'object_key',
        'filename',
        'mime_type',
        'size_bytes',
        'sha256',
        'malware_status',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'metadata' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<PatientIdentity, $this>
     */
    public function patientIdentity(): BelongsTo
    {
        return $this->belongsTo(PatientIdentity::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * @return HasMany<DocumentLink, $this>
     */
    public function links(): HasMany
    {
        return $this->hasMany(DocumentLink::class);
    }
}
