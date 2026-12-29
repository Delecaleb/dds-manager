<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One handled phone call, as the voice agent reported it when the call ended. */
class AgentCall extends Model
{
    protected $fillable = [
        'office_id', 'clinic_num', 'agent_api_key_id', 'call_sid', 'direction', 'caller_phone',
        'patient_name', 'patient_dob', 'is_new_patient', 'outcome', 'intent', 'failure_reason',
        'summary', 'transcript', 'duration_seconds', 'tasks_count', 'triaged_at', 'started_at', 'ended_at',
    ];

    protected function casts(): array
    {
        return [
            'patient_dob' => 'date',
            'is_new_patient' => 'boolean',
            'transcript' => 'array',
            'triaged_at' => 'datetime',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }
}
