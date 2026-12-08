<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\SyncsForOffices;
use App\Services\Sync\TreatmentPlanSyncService;
use Illuminate\Console\Command;

class SyncOpenDentalTreatmentPlansRange extends Command
{
    use SyncsForOffices;

    protected $signature = 'sync:treatment-plans-range
                            {--since= : Inclusive DateTP lower bound (Y-m-d)}
                            {--until= : Inclusive DateTP upper bound (Y-m-d)}
                            {--office-id= : Specific office ID to target (defaults to all active offices)}';

    protected $description = 'Sync treatment plans from OpenDental for a DateTP window (supports optional --office-id)';

    public function handle(TreatmentPlanSyncService $syncService): int
    {
        try {
            $since = $this->parseDate($this->option('since'), 'since');
            $until = $this->parseDate($this->option('until'), 'until');
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($since === null && $until === null) {
            $this->error('Provide at least one of --since / --until; use sync:treatment-plans for a full-table sync.');

            return self::FAILURE;
        }

        if ($since !== null && $until !== null && $since > $until) {
            $this->error("--since ({$since}) is after --until ({$until}).");

            return self::FAILURE;
        }

        $label = sprintf('treatment-plans (%s .. %s)', $since ?? 'beginning', $until ?? 'today');

        return $this->syncEachOffice($label, function ($office) use ($since, $until) {
            app(TreatmentPlanSyncService::class)
                ->forOffice($office)
                ->withDateWindow($since, $until)
                ->sync();
        });
    }
}
