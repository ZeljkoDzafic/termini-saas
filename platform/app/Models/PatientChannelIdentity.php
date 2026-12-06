<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\NotificationChannel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 09a (migracija 0001_01_01_000016) — identifikator pacijenta po messaging
 * kanalu. NIJE tenant-owned: vezan je za globalni `patient_identities` (isti obrazac kao
 * Guardianship), pa NEMA organization_id ni BelongsToTenant. Ordinacija ne "posjeduje" pacijentov
 * Telegram chat_id.
 *
 * `identifier_enc` je bytea sifrovan istim mehanizmom kao patient_identities.contact_enc
 * (App\Domain\Clinical\Shared\EncryptedBinary) — identifikator kanala je licni podatak, ne
 * tehnicki kljuc; zato NEMA cast na modelu (isti komentar kao u PatientIdentity: sifrovanje je
 * posao domenskog sloja).
 *
 * `opt_in_at` je pravni artefakt: App\Domain\Notifications\ChannelCascade NE SMIJE poslati na OTT
 * kanal (whatsapp/viber/telegram) bez njega — GDPR pravna osnova i ToS samih platformi. NULL znaci
 * "identifikator poznat, ali slanje nije dozvoljeno".
 *
 * NAMJERNO BEZ enum casta na `channel` (odstupanje od NotificationLog): skup vrijednosti ove
 * tabele (sms|whatsapp|viber|telegram) je PODSKUP NotificationChannel-a — email i push nisu
 * messaging identifikatori. Cast bi znacio da svako sirenje/uzanje jednog CHECK-a tiho obara
 * citanje drugog; `notificationChannel()` radi eksplicitnu, nefatalnu konverziju.
 *
 * @property string $id
 * @property string $patient_identity_id
 * @property string $channel
 * @property string|null $identifier_enc
 * @property string|null $identifier_hash
 * @property CarbonImmutable|null $opt_in_at
 * @property CarbonImmutable|null $verified_at
 * @property CarbonImmutable $created_at
 * @property-read PatientIdentity|null $patientIdentity
 */
class PatientChannelIdentity extends Model
{
    use HasUuids;

    protected $table = 'patient_channel_identities';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'patient_identity_id',
        'channel',
        'identifier_enc',
        'identifier_hash',
        'opt_in_at',
        'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'opt_in_at' => 'immutable_datetime',
            'verified_at' => 'immutable_datetime',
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
     * Vrijednost kolone `channel` kao enum, ili null ako ta vrijednost (jos) nema case u
     * NotificationChannel — vidi klasni komentar zasto ovo nije Eloquent cast.
     */
    public function notificationChannel(): ?NotificationChannel
    {
        return NotificationChannel::tryFrom($this->channel);
    }

    /**
     * Strogi oblik upotrebljivosti: postoji sifrovan identifikator I pacijent je dao opt-in.
     * OBAVEZAN za OTT kanale (whatsapp/viber/telegram); za `sms` je dovoljan sam identifikator
     * (transakcioni podsjetnik na broj koji je pacijent dao ordinaciji) — tu razliku primjenjuje
     * App\Domain\Notifications\PatientChannelIdentityDirectory, ne ovaj model.
     *
     * `verified_at` se OVDJE namjerno ne zahtijeva — verifikacija identifikatora je odvojen,
     * stroziji rezim koji jos nije uveden (vidi rupe u izvjestaju taska).
     */
    public function isSendable(): bool
    {
        return $this->identifier_enc !== null && $this->opt_in_at !== null;
    }
}
