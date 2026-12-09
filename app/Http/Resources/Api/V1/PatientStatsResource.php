<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Appointment counts and production totals for one patient in the requested period.
 * Field names here are the API contract and must not change within v1.
 *
 * @property object{patient_id: int, appointments: ?object, production: ?object} $resource
 */
class PatientStatsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $row  = $this->resource;
        $appt = $row->appointments;
        $prod = $row->production;

        return [
            'patient_id' => $row->patient_id,
            'appointments' => [
                'completed'        => (int) ($appt?->completed ?? 0),
                'broken'           => (int) ($appt?->broken ?? 0),
                'last_completed_at' => BookingResource::dateTime($appt?->last_completed_at)?->format('Y-m-d\TH:i:s'),
            ],
            'production' => [
                'gross_fee'          => round((float) ($prod?->gross_fee ?? 0), 2),
                'procedure_count'    => (int) ($prod?->procedure_count ?? 0),
                'last_procedure_date' => self::date($prod?->last_procedure_date),
            ],
        ];
    }

    private static function date(mixed $value): ?string
    {
        $date = substr((string) $value, 0, 10);

        return $date === '' || $date < '1880-01-01' ? null : $date;
    }
}
