<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * db/schema.sql (practice_team_members): stomatoloske sestre, asistenti i ostalo osoblje na
 * javnom profilu. Nalog nije potreban (`user_id` opcion).
 *
 * @property string $id
 * @property string $organization_id
 * @property string|null $location_id
 * @property string|null $user_id
 * @property string $display_name
 * @property string $role
 * @property string|null $title
 * @property string|null $short_bio
 * @property bool $public
 * @property int $sort
 * @property CarbonImmutable $created_at
 */
class PracticeTeamMember extends Model
{
    use BelongsToTenant, HasUuids;

    public const array ROLES = ['dental_nurse', 'assistant', 'hygienist', 'dental_technician', 'reception', 'manager', 'other'];

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'location_id', 'user_id', 'display_name', 'role', 'title', 'short_bio', 'public', 'sort'];

    protected function casts(): array
    {
        return ['public' => 'boolean', 'sort' => 'integer', 'created_at' => 'immutable_datetime'];
    }
}
