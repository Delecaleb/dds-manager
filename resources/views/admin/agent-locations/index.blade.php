<x-app-layout>
    <div class="p-6 max-w-[1600px] mx-auto space-y-6">

        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white p-5 rounded-xl border border-slate-200 shadow-sm">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-lg bg-[#001f3f] text-emerald-400 flex items-center justify-center shadow-inner">
                    <i data-lucide="map-pin" class="w-5 h-5"></i>
                </div>
                <div>
                    <h1 class="text-xl font-bold text-slate-900 tracking-tight">Front Desk Agent · Locations</h1>
                    <p class="text-xs text-slate-500 mt-0.5">The number a caller dials decides which location the agent answers for, what it calls the clinic and what it calls itself.</p>
                </div>
            </div>
            <a href="{{ route('admin.agent-keys.index') }}" class="inline-flex items-center gap-2 px-3 py-2 text-xs font-semibold rounded-lg border border-slate-200 text-slate-700 bg-white hover:bg-slate-50">
                <i data-lucide="key-round" class="w-4 h-4 text-emerald-600"></i> Agent keys
            </a>
        </div>

        @if (session('success'))
            <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-lg text-xs flex items-center gap-2 shadow-sm">
                <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-600 shrink-0"></i>
                <span>{{ session('success') }}</span>
            </div>
        @endif

        {{-- Add a location. --}}
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm">
            <div class="px-5 py-3 border-b border-slate-100">
                <h2 class="text-sm font-bold text-slate-900">Add a location</h2>
            </div>
            @if (count($available) === 0)
                <p class="px-5 py-4 text-xs text-slate-500">Every location already has a phone number.</p>
            @else
                <form method="POST" action="{{ route('admin.agent-locations.store') }}" class="p-5 grid grid-cols-1 lg:grid-cols-2 gap-5" autocomplete="off">
                    @csrf
                    <div class="space-y-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1" for="al-location">Location</label>
                            <select id="al-location" name="location" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm bg-white">
                                @foreach ($available as $locationKey => $label)
                                    <option value="{{ $locationKey }}" @selected(old('location') === (string) $locationKey)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <p class="text-[11px] text-slate-500 mt-1">Each clinic has its own number, so offices with several clinics are listed clinic by clinic.</p>
                            @error('location') <p class="text-xs text-rose-700 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1" for="al-clinic">Clinic name <span class="font-normal text-slate-500">(what the agent says to callers)</span></label>
                            <input id="al-clinic" name="clinic_name" value="{{ old('clinic_name') }}" required maxlength="120" placeholder="Detroit Dental Specialists 8-Mile"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            @error('clinic_name') <p class="text-xs text-rose-700 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1" for="al-agent">Agent name</label>
                            <input id="al-agent" name="agent_name" value="{{ old('agent_name', \App\Models\AgentLocation::DEFAULT_AGENT_NAME) }}" required maxlength="30"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            @error('agent_name') <p class="text-xs text-rose-700 mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div class="space-y-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1" for="al-phone">Clinic's Twilio phone number</label>
                            <input id="al-phone" name="phone_number" value="{{ old('phone_number') }}" required maxlength="40" placeholder="(313) 555-0100"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm font-mono">
                            @error('phone_number') <p class="text-xs text-rose-700 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1" for="al-transfer">Transfer number <span class="font-normal text-slate-500">(where callers go when they ask for a person)</span></label>
                            <input id="al-transfer" name="transfer_number" value="{{ old('transfer_number') }}" maxlength="40" placeholder="(313) 555-0123"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm font-mono">
                            @error('transfer_number') <p class="text-xs text-rose-700 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1" for="al-sid">Twilio Account SID</label>
                            <input id="al-sid" name="twilio_account_sid" value="{{ old('twilio_account_sid') }}" required maxlength="40" placeholder="AC…"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm font-mono">
                            @error('twilio_account_sid') <p class="text-xs text-rose-700 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1" for="al-token">Twilio Auth Token</label>
                            <input id="al-token" type="password" name="twilio_auth_token" required maxlength="64" autocomplete="new-password"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm font-mono">
                            <p class="text-[11px] text-slate-500 mt-1">Stored encrypted. It is never shown again after you save.</p>
                            @error('twilio_auth_token') <p class="text-xs text-rose-700 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <button type="submit" class="inline-flex items-center gap-2 bg-[#001f3f] hover:bg-[#002b57] text-white px-4 py-2.5 rounded-lg text-xs font-semibold shadow-sm tracking-wide">
                            <i data-lucide="plus" class="w-4 h-4 text-emerald-400"></i> Add location
                        </button>
                    </div>
                </form>
            @endif
        </div>

        {{-- Existing locations. --}}
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm">
            <div class="px-5 py-3 border-b border-slate-100 flex items-center justify-between">
                <h2 class="text-sm font-bold text-slate-900">Locations</h2>
                <span class="text-[11px] text-slate-500">{{ $rows->count() }} {{ \Illuminate\Support\Str::plural('location', $rows->count()) }}</span>
            </div>
            @if ($rows->isEmpty())
                <p class="px-5 py-4 text-xs text-slate-500">No locations yet. Add one above.</p>
            @else
                <div class="divide-y divide-slate-100">
                    @foreach ($rows as $row)
                        @php $last = $lastCalls[$row->office_id.':'.($row->clinic_num ?? '-')] ?? null; @endphp
                        <div class="p-5 space-y-3" data-agent-location="{{ $row->id }}">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <div class="flex items-center gap-2">
                                        <span class="text-sm font-semibold text-slate-900">{{ $row->clinic_name }}</span>
                                        <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full border {{ $row->is_active ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-slate-100 text-slate-600 border-slate-200' }}">
                                            {{ $row->is_active ? 'Answering' : 'Paused' }}
                                        </span>
                                    </div>
                                    <div class="text-[11px] text-slate-500 mt-1">
                                        {{ $locationNames[$row->id] }} · <span class="font-mono">{{ $row->phone_number }}</span> ·
                                        agent “{{ $row->agent_name }}” ·
                                        transfers to {{ $row->transfer_number ?? 'no one yet' }} ·
                                        <span class="font-mono">{{ $row->twilio_account_sid }}</span> ·
                                        {{ $last ? 'last call '.$last->diffForHumans() : 'no calls reported yet' }}
                                    </div>
                                </div>
                                <form method="POST" action="{{ route('admin.agent-locations.destroy', $row) }}"
                                    onsubmit="return confirm('Remove this location? Calls to {{ $row->phone_number }} will no longer be answered by the agent.');">
                                    @csrf @method('DELETE')
                                    <button class="px-3 py-1.5 text-xs font-semibold rounded-lg border border-rose-200 text-rose-700 bg-white hover:bg-rose-50">Remove</button>
                                </form>
                            </div>

                            <form method="POST" action="{{ route('admin.agent-locations.update', $row) }}" class="grid grid-cols-1 md:grid-cols-6 gap-3 items-end bg-slate-50 rounded-lg px-4 py-3" autocomplete="off">
                                @csrf @method('PATCH')
                                @php $mine = (int) old('_edit') === $row->id; @endphp
                                <input type="hidden" name="_edit" value="{{ $row->id }}">
                                <div class="md:col-span-2">
                                    <label class="block text-[11px] font-semibold text-slate-600 mb-0.5">Clinic name</label>
                                    <input name="clinic_name" value="{{ $mine ? old('clinic_name') : $row->clinic_name }}" required maxlength="120" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600 mb-0.5">Agent name</label>
                                    <input name="agent_name" value="{{ $mine ? old('agent_name') : $row->agent_name }}" required maxlength="30" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600 mb-0.5">Phone number</label>
                                    <input name="phone_number" value="{{ $mine ? old('phone_number') : $row->phone_number }}" required maxlength="40" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs font-mono">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600 mb-0.5">Transfer number</label>
                                    <input name="transfer_number" value="{{ $mine ? old('transfer_number') : $row->transfer_number }}" maxlength="40" placeholder="None" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs font-mono">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600 mb-0.5">Account SID</label>
                                    <input name="twilio_account_sid" value="{{ $mine ? old('twilio_account_sid') : $row->twilio_account_sid }}" required maxlength="40" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs font-mono">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600 mb-0.5">Auth token</label>
                                    <input type="password" name="twilio_auth_token" maxlength="64" autocomplete="new-password" placeholder="Saved — leave blank to keep"
                                        class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs font-mono">
                                </div>
                                <div class="md:col-span-6 flex items-center justify-between gap-3">
                                    <label class="flex items-center gap-2 text-xs text-slate-700">
                                        <input type="checkbox" name="is_active" value="1" class="rounded border-slate-300" @checked($mine ? old('is_active') : $row->is_active)>
                                        Answer calls to this number
                                    </label>
                                    <button class="px-3 py-1.5 text-xs font-semibold rounded-lg bg-[#001f3f] text-white hover:bg-[#002b57]">Save</button>
                                </div>
                                @if ($mine && $errors->any())
                                    <div class="md:col-span-6 text-xs text-rose-700">{{ $errors->first() }}</div>
                                @endif
                            </form>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="bg-indigo-50 border border-indigo-200 text-indigo-900 px-4 py-3 rounded-lg text-xs space-y-1">
            <p><strong>Adding a location:</strong> add its name, agent name, Twilio number, Account SID and Auth Token here, then set that Twilio number's
                “A call comes in” webhook to the voice agent's <span class="font-mono">/twilio/voice</span> address. Nothing needs to be restarted.</p>
            <p>The agent checks every incoming call really came from that clinic's Twilio account before answering. Pause a location to stop the agent answering without losing its settings.</p>
        </div>
    </div>
</x-app-layout>
