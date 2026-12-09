<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * db/schema.sql sekcija 06 (message_threads): razgovor klijent <-> biznis, najcesce uz termin.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $patient_identity_id
 * @property string|null $appointment_id
 * @property string|null $subject
 * @property string $status
 * @property CarbonImmutable|null $last_message_at
 * @property CarbonImmutable $created_at
 * @property-read Collection<int, Message> $messages
 * @property-read PatientIdentity|null $patientIdentity
 */
class MessageThread extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'patient_identity_id', 'appointment_id', 'subject', 'status', 'last_message_at'];

    protected function casts(): array
    {
        return [
            'last_message_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'thread_id')->orderBy('created_at');
    }

    /**
     * @return BelongsTo<PatientIdentity, $this>
     */
    public function patientIdentity(): BelongsTo
    {
        return $this->belongsTo(PatientIdentity::class);
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }
}
