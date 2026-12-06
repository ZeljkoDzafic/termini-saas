<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\NotificationChannel;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 10. Tabela je jednina ("notification_log"), Eloquent bi je po
 * konvenciji trazio kao "notification_logs" pa je $table eksplicitan. AGENTS.md pravilo #7:
 * samo metapodaci o slanju, sadrzaj poruke se ovdje ne cuva.
 *
 * @property string $id
 * @property string $organization_id
 * @property string|null $patient_identity_id
 * @property NotificationChannel $channel
 * @property string $template_key
 * @property string $status
 * @property string|null $provider_message_id
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $delivered_at
 * @property string|null $error
 * @property CarbonImmutable $created_at
 * @property-read PatientIdentity|null $patientIdentity
 * @property-read Organization|null $organization
 */
class NotificationLog extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'notification_log';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'organization_id',
        'patient_identity_id',
        'channel',
        'template_key',
        'status',
        'provider_message_id',
        'sent_at',
        'delivered_at',
        'error',
    ];

    protected function casts(): array
    {
        return [
            'channel' => NotificationChannel::class,
            'sent_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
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
}
