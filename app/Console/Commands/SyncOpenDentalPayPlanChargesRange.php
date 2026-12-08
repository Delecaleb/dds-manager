<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\SyncsForOffices;
use App\Services\Sync\PayPlanChargeSyncService;
use Illuminate\Console\Command;

class SyncOpenDentalPayPlanChargesRange extends Command
{
    use SyncsForOffices;

    protected $signature = 'sync:payplancharges-range
                            {--since= : Inclusive ChargeDate lower bound (Y-m-d)}
                            {--until= : Inclusive ChargeDate upper bound (Y-m-d)}
                            {--office-id= : Specific office ID to target (defaults to all active offices)}';

    protected $description = 'Sync pay plan charges from OpenDental for a ChargeDate window (supports optional --office-id)';

    public function handle(PayPlanChargeSyncService $syncService): int
    {
        try {
            $since = $this->parseDate($this->option('since'), 'since');
            $until = $this->parseDate($this->option('until'), 'until');
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($since === null && $until === null) {
            $this->error('Provide at least one of --since / --until; use sync:payplancharges for a full-table sync.');

            return self::FAILURE;
        }

        if ($since !== null && $until !== null && $since > $until) {
            $this->error("--since ({$since}) is after --until ({$until}).");

            return self::FAILURE;
        }

        $label = sprintf('payplancharges (%s .. %s)', $since ?? 'beginning', $until ?? 'today');

        return $this->syncEachOffice($label, function ($office) use ($since, $until) {
            app(PayPlanChargeSyncService::class)
                ->forOffice($office)
                ->withDateWindow($since, $until)
                ->sync();
        });
    }
}
