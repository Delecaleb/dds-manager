<?php

namespace App\Http\Controllers\Admin;

use App\Domain\AgentApi\AgentKeyStatus;
use App\Domain\Support\ClinicRegistry;
use App\Http\Controllers\Controller;
use App\Models\AgentApiKey;
use App\Models\AgentApiLog;
use App\Models\AgentCall;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Administration → Front Desk Agent: issue and manage the phone agent's API keys, one per
 * location. Separate from the Developer API. A key is shown once, right after it is created
 * or regenerated, together with the two settings the voice agent needs; only a hash is kept.
 */
class AgentKeyController extends Controller
{
    /** Requests shown on a key's activity page. */
    private const ACTIVITY_LIMIT = 200;

    public function __construct(private readonly ClinicRegistry $clinics) {}

    public function index(): View
    {
        $keys = AgentApiKey::withCount('logs')->latest()->get();
        $statuses = $this->statuses($keys);

        return view('admin.agent-keys.index', [
            'locations' => $this->clinics->agentLocationOptions(),
            'keys' => $keys,
            'locationNames' => $keys->mapWithKeys(fn (AgentApiKey $key) => [$key->id => $this->locationName($key)])->all(),
            'statuses' => $statuses,
            'abilities' => AgentApiKey::ABILITIES,
            'apiBase' => url('/api/agent/v1'),
        ]);
    }

    /**
     * Connection status per key, from two small queries (latest request, latest reported call).
     *
     * @param  \Illuminate\Support\Collection<int, AgentApiKey>  $keys
     * @return array<int, array>
     */
    private function statuses($keys): array
    {
        $ids = $keys->modelKeys();

        $latestLogIds = AgentApiLog::whereIn('agent_api_key_id', $ids)
            ->selectRaw('max(id) as id')->groupBy('agent_api_key_id')->pluck('id');
        $lastRequests = AgentApiLog::whereIn('id', $latestLogIds)->get()->keyBy('agent_api_key_id');

        $lastCalls = AgentCall::whereIn('agent_api_key_id', $ids)
            ->selectRaw('agent_api_key_id, max(updated_at) as last_at')->groupBy('agent_api_key_id')
            ->pluck('last_at', 'agent_api_key_id');

        return $keys->mapWithKeys(fn (AgentApiKey $key) => [$key->id => AgentKeyStatus::for(
            $key,
            $lastRequests->get($key->id)?->created_at,
            $lastRequests->get($key->id)?->status,
            isset($lastCalls[$key->id]) ? \Illuminate\Support\Carbon::parse($lastCalls[$key->id]) : null,
        )])->all();
    }

    public function store(Request $request): RedirectResponse
    {
        // One clinic at a time (a multi-clinic office as a whole is not offered), or every location.
        $options = $this->clinics->agentLocationOptions();
        $locations = $this->clinics->locations();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            // "all" = a platform key: one key for the voice agent, location chosen per call by the dialed number.
            'location' => ['required', 'string', Rule::in(['all', ...array_keys($locations)])],
            'abilities' => ['required', 'array', 'min:1'],
            'abilities.*' => ['string', Rule::in(array_keys(AgentApiKey::ABILITIES))],
            'allowed_ips' => ['nullable', 'string', 'max:500'],
            'expires_in_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
        ]);

        $platform = $data['location'] === 'all';

        [$key, $plain] = AgentApiKey::issue((new AgentApiKey([
            'name' => $data['name'],
            'abilities' => array_values($data['abilities']),
            'allowed_ips' => $this->ips($data['allowed_ips'] ?? null),
            // A platform key carries every location's calls, so it gets a larger allowance.
            'rate_limit_per_minute' => (int) config($platform ? 'front_desk_agent.platform_rate_limit' : 'front_desk_agent.default_rate_limit'),
            'expires_at' => ! empty($data['expires_in_days']) ? now()->addDays((int) $data['expires_in_days']) : null,
        ]))->assignLocation($platform ? null : $locations[$data['location']]));

        return $this->shownOnce($key, $plain, "Agent key \"{$key->name}\" created for ".($platform ? 'all locations' : $options[$data['location']]).'.');
    }

    public function show(AgentApiKey $agentKey): View
    {
        return view('admin.agent-keys.show', [
            'key' => $agentKey,
            'locationName' => $this->locationName($agentKey),
            'logs' => $agentKey->logs()->latest('id')->limit(self::ACTIVITY_LIMIT)->get(),
            'activityLimit' => self::ACTIVITY_LIMIT,
        ]);
    }

    /** Change what a key may do, where it may be used from, and when it expires. */
    public function update(Request $request, AgentApiKey $agentKey): RedirectResponse
    {
        $data = $request->validate([
            'abilities' => ['required', 'array', 'min:1'],
            'abilities.*' => ['string', Rule::in(array_keys(AgentApiKey::ABILITIES))],
            'allowed_ips' => ['nullable', 'string', 'max:500'],
        ]);

        $agentKey->update([
            'abilities' => array_values($data['abilities']),
            'allowed_ips' => $this->ips($data['allowed_ips'] ?? null),
        ]);

        return redirect()->route('admin.agent-keys.index')->with('success', "Agent key \"{$agentKey->name}\" updated.");
    }

    /** The old key stops working at once; the new one is shown once. */
    public function regenerate(AgentApiKey $agentKey): RedirectResponse
    {
        abort_if($agentKey->revoked_at !== null, 404);

        return $this->shownOnce($agentKey, $agentKey->regenerate(), "Agent key \"{$agentKey->name}\" regenerated. The old key no longer works.");
    }

    /** Revoked keys stop working at once; they and their request history are kept for audit. */
    public function destroy(AgentApiKey $agentKey): RedirectResponse
    {
        if ($agentKey->revoked_at === null) {
            $agentKey->revoke();
        }

        return redirect()->route('admin.agent-keys.index')->with('success', "Agent key \"{$agentKey->name}\" revoked.");
    }

    private function shownOnce(AgentApiKey $key, string $plain, string $message): RedirectResponse
    {
        return redirect()->route('admin.agent-keys.index')
            ->with('success', $message)
            ->with('new_agent_key', ['name' => $key->name, 'location' => $this->locationName($key), 'key' => $plain]);
    }

    /**
     * "1.2.3.4, 5.6.7.8" or one per line → a list; empty = no restriction.
     *
     * @return list<string>|null
     */
    private function ips(?string $input): ?array
    {
        $ips = array_values(array_unique(array_filter(preg_split('/[\s,;]+/', (string) $input) ?: [])));

        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP)) {
                throw ValidationException::withMessages(['allowed_ips' => "\"{$ip}\" is not a valid IP address."]);
            }
        }

        return $ips === [] ? null : $ips;
    }

    private function locationName(AgentApiKey $key): string
    {
        if ($key->isPlatform()) {
            return 'All locations';
        }

        return $this->clinics->labelFor((int) $key->office_id, $key->clinic_num !== null ? (int) $key->clinic_num : null);
    }
}
