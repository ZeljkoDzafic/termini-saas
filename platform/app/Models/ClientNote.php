<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * db/schema.sql sekcija 06 (client_notes): interna biljeska osoblja o klijentu. Tekst je sifrovan
 * (body_enc) jer moze sadrzavati licne podatke; nikad se ne loguje (AGENTS.md pravilo 7).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $patient_identity_id
 * @property string|null $appointment_id
 * @property string|null $author_user_id
 * @property mixed $body_enc
 * @property bool $pinned
 * @property CarbonImmutable $created_at
 * @property-read User|null $author
 */
class ClientNote extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'patient_identity_id', 'appointment_id', 'author_user_id', 'body_enc', 'pinned'];

    protected function casts(): array
    {
        return [
            'pinned' => 'boolean',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function body(): string
    {
        return EncryptedBinary::decrypt($this->body_enc) ?? '';
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }
}
