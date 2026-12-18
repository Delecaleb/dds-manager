<?php

namespace App\Http\Resources\Api\Agent;

use App\Domain\AgentApi\UpcomingAppointmentsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One appointment as the phone agent receives it. The field names are the agent contract
 * (pinned by tests/Feature/AgentApiTest). `spoken` is ready to read aloud; times are the
 * office's local wall-clock time, without an offset. No contact details, ever.
 *
 * @property object $resource
 */
class AgentAppointmentResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        $row = $this->resource;
        $start = CarbonImmutable::parse($row->AptDateTime);
        $minutes = UpcomingAppointmentsService::durationMinutes($row->Pattern);
        $provider = trim(($row->provider_first_name ?? '').' '.($row->provider_last_name ?? '')) ?: null;

        return [
            'id' => (int) $row->AptNum,
            'start' => $start->format('Y-m-d\TH:i:s'),
            'end' => $minutes !== null ? $start->addMinutes($minutes)->format('Y-m-d\TH:i:s') : null,
            'duration_minutes' => $minutes,
            'provider_name' => $provider,
            'procedures' => filled($row->ProcDescript) ? $row->ProcDescript : null,
            'spoken' => $start->format('l, F j').' at '.$start->format('g:i A').($provider !== null ? ' with '.$provider : ''),
        ];
    }
}
