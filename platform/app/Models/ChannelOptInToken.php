<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\NotificationChannel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 09a (migracija 0001_01_01_000018) — jednokratni opt-in token kojim se
 * pacijentov messaging identifikator (Telegram chat_id, Viber subscriber ID) vezuje za
 * `patient_identities` red. Ordinacija/portal izdaju deep-link sa tokenom, webhook ga zamijeni
 * za `patient_channel_identities` red — vidi App\Domain\Notifications\OptIn\ChannelOptInService.
 *
 * Kao i PatientChannelIdentity: NIJE tenant-owned (vezan za globalni identitet pacijenta), pa
 * nema organization_id ni BelongsToTenant.
 *
 * `token_hash` je deterministicki HMAC (EncryptedBinary::deterministicHash) plaintext tokena —
 * plaintext se NIKAD ne cuva niti loguje; postoji samo u deep-linku koji dobije pacijent.
 *
 * `channel` NULL znaci "bilo koji messaging kanal" (isti link radi za Telegram i Viber);
 * ne-NULL vrijednost ogranicava token na tacno taj kanal — vidi allowsChannel().
 *
 * @property string $id
 * @property string $patient_identity_id
 * @property string $token_hash
 * @property string|null $channel
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $used_at
 * @property CarbonImmutable $created_at
 * @property-read PatientIdentity|null $patientIdentity
 */
class ChannelOptInToken extends Model
{
    use HasUuids;

    protected $table = 'channel_opt_in_tokens';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'patient_identity_id',
        'token_hash',
        'channel',
        'expires_at',
        'used_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'used_at' => 'immutable_datetime',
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
     * Smije li se ovaj token iskoristiti na datom kanalu: NULL = bilo koji messaging kanal,
     * ne-NULL = samo tacno taj. Poredi se string vrijednost (kolona nema enum cast, isti
     * razlog kao PatientChannelIdentity::$channel — skup CHECK-a je podskup enuma).
     */
    public function allowsChannel(NotificationChannel $channel): bool
    {
        return $this->channel === null || $this->channel === $channel->value;
    }
}
