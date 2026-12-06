<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LocationOpeningHour extends Model
{
    protected $fillable = ['organization_id', 'location_id', 'day_of_week', 'opens_at', 'closes_at'];

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
