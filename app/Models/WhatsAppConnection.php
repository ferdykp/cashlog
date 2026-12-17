<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsAppConnection extends Model
{
    protected $table = 'whatsapp_connections';

    protected $fillable = [
        'user_id',
        'phone_number',
        'provider',
        'status',
        'verified_at',
        'last_message_at',
        'weekly_recap_enabled',
        'budget_alerts_enabled',
        'due_reminders_enabled',
        'email_imports_enabled',
    ];

    protected $casts = [
        'verified_at' => 'datetime',
        'last_message_at' => 'datetime',
        'weekly_recap_enabled' => 'boolean',
        'budget_alerts_enabled' => 'boolean',
        'due_reminders_enabled' => 'boolean',
        'email_imports_enabled' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
