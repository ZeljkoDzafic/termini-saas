<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Location extends Model
{
    use HasFactory;

    protected $fillable = ['organization_id', 'name', 'address', 'city', 'country_code', 'latitude', 'longitude', 'timezone', 'phone', 'email', 'is_public'];

    protected $casts = ['is_public' => 'bool', 'latitude' => 'float', 'longitude' => 'float'];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function openingHours(): HasMany
    {
        return $this->hasMany(LocationOpeningHour::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}
