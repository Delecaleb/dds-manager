<?php

namespace App\Domain\AgentApi;

use App\Models\AgentApiKey;
use Carbon\CarbonInterface;

/**
 * Is the voice agent behind a key actually reaching this app? Worked out from what the key
 * has really done, never assumed. The agent only calls during phone calls, so quiet spells
 * are normal; "idle" is only raised after a day without any request.
 */
final class AgentKeyStatus
{
    public const NEVER = 'never';

    public const CONNECTED = 'connected';

    public const IDLE = 'idle';

    public const FAILING = 'failing';

    public const INACTIVE = 'inactive';

    /** No request for this long = idle. */
    public const IDLE_AFTER_HOURS = 24;

    /** HTTP statuses that mean the agent reached us but was turned away or we failed. */
    private const FAILURES = [401, 403, 429];

    /**
     * @param  ?CarbonInterface  $lastRequestAt  the key's most recent request
     * @param  ?int  $lastRequestStatus  its HTTP status
     * @param  ?CarbonInterface  $lastCallAt  the most recent call the key reported
     * @return array{state: string, label: string, tone: string, detail: string, calls: string}
     */
    public static function for(
        AgentApiKey $key,
        ?CarbonInterface $lastRequestAt,
        ?int $lastRequestStatus,
        ?CarbonInterface $lastCallAt,
    ): array {
        $calls = $lastCallAt !== null
            ? 'Last call reported '.$lastCallAt->diffForHumans()
            : ($key->allows(AgentApiKey::ABILITY_CALLS) ? 'No calls reported yet' : 'Cannot report calls: key lacks calls:write');

        if (! $key->isActive()) {
            return self::result(self::INACTIVE, $key->revoked_at ? 'Revoked' : 'Expired', 'slate', 'This key no longer works.', $calls);
        }

        if ($lastRequestAt === null) {
            return self::result(self::NEVER, 'Not connected yet', 'slate', 'No request has been received with this key. Check the voice agent has AGENT_API_BASE_URL and AGENT_API_KEY set, and was restarted.', $calls);
        }

        $when = $lastRequestAt->diffForHumans();

        if ($lastRequestStatus !== null && ($lastRequestStatus >= 500 || in_array($lastRequestStatus, self::FAILURES, true))) {
            return self::result(self::FAILING, 'Last request failed', 'rose', "The most recent request ({$when}) was refused or errored (HTTP {$lastRequestStatus}). Check the key's permissions and allowed IP addresses.", $calls);
        }

        if ($lastRequestAt->lt(now()->subHours(self::IDLE_AFTER_HOURS))) {
            return self::result(self::IDLE, 'Idle', 'amber', "No request since {$when}. Normal if no calls have come in.", $calls);
        }

        return self::result(self::CONNECTED, 'Connected', 'emerald', "Last request {$when}.", $calls);
    }

    private static function result(string $state, string $label, string $tone, string $detail, string $calls): array
    {
        return compact('state', 'label', 'tone', 'detail', 'calls');
    }
}
