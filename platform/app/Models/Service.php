<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Service extends Model
{
    use HasFactory;

    protected $fillable = ['organization_id', 'name', 'description', 'category', 'duration_minutes', 'buffer_before_minutes', 'buffer_after_minutes', 'price_cents', 'price_from_cents', 'currency', 'is_active', 'is_public', 'requires_staff'];

    protected $casts = ['is_active' => 'bool', 'is_public' => 'bool', 'requires_staff' => 'bool'];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
