<x-app-layout>
    <div class="p-6 max-w-[1600px] mx-auto space-y-6">

        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white p-5 rounded-xl border border-slate-200 shadow-sm">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-lg bg-[#001f3f] text-emerald-400 flex items-center justify-center shadow-inner">
                    <i data-lucide="phone-call" class="w-5 h-5"></i>
                </div>
                <div>
                    <h1 class="text-xl font-bold text-slate-900 tracking-tight">Front Desk Agent</h1>
                    <p class="text-xs text-slate-500 mt-0.5">The key the AI phone agent uses to reach this app. Separate from the Developer API.</p>
                </div>
            </div>
            <a href="{{ route('admin.agent-locations.index') }}" class="inline-flex items-center gap-2 px-3 py-2 text-xs font-semibold rounded-lg border border-slate-200 text-slate-700 bg-white hover:bg-slate-50">
                <i data-lucide="map-pin" class="w-4 h-4 text-emerald-600"></i> Locations &amp; phone numbers
            </a>
        </div>

        @if (session('success'))
            <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-lg text-xs flex items-center gap-2 shadow-sm">
                <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-600 shrink-0"></i>
                <span>{{ session('success') }}</span>
            </div>
        @endif

        {{-- Shown once, right after a key is created or regenerated. Only a hash is stored. --}}
        @if (session('new_agent_key'))
            @php $fresh = session('new_agent_key'); @endphp
            <div class="bg-amber-50 border border-amber-300 rounded-xl p-5 shadow-sm space-y-3">
                <div class="flex items-start gap-2">
                    <i data-lucide="triangle-alert" class="w-4 h-4 text-amber-700 mt-0.5 shrink-0"></i>
                    <div class="text-xs text-amber-900">
                        <strong>Copy these settings now.</strong> The key for <strong>{{ $fresh['name'] }}</strong> ({{ $fresh['location'] }}) is shown only this once.
                        If it is lost, regenerate it.
                    </div>
                </div>
                <p class="text-xs text-slate-700">Put these two lines in the voice agent's environment, then restart it:</p>
                <div class="relative">
                    <pre id="agentEnv" class="bg-slate-900 text-emerald-300 rounded-lg p-4 text-[12px] font-mono overflow-x-auto select-all">AGENT_API_BASE_URL={{ $apiBase }}
