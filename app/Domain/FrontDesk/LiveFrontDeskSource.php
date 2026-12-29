<?php

namespace App\Domain\FrontDesk;

use App\Domain\Support\Location;
use App\Models\AgentCall;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use WeakMap;

/**
 * AI Front Desk data from the calls the voice agent reported (agent_calls). Calls, Analytics,
 * Overview and Offices are real. Everything that needs a booking or messaging platform
 * (messages, bookings, workflows, schedule, settings) is inherited from the empty source
 * until those exist.
 *
 * Numbers that belong to other domains are NOT computed here: production stays null until
 * calls are linked to OpenDental appointments, and then comes from the Production service.
 * A figure the calls cannot support (close rate, missed new-patient bookings) is null, shown
 * as "—", never estimated.
 *
 * Patient type (new / existing) is only known for calls where the agent established it. Calls
 * where it is unknown count in every total but in neither side of a new/existing split.
 */
class LiveFrontDeskSource extends EmptyFrontDeskSource
{
    /** Outcomes where the caller got what they came for without a person. */
    private const SUCCESS = ['booked', 'confirmed', 'rescheduled', 'cancelled', 'assisted'];

    /** @var WeakMap<FrontDeskFilter, Collection> */
    private WeakMap $loaded;

    /** @var list<string>|null location keys that have ever reported a call */
    private ?array $everLive = null;

    public function isLive(): bool
    {
        return true;
    }

    public function label(): string
    {
        return 'Live calls';
    }

    // ---------------------------------------------------------------- pages that list calls

    public function calls(Location $location): array
    {
        return $this->forLocation(AgentCall::query(), $location)
            ->orderByDesc('started_at')
            ->limit(200)
            ->get()
            ->map(fn (AgentCall $call) => $this->callRow($call))
            ->all();
    }

    public function call(Location $location, string $id): ?array
    {
        $call = $this->forLocation(AgentCall::query(), $location)->where('call_sid', $id)->first();

        return $call ? $this->callRow($call) : null;
    }

    private function callRow(AgentCall $call): array
    {
        return [
            'id' => $call->call_sid,
            'name' => $call->patient_name,
            'phone' => $call->caller_phone ?: 'Unknown caller',
            'outcome' => $call->outcome,
            'direction' => $call->direction,
            'time' => $call->started_at->setTimezone($this->timezone())->toIso8601String(),
            'triaged' => $call->triaged_at !== null,
            'tasks' => (int) $call->tasks_count,
            'duration' => $call->duration_seconds,
            'summary' => $call->summary,
            'intent' => $call->intent ? (FrontDeskTaxonomy::INTENTS[$call->intent]['label'] ?? null) : null,
            'dob' => $call->patient_dob?->toDateString(),
            'transcript' => $call->transcript ?? [],
        ];
    }

    // ---------------------------------------------------------------- analytics

    protected function summary(FrontDeskFilter $filter): array
    {
        $rows = $this->rows($filter);
        $previous = $this->rows($filter, previous: true);

        $calls = $rows->count();
        $success = $rows->filter($this->isSuccess(...));
        $transferred = $rows->where('outcome', 'transferred')->count();
        $booked = $rows->where('outcome', 'booked');
        $savedMinutes = (int) round($success->sum('duration_seconds') / 60);
        $previousSavedMinutes = (int) round($previous->filter($this->isSuccess(...))->sum('duration_seconds') / 60);
        $timed = $rows->whereNotNull('duration_seconds');

        return [
            'offices_live' => $rows->map(fn ($r) => $r->office_id.':'.$r->clinic_num)->unique()->count(),
            'offices_total' => count($this->offices($filter)),
            'calls' => $calls,
            'calls_change' => $this->change($calls, $previous->count()),
            'booked' => $booked->count(),
            'booked_new' => $booked->whereStrict('is_new_patient', true)->count(),
            'booked_existing' => $booked->whereStrict('is_new_patient', false)->count(),
            'booked_change' => $this->change($booked->count(), $previous->where('outcome', 'booked')->count()),
            'production' => null,
            'production_change' => null,
            'success_rate' => $this->percent($success->count(), $calls),
            'success_change' => $this->pointChange(
                $this->percent($success->count(), $calls),
                $this->percent($previous->filter($this->isSuccess(...))->count(), $previous->count()),
            ),
            'transfer_rate' => $this->percent($transferred, $calls),
            'transfer_change' => $this->pointChange(
                $this->percent($transferred, $calls),
                $this->percent($previous->where('outcome', 'transferred')->count(), $previous->count()),
            ),
            'close_rate' => null,
            'time_saved' => $calls > 0 ? $savedMinutes : null,
            'time_saved_change' => $this->change($savedMinutes, $previousSavedMinutes),
            'avg_minutes' => $timed->isNotEmpty() ? round($timed->avg('duration_seconds') / 60, 2) : null,
            'unsuccessful' => $calls > 0 ? $calls - $success->count() : null,
            'missed_np' => null,
        ];
    }

