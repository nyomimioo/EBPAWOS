<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeInvitation extends Model
{
    protected $fillable = [
        'user_id',
        'token_hash',
        'recipient_email',
        'sent_by',
        'invitation_status_id',
        'sent_at',
        'expires_at',
        'activated_at',
    ];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'expires_at' => 'datetime',
            'activated_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sentBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function invitationStatus(): BelongsTo
    {
        return $this->belongsTo(LookupValue::class, 'invitation_status_id');
    }
}