AGENT_API_KEY={{ $fresh['key'] }}</pre>
                    <button type="button" onclick="navigator.clipboard.writeText(document.getElementById('agentEnv').innerText).then(() => { this.textContent = 'Copied'; })"
                        class="absolute top-2 right-2 px-2.5 py-1 rounded-md bg-white/10 hover:bg-white/20 text-white text-[11px] font-semibold">Copy</button>
                </div>
            </div>
        @endif

        {{-- Create a key. --}}
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm">
            <div class="px-5 py-3 border-b border-slate-100">
                <h2 class="text-sm font-bold text-slate-900">Create an agent key</h2>
            </div>
            <form method="POST" action="{{ route('admin.agent-keys.store') }}" class="p-5 grid grid-cols-1 lg:grid-cols-2 gap-5">
                @csrf
                <div class="space-y-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1" for="ak-name">Name</label>
                        <input id="ak-name" name="name" value="{{ old('name', 'Front Desk Agent') }}" required maxlength="120"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        @error('name') <p class="text-xs text-rose-700 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1" for="ak-location">Location</label>
                        <select id="ak-location" name="location" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm bg-white">
                            <option value="all" @selected(old('location', 'all') === 'all')>All locations (recommended for the voice agent)</option>
                            @foreach ($locations as $locationKey => $label)
                                <option value="{{ $locationKey }}" @selected(old('location') === (string) $locationKey)>{{ $label }} only</option>
                            @endforeach
                        </select>
                        <p class="text-[11px] text-slate-500 mt-1">"All locations" is one key for the whole voice agent: each call's location is chosen by the number the caller dialed, set up on the <a href="{{ route('admin.agent-locations.index') }}" class="underline">Locations</a> page. A single-location key can only ever read and write that one location.</p>
                        @error('location') <p class="text-xs text-rose-700 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1" for="ak-days">Expires after (days)</label>
                            <input id="ak-days" type="number" name="expires_in_days" min="1" max="3650" value="{{ old('expires_in_days') }}" placeholder="Never"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            @error('expires_in_days') <p class="text-xs text-rose-700 mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1" for="ak-ips">Only allow these IP addresses <span class="font-normal text-slate-500">(optional)</span></label>
                        <input id="ak-ips" name="allowed_ips" value="{{ old('allowed_ips') }}" placeholder="203.0.113.10, 203.0.113.11"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm font-mono">
                        <p class="text-[11px] text-slate-500 mt-1">The server the voice agent runs on. Leave empty to allow any address. Recommended once the agent has a fixed address.</p>
                        @error('allowed_ips') <p class="text-xs text-rose-700 mt-1">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div>
                    <span class="block text-xs font-semibold text-slate-700 mb-2">Permissions</span>
                    <div class="space-y-2">
                        @foreach ($abilities as $ability => $label)
                            <label class="flex items-start gap-2 text-sm text-slate-700">
                                <input type="checkbox" name="abilities[]" value="{{ $ability }}" class="mt-1 rounded border-slate-300"
                                    @checked(in_array($ability, old('abilities', array_keys($abilities)), true))>
                                <span>{{ $label }} <span class="block font-mono text-[10px] text-slate-400">{{ $ability }}</span></span>
                            </label>
                        @endforeach
                    </div>
                    @error('abilities') <p class="text-xs text-rose-700 mt-1">{{ $message }}</p> @enderror
                    <button type="submit" class="mt-5 inline-flex items-center gap-2 bg-[#001f3f] hover:bg-[#002b57] text-white px-4 py-2.5 rounded-lg text-xs font-semibold shadow-sm tracking-wide">
                        <i data-lucide="key-round" class="w-4 h-4 text-emerald-400"></i> Create key
                    </button>
                </div>
            </form>
        </div>

        {{-- Existing keys. --}}
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm">
            <div class="px-5 py-3 border-b border-slate-100 flex items-center justify-between">
                <h2 class="text-sm font-bold text-slate-900">Keys</h2>
                <span class="text-[11px] text-slate-500">{{ $keys->count() }} {{ \Illuminate\Support\Str::plural('key', $keys->count()) }}</span>
            </div>
            @if ($keys->isEmpty())
                <p class="px-5 py-4 text-xs text-slate-500">No agent keys yet. Create one above.</p>
            @else
                <div class="divide-y divide-slate-100">
                    @foreach ($keys as $key)
                        <div class="p-5 space-y-3">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <div class="flex items-center gap-2">
                                        <span class="text-sm font-semibold text-slate-900">{{ $key->name }}</span>
                                        @php $status = $statuses[$key->id]; @endphp
                                        <span class="inline-flex items-center gap-1.5 text-[11px] font-semibold px-2 py-0.5 rounded-full border {{ \App\Domain\FrontDesk\FrontDeskTaxonomy::toneClasses($status['tone']) }}"
                                            data-connection-status="{{ $status['state'] }}" title="{{ $status['detail'] }}">
                                            <span class="w-1.5 h-1.5 rounded-full {{ ['emerald' => 'bg-emerald-500', 'amber' => 'bg-amber-500', 'rose' => 'bg-rose-500'][$status['tone']] ?? 'bg-slate-400' }}"></span>
                                            {{ $status['label'] }}
                                        </span>
                                    </div>
                                    <div class="text-[11px] text-slate-600 mt-1">{{ $status['detail'] }} {{ $status['calls'] }}.</div>
                                    <div class="text-[11px] text-slate-500 mt-0.5">
                                        {{ $locationNames[$key->id] }} · <span class="font-mono">{{ $key->maskedKey() }}</span> ·
                                        created {{ $key->created_at->format('M j, Y') }} ·
                                        last used {{ $key->last_used_at?->diffForHumans() ?? 'never' }}
                                        @if ($key->expires_at) · expires {{ $key->expires_at->format('M j, Y') }} @endif
                                        · {{ number_format($key->logs_count) }} requests
                                    </div>
                                </div>
                                <div class="flex items-center gap-2">
                                    <a href="{{ route('admin.agent-keys.show', $key) }}" class="px-3 py-1.5 text-xs font-semibold rounded-lg border border-slate-200 text-slate-600 bg-white hover:bg-slate-50">Activity</a>
                                    @if (! $key->revoked_at)
                                        <form method="POST" action="{{ route('admin.agent-keys.regenerate', $key) }}"
                                            onsubmit="return confirm('Regenerate this key? The current key stops working immediately, and the voice agent must be updated with the new one.');">
                                            @csrf
                                            <button class="px-3 py-1.5 text-xs font-semibold rounded-lg border border-slate-200 text-slate-600 bg-white hover:bg-slate-50">Regenerate</button>
                                        </form>
                                        <form method="POST" action="{{ route('admin.agent-keys.destroy', $key) }}"
                                            onsubmit="return confirm('Revoke this key? The voice agent using it stops working immediately.');">
                                            @csrf @method('DELETE')
                                            <button class="px-3 py-1.5 text-xs font-semibold rounded-lg border border-rose-200 text-rose-700 bg-white hover:bg-rose-50">Revoke</button>
                                        </form>
                                    @endif
                                </div>
                            </div>

                            @if (! $key->revoked_at)
                                <form method="POST" action="{{ route('admin.agent-keys.update', $key) }}" class="flex flex-wrap items-end gap-x-6 gap-y-2 bg-slate-50 rounded-lg px-4 py-3">
                                    @csrf @method('PATCH')
                                    <div class="flex flex-wrap gap-x-4 gap-y-1">
                                        @foreach ($abilities as $ability => $label)
                                            <label class="flex items-center gap-1.5 text-[12px] text-slate-700" title="{{ $label }}">
                                                <input type="checkbox" name="abilities[]" value="{{ $ability }}" class="rounded border-slate-300" @checked($key->allows($ability))>
                                                <span class="font-mono text-[11px]">{{ $ability }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                    <div class="flex-1 min-w-[200px]">
                                        <input name="allowed_ips" value="{{ implode(', ', (array) $key->allowed_ips) }}" placeholder="Any IP address"
                                            class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs font-mono" aria-label="Allowed IP addresses">
                                    </div>
                                    <button class="px-3 py-1.5 text-xs font-semibold rounded-lg bg-[#001f3f] text-white hover:bg-[#002b57]">Save</button>
                                </form>
                                @if ($errors->has('allowed_ips') || $errors->has('abilities'))
                                    @if (old('_method') === 'PATCH')
                                        <p class="text-xs text-rose-700">{{ $errors->first('allowed_ips') ?: $errors->first('abilities') }}</p>
                                    @endif
                                @endif
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="bg-indigo-50 border border-indigo-200 text-indigo-900 px-4 py-3 rounded-lg text-xs space-y-1">
            <p><strong>Connecting the voice agent:</strong> set <span class="font-mono">AGENT_API_BASE_URL</span> to <span class="font-mono">{{ $apiBase }}</span> and
                <span class="font-mono">AGENT_API_KEY</span> to the key shown right after you create it, then restart the voice agent.</p>
            <p>Keys are stored as a one-way hash, so a lost key cannot be viewed again. Regenerate it instead.</p>
        </div>
    </div>
</x-app-layout>
