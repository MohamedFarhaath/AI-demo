<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SessionMessage extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'test_session_id',
        'role',
        'text',
        'language',
        'latency',
        'created_at',
    ];

    protected $casts = [
        'latency' => 'array',
        'created_at' => 'datetime',
    ];

    public function testSession(): BelongsTo
    {
        return $this->belongsTo(TestSession::class);
    }
}
