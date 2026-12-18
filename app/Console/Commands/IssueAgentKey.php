<?php

namespace App\Console\Commands;

use App\Domain\Support\ClinicRegistry;
use App\Models\AgentApiKey;
use Illuminate\Console\Command;

/** Issues a Front Desk Agent API key for one location. The key is printed once and never stored. */
class IssueAgentKey extends Command
{
    protected $signature = 'agent:key:issue
        {location : Location key, e.g. "5" or "5:2" (see agent:key:issue --list)}
        {--name=Front Desk Agent : A label for the key}
        {--ip=* : Only allow these IP addresses (repeat for several)}
        {--days= : Expire the key after this many days}
        {--list : List locations and exit}';

    protected $description = 'Issue a Front Desk Agent API key for one location';

    public function handle(ClinicRegistry $registry): int
    {
        $locations = $registry->locations();

        if ($this->option('list')) {
            foreach ($locations as $key => $location) {
                $this->line("{$key}  {$location->name}");
            }

            return self::SUCCESS;
        }

        $location = $locations[(string) $this->argument('location')] ?? null;

        if ($location === null) {
            $this->error('Unknown location. Run with --list to see the valid keys.');

            return self::FAILURE;
        }

        $key = (new AgentApiKey([
            'name' => (string) $this->option('name'),
            'abilities' => array_keys(AgentApiKey::ABILITIES),
            'allowed_ips' => array_values(array_filter((array) $this->option('ip'))) ?: null,
            'rate_limit_per_minute' => (int) config('front_desk_agent.default_rate_limit'),
            'expires_at' => $this->option('days') !== null ? now()->addDays((int) $this->option('days')) : null,
        ]))->assignLocation($location);

        [, $plain] = AgentApiKey::issue($key);

        $this->info("Key issued for {$location->name}. Copy it now; it cannot be shown again:");
        $this->line($plain);

        return self::SUCCESS;
    }
}
