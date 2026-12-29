<?php

namespace App\Http\Controllers\Api\Agent;

use App\Domain\AgentApi\UpcomingAppointmentsService;
use App\Domain\AgentApi\VerificationToken;
use App\Http\Resources\Api\Agent\AgentAppointmentResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/agent/v1/appointments/upcoming
 *
 * A verified caller's own upcoming appointments. POST with the verification token in the
 * body, so it never lands in a URL or access log. There is no way to name a patient.
 */
class UpcomingAppointmentsController extends AgentController
{
    public function __construct(private readonly UpcomingAppointmentsService $appointments) {}

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate(['verification_token' => ['required', 'string', 'max:2000']]);

        $key = $this->agentKey($request);
        $location = $this->location($request);
        $patNum = VerificationToken::patientFor($data['verification_token'], $key->id, $location);

        if ($patNum === null) {
            $this->recordOutcome($request, 'verification_required');
            $this->recordRows($request, 0);

            return response()->json([
                'message' => 'The caller must be verified first, or the verification expired.',
                'code' => 'verification_required',
            ], 422);
        }

        $rows = $this->appointments->forPatient(
            $location->officeId,
            $location->clinicNum,
            $patNum,
        );

        $this->recordOutcome($request, $rows->isEmpty() ? 'none_found' : 'found');
        $this->recordRows($request, $rows->count());

        return response()->json([
            'count' => $rows->count(),
            'appointments' => AgentAppointmentResource::collection($rows)->resolve($request),
        ]);
    }
}
