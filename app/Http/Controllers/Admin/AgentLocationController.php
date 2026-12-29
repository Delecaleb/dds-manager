<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Support\ClinicRegistry;
use App\Http\Controllers\Controller;
use App\Models\AgentCall;
use App\Models\AgentLocation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Administration → Front Desk Agent → Locations: the phone number, clinic name, agent name and
 * Twilio account of each location the phone agent answers for. The dialed number decides which
 * location a call belongs to, so adding a location is filling in one form. The Twilio auth
 * token is stored encrypted and is never shown again once saved.
 */
class AgentLocationController extends Controller
{
    public function __construct(private readonly ClinicRegistry $clinics) {}

    public function index(): View
    {
        $options = $this->clinics->agentLocationOptions();
        $rows = AgentLocation::query()->orderBy('clinic_name')->get();

        $lastCalls = AgentCall::query()
            ->selectRaw('office_id, clinic_num, max(started_at) as last_at')
            ->groupBy('office_id', 'clinic_num')->get()
            ->mapWithKeys(fn ($row) => [$row->office_id.':'.($row->clinic_num ?? '-') => $row->last_at]);

        $taken = $rows->map(fn (AgentLocation $row) => $this->slot($row->office_id, $row->clinic_num))->all();

        return view('admin.agent-locations.index', [
            'rows' => $rows,
            'locationNames' => $rows->mapWithKeys(fn (AgentLocation $row) => [
                $row->id => $this->clinics->labelFor((int) $row->office_id, $row->clinic_num !== null ? (int) $row->clinic_num : null),
            ])->all(),
            // Clinics that do not have a phone number yet: key => "Office – Clinic".
            'available' => collect($options)->reject(function ($label, $key) use ($taken) {
                $location = $this->clinics->locations()[$key];

                return in_array($this->slot($location->officeId, $location->clinicNum), $taken, true);
            })->all(),
            'lastCalls' => $lastCalls->map(fn ($at) => \Illuminate\Support\Carbon::parse($at, 'UTC'))->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // One clinic at a time: a multi-clinic office as a whole is not a valid choice.
        $locations = $this->clinics->locations();

        $data = $request->validate([
            'location' => ['required', 'string', Rule::in(array_keys($locations))],
            ...$this->rules(),
            'twilio_auth_token' => ['required', 'string', 'min:16', 'max:64'],
        ], $this->messages());

        $location = $locations[$data['location']];

        if (AgentLocation::where('office_id', $location->officeId)->where('clinic_num', $location->clinicNum)->exists()) {
            throw ValidationException::withMessages(['location' => 'That location already has a phone number. Edit it instead.']);
        }

        $row = (new AgentLocation($this->attributes($data)))->assignLocation($location);
        $row->twilio_auth_token = $data['twilio_auth_token'];
        $row->is_active = true;
        $row->save();

        return redirect()->route('admin.agent-locations.index')
            ->with('success', "{$row->clinic_name} added. Point its Twilio number's voice webhook at the voice agent to start taking calls.");
    }

    public function update(Request $request, AgentLocation $agentLocation): RedirectResponse
    {
        $data = $request->validate([
            ...$this->rules($agentLocation),
            // Blank keeps the stored token.
            'twilio_auth_token' => ['nullable', 'string', 'min:16', 'max:64'],
            'is_active' => ['nullable', 'boolean'],
        ], $this->messages());

        $agentLocation->fill($this->attributes($data));

        if (filled($data['twilio_auth_token'] ?? null)) {
            $agentLocation->twilio_auth_token = $data['twilio_auth_token'];
        }

        $agentLocation->is_active = $request->boolean('is_active');
        $agentLocation->save();

        return redirect()->route('admin.agent-locations.index')->with('success', "{$agentLocation->clinic_name} updated.");
    }

    public function destroy(AgentLocation $agentLocation): RedirectResponse
    {
        $agentLocation->delete();

        return redirect()->route('admin.agent-locations.index')
            ->with('success', "{$agentLocation->clinic_name} removed. Calls to {$agentLocation->phone_number} are no longer answered by the agent.");
    }

    /** @return array<string, array> */
    private function rules(?AgentLocation $existing = null): array
    {
        return [
            'clinic_name' => ['required', 'string', 'max:120', 'regex:'.AgentLocation::CLINIC_NAME_PATTERN],
            'agent_name' => ['required', 'string', 'max:30', 'regex:'.AgentLocation::AGENT_NAME_PATTERN],
            'phone_number' => ['required', 'string', 'max:40', function (string $attribute, mixed $value, \Closure $fail) use ($existing) {
                $number = AgentLocation::normalizeNumber((string) $value);

                if ($number === null) {
                    $fail('Enter the Twilio phone number, for example (313) 555-0100 or +13135550100.');

                    return;
                }

                $taken = AgentLocation::where('phone_number', $number)
                    ->when($existing, fn ($q) => $q->whereKeyNot($existing->id))
                    ->exists();

                if ($taken) {
                    $fail('That phone number already belongs to another location.');
                }
            }],
            'twilio_account_sid' => ['required', 'string', 'regex:/^AC[0-9a-fA-F]{32}$/'],
            'transfer_number' => ['nullable', 'string', 'max:40', function (string $attribute, mixed $value, \Closure $fail) {
                if (filled($value) && AgentLocation::normalizeNumber((string) $value) === null) {
                    $fail('Enter the number callers are transferred to, for example (313) 555-0123.');
                }
            }],
        ];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'clinic_name.regex' => 'Use letters, numbers and simple punctuation only.',
            'agent_name.regex' => 'The agent name may only use letters, spaces, apostrophes and hyphens (up to 30 characters).',
            'twilio_account_sid.regex' => 'A Twilio Account SID starts with "AC" followed by 32 letters and numbers.',
        ];
    }

    /** @return array<string, string> */
    private function attributes(array $data): array
    {
        return [
            'clinic_name' => trim($data['clinic_name']),
            'agent_name' => trim($data['agent_name']),
            'phone_number' => AgentLocation::normalizeNumber($data['phone_number']),
            'transfer_number' => filled($data['transfer_number'] ?? null) ? AgentLocation::normalizeNumber($data['transfer_number']) : null,
            // Twilio SIDs are "AC" plus 32 lowercase hex digits; store them in that form.
            'twilio_account_sid' => 'AC'.strtolower(substr(trim($data['twilio_account_sid']), 2)),
        ];
    }

    private function slot(mixed $officeId, mixed $clinicNum): string
    {
        return (int) $officeId.':'.($clinicNum === null ? '-' : (int) $clinicNum);
    }
}
