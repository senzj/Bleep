<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MessageDelivery extends Model
{
    use HasFactory;

    protected $fillable = [
        'message_id',
        'user_id',
        'delivered_at',
        'read_at',
        'voice_heard_at',
    ];

    protected function casts(): array
    {
        return [
            'delivered_at' => 'datetime',
            'read_at' => 'datetime',
            'voice_heard_at' => 'datetime',
        ];
    }

    public function voiceHeard(): bool
    {
        return $this->voice_heard_at !== null;
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
