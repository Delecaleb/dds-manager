<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\SyncsForOffices;
use App\Services\Sync\ScheduleSyncService;
use Illuminate\Console\Command;

class SyncOpenDentalSchedulesRange extends Command
{
    use SyncsForOffices;

    protected $signature = 'sync:schedules-range
                            {--since= : Inclusive SchedDate lower bound (Y-m-d)}
                            {--until= : Inclusive SchedDate upper bound (Y-m-d)}
                            {--office-id= : Specific office ID to target (defaults to all active offices)}';

    protected $description = 'Sync schedules from OpenDental for a SchedDate window (supports optional --office-id)';

    public function handle(ScheduleSyncService $syncService): int
    {
        try {
            $since = $this->parseDate($this->option('since'), 'since');
            $until = $this->parseDate($this->option('until'), 'until');
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($since === null && $until === null) {
            $this->error('Provide at least one of --since / --until; use sync:schedules for a full-table sync.');

            return self::FAILURE;
        }

        if ($since !== null && $until !== null && $since > $until) {
            $this->error("--since ({$since}) is after --until ({$until}).");

            return self::FAILURE;
        }

        $label = sprintf('schedules (%s .. %s)', $since ?? 'beginning', $until ?? 'today');

        return $this->syncEachOffice($label, function ($office) use ($since, $until) {
            app(ScheduleSyncService::class)
                ->forOffice($office)
                ->withDateWindow($since, $until)
                ->sync();
        });
    }
}
