<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Spec 006: dva stola koja se smiju spojiti (susjedni); par je uredjen (`table_id` < `adjacent_table_id`).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $table_id
 * @property string $adjacent_table_id
 */
class TableAdjacency extends Model
{
    use BelongsToTenant, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'table_id', 'adjacent_table_id'];
}
