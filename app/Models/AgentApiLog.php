<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One Front Desk Agent API request: which key, which phone call, what outcome. No bodies, no PHI. */
class AgentApiLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'agent_api_key_id', 'call_sid', 'method', 'path', 'status', 'rows', 'outcome', 'ip', 'duration_ms',
    ];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function key(): BelongsTo
    {
        return $this->belongsTo(AgentApiKey::class, 'agent_api_key_id');
    }
}
