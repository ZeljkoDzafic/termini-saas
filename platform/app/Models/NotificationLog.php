<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotificationLog extends Model
{
    protected $fillable = ['organization_id', 'booking_id', 'channel', 'status', 'recipient_masked', 'provider_message_id', 'template_key', 'error', 'sent_at', 'delivered_at'];

    protected $casts = ['sent_at' => 'datetime', 'delivered_at' => 'datetime'];
}
