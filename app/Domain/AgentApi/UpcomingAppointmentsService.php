<?php

namespace App\Domain\AgentApi;

use App\Enums\AppointmentStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A verified patient's own scheduled appointments, soonest first. Read from the local synced
 * copy and scoped to the key's location. Owned by the Front Desk Agent API: it does not use
 * the Developer API's BookingService, so that API can evolve without touching phone calls.
 */
class UpcomingAppointmentsService
{
    /** OpenDental stores an appointment's Pattern in 5-minute slots. */
    private const MINUTES_PER_PATTERN_SLOT = 5;

    /** @return Collection<int, object> */
    public function forPatient(int $officeId, ?int $clinicNum, int $patNum): Collection
    {
        return DB::table('od_appointments as a')
            ->leftJoin('od_providers as pr', function ($join) {
                $join->on('pr.ProvNum', '=', 'a.ProvNum')->on('pr.office_id', '=', 'a.office_id');
            })
            ->where('a.office_id', $officeId)
            ->when($clinicNum !== null, fn (Builder $q) => $q->where('a.ClinicNum', $clinicNum))
            ->where('a.PatNum', (string) $patNum)
            ->where('a.AptStatus', (string) AppointmentStatus::Scheduled->value)
            ->where('a.AptDateTime', '>=', now()->format('Y-m-d H:i:s'))
            ->where('a.AptDateTime', '<=', now()->addDays((int) config('front_desk_agent.appointment_horizon_days'))->format('Y-m-d H:i:s'))
            ->orderBy('a.AptDateTime')
            ->orderBy('a.AptNum')
            ->limit((int) config('front_desk_agent.max_appointments'))
            ->get([
                'a.AptNum', 'a.AptDateTime', 'a.Pattern', 'a.ProcDescript',
                'pr.FName as provider_first_name', 'pr.LName as provider_last_name',
            ]);
    }

    public static function durationMinutes(?string $pattern): ?int
    {
        return filled($pattern) ? strlen($pattern) * self::MINUTES_PER_PATTERN_SLOT : null;
    }
}
