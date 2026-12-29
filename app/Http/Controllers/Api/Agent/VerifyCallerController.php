<?php

namespace App\Http\Controllers\Api\Agent;

use App\Domain\AgentApi\CallerVerificationService;
use App\Domain\AgentApi\VerificationToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * POST /api/agent/v1/patients/verify
 *
 * Confirms a caller is a known patient and hands back a short-lived verification token. It
 * never says who else shares a name or birth date: an ambiguous caller is asked for a phone
 * number, then handed to a person.
 */
class VerifyCallerController extends AgentController
{
    public function __construct(private readonly CallerVerificationService $verification) {}

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'birthdate' => ['required', 'date_format:Y-m-d'],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        $key = $this->agentKey($request);
        $location = $this->location($request);
        // Per key and location, so one busy or abused location cannot lock the others out.
        $limiterKey = 'agent-verify-failures:'.$key->id.':'.$location->cacheKey();
        $limit = (int) config('front_desk_agent.verify_failures_per_minute');

        if (RateLimiter::tooManyAttempts($limiterKey, $limit)) {
            $this->recordOutcome($request, 'throttled');

            return response()->json(
                ['message' => 'Too many failed identity checks. Hand the caller to a person.'],
                429,
                ['Retry-After' => RateLimiter::availableIn($limiterKey)],
            );
        }

        $outcome = $this->verification->verify(
            $location->officeId,
            $location->clinicNum,
            $data['first_name'],
            $data['last_name'],
            $data['birthdate'],
            $data['phone'] ?? null,
        );

        $this->recordOutcome($request, $outcome['result']);

        if ($outcome['result'] === CallerVerificationService::MATCHED) {
            $this->recordRows($request, 1);

            return response()->json([
                'result' => CallerVerificationService::MATCHED,
                'verification_token' => VerificationToken::issue((int) $outcome['patient']->PatNum, $key->id, $location),
                'expires_in_minutes' => (int) config('front_desk_agent.verification_ttl_minutes'),
                'patient' => ['first_name' => $outcome['patient']->FName],
            ]);
        }

        RateLimiter::hit($limiterKey, 60);
        $this->recordRows($request, 0);

        if ($outcome['result'] === CallerVerificationService::MULTIPLE) {
            // Ask for a phone number once; if one was already given and it is still ambiguous, a person decides.
            return response()->json([
                'result' => CallerVerificationService::MULTIPLE,
                'next_step' => filled($data['phone'] ?? null) ? 'transfer_to_staff' : 'ask_for_phone_number',
            ]);
        }

        return response()->json(['result' => CallerVerificationService::NONE, 'next_step' => 'recheck_details_or_transfer']);
    }
}
