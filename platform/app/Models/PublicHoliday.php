<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * db/schema.sql sekcija 08. Globalna referentna tabela — praznici su podatak, ne hardkod
 * (vidi napomena u schema.sql). subdivision_code NULL znaci praznik na nivou cijele drzave.
 *
 * @property string $id
 * @property string $country_code
 * @property string|null $subdivision_code
 * @property CarbonImmutable $holiday_date
 * @property array<string, mixed> $name
 */
class PublicHoliday extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'country_code',
        'subdivision_code',
        'holiday_date',
        'name',
    ];

    protected function casts(): array
    {
        return [
            'holiday_date' => 'immutable_date',
            'name' => 'array',
        ];
    }
}
