<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Production\ProductionService;
use App\Domain\Scheduling\BookingService;
use App\Http\Resources\Api\V1\PatientStatsResource;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/v1/patients/stats — completed and broken appointment counts, plus gross production
 * totals, for a batch of patients in the requested date range. Every patient_id asked for is
 * in the response (zeros when there is no activity in the period), so a caller can diff/replace
 * what it held.
 */
class PatientStatsController extends ApiController
{
    public function __invoke(
        Request $request,
        BookingService $bookings,
        ProductionService $production,
    ): AnonymousResourceCollection {
        $maxBatch = (int) config('developer_api.max_batch');
        $maxDays  = (int) config('developer_api.max_procedure_range_days');

        $data = $request->validate([
            'patient_ids'   => ['required', 'array', 'min:1', "max:{$maxBatch}"],
            'patient_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'start'         => ['required', 'date_format:Y-m-d'],
            'end'           => ['required', 'date_format:Y-m-d', 'after_or_equal:start'],
        ]);

        if (CarbonImmutable::parse($data['start'])->diffInDays(CarbonImmutable::parse($data['end'])) + 1 > $maxDays) {
            throw ValidationException::withMessages(['end' => "The date range may cover at most {$maxDays} days."]);
        }

        $key        = $this->apiKey($request);
        $filter     = $this->filterFor($key, $data['start'], $data['end']);
        $patientIds = array_map('intval', $data['patient_ids']);

        $apptCounts  = $bookings->appointmentCountsByPatient($filter, $patientIds);
        $prodTotals  = $production->productionByPatient($filter, $patientIds);

        $this->recordRows($request, count($patientIds));

        return PatientStatsResource::collection(array_map(fn (int $id) => (object) [
            'patient_id'   => $id,
            'appointments' => $apptCounts->get($id),
            'production'   => $prodTotals->get($id),
        ], $patientIds));
    }
}
