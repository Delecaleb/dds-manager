<x-marketing-layout>
    <x-slot:title>SMS Report</x-slot:title>
    <x-slot:subtitle>Sent &amp; received messages from OpenDental — live query, no sync required</x-slot:subtitle>

    <div class="p-4 sm:p-6 space-y-5 max-w-[1500px]">

        {{-- Filters --}}
        <div class="bg-white border border-slate-200 rounded-xl p-4 flex flex-wrap gap-3 items-end">
            <div class="flex flex-col gap-1">
                <label class="text-[11px] font-semibold text-slate-500 uppercase tracking-wide">Location</label>
                <x-location-picker id="smsLocations" />
            </div>

            <div class="flex flex-col gap-1">
                <label class="text-[11px] font-semibold text-slate-500 uppercase tracking-wide">Date range</label>
                <x-daterange-picker id="smsDateRange" on-apply="smsOnDateApply" />
            </div>

            <button id="smsFetchBtn"
                class="inline-flex items-center gap-2 px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold rounded-lg transition-colors">
                <i data-lucide="refresh-cw" class="w-4 h-4"></i>
                Fetch
            </button>

            <div id="smsLoadingIndicator" class="hidden text-sm text-slate-500 flex items-center gap-2">
                <svg class="animate-spin w-4 h-4 text-emerald-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path>
                </svg>
                Querying OpenDental…
            </div>
        </div>

        {{-- Error banner --}}
        <div id="smsErrorBanner" class="hidden bg-amber-50 border border-amber-200 rounded-xl p-4 text-sm text-amber-800 space-y-1">
            <p class="font-semibold">Some offices could not be reached:</p>
            <ul id="smsErrorList" class="list-disc list-inside space-y-0.5"></ul>
        </div>

        {{-- Tabs: declarative DDS.tabs.panels (auto-inits on DOMContentLoaded via ui.js) --}}
        <div>
            {{-- Tab nav bar --}}
            <div class="flex border-b border-slate-200 gap-0 mb-0" data-dds-panels="sms">
                <button class="dds-tab px-5 py-2.5 text-sm font-medium" data-dds-panel-tab="sent">
                    <i data-lucide="send" class="inline w-4 h-4 mr-1.5 -mt-0.5"></i>
                    Sent
                    <span id="smsSentCount" class="ml-1.5 text-xs bg-slate-100 text-slate-500 rounded-full px-2 py-0.5 hidden"></span>
                </button>
                <button class="dds-tab px-5 py-2.5 text-sm font-medium" data-dds-panel-tab="received">
                    <i data-lucide="inbox" class="inline w-4 h-4 mr-1.5 -mt-0.5"></i>
                    Received
                    <span id="smsReceivedCount" class="ml-1.5 text-xs bg-slate-100 text-slate-500 rounded-full px-2 py-0.5 hidden"></span>
                </button>
            </div>

            {{-- Sent panel --}}
            <div class="bg-white border border-slate-200 rounded-b-xl rounded-tr-xl"
                 data-dds-panel-for="sms" data-dds-panel="sent">
                <x-data-table id="smsSentTable" min-width="900px">
                    <x-slot:head>
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-slate-500 uppercase tracking-wide">Date &amp; Time</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-slate-500 uppercase tracking-wide">Office</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-slate-500 uppercase tracking-wide">Clinic</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-slate-500 uppercase tracking-wide">Mobile</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-slate-500 uppercase tracking-wide">Type</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-slate-500 uppercase tracking-wide">Status</th>
                            <th class="px-4 py-3 text-right text-xs font-semibold text-slate-500 uppercase tracking-wide">Parts</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-slate-500 uppercase tracking-wide">Message</th>
                        </tr>
                    </x-slot:head>
                    {{-- Rows injected by JS --}}
                </x-data-table>
                <p id="smsSentEmpty" class="hidden py-10 text-center text-sm text-slate-400">No sent messages found for this period.</p>
            </div>

            {{-- Received panel --}}
            <div class="bg-white border border-slate-200 rounded-b-xl rounded-tr-xl"
                 data-dds-panel-for="sms" data-dds-panel="received" hidden>
                <x-data-table id="smsReceivedTable" min-width="700px">
                    <x-slot:head>
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-slate-500 uppercase tracking-wide">Date &amp; Time</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-slate-500 uppercase tracking-wide">Office</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-slate-500 uppercase tracking-wide">Clinic</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-slate-500 uppercase tracking-wide">Mobile</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-slate-500 uppercase tracking-wide">Message</th>
                        </tr>
                    </x-slot:head>
                    {{-- Rows injected by JS --}}
                </x-data-table>
                <p id="smsReceivedEmpty" class="hidden py-10 text-center text-sm text-slate-400">No received messages found for this period.</p>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
    // Named global for the daterange-picker on-apply callback (see on-apply="smsOnDateApply").
    function smsOnDateApply(start, end) {
        smsReport.fetch();
    }

    var smsReport = (function () {
        var sentDt = null, receivedDt = null;

        var $btn       = document.getElementById('smsFetchBtn');
        var $loading   = document.getElementById('smsLoadingIndicator');
        var $errBanner = document.getElementById('smsErrorBanner');
        var $errList   = document.getElementById('smsErrorList');
        var $sentEmpty = document.getElementById('smsSentEmpty');
        var $recvEmpty = document.getElementById('smsReceivedEmpty');
        var $sentCount = document.getElementById('smsSentCount');
        var $recvCount = document.getElementById('smsReceivedCount');

        function getParams() {
            var range = (window.DDS && DDS.date) ? DDS.date.getRange() : { start: '', end: '' };
            var keys  = (window.DDS && DDS.getLocations) ? DDS.getLocations('smsLocations') : [];
            return {
                locations : keys.join(','),
                start     : range.start || '',
                end       : range.end   || '',
            };
        }

        function statusBadge(status) {
            var colours = {
                'DeliveryConf'   : 'bg-emerald-100 text-emerald-700',
                'Pending'        : 'bg-amber-100 text-amber-700',
                'FailWithCharge' : 'bg-red-100 text-red-700',
                'FailNoCharge'   : 'bg-red-100 text-red-700',
                'DeliveryUnconf' : 'bg-slate-100 text-slate-600',
                'None'           : 'bg-slate-100 text-slate-500',
            };
            var cls = colours[status] || 'bg-slate-100 text-slate-500';
            return '<span class="inline-block px-2 py-0.5 text-xs font-medium rounded-full ' + cls + '">' + (status || '—') + '</span>';
        }

        function typeBadge(type) {
            return '<span class="inline-block px-2 py-0.5 text-xs font-medium rounded-full bg-blue-50 text-blue-700">' + (type || '—') + '</span>';
        }

        function truncate(text, max) {
            if (!text) return '—';
            return text.length > max
                ? '<span title="' + text.replace(/"/g, '&quot;') + '">' + text.substring(0, max) + '…</span>'
                : text;
        }

        function buildSentRows(rows) {
            return rows.map(function (r) {
                return [
                    r.date,
                    r.office || '—',
                    r.clinic || '—',
                    r.mobile || '—',
                    typeBadge(r.type),
                    statusBadge(r.status),
                    r.parts ?? 1,
                    truncate(r.message, 80),
                ];
            });
        }

        function buildReceivedRows(rows) {
            return rows.map(function (r) {
                return [
                    r.date,
                    r.office || '—',
                    r.clinic || '—',
                    r.mobile || '—',
                    truncate(r.message, 100),
                ];
            });
        }

        function initOrReload(tableId, dtRef, rows, buildFn, $empty, $count) {
            var el = document.getElementById(tableId);
            if (!el) return dtRef;

            var tbody = el.querySelector('tbody');
            if (!tbody) return dtRef;

            if (dtRef) { try { dtRef.destroy(); } catch(e){} }
            tbody.innerHTML = '';

            if (rows.length === 0) {
                $empty && ($empty.style.display = '');
                el.style.display = 'none';
                if ($count) { $count.textContent = '0'; $count.classList.remove('hidden'); }
                return null;
            }

            $empty && ($empty.style.display = 'none');
            el.style.display = '';

            var built = buildFn(rows);
            built.forEach(function (cells) {
                var tr = document.createElement('tr');
                tr.className = 'hover:bg-slate-50 border-b border-slate-100';
                cells.forEach(function (cell) {
                    var td = document.createElement('td');
                    td.className = 'px-4 py-2.5 text-[13px] text-slate-700';
                    td.innerHTML = cell === null || cell === undefined ? '—' : String(cell);
                    tr.appendChild(td);
                });
                tbody.appendChild(tr);
            });

            if ($count) { $count.textContent = rows.length.toLocaleString(); $count.classList.remove('hidden'); }

            return DDS.dataTable(el, { destroy: true, pageLength: 25, order: [[0, 'desc']] });
        }

        function showErrors(errors) {
            if (!errors || errors.length === 0) {
                $errBanner.classList.add('hidden');
                return;
            }
            $errList.innerHTML = errors.map(function (e) {
                return '<li>' + e + '</li>';
            }).join('');
            $errBanner.classList.remove('hidden');
        }

        function doFetch() {
            var params = getParams();
            if (!params.start || !params.end) return;

            $btn.disabled = true;
            $loading.classList.remove('hidden');
            $errBanner.classList.add('hidden');

            var qs = new URLSearchParams(params).toString();
            var sentUrl     = '{{ route("marketing.sms-report.sent") }}?' + qs;
            var receivedUrl = '{{ route("marketing.sms-report.received") }}?' + qs;

            Promise.all([
                window.fetch(sentUrl,     { headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(function(r){ return r.json(); }),
                window.fetch(receivedUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(function(r){ return r.json(); }),
            ]).then(function (results) {
                var sentResult = results[0];
                var recvResult = results[1];

                sentDt     = initOrReload('smsSentTable',     sentDt,     sentResult.data || [], buildSentRows,     $sentEmpty, $sentCount);
                receivedDt = initOrReload('smsReceivedTable', receivedDt, recvResult.data || [], buildReceivedRows, $recvEmpty, $recvCount);

                // Adjust columns on the hidden received table so it renders correctly when shown.
                if (receivedDt) {
                    document.querySelector('[data-dds-panel="received"]').addEventListener('dds:panel-shown', function handler() {
                        receivedDt && receivedDt.columns.adjust();
                        this.removeEventListener('dds:panel-shown', handler);
                    });
                }

                showErrors([].concat(sentResult.errors || [], recvResult.errors || []));
            }).catch(function (err) {
                showErrors(['Request failed: ' + err.message]);
            }).finally(function () {
                $btn.disabled = false;
                $loading.classList.add('hidden');
            });
        }

        $btn.addEventListener('click', doFetch);
        if (window.DDS && DDS.onLocations) DDS.onLocations('smsLocations', doFetch);

        // Auto-fetch on page load once the DOM is ready.
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', doFetch);
        } else {
            doFetch();
        }

        return { fetch: doFetch };
    })();
    </script>
    @endpush
</x-marketing-layout>
