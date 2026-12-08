<?php

namespace App\Http\Controllers;

use App\Domain\Marketing\SmsReportService;
use App\Models\Office;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Growth Engine — SMS Report.
 *
 * Queries OpenDental directly (no local sync). One API call per active office
 * per tab; eConnector-down offices are skipped and their error surfaced in the UI.
 */
class SmsReportController extends Controller
{
    public function index(): View
    {
        return view('marketing.sms-report');
    }

    public function sent(Request $request, SmsReportService $sms): JsonResponse
    {
        [$offices, $start, $end] = $this->parseRequest($request);

        $result = $sms->sent($offices, $start, $end);

        return response()->json([
            'data'   => $result['rows'],
            'errors' => $result['errors'],
        ]);
    }

    public function received(Request $request, SmsReportService $sms): JsonResponse
    {
        [$offices, $start, $end] = $this->parseRequest($request);

        $result = $sms->received($offices, $start, $end);

        return response()->json([
            'data'   => $result['rows'],
            'errors' => $result['errors'],
        ]);
    }

    /**
     * @return array{list<Office>, string, string}
     */
    private function parseRequest(Request $request): array
    {
        $validated = $request->validate([
            'start'     => ['required', 'date_format:Y-m-d'],
            'end'       => ['required', 'date_format:Y-m-d'],
            'locations' => ['nullable', 'string'],
        ]);

        $start = $validated['start'];
        $end   = $validated['end'];

        // Location keys look like "5" or "8:2" (office:clinic). Extract unique office IDs.
        $raw = array_filter(explode(',', $validated['locations'] ?? ''));
        if ($raw) {
            $officeIds = array_unique(array_map(fn ($k) => (int) explode(':', trim($k))[0], $raw));
            $offices   = Office::whereIn('id', $officeIds)->where('is_active', true)->orderBy('name')->get()->all();
        } else {
            $offices = Office::where('is_active', true)->orderBy('name')->get()->all();
        }

        return [$offices, $start, $end];
    }
}
