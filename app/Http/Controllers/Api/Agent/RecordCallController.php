<?php

namespace App\Http\Controllers\Api\Agent;

use App\Domain\FrontDesk\FrontDeskTaxonomy;
use App\Models\AgentCall;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * POST /api/agent/v1/calls
 *
 * The voice agent reports a finished call. The location always comes from the key, never
 * the request, so an agent can only ever write calls for its own location. Sending the same
 * call_sid again updates the record (a retried end-of-call send is harmless).
 */
class RecordCallController extends AgentController
{
    public function __invoke(Request $request): JsonResponse
    {
        $maxLines = (int) config('front_desk_agent.max_transcript_lines');
        $maxChars = (int) config('front_desk_agent.max_transcript_line_chars');

        $data = $request->validate([
            'call_sid' => ['required', 'string', 'max:64'],
            'direction' => ['nullable', Rule::in(['inbound', 'outbound'])],
            'caller_phone' => ['nullable', 'string', 'max:30'],
            'patient_name' => ['nullable', 'string', 'max:200'],
            'patient_dob' => ['nullable', 'date_format:Y-m-d'],
            'is_new_patient' => ['nullable', 'boolean'],
            'outcome' => ['required', Rule::in(array_keys(FrontDeskTaxonomy::OUTCOMES))],
            'intent' => ['nullable', Rule::in(array_keys(FrontDeskTaxonomy::INTENTS))],
            'failure_reason' => ['nullable', Rule::in(array_keys(FrontDeskTaxonomy::FAILURE_REASONS))],
            'summary' => ['nullable', 'string', 'max:2000'],
            'duration_seconds' => ['nullable', 'integer', 'min:0', 'max:86400'],
            'started_at' => ['required', 'date'],
            'ended_at' => ['nullable', 'date', 'after_or_equal:started_at'],
            'transcript' => ['nullable', 'array', "max:{$maxLines}"],
            'transcript.*.speaker' => ['required', Rule::in(['caller', 'assistant'])],
            'transcript.*.text' => ['required', 'string', "max:{$maxChars}"],
        ]);

        $key = $this->agentKey($request);
        $location = $this->location($request);

        $call = AgentCall::updateOrCreate(
            ['office_id' => $location->officeId, 'call_sid' => $data['call_sid']],
            [
                'clinic_num' => $location->clinicNum,
                'agent_api_key_id' => $key->id,
                'direction' => $data['direction'] ?? 'inbound',
                'caller_phone' => $data['caller_phone'] ?? null,
                'patient_name' => $data['patient_name'] ?? null,
                'patient_dob' => $data['patient_dob'] ?? null,
                'is_new_patient' => $data['is_new_patient'] ?? null,
                'outcome' => $data['outcome'],
                'intent' => $data['intent'] ?? null,
                'failure_reason' => $data['failure_reason'] ?? null,
                'summary' => $data['summary'] ?? null,
                'duration_seconds' => $data['duration_seconds'] ?? null,
                'transcript' => array_values($data['transcript'] ?? []),
                'started_at' => $data['started_at'],
                'ended_at' => $data['ended_at'] ?? null,
            ],
        );

        $this->recordOutcome($request, 'call_recorded');
        $this->recordRows($request, 1);

        return response()->json(['id' => $call->call_sid, 'status' => 'recorded'], $call->wasRecentlyCreated ? 201 : 200);
    }
}
