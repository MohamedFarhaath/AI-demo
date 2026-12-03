<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentVersion extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'agent_id',
        'version',
        'config',
        'edited_at',
    ];

    protected $casts = [
        'config' => 'array',
        'edited_at' => 'datetime',
    ];

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }
}
