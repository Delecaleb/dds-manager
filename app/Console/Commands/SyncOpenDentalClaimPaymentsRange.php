<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\SyncsForOffices;
use App\Services\Sync\ClaimPaymentSyncService;
use Illuminate\Console\Command;

class SyncOpenDentalClaimPaymentsRange extends Command
{
    use SyncsForOffices;

    protected $signature = 'sync:claimpayments-range
                            {--since= : Inclusive CheckDate lower bound (Y-m-d)}
                            {--until= : Inclusive CheckDate upper bound (Y-m-d)}
                            {--office-id= : Specific office ID to target (defaults to all active offices)}';

    protected $description = 'Sync claim payments from OpenDental for a CheckDate window (supports optional --office-id)';

    public function handle(ClaimPaymentSyncService $syncService): int
    {
        try {
            $since = $this->parseDate($this->option('since'), 'since');
            $until = $this->parseDate($this->option('until'), 'until');
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($since === null && $until === null) {
            $this->error('Provide at least one of --since / --until; use sync:claimpayments for a full-table sync.');

            return self::FAILURE;
        }

        if ($since !== null && $until !== null && $since > $until) {
            $this->error("--since ({$since}) is after --until ({$until}).");

            return self::FAILURE;
        }

        $label = sprintf('claimpayments (%s .. %s)', $since ?? 'beginning', $until ?? 'today');

        return $this->syncEachOffice($label, function ($office) use ($since, $until) {
            app(ClaimPaymentSyncService::class)
                ->forOffice($office)
                ->withDateWindow($since, $until)
                ->sync();
        });
    }
}