    protected function values(string $key, array $labels, FrontDeskFilter $filter): array
    {
        $rows = $this->rows($filter);

        if ($rows->isEmpty()) {
            return [];
        }

        [$chart, $series] = explode('.', $key, 2);

        return match ($chart) {
            'callVolume' => $this->perDay($rows, $filter, fn (Collection $day) => $series === 'resolved'
                ? $day->filter($this->isSuccess(...))->count()
                : $day->count()),
            'booked' => $this->perDay($rows, $filter, fn (Collection $day) => $this->ofType($day->where('outcome', 'booked'), $series)->count()),
            'dailyOutcomes' => $this->perDay($rows, $filter, fn (Collection $day) => $day->where('outcome', $series)->count()),
            'transferIntents' => $this->perDay($rows, $filter, fn (Collection $day) => $day->where('outcome', 'transferred')->where('intent', $series)->count()),
            'callsByHour' => $this->perHour($rows, $series),
            'successRate' => $this->perBucket($rows, $filter, fn (Collection $b) => $this->percent($this->ofType($b, $series)->filter($this->isSuccess(...))->count(), $this->ofType($b, $series)->count())),
            'transferRate' => $this->perBucket($rows, $filter, fn (Collection $b) => $this->percent($this->ofType($b, $series)->where('outcome', 'transferred')->count(), $this->ofType($b, $series)->count())),
            'intakeActions' => $this->perBucket($rows, $filter, fn (Collection $b) => $b->where('outcome', $series)->count()),
            default => [],
        };
    }

    protected function ranked(string $key, array $labels, FrontDeskFilter $filter): array
    {
        if ($key !== 'failureReasons') {
            return [];
        }

        return $this->rows($filter)
            ->whereNotNull('failure_reason')
            ->groupBy('failure_reason')
            ->map(fn (Collection $group, string $reason) => [
                'label' => FrontDeskTaxonomy::FAILURE_REASONS[$reason] ?? FrontDeskTaxonomy::FAILURE_REASONS['other'],
                'count' => $group->count(),
            ])
            ->sortByDesc('count')
            ->values()
            ->all();
    }

    protected function officeTotals(Location $location, FrontDeskFilter $filter): array
    {
        $rows = $this->rows($filter)->filter(fn ($r) => (int) $r->office_id === $location->officeId
            && ($r->clinic_num === null ? null : (int) $r->clinic_num) === $location->clinicNum);

        return [
            'status' => in_array($location->key(), $this->everLive(), true) ? 'active' : 'not_connected',
            'calls' => $rows->count(),
            'appts' => $rows->where('outcome', 'booked')->count(),
            'production' => null,
        ];
    }

    // ---------------------------------------------------------------- data access

    /**
     * The period's calls, light columns only (no transcripts), narrowed by the filter's
     * locations, direction and patient type. Loaded once per filter.
     *
     * @return Collection<int, AgentCall>
     */
    private function rows(FrontDeskFilter $filter, bool $previous = false): Collection
    {
        $this->loaded ??= new WeakMap;
        $cacheKey = $previous ? $this->previousFilter($filter) : $filter;

        if (isset($this->loaded[$cacheKey])) {
            return $this->loaded[$cacheKey];
        }

        $tz = $this->timezone();
        $start = CarbonImmutable::parse($previous ? $this->previousStart($filter) : $filter->metric->start, $tz)->startOfDay();
        $end = CarbonImmutable::parse($previous ? $this->previousEnd($filter) : $filter->metric->end, $tz)->endOfDay();

        $query = AgentCall::query()
            ->whereBetween('started_at', [$start->utc(), $end->utc()])
            ->when($filter->direction !== 'all', fn (Builder $q) => $q->where('direction', $filter->direction))
            ->when($filter->patients !== 'all', fn (Builder $q) => $q->where('is_new_patient', $filter->patients === 'new'));

        $this->forLocations($query, $filter->locations);

        $rows = $query->get([
            'id', 'office_id', 'clinic_num', 'outcome', 'intent', 'failure_reason',
            'is_new_patient', 'duration_seconds', 'started_at',
        ]);

        return $this->loaded[$cacheKey] = $rows;
    }

