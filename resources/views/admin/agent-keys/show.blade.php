<x-app-layout>
    <div class="p-6 max-w-[1600px] mx-auto space-y-6">

        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white p-5 rounded-xl border border-slate-200 shadow-sm">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-lg bg-[#001f3f] text-emerald-400 flex items-center justify-center shadow-inner">
                    <i data-lucide="activity" class="w-5 h-5"></i>
                </div>
                <div>
                    <h1 class="text-xl font-bold text-slate-900 tracking-tight">{{ $key->name }}</h1>
                    <p class="text-xs text-slate-500 mt-0.5">
                        {{ $locationName }} · <span class="font-mono">{{ $key->maskedKey() }}</span> · created {{ $key->created_at->format('M j, Y') }}
                        @if ($key->revoked_at) · <span class="text-rose-700 font-semibold">revoked {{ $key->revoked_at->format('M j, Y g:i A') }}</span> @endif
                    </p>
                </div>
            </div>
            <a href="{{ route('admin.agent-keys.index') }}" class="px-3 py-2 text-xs font-semibold rounded-lg border border-slate-200 text-slate-600 bg-white hover:bg-slate-50">Back to keys</a>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 shadow-sm">
            <div class="px-5 py-3 border-b border-slate-100 flex items-center justify-between">
                <h2 class="text-sm font-bold text-slate-900">Recent requests</h2>
                <span class="text-[11px] text-slate-500">Latest {{ $activityLimit }}, newest first. Names and call content are never logged.</span>
            </div>
            @if ($logs->isEmpty())
                <p class="px-5 py-4 text-xs text-slate-500">This key has not been used yet.</p>
            @else
                <div class="p-3">
                    <x-data-table id="agentKeyActivity" min-width="900px" data-agent-activity>
                        <x-slot:head>
                            <tr>
                                <th class="px-4 py-3">When</th>
                                <th class="px-4 py-3">Request</th>
                                <th class="px-4 py-3">Call</th>
                                <th class="px-4 py-3">Result</th>
                                <th class="px-4 py-3 text-right">Status</th>
                                <th class="px-4 py-3 text-right">Time (ms)</th>
                                <th class="px-4 py-3">IP</th>
                            </tr>
                        </x-slot:head>
                        @foreach ($logs as $log)
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-3 text-slate-600 whitespace-nowrap" data-order="{{ $log->created_at->timestamp }}">{{ $log->created_at->format('M j, Y g:i:s A') }}</td>
                                <td class="px-4 py-3 font-mono text-[11px] text-slate-700 break-all">{{ $log->method }} {{ $log->path }}</td>
                                <td class="px-4 py-3 font-mono text-[11px] text-slate-600">{{ $log->call_sid ?? '—' }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $log->outcome ?? '—' }}</td>
                                <td class="px-4 py-3 text-right tabular-nums {{ $log->status >= 400 ? 'text-rose-700 font-semibold' : 'text-emerald-700' }}">{{ $log->status }}</td>
                                <td class="px-4 py-3 text-right tabular-nums">{{ number_format($log->duration_ms) }}</td>
                                <td class="px-4 py-3 text-slate-500">{{ $log->ip }}</td>
                            </tr>
                        @endforeach
                    </x-data-table>
                </div>
            @endif
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var table = document.querySelector('[data-agent-activity]');
            if (table) DDS.dataTable(table, { paging: true, pageLength: 50, order: [[0, 'desc']] });
        });
    </script>
</x-app-layout>
