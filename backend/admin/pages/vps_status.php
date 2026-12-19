<?php

declare(strict_types=1);

$backendVerFile = dirname(__DIR__, 2) . '/VERSION';
$backendVersion = is_file($backendVerFile) ? trim((string)file_get_contents($backendVerFile)) : '2.0.1';
?>
<div class="space-y-6">
    <!-- Header Card (Pure Light Mode) -->
    <div class="bg-white border border-slate-200/90 rounded-3xl p-6 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2 mb-2">
                <span class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-slate-100 border border-slate-200 text-slate-700 text-xs font-bold">
                    <span id="vps-status-dot" class="w-2 h-2 rounded-full bg-slate-400"></span>
                    <span id="vps-online-pill">CHECKING...</span>
                </span>
                <span class="px-2.5 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-[#00684A] text-xs font-bold font-mono">v<?= htmlspecialchars($backendVersion) ?></span>
                <span id="core-ver-pill" class="px-2.5 py-1 rounded-full bg-indigo-50 border border-indigo-200 text-indigo-700 text-xs font-bold font-mono">Core: —</span>
                <span id="ai-brain-pill" class="px-2.5 py-1 rounded-full bg-slate-100 border border-slate-200 text-slate-600 text-xs font-bold font-mono">AI Brain: —</span>
            </div>
            <h2 class="text-xl sm:text-2xl font-black text-slate-900 tracking-tight">Personal VPS &amp; Agent Status</h2>
            <p id="vps-subtitle" class="text-xs text-slate-500 mt-1">Polling /api/vps/status every 5s...</p>
        </div>
        <div class="flex items-center gap-2">
            <span id="vps-mode-pill" class="px-3 py-1.5 rounded-xl bg-slate-100 border border-slate-200 text-xs font-mono font-semibold text-slate-700">Mode: —</span>
            <button id="btn-vps-refresh" onclick="fetchVpsStatus(true, this)" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-[#00684A] hover:bg-emerald-800 text-white text-xs font-bold transition disabled:opacity-60">Refresh</button>
        </div>
    </div>

    <!-- KPI Grid: Agent + Power + CPU/RAM + Network -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white border border-slate-200/90 rounded-2xl p-4 shadow-xs">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">PonnoStack Agent</div>
            <div id="agent-status-val" class="mt-2 text-xl font-extrabold text-slate-900">—</div>
            <div class="mt-2 text-xs text-slate-500 space-y-1">
                <div class="flex justify-between"><span>Agent Version</span><strong id="agent-ver" class="text-slate-800 font-mono">—</strong></div>
                <div class="flex justify-between"><span>Core Version</span><strong id="core-ver-card" class="text-slate-800 font-mono">—</strong></div>
                <div class="flex justify-between"><span>AI Brain (Gemini)</span><strong id="ai-brain-card" class="text-slate-800 font-mono">—</strong></div>
                <div class="flex justify-between"><span>Uptime</span><strong id="agent-uptime" class="text-slate-800">—</strong></div>
            </div>
        </div>

        <div class="bg-white border border-slate-200/90 rounded-2xl p-4 shadow-xs">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Power &amp; Battery</div>
            <div id="pwr-bat" class="mt-2 text-xl font-extrabold text-slate-900">—%</div>
            <div class="mt-2 text-xs text-slate-500 space-y-1">
                <div class="flex justify-between"><span>AC Power</span><strong id="pwr-ac" class="text-slate-800">—</strong></div>
                <div class="flex justify-between"><span>Conservation</span><strong id="pwr-cons" class="text-slate-800">—</strong></div>
            </div>
        </div>

        <div class="bg-white border border-slate-200/90 rounded-2xl p-4 shadow-xs">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">CPU, RAM &amp; Temp</div>
            <div id="sys-cpu" class="mt-2 text-xl font-extrabold text-slate-900">—%</div>
            <div class="mt-2 text-xs text-slate-500 space-y-1">
                <div class="flex justify-between"><span>RAM</span><strong id="sys-ram" class="text-slate-800">—</strong></div>
                <div class="flex justify-between"><span>CPU Temp</span><strong id="sys-temp" class="text-slate-800">—</strong></div>
            </div>
        </div>

        <div class="bg-white border border-slate-200/90 rounded-2xl p-4 shadow-xs">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Network &amp; Lid</div>
            <div id="net-ssid" class="mt-2 text-lg font-extrabold text-slate-900 truncate">—</div>
            <div class="mt-2 text-xs text-slate-500 space-y-1">
                <div class="flex justify-between"><span>Latency</span><strong id="net-lat" class="text-slate-800">—</strong></div>
                <div class="flex justify-between"><span>Lid State</span><strong id="sys-lid" class="text-slate-800">—</strong></div>
            </div>
        </div>
    </div>

    <!-- Registered Core-VPS Services -->
    <div class="bg-white border border-slate-200/90 rounded-2xl shadow-xs overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
            <div>
                <h3 class="text-sm font-bold text-slate-900">Core-VPS Registered Services</h3>
                <p class="text-xs text-slate-500">Live services supervised by Core-VPS on laptop</p>
            </div>
            <span id="svc-count-pill" class="px-2.5 py-1 rounded-full bg-slate-100 text-xs font-mono font-semibold text-slate-700">0 / 0</span>
        </div>
        <div class="overflow-x-auto p-4">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="border-b border-slate-200 text-[10px] font-bold uppercase tracking-wider text-slate-400">
                        <th class="pb-2 pr-3">Service</th>
                        <th class="pb-2 px-3">App</th>
                        <th class="pb-2 px-3">Version</th>
                        <th class="pb-2 px-3">Status</th>
                        <th class="pb-2 px-3">Port</th>
                        <th class="pb-2 px-3">PID</th>
                        <th class="pb-2 pl-3">Health</th>
                    </tr>
                </thead>
                <tbody id="vps-services-tbody" class="divide-y divide-slate-100 text-slate-700">
                    <tr><td colspan="7" class="py-5 text-center text-slate-400">Waiting for heartbeat...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
const VPS_SPINNER = '<svg class="animate-spin h-3.5 w-3.5 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path></svg>';

function fmtSec(sec) {
    sec = Math.max(0, Math.floor(Number(sec || 0)));
    const h = Math.floor(sec / 3600), m = Math.floor((sec % 3600) / 60), s = sec % 60;
    return h > 0 ? `${h}h ${m}m` : (m > 0 ? `${m}m ${s}s` : `${s}s`);
}

function escHtml(v) {
    return String(v ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
}

async function fetchVpsStatus(manual = false, btn = null) {
    let origHtml = '';
    if (manual && btn) {
        origHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = `${VPS_SPINNER}<span>Loading...</span>`;
    }
    try {
        const res = await fetch('../api/vps/status', { cache: 'no-store' });
        const json = await res.json();
        if (!json || !json.success || !json.data) return;
        const d = json.data;
        const online = Boolean(d.is_online);

        document.getElementById('vps-status-dot').className = online ? 'w-2 h-2 rounded-full bg-[#00684A] animate-pulse' : 'w-2 h-2 rounded-full bg-rose-500';
        document.getElementById('vps-online-pill').textContent = online ? `${d.vps_status || 'ONLINE'}` : 'OFFLINE';
        document.getElementById('vps-mode-pill').textContent = `Mode: ${d.vps_mode || '—'}`;
        document.getElementById('vps-subtitle').textContent = d.last_heartbeat
            ? `Last heartbeat: ${d.last_heartbeat} (${d.heartbeat_age_sec ?? '—'}s ago)`
            : 'No heartbeat recorded yet';

        const ag = d.agent || {};
        const ai = ag.ai_status || {};
        const aiConnected = Boolean(ai.gemini_connected);
        const aiModel = ai.ai_model || 'gemini-2.5-flash';
        const aiPill = document.getElementById('ai-brain-pill');
        const aiCard = document.getElementById('ai-brain-card');
        if (ai.gemini_connected === true) {
            aiPill.textContent = `AI Brain: CONNECTED (${aiModel})`;
            aiPill.className = 'px-2.5 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-[#00684A] text-xs font-bold font-mono';
            aiCard.textContent = `CONNECTED (${aiModel})`;
            aiCard.className = 'text-[#00684A] font-mono';
        } else if (ai.last_ai_error) {
            aiPill.textContent = `AI Brain: ERROR (${aiModel})`;
            aiPill.className = 'px-2.5 py-1 rounded-full bg-rose-50 border border-rose-200 text-rose-700 text-xs font-bold font-mono';
            aiCard.textContent = `ERROR (${aiModel})`;
            aiCard.className = 'text-rose-700 font-mono';
        } else {
            aiPill.textContent = `AI Brain: STANDBY`;
            aiPill.className = 'px-2.5 py-1 rounded-full bg-slate-100 border border-slate-200 text-slate-600 text-xs font-bold font-mono';
            aiCard.textContent = aiModel;
            aiCard.className = 'text-slate-800 font-mono';
        }

        const core = d.core_vps || {};
        const coreVer = core.version || null;
        document.getElementById('core-ver-pill').textContent = coreVer ? `Core: v${coreVer}` : 'Core: —';
        document.getElementById('core-ver-card').textContent = coreVer ? `v${coreVer}` : '—';

        document.getElementById('agent-status-val').textContent = d.agent_status || 'OFFLINE';
        document.getElementById('agent-ver').textContent = d.agent_version ? `v${d.agent_version}` : '—';
        document.getElementById('agent-uptime').textContent = ag.uptime_seconds != null ? fmtSec(ag.uptime_seconds) : '—';

        const p = core.power || {};
        const h = core.system_health || {};
        document.getElementById('pwr-bat').textContent = p.battery_percent != null ? `${p.battery_percent}%` : '—%';
        document.getElementById('pwr-ac').textContent = p.ac_online === true ? 'Online' : (p.ac_online === false ? 'Battery' : '—');
        document.getElementById('pwr-cons').textContent = p.conservation_mode === true ? 'ON' : (p.conservation_mode === false ? 'OFF' : '—');

        document.getElementById('sys-cpu').textContent = h.cpu_percent != null ? `${Number(h.cpu_percent).toFixed(0)}%` : '—%';
        document.getElementById('sys-ram').textContent = h.ram_percent != null ? `${Number(h.ram_percent).toFixed(0)}%` : '—';
        document.getElementById('sys-temp').textContent = h.cpu_temp_c != null ? `${Number(h.cpu_temp_c).toFixed(0)}°C` : 'N/A';

        document.getElementById('net-ssid').textContent = h.wifi_ssid || '—';
        document.getElementById('net-lat').textContent = h.net_latency_ms != null ? `${Number(h.net_latency_ms).toFixed(0)} ms` : '—';
        document.getElementById('sys-lid').textContent = core.lid_state || p.lid_state || '—';

        const svcsWrap = core.services || {};
        const svcs = Array.isArray(svcsWrap.services) ? svcsWrap.services : [];
        document.getElementById('svc-count-pill').textContent = `${svcsWrap.running_count || 0} / ${svcsWrap.enabled_count || 0} active`;
        const tbody = document.getElementById('vps-services-tbody');
        if (!svcs.length) {
            tbody.innerHTML = '<tr><td colspan="7" class="py-5 text-center text-slate-400">No services reported yet.</td></tr>';
        } else {
            tbody.innerHTML = svcs.map(s => {
                const st = s.runtime_status || s.status || 'STOPPED';
                const badge = st === 'RUNNING'
                    ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                    : 'bg-slate-100 text-slate-600 border-slate-200';
                const verHtml = s.version
                    ? `<span class="px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 font-mono text-[11px] font-bold">v${escHtml(s.version)}</span>`
                    : '—';
                return `<tr>
                    <td class="py-2.5 pr-3 font-semibold text-slate-900">${escHtml(s.display_name || s.service_id)}</td>
                    <td class="py-2.5 px-3">${escHtml(s.owner_app || '—')}</td>
                    <td class="py-2.5 px-3">${verHtml}</td>
                    <td class="py-2.5 px-3"><span class="px-2 py-0.5 rounded-full border text-[11px] font-semibold ${badge}">${escHtml(st)}</span></td>
                    <td class="py-2.5 px-3 font-mono">${s.local_port || '—'}</td>
                    <td class="py-2.5 px-3 font-mono">${s.pid || '—'}</td>
                    <td class="py-2.5 pl-3">${s.health_ok ? 'OK' : '—'}</td>
                </tr>`;
            }).join('');
        }
    } catch (e) {
        console.error(e);
    } finally {
        if (manual && btn) {
            btn.disabled = false;
            btn.innerHTML = origHtml || 'Refresh';
        }
    }
}

fetchVpsStatus(false);
setInterval(() => fetchVpsStatus(false), 5000);
</script>
