<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * db/schema.sql sekcija 06 (messages): poruka u razgovoru. Tekst je sifrovan (body_enc) i nikad se ne loguje.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $thread_id
 * @property string $direction
 * @property mixed $body_enc
 * @property string|null $author_user_id
 * @property bool $notified
 * @property CarbonImmutable|null $read_at
 * @property CarbonImmutable $created_at
 */
class Message extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'thread_id', 'direction', 'body_enc', 'author_user_id', 'notified', 'read_at'];

    protected function casts(): array
    {
        return [
            'notified' => 'boolean',
            'read_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function body(): string
    {
        return EncryptedBinary::decrypt($this->body_enc) ?? '';
    }
}