    /** A stand-in filter object that keys the previous period's cache entry. */
    private ?WeakMap $previousFilters = null;

    private function previousFilter(FrontDeskFilter $filter): FrontDeskFilter
    {
        $this->previousFilters ??= new WeakMap;

        return $this->previousFilters[$filter] ??= clone $filter;
    }

    private function previousStart(FrontDeskFilter $filter): string
    {
        $length = count($filter->days());

        return CarbonImmutable::parse($filter->metric->start)->subDays($length)->toDateString();
    }

    private function previousEnd(FrontDeskFilter $filter): string
    {
        return CarbonImmutable::parse($filter->metric->start)->subDay()->toDateString();
    }

    /** @param list<string> $keys ClinicRegistry location keys; empty = every location */
    private function forLocations(Builder $query, array $keys): void
    {
        if ($keys === []) {
            return;
        }

        $locations = $this->clinics->locations();

        $query->where(function (Builder $q) use ($keys, $locations) {
            foreach ($keys as $key) {
                if (isset($locations[$key])) {
                    $q->orWhere(fn (Builder $one) => $this->forLocation($one, $locations[$key]));
                }
            }
        });
    }

    private function forLocation(Builder $query, Location $location): Builder
    {
        $query->where('office_id', $location->officeId);

        return $location->clinicNum === null
            ? $query->whereNull('clinic_num')
            : $query->where('clinic_num', $location->clinicNum);
    }

    /** @return list<string> */
    private function everLive(): array
    {
        return $this->everLive ??= AgentCall::query()->distinct()->get(['office_id', 'clinic_num'])
            ->map(fn ($r) => Location::keyFor((int) $r->office_id, $r->clinic_num === null ? null : (int) $r->clinic_num))
            ->all();
    }

    // ---------------------------------------------------------------- number helpers

    private function timezone(): string
    {
        return (string) config('front_desk_agent.display_timezone');
    }

    private function isSuccess(object $row): bool
    {
        return in_array($row->outcome, self::SUCCESS, true);
    }

    /** @param Collection<int, AgentCall> $rows */
    private function ofType(Collection $rows, string $series): Collection
    {
        return match ($series) {
            // Strict: a call whose patient type is unknown (null) belongs to neither side.
            'new' => $rows->whereStrict('is_new_patient', true),
            'existing' => $rows->whereStrict('is_new_patient', false),
            default => $rows,
        };
    }

    private function percent(int $part, int $whole): ?float
    {
        return $whole > 0 ? round($part / $whole * 100, 1) : null;
    }

    /** Percentage change against the previous period; null when there is nothing to compare. */
    private function change(int|float $now, int|float $before): ?float
    {
        return $before > 0 ? round(($now - $before) / $before * 100, 1) : null;
    }

    /** Change in percentage points between two rates. */
    private function pointChange(?float $now, ?float $before): ?float
    {
        return $now !== null && $before !== null ? round($now - $before, 1) : null;
    }

    private function local(object $row): CarbonImmutable
    {
        return CarbonImmutable::instance($row->started_at)->setTimezone($this->timezone());
    }

    /** @return list<int> one value per day of the period */
    private function perDay(Collection $rows, FrontDeskFilter $filter, callable $count): array
    {
        $byDay = $rows->groupBy(fn ($r) => $this->local($r)->format('m/d'));

        return array_map(fn (string $label) => (int) $count($byDay->get($label, new Collection)), $filter->dayLabels());
    }

    /** @return list<int> 24 values, one per hour of the day (office-local) */
    private function perHour(Collection $rows, string $series): array
    {
        $byHour = $this->ofType($rows, $series)->groupBy(fn ($r) => (int) $this->local($r)->format('G'));

        return array_map(fn (int $hour) => $byHour->get($hour, new Collection)->count(), range(0, 23));
    }

    /** @return list<int|float|null> one value per trend bucket (a day, or a week from Monday) */
    private function perBucket(Collection $rows, FrontDeskFilter $filter, callable $value): array
    {
        $starts = array_map(fn (CarbonImmutable $d) => $d->toDateString(), $filter->trendDays());

        $buckets = $rows->groupBy(function ($r) use ($starts) {
            $day = $this->local($r)->toDateString();
            $start = $starts[0];
            foreach ($starts as $candidate) {
                if ($candidate > $day) {
                    break;
                }
                $start = $candidate;
            }

            return $start;
        });

        return array_map(fn (string $start) => $value($buckets->get($start, new Collection)), $starts);
    }
}
