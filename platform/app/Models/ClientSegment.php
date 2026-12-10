<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * db/schema.sql sekcija 06 (client_segments): sacuvano pravilo segmentacije klijenata (vidi Domain/Crm/ClientSegmentResolver).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $name
 * @property array<string, mixed> $rules
 * @property string|null $created_by_user_id
 * @property CarbonImmutable $created_at
 */
class ClientSegment extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'name', 'rules', 'created_by_user_id'];

    /**
     * Prazna pravila (segment "svi klijenti") moraju u bazu kao JSON objekat `{}`, ne kao niz `[]` —
     * kolona ima CHECK jsonb_typeof(rules) = 'object'.
     *
     * @return Attribute<array<string, mixed>, array<string, mixed>>
     */
    protected function rules(): Attribute
    {
        return Attribute::make(
            get: static function (mixed $value): array {
                $decoded = is_string($value) ? json_decode($value, true) : null;

                /** @var array<string, mixed> */
                return is_array($decoded) ? $decoded : [];
            },
            set: static fn (mixed $value): string => (string) json_encode(is_array($value) && $value !== [] ? $value : new \stdClass),
        );
    }

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
        ];
    }
}
