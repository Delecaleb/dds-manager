<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\SyncsForOffices;
use App\Services\Sync\RecallSyncService;
use Illuminate\Console\Command;

class SyncOpenDentalRecallsRange extends Command
{
    use SyncsForOffices;

    protected $signature = 'sync:recalls-range
                            {--since= : Inclusive DateDue lower bound (Y-m-d)}
                            {--until= : Inclusive DateDue upper bound (Y-m-d)}
                            {--office-id= : Specific office ID to target (defaults to all active offices)}';

    protected $description = 'Sync recalls from OpenDental for a DateDue window (supports optional --office-id)';

    public function handle(RecallSyncService $syncService): int
    {
        try {
            $since = $this->parseDate($this->option('since'), 'since');
            $until = $this->parseDate($this->option('until'), 'until');
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($since === null && $until === null) {
            $this->error('Provide at least one of --since / --until; use sync:recalls for a full-table sync.');

            return self::FAILURE;
        }

        if ($since !== null && $until !== null && $since > $until) {
            $this->error("--since ({$since}) is after --until ({$until}).");

            return self::FAILURE;
        }

        $label = sprintf('recalls (%s .. %s)', $since ?? 'beginning', $until ?? 'today');

        return $this->syncEachOffice($label, function ($office) use ($since, $until) {
            app(RecallSyncService::class)
                ->forOffice($office)
                ->withDateWindow($since, $until)
                ->sync();
        });
    }
}
