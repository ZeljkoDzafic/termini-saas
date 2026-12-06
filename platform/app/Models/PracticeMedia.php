<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * db/schema.sql (practice_media): logo, naslovna slika, galerija, profilne slike stomatologa i
 * clanova tima. Javne po namjeni; isporucuje ih PracticeMediaController samo za javne lokacije.
 *
 * @property string $id
 * @property string $organization_id
 * @property string|null $location_id
 * @property string $kind
 * @property string|null $provider_id
 * @property string|null $team_member_id
 * @property string $object_key
 * @property string $mime_type
 * @property int $width
 * @property int $height
 * @property string|null $caption
 * @property int $sort
 * @property CarbonImmutable $created_at
 */
class PracticeMedia extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'practice_media';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'location_id', 'kind', 'provider_id', 'team_member_id', 'object_key', 'mime_type', 'width', 'height', 'caption', 'sort'];

    protected function casts(): array
    {
        return ['width' => 'integer', 'height' => 'integer', 'sort' => 'integer', 'created_at' => 'immutable_datetime'];
    }

    public function url(): string
    {
        return route('public.media', ['media' => $this->id]);
    }
}
