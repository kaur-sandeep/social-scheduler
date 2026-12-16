<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsAppMessage extends Model
{
    protected $table = 'whatsapp_messages';

    protected $fillable = [
        'user_id', 'message_id', 'recipient_masked', 'message_type', 'status',
        'api_status', 'failure_code', 'failure_description', 'status_timestamp',
    ];

    protected function casts(): array
    {
        return ['status_timestamp' => 'datetime'];
    }
}
