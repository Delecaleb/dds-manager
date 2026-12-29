<?php

namespace App\Http\Controllers\Api\Agent;

use App\Domain\AgentApi\AgentLocationContext;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/agent/v1/locations/resolve and /locations/twilio-credentials
 *
 * The voice agent asks which location owns the number a caller dialed. `resolve` returns what
 * the agent needs to greet the caller (clinic and agent name). `twilio-credentials` returns that
 * location's Twilio auth token, once the caller-supplied account SID matches the stored one, so
 * the agent can check the webhook signature. The two are separate permissions: the token is the
 * more sensitive of the two. Neither response is cacheable and the token is never logged.
 */
class LocationController extends AgentController
{
    public function resolve(Request $request): JsonResponse
    {
        $data = $request->validate(['number' => ['required', 'string', 'max:40']]);

        $location = AgentLocationContext::forNumber($this->agentKey($request), $data['number']);
        $settings = $location->settings;

        if ($settings === null) {
            // A bound key serving a location that has no phone number registered yet.
            $this->recordOutcome($request, 'unknown_number');

            return response()->json(['message' => 'No active location uses that phone number.', 'code' => 'unknown_number'], 404);
        }

        $this->recordOutcome($request, 'resolved');
        $this->recordRows($request, 1);

        return response()->json([
            'clinic_name' => $settings->clinic_name,
            'agent_name' => $settings->agent_name,
            'phone_number' => $settings->phone_number,
            'transfer_number' => $settings->transfer_number,
        ])->header('Cache-Control', 'no-store');
    }

    public function twilioCredentials(Request $request): JsonResponse
    {
        $data = $request->validate([
            'number' => ['required', 'string', 'max:40'],
            'account_sid' => ['required', 'string', 'max:64'],
        ]);

        try {
            $settings = AgentLocationContext::forNumber($this->agentKey($request), $data['number'])->settings;
        } catch (HttpResponseException $refusal) {
            // A key bound to another location is told so; an unknown number is treated like a wrong SID.
            if ($refusal->getResponse()->getStatusCode() !== 404) {
                throw $refusal;
            }

            $settings = null;
        }

        // Same answer whether the number is unknown or the SID is wrong: do not confirm which.
        if ($settings === null || ! $settings->hasTwilioAccount($data['account_sid'])) {
            $this->recordOutcome($request, 'credentials_refused');
            $this->recordRows($request, 0);

            return response()->json(['message' => 'No matching Twilio account for that number.', 'code' => 'unknown_account'], 404);
        }

        $this->recordOutcome($request, 'credentials_issued');
        $this->recordRows($request, 1);

        return response()->json(['auth_token' => $settings->twilio_auth_token])
            ->header('Cache-Control', 'no-store');
    }
}
