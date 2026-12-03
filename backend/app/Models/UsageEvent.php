<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UsageEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'tenant_id',
        'test_session_id',
        'provider',
        'model',
        'audio_seconds',
        'chars',
        'ms',
        'created_at',
    ];

    protected $casts = [
        'audio_seconds' => 'float',
        'chars' => 'integer',
        'ms' => 'integer',
        'created_at' => 'datetime',
    ];

    public function testSession(): BelongsTo
    {
        return $this->belongsTo(TestSession::class);
    }
}
