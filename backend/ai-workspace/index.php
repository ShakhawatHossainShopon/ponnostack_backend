<?php

declare(strict_types=1);

$backendRoot = dirname(__DIR__);
require_once $backendRoot . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register();

$envPath = file_exists($backendRoot . '/.env') ? $backendRoot . '/.env' : dirname($backendRoot) . '/.env';
\App\Core\Env::load($envPath);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['admin_user'])) {
    header('Location: ../admin/login.php');
    exit;
}

try {
    \App\Core\Migration::run();
} catch (\Throwable $e) {
}

$versionFile = $backendRoot . '/VERSION';
$appVersion = file_exists($versionFile) ? trim((string)file_get_contents($versionFile)) : '2.1.0';
$apiBase = '../api';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>PonnoStack AI Workspace — Lead Dept & Agents (v<?= htmlspecialchars($appVersion) ?>)</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <script src="https://unpkg.com/lucide@latest"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <style>
    body { font-family: 'Inter', system-ui, -apple-system, sans-serif; background: #f8fafc; color: #0f172a; }
    .nav-item.active { background: #ecfdf5; color: #065f46; border-color: #a7f3d0; font-weight: 700; }
    .tab-pane { display: none; }
    .tab-pane.active { display: block; }
    .spinner { animation: spin 0.8s linear infinite; }
    @keyframes spin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }
  </style>
</head>
<body class="min-h-screen flex bg-slate-50 text-slate-900">

<!-- Sidebar (Pure Light Mode) -->
<aside class="w-64 bg-white border-r border-slate-200 flex flex-col justify-between shrink-0 sticky top-0 h-screen">
  <div>
    <div class="h-16 px-5 flex items-center justify-between border-b border-slate-100">
      <div class="flex items-center space-x-2.5">
        <div class="w-9 h-9 rounded-xl bg-emerald-700 text-white flex items-center justify-center font-extrabold shadow-sm">
          <i data-lucide="bot" class="w-5 h-5"></i>
        </div>
        <div>
          <div class="text-sm font-extrabold text-slate-900 leading-tight">AI Workspace</div>
          <span class="text-[10px] font-bold text-emerald-700 uppercase tracking-wider">v<?= htmlspecialchars($appVersion) ?> · Light Mode</span>
        </div>
      </div>
    </div>

    <div class="p-3 space-y-1">
      <div class="px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Workspace</div>
      <button onclick="switchTab('overview')" id="nav-overview" class="nav-item active w-full flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-xs border border-transparent hover:bg-slate-50 text-left">
        <i data-lucide="layout-dashboard" class="w-4 h-4"></i> Overview
      </button>
      <button onclick="switchTab('vps')" id="nav-vps" class="nav-item w-full flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-xs border border-transparent hover:bg-slate-50 text-left">
        <i data-lucide="cpu" class="w-4 h-4"></i> VPS & AI Brain
      </button>

      <div class="px-3 pt-4 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Dept 1 · Lead Dept</div>
      <button onclick="switchTab('playbook')" id="nav-playbook" class="nav-item w-full flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-xs border border-transparent hover:bg-slate-50 text-left">
        <i data-lucide="sparkles" class="w-4 h-4"></i> AI Lead Hunter
      </button>
      <button onclick="switchTab('templates')" id="nav-templates" class="nav-item w-full flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-xs border border-transparent hover:bg-slate-50 text-left">
        <i data-lucide="message-square-text" class="w-4 h-4"></i> Outreach Templates
      </button>
      <button onclick="switchTab('keywords')" id="nav-keywords" class="nav-item w-full flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-xs border border-transparent hover:bg-slate-50 text-left">
        <i data-lucide="key-round" class="w-4 h-4"></i> Keywords & AI Research
      </button>
      <button onclick="switchTab('get_fb')" id="nav-get_fb" class="nav-item w-full flex items-center justify-between px-3 py-2.5 rounded-xl text-xs border border-transparent hover:bg-slate-50 text-left">
        <span class="flex items-center gap-2.5"><i data-lucide="inbox" class="w-4 h-4"></i> Get FB Profile</span>
        <span id="badge-staged" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">0</span>
      </button>
      <button onclick="switchTab('quickly')" id="nav-quickly" class="nav-item w-full flex items-center justify-between px-3 py-2.5 rounded-xl text-xs border border-transparent hover:bg-slate-50 text-left">
        <span class="flex items-center gap-2.5"><i data-lucide="send" class="w-4 h-4"></i> QuicklyTool</span>
        <span id="badge-pending" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">0</span>
      </button>
      <button onclick="switchTab('analytics')" id="nav-analytics" class="nav-item w-full flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-xs border border-transparent hover:bg-slate-50 text-left">
        <i data-lucide="bar-chart-3" class="w-4 h-4"></i> Analytics
      </button>

      <div class="px-3 pt-4 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Dept 2 · Social Dept</div>
      <button onclick="switchTab('social')" id="nav-social" class="nav-item w-full flex items-center justify-between px-3 py-2.5 rounded-xl text-xs border border-transparent hover:bg-slate-50 text-left">
        <span class="flex items-center gap-2.5"><i data-lucide="calendar-clock" class="w-4 h-4"></i> FB Auto-Poster</span>
        <span id="badge-social-sched" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-100 text-indigo-800">0</span>
      </button>
    </div>
  </div>

  <div class="p-3 border-t border-slate-100">
    <a href="../admin/index.php?page=dashboard" class="w-full flex items-center justify-center gap-2 px-3 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold transition">
      <i data-lucide="arrow-left" class="w-4 h-4"></i> Back to Admin
    </a>
  </div>
</aside>

<!-- Main Content -->
<main class="flex-1 p-6 max-w-7xl mx-auto w-full overflow-y-auto">
  <!-- Toast Container -->
  <div id="toast-box" class="fixed top-4 right-4 z-50 space-y-2"></div>

  <!-- Live Top Sync Bar -->
  <div class="mb-5 flex flex-wrap items-center justify-between gap-3 bg-white px-4 py-2.5 rounded-2xl border border-slate-200 shadow-xs text-xs">
    <div class="flex items-center gap-2.5">
      <span id="global-sync-spinner" class="w-3.5 h-3.5 border-2 border-emerald-600 border-t-transparent rounded-full spinner"></span>
      <span id="global-sync-text" class="font-semibold text-slate-600">Syncing live status...</span>
    </div>
    <div class="flex flex-wrap items-center gap-3">
      <span id="daily-can-gen-pill" class="px-3 py-1 rounded-full font-extrabold bg-emerald-50 text-emerald-800 border border-emerald-200">
        🟢 Can Generate Today (0 / 50)
      </span>
      <span id="cycle-reset-text" class="text-slate-500 font-medium">Resets daily at 3:00 AM BDT</span>
      <button onclick="manualRefresh(this)" class="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold cursor-pointer">
        <i data-lucide="refresh-cw" class="w-3 h-3"></i> Refresh
      </button>
    </div>
  </div>

  <!-- TAB: OVERVIEW -->
  <section id="tab-overview" class="tab-pane active space-y-5">
    <div class="flex items-center justify-between">
      <div>
        <h1 class="text-xl font-extrabold text-slate-900">AI Workspace Overview</h1>
        <p class="text-xs text-slate-500">Daily 50-Lead BDT Cycle (Resets 3:00 AM BDT) · End-to-End F-Commerce Outreach</p>
      </div>
      <button onclick="switchTab('playbook')" class="px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold shadow-sm cursor-pointer">
        + Start AI Lead Hunt
      </button>
    </div>

    <!-- Daily 4-Step End-to-End Flow -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
      <button onclick="switchTab('playbook')" class="text-left bg-white p-4 rounded-2xl border border-emerald-200 hover:border-emerald-400 shadow-xs transition cursor-pointer">
        <div class="text-[10px] font-extrabold uppercase tracking-wider text-emerald-700">Step 1 · Fetch (50/Day)</div>
        <div class="text-sm font-extrabold text-slate-900 mt-1">AI Lead Hunter</div>
        <div id="flow-step1" class="text-xs text-slate-500 mt-1">0 / 50 fetched today</div>
      </button>
      <button onclick="switchTab('get_fb')" class="text-left bg-white p-4 rounded-2xl border border-amber-200 hover:border-amber-400 shadow-xs transition cursor-pointer">
        <div class="text-[10px] font-extrabold uppercase tracking-wider text-amber-700">Step 2 · Review & Import</div>
        <div class="text-sm font-extrabold text-slate-900 mt-1">Get FB Profile</div>
        <div id="flow-step2" class="text-xs text-slate-500 mt-1">0 staged · 0 pending</div>
      </button>
      <button onclick="switchTab('quickly')" class="text-left bg-white p-4 rounded-2xl border border-blue-200 hover:border-blue-400 shadow-xs transition cursor-pointer">
        <div class="text-[10px] font-extrabold uppercase tracking-wider text-blue-700">Step 3 · Outreach</div>
        <div class="text-sm font-extrabold text-slate-900 mt-1">QuicklyTool Messenger</div>
        <div id="flow-step3" class="text-xs text-slate-500 mt-1">0 sent today</div>
      </button>
      <button onclick="switchTab('analytics')" class="text-left bg-white p-4 rounded-2xl border border-indigo-200 hover:border-indigo-400 shadow-xs transition cursor-pointer">
        <div class="text-[10px] font-extrabold uppercase tracking-wider text-indigo-700">Step 4 · Goal & Track</div>
        <div class="text-sm font-extrabold text-slate-900 mt-1">Analytics</div>
        <div id="flow-step4" class="text-xs text-slate-500 mt-1">0 replied / interested</div>
      </button>
    </div>

    <div id="overview-kpis" class="grid grid-cols-2 md:grid-cols-5 gap-4">
      <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs"><div class="text-xs text-slate-500">Staged (Review)</div><div id="ov-staged" class="text-2xl font-extrabold text-amber-600 mt-1"><span class="inline-block h-7 w-10 bg-slate-200 rounded animate-pulse"></span></div></div>
      <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs"><div class="text-xs text-slate-500">Pending Queue</div><div id="ov-pending" class="text-2xl font-extrabold text-emerald-700 mt-1"><span class="inline-block h-7 w-10 bg-slate-200 rounded animate-pulse"></span></div></div>
      <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs"><div class="text-xs text-slate-500">Sent Today</div><div id="ov-today" class="text-2xl font-extrabold text-blue-600 mt-1"><span class="inline-block h-7 w-10 bg-slate-200 rounded animate-pulse"></span></div></div>
      <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs"><div class="text-xs text-slate-500">Replied / Interested</div><div id="ov-replied" class="text-2xl font-extrabold text-indigo-600 mt-1"><span class="inline-block h-7 w-10 bg-slate-200 rounded animate-pulse"></span></div></div>
      <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs"><div class="text-xs text-slate-500">Agent Status</div><div id="ov-agent" class="text-sm font-extrabold text-slate-700 mt-2"><span class="inline-block h-5 w-24 bg-slate-200 rounded animate-pulse"></span></div></div>
    </div>
  </section>

  <!-- TAB: VPS & AI BRAIN -->
  <section id="tab-vps" class="tab-pane space-y-5">
    <h1 class="text-xl font-extrabold text-slate-900">VPS & Gemini AI Brain</h1>
    <div id="vps-card" class="bg-white p-6 rounded-2xl border border-slate-200 shadow-xs space-y-4">
      <div class="animate-pulse space-y-3">
        <div class="h-4 bg-slate-200 rounded w-1/3"></div>
        <div class="h-4 bg-slate-200 rounded w-1/2"></div>
      </div>
    </div>
  </section>

  <!-- TAB: PLAYBOOK & AI HUNT -->
  <section id="tab-playbook" class="tab-pane space-y-6">
    <div>
      <h1 class="text-xl font-extrabold text-slate-900">Playbook & AI Lead Generator</h1>
      <p class="text-xs text-slate-500">Section 1: Outreach Templates · Section 2: 5-Keyword AI Lead Hunter (BD Facebook Pages with NO Website)</p>
    </div>

    <!-- Daily 3AM BDT Cycle Lock Banner -->
    <div id="hunter-cycle-banner" class="hidden px-4 py-3 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 text-xs flex flex-wrap items-center justify-between gap-2">
      <span class="font-bold">🔒 Daily 50-Lead Quota Reached! Locked for today's BDT cycle.</span>
      <span id="hunter-unlock-time" class="font-semibold">Unlocks after 3:00 AM BDT</span>
    </div>

    <!-- SECTION 2: AI GENERATE LEADS -->
    <div class="bg-white p-6 rounded-2xl border border-emerald-200 shadow-xs space-y-5">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 class="text-base font-extrabold text-slate-900 flex items-center gap-2">
            <span class="w-2.5 h-2.5 rounded-full bg-emerald-500"></span>
            AI Generate Leads (FB Page + No Website Hunter)
          </h2>
          <p class="text-xs text-slate-500">Hunts across Meta Ad Library, Facebook Search & Google Maps (filtering out businesses that already have websites)</p>
        </div>
        <button type="button" onclick="shuffleKeywords(this)" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold">
          <i data-lucide="shuffle" class="w-3.5 h-3.5"></i> Shuffle / Load Saved Keywords
        </button>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
        <div><label class="text-[11px] font-bold text-slate-500">Keyword 1</label><input id="kw-1" type="text" value="ক্যাশ অন ডেলিভারি" class="mt-1 w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-emerald-500 outline-none"></div>
        <div><label class="text-[11px] font-bold text-slate-500">Keyword 2</label><input id="kw-2" type="text" value="পাঞ্জাবি কালেকশন" class="mt-1 w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-emerald-500 outline-none"></div>
        <div><label class="text-[11px] font-bold text-slate-500">Keyword 3</label><input id="kw-3" type="text" value="থ্রি পিস কালেকশন" class="mt-1 w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-emerald-500 outline-none"></div>
        <div><label class="text-[11px] font-bold text-slate-500">Keyword 4</label><input id="kw-4" type="text" value="স্কিনকেয়ার প্রোডাক্টস" class="mt-1 w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-emerald-500 outline-none"></div>
        <div><label class="text-[11px] font-bold text-slate-500">Keyword 5</label><input id="kw-5" type="text" value="অর্গানিক ফুড বিডি" class="mt-1 w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-emerald-500 outline-none"></div>
      </div>

      <div class="flex flex-wrap items-end justify-between gap-4 pt-1">
        <div class="flex flex-wrap items-center gap-4">
          <div>
            <label class="block text-[11px] font-bold text-slate-500 mb-1">Sources</label>
            <div class="flex items-center gap-3 text-xs font-medium">
              <label class="inline-flex items-center gap-1.5"><input type="checkbox" id="src-meta" checked class="accent-emerald-700"> Meta Ads</label>
              <label class="inline-flex items-center gap-1.5"><input type="checkbox" id="src-fb" checked class="accent-emerald-700"> FB Search</label>
              <label class="inline-flex items-center gap-1.5"><input type="checkbox" id="src-maps" checked class="accent-emerald-700"> Google Maps</label>
            </div>
          </div>
          <div>
            <label class="block text-[11px] font-bold text-slate-500 mb-1">Lead Limit</label>
            <input id="hunt-limit" type="number" min="5" max="100" value="20" oninput="pollHuntStatus()" class="w-24 px-3 py-2 rounded-xl border border-slate-200 text-xs font-bold outline-none">
          </div>
        </div>

        <div class="flex items-center gap-2">
          <button id="btn-start-hunt" onclick="startHunt(this)" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold shadow-sm cursor-pointer">
            <i data-lucide="play" class="w-4 h-4"></i> Generate Leads with AI Agent
          </button>
          <button id="btn-stop-hunt" onclick="stopHunt(this)" class="hidden inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-sm cursor-pointer">
            <i data-lucide="square" class="w-3.5 h-3.5"></i> Stop Hunt & Clear
          </button>
        </div>
      </div>

      <!-- LIVE AGENT HUNT STATUS & TIMELINE -->
      <div id="hunt-status-panel" class="bg-slate-50 border border-slate-200 rounded-2xl p-4 space-y-3">
        <!-- Interactive 5-Step Pipeline Stepper -->
        <div class="grid grid-cols-5 gap-2 text-center text-[10px] font-bold">
          <div id="step-pill-1" class="px-2 py-1.5 rounded-xl bg-white border border-slate-200 text-slate-400">1. Queued</div>
          <div id="step-pill-2" class="px-2 py-1.5 rounded-xl bg-white border border-slate-200 text-slate-400">2. Hunting</div>
          <div id="step-pill-3" class="px-2 py-1.5 rounded-xl bg-white border border-slate-200 text-slate-400">3. Verifying</div>
          <div id="step-pill-4" class="px-2 py-1.5 rounded-xl bg-white border border-slate-200 text-slate-400">4. Staging</div>
          <div id="step-pill-5" class="px-2 py-1.5 rounded-xl bg-white border border-slate-200 text-slate-400">5. Done</div>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div class="flex items-center gap-2">
            <span id="hunt-spinner" class="hidden w-3.5 h-3.5 border-2 border-emerald-600 border-t-transparent rounded-full spinner"></span>
            <span id="hunt-state-pill" class="px-2.5 py-1 rounded-full text-[11px] font-extrabold bg-slate-200 text-slate-700">IDLE</span>
            <span id="hunt-step-text" class="text-xs font-semibold text-slate-700">Ready to start</span>
          </div>
          <div class="text-xs text-slate-500 flex flex-wrap items-center gap-2">
            <span>Found <strong id="hunt-found" class="text-emerald-700">0</strong> / <span id="hunt-target">20</span></span>
            <span>· Has Website: <strong id="hunt-skip-web" class="text-amber-700">0</strong></span>
            <span>· Invalid: <strong id="hunt-skip-inv" class="text-slate-600">0</strong></span>
            <span class="px-2 py-0.5 rounded-lg bg-white border border-slate-200 font-bold text-slate-700" id="hunt-elapsed">⏱️ Passed: 0s</span>
            <span class="px-2 py-0.5 rounded-lg bg-white border border-slate-200 font-bold text-emerald-700" id="hunt-eta">⏳ Est: ~5m for 20</span>
          </div>
        </div>
        <div class="w-full bg-slate-200 rounded-full h-2 overflow-hidden">
          <div id="hunt-progress-bar" class="bg-emerald-600 h-2 transition-all duration-300" style="width: 0%"></div>
        </div>
        <div id="hunt-timeline" class="max-h-48 overflow-y-auto space-y-1.5 text-xs text-slate-600">
          <div class="text-slate-400 italic">No timeline events yet.</div>
        </div>
      </div>
    </div>
  </section>

  <!-- TAB: OUTREACH TEMPLATES -->
  <section id="tab-templates" class="tab-pane space-y-5">
    <div>
      <h1 class="text-xl font-extrabold text-slate-900">Locked Outreach Templates</h1>
      <p class="text-xs text-slate-500">1-Click Copy Bengali Facebook Comment, Messenger DM & Group Post templates</p>
    </div>

    <div class="space-y-3">
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
          <div class="flex items-center justify-between mb-2">
            <span class="text-xs font-bold text-slate-800">ফেসবুক কমেন্ট (ভার্সন ১ — লিংক ছাড়া)</span>
            <button onclick="copyTpl('tpl-c1')" class="px-3 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-xs font-semibold">কপি</button>
          </div>
          <pre id="tpl-c1" class="whitespace-pre-wrap text-xs text-slate-600 font-sans bg-slate-50 p-3 rounded-xl border border-slate-100">ওয়েবসাইটের সাথে অর্ডার ম্যানেজমেন্ট ও স্টক ম্যানেজমেন্টসহ সবকিছু মাসে মাত্র ২০০ টাকায় পেতে চাইলে ইনবক্সে যোগাযোগ করুন।</pre>
        </div>

        <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
          <div class="flex items-center justify-between mb-2">
            <span class="text-xs font-bold text-slate-800">ফেসবুক কমেন্ট (ভার্সন ২ — লিংকসহ)</span>
            <button onclick="copyTpl('tpl-c2')" class="px-3 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-xs font-semibold">কপি</button>
          </div>
          <pre id="tpl-c2" class="whitespace-pre-wrap text-xs text-slate-600 font-sans bg-slate-50 p-3 rounded-xl border border-slate-100">ওয়েবসাইটের সাথে অর্ডার ম্যানেজমেন্ট ও স্টক ম্যানেজমেন্টসহ সবকিছু মাসে মাত্র ২০০ টাকায় পেতে চাইলে ইনবক্সে যোগাযোগ করুন।

👉 https://ponnostack.shop</pre>
        </div>

        <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
          <div class="flex items-center justify-between mb-2">
            <span class="text-xs font-bold text-slate-800">মেসেঞ্জার ডিএম (ভার্সন ১ — লিংক ছাড়া)</span>
            <button onclick="copyTpl('tpl-dm1')" class="px-3 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-xs font-semibold">কপি</button>
          </div>
          <pre id="tpl-dm1" class="whitespace-pre-wrap text-xs text-slate-600 font-sans bg-slate-50 p-3 rounded-xl border border-slate-100">আসসালামু আলাইকুম!

আপনার পেজটি দেখলাম, কাজ খুব ভালো হচ্ছে। তবে আলাদা কোনো ওয়েবসাইট চোখে পড়ল না।

মাসে মাত্র ২০০ টাকার মধ্যেই সুন্দর ওয়েবসাইট, অর্ডার ম্যানেজমেন্ট ও স্টক ম্যানেজমেন্টসহ সবকিছু রেডি করে নিতে চাইলে জানাতে পারেন, ডেমো দেখিয়ে দেব!</pre>
        </div>

        <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
          <div class="flex items-center justify-between mb-2">
            <span class="text-xs font-bold text-slate-800">মেসেঞ্জার ডিএম (ভার্সন ২ — লিংকসহ)</span>
            <button onclick="copyTpl('tpl-dm2')" class="px-3 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-xs font-semibold">কপি</button>
          </div>
          <pre id="tpl-dm2" class="whitespace-pre-wrap text-xs text-slate-600 font-sans bg-slate-50 p-3 rounded-xl border border-slate-100">আসসালামু আলাইকুম!

আপনার পেজটি দেখলাম, কাজ খুব ভালো হচ্ছে। তবে আলাদা কোনো ওয়েবসাইট চোখে পড়ল না।

মাসে মাত্র ২০০ টাকার মধ্যেই সুন্দর ওয়েবসাইট, অর্ডার ম্যানেজমেন্ট ও স্টক ম্যানেজমেন্টসহ সবকিছু পেয়ে যাবেন।

👉 আমাদের প্ল্যাটফর্ম:
https://ponnostack.shop

👉 লাইভ ডেমো দেখতে পারেন:
https://demo.ponnostack.shop

পছন্দ হলে জানাবেন, আপনার পেজের জন্যও সম্পূর্ণ রেডি করে দিতে পারব!</pre>
        </div>
      </div>

      <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
        <div class="flex items-center justify-between mb-2">
          <span class="text-xs font-bold text-slate-800">ফেসবুক গ্রুপ পোস্ট</span>
          <button onclick="copyTpl('tpl-gp')" class="px-3 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-xs font-semibold">কপি</button>
        </div>
        <pre id="tpl-gp" class="whitespace-pre-wrap text-xs text-slate-600 font-sans bg-slate-50 p-3 rounded-xl border border-slate-100">ফেসবুক পেজে ইনবক্সে মেসেজ নিয়ে অর্ডার নিতে গিয়ে কি সময় ও কাস্টমার দুই-ই নষ্ট হচ্ছে?

এখন আর হাজার হাজার টাকা খরচ করে ওয়েবসাইট বানাতে হবে না! বাংলাদেশি অনলাইন উদ্যোক্তাদের জন্য 'পণ্যস্ট্যাক' নিয়ে এলো মাসে মাত্র ২০০ টাকায় সম্পূর্ণ অল-ইন-ওয়ান সমাধান:

✅ মোবাইল-রেডি প্রফেশনাল ই-কমার্স ওয়েবসাইট
✅ স্বয়ংক্রিয় অর্ডার ম্যানেজমেন্ট (ইনবক্সের ঝামেলা ছাড়াই কাস্টমার অর্ডার করবে)
✅ লাইভ স্টক ও ইনভেন্টরি ম্যানেজমেন্ট
✅ সরাসরি ক্যাশ অন ডেলিভারি (COD) সুবিধা

👉 মূল প্ল্যাটফর্ম দেখুন:
https://ponnostack.shop

👉 সরাসরি লাইভ ডেমো টেস্ট করুন:
https://demo.ponnostack.shop

আপনার পেজের জন্য রেডি করতে চাইলে কমেন্টে জানান অথবা সরাসরি ইনবক্স করুন!</pre>
      </div>
    </div>
  </section>

  <!-- TAB: KEYWORDS & AI RESEARCH -->
  <section id="tab-keywords" class="tab-pane space-y-6">
    <div>
      <h1 class="text-xl font-extrabold text-slate-900">Keywords & Gemini AI Research</h1>
      <p class="text-xs text-slate-500">Research high-converting BD keywords with Gemini AI or input 4–5 keywords manually, then load them into AI Lead Hunter.</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
      <!-- GEMINI AI RESEARCH (NO METHOD INPUT — TAGGED RESULTS WITH FILTER) -->
      <div class="bg-white p-6 rounded-2xl border border-emerald-200 shadow-xs space-y-4">
        <h2 class="text-sm font-extrabold text-slate-900 flex items-center gap-2">
          <i data-lucide="sparkles" class="w-4 h-4 text-emerald-700"></i> Research Keywords with Gemini AI
        </h2>
        <div class="space-y-3">
          <div>
            <label class="text-[11px] font-bold text-slate-500">Niche / Product Topic (Generates Tagged Keywords Across All Sources)</label>
            <input id="kw-res-topic" type="text" placeholder="e.g. Women Saree, Panjabi, Organic Food, Gadgets" class="mt-1 w-full px-3 py-2 rounded-xl border border-slate-200 text-xs outline-none focus:ring-2 focus:ring-emerald-500">
          </div>
          <button onclick="researchKeywordsAI(this)" class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold cursor-pointer">
            <i data-lucide="wand-2" class="w-4 h-4"></i> Research Tagged Keywords with Gemini
          </button>
          <div id="kw-res-status" class="text-xs text-slate-500 hidden bg-slate-50 p-3 rounded-xl border border-slate-200"></div>

          <!-- Researched Results Filter & Import -->
          <div id="kw-res-box" class="hidden space-y-3 pt-2 border-t border-slate-100">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div class="flex flex-wrap gap-1.5 text-[11px] font-bold" id="kw-res-filters">
                <button onclick="setResFilter('all')" class="res-flt px-2.5 py-1 rounded-full bg-emerald-700 text-white cursor-pointer" data-f="all">All</button>
                <button onclick="setResFilter('meta_ads')" class="res-flt px-2.5 py-1 rounded-full bg-slate-100 text-slate-600 cursor-pointer" data-f="meta_ads">Meta Ads</button>
                <button onclick="setResFilter('fb_search')" class="res-flt px-2.5 py-1 rounded-full bg-slate-100 text-slate-600 cursor-pointer" data-f="fb_search">FB Search</button>
                <button onclick="setResFilter('google_maps')" class="res-flt px-2.5 py-1 rounded-full bg-slate-100 text-slate-600 cursor-pointer" data-f="google_maps">Google Maps</button>
              </div>
              <div class="flex gap-1.5">
                <button onclick="importResearched('filtered', this)" class="px-3 py-1.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-[11px] font-bold cursor-pointer">Import All / Filtered</button>
                <button onclick="importResearched('selected', this)" class="px-3 py-1.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-[11px] font-bold cursor-pointer">Import Selected</button>
              </div>
            </div>
            <div id="kw-res-list" class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs"></div>
          </div>
        </div>
      </div>

      <!-- MANUAL 4-5 KEYWORDS INPUT -->
      <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-xs space-y-4">
        <h2 class="text-sm font-extrabold text-slate-900 flex items-center gap-2">
          <i data-lucide="keyboard" class="w-4 h-4 text-slate-700"></i> Manual Input (4–5 Keywords)
        </h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
          <input id="mkw-1" type="text" placeholder="Keyword 1 (e.g. শাড়ী অনলাইন শপ)" class="px-3 py-2 rounded-xl border border-slate-200 text-xs outline-none">
          <input id="mkw-2" type="text" placeholder="Keyword 2 (e.g. পাঞ্জাবি কালেকশন)" class="px-3 py-2 rounded-xl border border-slate-200 text-xs outline-none">
          <input id="mkw-3" type="text" placeholder="Keyword 3 (e.g. ক্যাশ অন ডেলিভারি)" class="px-3 py-2 rounded-xl border border-slate-200 text-xs outline-none">
          <input id="mkw-4" type="text" placeholder="Keyword 4 (e.g. স্কিনকেয়ার বিডি)" class="px-3 py-2 rounded-xl border border-slate-200 text-xs outline-none">
          <input id="mkw-5" type="text" placeholder="Keyword 5 (optional)" class="sm:col-span-2 px-3 py-2 rounded-xl border border-slate-200 text-xs outline-none">
        </div>
        <div class="flex items-center justify-between gap-3">
          <select id="mkw-method" class="px-3 py-2 rounded-xl border border-slate-200 text-xs font-medium">
            <option value="meta_ads">Meta Ads</option>
            <option value="fb_search">FB Search</option>
            <option value="google_maps">Google Maps</option>
          </select>
          <button onclick="saveManualKeywords(this)" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold">
            ✓ Import Manual Keywords
          </button>
        </div>
      </div>
    </div>

    <!-- SAVED KEYWORDS LIBRARY -->
    <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-xs space-y-4">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-3">
          <h2 class="text-sm font-extrabold text-slate-900">Saved Keywords Library (<span id="kw-lib-count">0</span>)</h2>
          <div class="flex flex-wrap gap-1.5 text-[11px] font-bold" id="kw-lib-filters">
            <button onclick="setLibFilter('all')" class="lib-flt px-2.5 py-1 rounded-full bg-emerald-700 text-white cursor-pointer" data-f="all">All</button>
            <button onclick="setLibFilter('meta_ads')" class="lib-flt px-2.5 py-1 rounded-full bg-slate-100 text-slate-600 cursor-pointer" data-f="meta_ads">Meta Ads</button>
            <button onclick="setLibFilter('fb_search')" class="lib-flt px-2.5 py-1 rounded-full bg-slate-100 text-slate-600 cursor-pointer" data-f="fb_search">FB Search</button>
            <button onclick="setLibFilter('google_maps')" class="lib-flt px-2.5 py-1 rounded-full bg-slate-100 text-slate-600 cursor-pointer" data-f="google_maps">Google Maps</button>
          </div>
        </div>
        <button onclick="loadSelectedIntoHunter()" class="px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold cursor-pointer">
          → Load Selected (up to 5) into AI Hunter
        </button>
      </div>
      <div id="kw-lib-grid" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5 text-xs"></div>
    </div>
  </section>

  <!-- TAB: GET FB PROFILE (STAGING REVIEW + MANUAL PASTE + PENDING QUEUE) -->
  <section id="tab-get_fb" class="tab-pane space-y-6">
    <div>
      <h1 class="text-xl font-extrabold text-slate-900">Get FB Profile — Review & Outreach Queue</h1>
      <p class="text-xs text-slate-500">Review AI Staged BD Facebook Pages (No Website), import into Pending queue, or paste links manually.</p>
    </div>

    <!-- AI STAGED LEADS REVIEW CARD -->
    <div class="bg-white p-6 rounded-2xl border border-amber-200 shadow-xs space-y-4">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2">
          <h2 class="text-base font-extrabold text-slate-900">AI Staged Leads (Ready to Review & Import)</h2>
          <span id="staged-count-badge" class="px-2.5 py-0.5 rounded-full text-xs font-extrabold bg-amber-100 text-amber-800">0</span>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <button onclick="importStaged('import_selected', this)" class="px-3.5 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold">Import Selected to Queue</button>
          <button onclick="importStaged('import_all', this)" class="px-3.5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold">Import All Staged</button>
          <button onclick="importStaged('reject_selected', this)" class="px-3 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-bold">Reject Selected</button>
          <button onclick="importStaged('clear_staged', this)" class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold">Clear All</button>
        </div>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full text-left text-xs">
          <thead class="bg-slate-50 text-slate-500 uppercase text-[10px]">
            <tr>
              <th class="p-3 w-8"><input type="checkbox" onclick="toggleAllStaged(this)"></th>
              <th class="p-3">Page Name & FB Link</th>
              <th class="p-3">Keyword</th>
              <th class="p-3">Source</th>
              <th class="p-3">AI Reason (No Website)</th>
              <th class="p-3 text-right">Quick Action</th>
            </tr>
          </thead>
          <tbody id="staged-tbody" class="divide-y divide-slate-100">
            <tr><td colspan="6" class="p-4"><div class="animate-pulse space-y-2"><div class="h-4 bg-slate-200 rounded w-3/4"></div><div class="h-4 bg-slate-200 rounded w-1/2"></div></div></td></tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- MANUAL PASTE & PENDING QUEUE -->
    <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-xs space-y-4">
      <div class="flex items-center justify-between">
        <h2 class="text-sm font-extrabold text-slate-900">Manual Paste Facebook Page Links</h2>
        <button onclick="saveManualLinks(this)" class="px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold">✓ Save to Pending Queue</button>
      </div>
      <textarea id="manual-links-input" rows="3" placeholder="Paste one Facebook Page URL per line: https://www.facebook.com/page1" class="w-full p-3 rounded-xl border border-slate-200 text-xs outline-none focus:ring-2 focus:ring-emerald-500"></textarea>

      <div class="flex items-center justify-between pt-2">
        <h3 class="text-sm font-bold text-slate-800">Pending Outreach Queue (<span id="pending-tbl-count">0</span>)</h3>
        <button onclick="deleteAllPending(this)" class="px-3 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-bold">Delete All Pending</button>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-left text-xs">
          <thead class="bg-slate-50 text-slate-500 uppercase text-[10px]">
            <tr><th class="p-3">#</th><th class="p-3">Page Name & URL</th><th class="p-3">Messenger</th><th class="p-3">Status</th><th class="p-3">Action</th></tr>
          </thead>
          <tbody id="pending-tbody" class="divide-y divide-slate-100"></tbody>
        </table>
      </div>
    </div>
  </section>

  <!-- TAB: QUICKLYTOOL -->
  <section id="tab-quickly" class="tab-pane space-y-5">
    <div>
      <h1 class="text-xl font-extrabold text-slate-900">QuicklyTool — 1-Click Messenger Outreach</h1>
      <p class="text-xs text-slate-500">Launch Messenger (`m.me/...`), copy Bengali pitch automatically, and log every outreach.</p>
    </div>

    <div class="grid grid-cols-2 gap-4">
      <div class="bg-white p-4 rounded-2xl border border-slate-200 text-center"><div id="qt-today" class="text-2xl font-extrabold text-blue-600">0</div><div class="text-xs text-slate-500">Sent Today</div></div>
      <div class="bg-white p-4 rounded-2xl border border-slate-200 text-center"><div id="qt-pending" class="text-2xl font-extrabold text-emerald-700">0</div><div class="text-xs text-slate-500">Pending Remaining</div></div>
    </div>

    <div class="bg-white p-6 rounded-2xl border border-emerald-200 shadow-xs space-y-4">
      <div class="text-center space-y-1">
        <div class="text-xs text-slate-500">Current Target Page:</div>
        <div id="qt-target" class="text-base font-extrabold text-emerald-800 break-all">No pending leads</div>
        <div id="qt-meta" class="text-xs text-slate-500"></div>
      </div>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4 items-start">
        <div class="space-y-2">
          <label class="text-[11px] font-bold text-slate-500">Select Outreach Message Template</label>
          <select id="qt-tpl" onchange="updateQtPreview()" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-medium">
            <option value="dm_with_link">মেসেঞ্জার ডিএম (ভার্সন ২ — লিংকসহ)</option>
            <option value="dm_no_link">মেসেঞ্জার ডিএম (ভার্সন ১ — লিংক ছাড়া)</option>
          </select>
          <div class="flex flex-wrap gap-2 pt-2">
            <button id="qt-launch-btn" onclick="openAndCopyNext(this)" class="flex-1 inline-flex items-center justify-center gap-2 px-5 py-3 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold shadow-sm">
              🚀 Open Messenger & Copy
            </button>
          </div>
          <div class="flex flex-wrap gap-2">
            <button onclick="markCurrentLead('Sent', 'dm_with_link', this)" class="px-3 py-2 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs font-bold">✓ Sent</button>
            <button onclick="markCurrentLead('Replied', 'dm_with_link', this)" class="px-3 py-2 rounded-lg bg-blue-50 hover:bg-blue-100 text-blue-800 text-xs font-bold">💬 Replied</button>
            <button onclick="markCurrentLead('Interested', 'dm_with_link', this)" class="px-3 py-2 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-800 text-xs font-bold">⭐ Interested</button>
            <button onclick="markCurrentLead('Skipped', 'dm_with_link', this)" class="px-3 py-2 rounded-lg bg-slate-100 hover:bg-slate-200 text-xs font-bold">⏭️ Skip</button>
          </div>
        </div>
        <div>
          <label class="text-[11px] font-bold text-slate-500">Live Message Preview (Auto-Copied)</label>
          <textarea id="qt-preview" rows="6" class="mt-1 w-full p-3 rounded-xl border border-slate-200 bg-slate-50 text-xs font-sans outline-none"></textarea>
        </div>
      </div>
    </div>
  </section>

  <!-- TAB: ANALYTICS (MONTHLY & WEEKLY FOCUS + CHARTS + CALENDAR) -->
  <section id="tab-analytics" class="tab-pane space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-xl font-extrabold text-slate-900">Lead & Outreach Analytics</h1>
        <p class="text-xs text-slate-500">Monthly & Weekly Focus · Daily Averages, Trend Graphs & Per-Date Outreach Calendar</p>
      </div>
      <div class="flex items-center gap-2 bg-white px-3 py-1.5 rounded-xl border border-slate-200 text-xs font-bold">
        <button onclick="shiftAnalyticsMonth(-1)" class="px-2 py-1 rounded-lg hover:bg-slate-100 cursor-pointer">◀ Prev</button>
        <span id="an-month-label" class="px-2 text-emerald-800 font-extrabold">2026-12</span>
        <button onclick="shiftAnalyticsMonth(1)" class="px-2 py-1 rounded-lg hover:bg-slate-100 cursor-pointer">Next ▶</button>
      </div>
    </div>

    <!-- Primary Focus: Monthly & Weekly + Daily & Yearly -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
      <div class="bg-white p-5 rounded-2xl border-2 border-emerald-200 shadow-xs">
        <div class="text-[11px] font-extrabold uppercase tracking-wider text-emerald-700">Monthly Focus</div>
        <div class="flex items-baseline justify-between mt-1">
          <div id="an-month-sent" class="text-3xl font-extrabold text-slate-900">0</div>
          <span id="an-month-avg" class="text-xs font-bold px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-800">0 / day avg</span>
        </div>
        <div class="text-[11px] text-slate-500 mt-1">Leads outreached this month</div>
      </div>

      <div class="bg-white p-5 rounded-2xl border-2 border-blue-200 shadow-xs">
        <div class="text-[11px] font-extrabold uppercase tracking-wider text-blue-700">Weekly Focus (7 Days)</div>
        <div class="flex items-baseline justify-between mt-1">
          <div id="an-week-sent" class="text-3xl font-extrabold text-slate-900">0</div>
          <span id="an-week-avg" class="text-xs font-bold px-2 py-0.5 rounded-full bg-blue-50 text-blue-800">0 / day avg</span>
        </div>
        <div class="text-[11px] text-slate-500 mt-1">Last 7 days outreach</div>
      </div>

      <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
        <div class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Daily (Today)</div>
        <div id="an-today-sent" class="text-3xl font-extrabold text-slate-900 mt-1">0</div>
        <div class="text-[11px] text-slate-500 mt-1">Sent today (BDT)</div>
      </div>

      <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
        <div class="text-[11px] font-extrabold uppercase tracking-wider text-indigo-700">Yearly Total</div>
        <div class="flex items-baseline justify-between mt-1">
          <div id="an-year-sent" class="text-3xl font-extrabold text-slate-900">0</div>
          <span id="an-year-avg" class="text-xs font-bold px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-800">0 / mo avg</span>
        </div>
        <div class="text-[11px] text-slate-500 mt-1">Total sent this year</div>
      </div>
    </div>

    <!-- Charts Row: Monthly Daily Bar + Weekly 7-Day Trend -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
      <div class="lg:col-span-2 bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
        <h2 class="text-sm font-extrabold text-slate-900 mb-3">Monthly Daily Outreach Graph</h2>
        <div class="h-60"><canvas id="chart-monthly"></canvas></div>
      </div>
      <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
        <h2 class="text-sm font-extrabold text-slate-900 mb-3">Weekly 7-Day Trend</h2>
        <div class="h-60"><canvas id="chart-weekly"></canvas></div>
      </div>
    </div>

    <!-- Per-Date Outreach Calendar -->
    <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs space-y-3">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-sm font-extrabold text-slate-900">Outreach Calendar (Per-Date Leads Sent)</h2>
        <span class="text-[11px] text-slate-500">Every date cell shows exact outreach count</span>
      </div>
      <div class="grid grid-cols-7 gap-2 text-center text-[10px] font-bold uppercase text-slate-400">
        <div>Sun</div><div>Mon</div><div>Tue</div><div>Wed</div><div>Thu</div><div>Fri</div><div>Sat</div>
      </div>
      <div id="an-calendar-grid" class="grid grid-cols-7 gap-2 text-xs"></div>
    </div>

    <!-- Pipeline Breakdown + Recent Logs -->
    <div id="analytics-kpis" class="grid grid-cols-2 md:grid-cols-6 gap-3"></div>
    <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
      <h2 class="text-sm font-extrabold text-slate-900 mb-3">Recent Outreach Logs</h2>
      <div class="overflow-x-auto">
        <table class="w-full text-left text-xs">
          <thead class="bg-slate-50 text-slate-500 uppercase text-[10px]">
            <tr><th class="p-2.5">Date</th><th class="p-2.5">Time</th><th class="p-2.5">Page</th><th class="p-2.5">Template</th></tr>
          </thead>
          <tbody id="logs-tbody" class="divide-y divide-slate-100"></tbody>
        </table>
      </div>
    </div>
  </section>

  <!-- ==================== DEPT 2 · FB AUTO-POSTER ==================== -->
  <section id="tab-social" class="tab-pane space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-xl font-extrabold text-slate-900">Dept 2 · Facebook Page Auto-Poster</h1>
        <p class="text-xs text-slate-500 mt-0.5">Generate marketing images + captions with Gemini, schedule 3 posts/day (auto next-day rollover), and monitor automatic FB uploads.</p>
      </div>
      <div class="flex items-center gap-2">
        <span id="social-fb-pill" class="px-3 py-1.5 rounded-xl text-xs font-bold bg-amber-50 text-amber-800 border border-amber-200">FB Page: Not Configured</span>
        <button onclick="toggleSocialSettings()" class="px-3.5 py-2 rounded-xl bg-white border border-slate-200 hover:bg-slate-50 text-xs font-bold text-slate-700 flex items-center gap-1.5 shadow-xs">
          <i data-lucide="settings-2" class="w-3.5 h-3.5"></i> Universal Prompt &amp; FB Setup
        </button>
      </div>
    </div>

    <!-- KPI Strip -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
      <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs">
        <div class="text-[10px] font-bold uppercase text-indigo-700">Scheduled Queue</div>
        <div id="soc-kpi-sched" class="text-2xl font-extrabold text-slate-900 mt-1">0</div>
        <div class="text-[11px] text-slate-400">Waiting for auto-upload</div>
      </div>
      <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs">
        <div class="text-[10px] font-bold uppercase text-emerald-700">Published on FB</div>
        <div id="soc-kpi-pub" class="text-2xl font-extrabold text-emerald-700 mt-1">0</div>
        <div class="text-[11px] text-slate-400">Live on PonnoStack Page</div>
      </div>
      <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs">
        <div class="text-[10px] font-bold uppercase text-rose-600">Failed / Retry</div>
        <div id="soc-kpi-fail" class="text-2xl font-extrabold text-rose-600 mt-1">0</div>
        <div class="text-[11px] text-slate-400">Needs attention</div>
      </div>
      <div class="bg-white p-4 rounded-2xl border border-emerald-200 bg-emerald-50/40 shadow-xs">
        <div class="text-[10px] font-bold uppercase text-emerald-800">Daily Limit Rule</div>
        <div id="soc-kpi-limit" class="text-2xl font-extrabold text-emerald-900 mt-1">3 / day</div>
        <div class="text-[11px] text-emerald-700">Auto rolls to next day after 3</div>
      </div>
    </div>

    <!-- Collapsible Universal Presets & Facebook Page Settings -->
    <div id="social-settings-card" class="hidden bg-white p-5 rounded-2xl border-2 border-slate-200 shadow-xs space-y-4">
      <div class="flex items-center justify-between border-b border-slate-100 pb-3">
        <div>
          <h2 class="text-sm font-extrabold text-slate-900">Universal Presets (Caption + Image Design) &amp; Facebook Page Setup</h2>
          <p class="text-[11px] text-slate-500">Set your default Caption style, Image Design/Brand preset, Default Layout, 3 daily time slots, and FB Graph API credentials.</p>
        </div>
        <button onclick="toggleSocialSettings()" class="text-xs text-slate-400 hover:text-slate-700 font-bold">Close &times;</button>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div>
          <label class="block text-xs font-bold text-slate-700 mb-1">1. Universal Caption / Article Preset (Tone, Hook, CTA, Hashtags)</label>
          <textarea id="soc-caption-prompt" rows="4" class="w-full border border-slate-300 rounded-xl p-3 text-xs leading-relaxed focus:outline-none focus:ring-2 focus:ring-emerald-500/30"></textarea>
        </div>
        <div>
          <label class="block text-xs font-bold text-slate-700 mb-1">2. Universal Image Design &amp; Brand Preset (Colors, Typography, Style)</label>
          <textarea id="soc-image-design-prompt" rows="4" class="w-full border border-slate-300 rounded-xl p-3 text-xs leading-relaxed focus:outline-none focus:ring-2 focus:ring-emerald-500/30"></textarea>
        </div>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-5 gap-3">
        <div>
          <label class="block text-xs font-bold text-slate-700 mb-1">Default Image Layout Preset</label>
          <select id="soc-default-preset" class="w-full border border-slate-300 rounded-xl px-2.5 py-2 text-xs font-bold bg-white"></select>
        </div>
        <div>
          <label class="block text-xs font-bold text-slate-700 mb-1">Daily Limit</label>
          <input id="soc-daily-limit" type="number" min="1" max="10" value="3" class="w-full border border-slate-300 rounded-xl px-3 py-2 text-xs font-bold">
        </div>
        <div>
          <label class="block text-xs font-bold text-slate-700 mb-1">Slot 1 Time (BDT)</label>
          <input id="soc-slot-1" type="time" value="10:00" class="w-full border border-slate-300 rounded-xl px-3 py-2 text-xs font-mono">
        </div>
        <div>
          <label class="block text-xs font-bold text-slate-700 mb-1">Slot 2 Time (BDT)</label>
          <input id="soc-slot-2" type="time" value="15:00" class="w-full border border-slate-300 rounded-xl px-3 py-2 text-xs font-mono">
        </div>
        <div>
          <label class="block text-xs font-bold text-slate-700 mb-1">Slot 3 Time (BDT)</label>
          <input id="soc-slot-3" type="time" value="20:00" class="w-full border border-slate-300 rounded-xl px-3 py-2 text-xs font-mono">
        </div>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-3 pt-1">
        <div>
          <label class="block text-xs font-bold text-slate-700 mb-1">Facebook Page ID (`FB_PAGE_ID`)</label>
          <input id="soc-fb-page-id" type="text" placeholder="e.g. 633100373225428" class="w-full border border-slate-300 rounded-xl px-3 py-2 text-xs font-mono">
        </div>
        <div>
          <label class="block text-xs font-bold text-slate-700 mb-1">Long-Lived Page Access Token (`FB_PAGE_ACCESS_TOKEN`)</label>
          <input id="soc-fb-token" type="password" placeholder="Leave blank to keep saved token, or paste EAA..." class="w-full border border-slate-300 rounded-xl px-3 py-2 text-xs font-mono">
        </div>
      </div>

      <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
        <label class="inline-flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer">
          <input id="soc-auto-publish" type="checkbox" checked class="rounded border-slate-300 accent-emerald-600">
          Auto-Publish due scheduled posts via PonnoStack Agent
        </label>
        <button onclick="saveSocialSettings()" class="px-5 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold shadow-xs">
          Save Presets &amp; Settings
        </button>
      </div>
    </div>

    <!-- Step-by-Step "Next -> Next" Batch Creator Wizard -->
    <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs space-y-4">
      <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3">
        <div>
          <div class="flex items-center gap-2">
            <span class="px-2 py-0.5 rounded-lg bg-emerald-100 text-emerald-800 text-[10px] font-extrabold uppercase">Batch Wizard</span>
            <h2 class="text-sm font-extrabold text-slate-900">Create &amp; Schedule Posts (Next &rarr; Next)</h2>
          </div>
          <p class="text-[11px] text-slate-500 mt-0.5">Pick an Image Layout Preset + write separate Caption &amp; Image prompts &rarr; Approve &amp; Add to Schedule (auto rolls over after 3/day).</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <span id="soc-next-slot-pill" class="px-3 py-1.5 rounded-xl bg-indigo-50 text-indigo-800 border border-indigo-200 text-xs font-extrabold">
            Next Auto-Slot: Loading...
          </span>
          <input id="soc-start-date" type="date" onchange="loadSocialOverview()" title="Start scheduling from date"
                 class="border border-slate-300 rounded-xl px-2.5 py-1.5 text-xs font-mono text-slate-700">
        </div>
      </div>

      <!-- Layout Preset Selector -->
      <div class="space-y-2">
        <div class="flex items-center justify-between">
          <label class="text-xs font-extrabold text-slate-800">Step 1 · Choose Image Layout Preset</label>
          <span id="soc-preset-summary" class="text-[11px] text-slate-500"></span>
        </div>
        <div id="soc-preset-cards" class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-2"></div>
      </div>

      <!-- Two Separate Inputs: 1) Caption/Article Prompt, 2) Image & Unique Layout Tweaks -->
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-3.5">
        <div class="bg-slate-50 p-3.5 rounded-xl border border-slate-200 space-y-1.5">
          <label class="block text-xs font-extrabold text-slate-800">Input 1 · Caption / Article Prompt (পোস্টের লেখা কেমন হবে)</label>
          <textarea id="soc-caption-hint" rows="3" placeholder="e.g. 'Write a Bengali post explaining how F-commerce owners lose orders in Messenger inbox and how PonnoStack automates COD + Steadfast courier...'"
                    class="w-full border border-slate-300 rounded-xl p-2.5 text-xs bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/30"></textarea>
        </div>
        <div class="bg-slate-50 p-3.5 rounded-xl border border-slate-200 space-y-1.5">
          <label class="block text-xs font-extrabold text-slate-800">Input 2 · Image &amp; Unique Layout Prompt (ছবি, টেক্সট ও লেআউট চেঞ্জ)</label>
          <textarea id="soc-image-hint" rows="3" placeholder="e.g. 'Headline on image: Launch Your Online Store in 5 Mins. Show a clean Bangladeshi mobile store mockup, add a ৳0 setup badge in top right...'"
                    class="w-full border border-slate-300 rounded-xl p-2.5 text-xs bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/30"></textarea>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-2.5">
        <button id="btn-soc-generate" onclick="startSocialGenerate('both')"
                class="px-5 py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-extrabold shadow-xs flex items-center gap-1.5">
          <i data-lucide="sparkles" class="w-4 h-4"></i> Generate Image + Caption &rarr;
        </button>
        <label class="px-3.5 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold cursor-pointer flex items-center gap-1.5">
          <i data-lucide="upload" class="w-3.5 h-3.5"></i> Upload Own Image
          <input type="file" accept="image/*" class="hidden" onchange="uploadSocialImage(this)">
        </label>
      </div>

      <!-- Generating Spinner Banner -->
      <div id="soc-gen-banner" class="hidden rounded-xl bg-amber-50 border border-amber-200 px-4 py-3 text-xs text-amber-900 flex items-center justify-between">
        <div class="flex items-center gap-2.5">
          <span class="w-4 h-4 border-2 border-amber-600 border-t-transparent rounded-full spinner"></span>
          <span id="soc-gen-banner-text" class="font-bold">PonnoStack Agent is generating marketing image &amp; caption with Gemini...</span>
        </div>
        <span class="text-[11px] text-amber-700 font-semibold">Auto-refreshing every 4s</span>
      </div>

      <!-- Wizard Step 2: Active Draft Preview, Edit & Approve -->
      <div id="soc-draft-panel" class="hidden grid grid-cols-1 lg:grid-cols-12 gap-5 pt-3 border-t border-slate-100">
        <div class="lg:col-span-5 space-y-2.5">
          <div class="relative rounded-2xl overflow-hidden border border-slate-200 bg-slate-100 aspect-square flex items-center justify-center">
            <img id="soc-draft-img" src="" alt="Generated post preview" class="w-full h-full object-cover hidden">
            <div id="soc-draft-noimg" class="text-xs text-slate-400">No image yet</div>
          </div>
          <div class="grid grid-cols-2 gap-2">
            <button onclick="startSocialGenerate('image_only')" class="px-3 py-2 rounded-xl border border-emerald-300 bg-emerald-50 hover:bg-emerald-100 text-xs font-bold text-emerald-800">
              Regenerate Image Only
            </button>
            <button onclick="startSocialGenerate('caption_only')" class="px-3 py-2 rounded-xl border border-indigo-300 bg-indigo-50 hover:bg-indigo-100 text-xs font-bold text-indigo-800">
              Regenerate Caption Only
            </button>
          </div>
          <div class="flex flex-wrap gap-2">
            <label class="flex-1 px-3 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 text-center cursor-pointer">
              Replace Image File
              <input type="file" accept="image/*" class="hidden" onchange="uploadSocialImage(this)">
            </label>
            <button onclick="discardActiveDraft()" class="px-3 py-2 rounded-xl border border-rose-200 bg-rose-50 hover:bg-rose-100 text-xs font-bold text-rose-700">
              Discard Draft
            </button>
          </div>
        </div>

        <div class="lg:col-span-7 flex flex-col justify-between space-y-3">
          <div class="space-y-3">
            <div class="flex items-center justify-between">
              <label class="text-xs font-extrabold text-slate-800">Marketing Description / Caption (Editable)</label>
              <span id="soc-draft-provider" class="text-[10px] font-mono px-2 py-0.5 rounded bg-slate-100 text-slate-500"></span>
            </div>
            <textarea id="soc-draft-caption" rows="8" placeholder="Write or edit Facebook post caption here..."
                      class="w-full border border-slate-300 rounded-xl p-3 text-xs leading-relaxed focus:outline-none focus:ring-2 focus:ring-emerald-500/30"></textarea>

            <div class="grid grid-cols-2 gap-3 bg-slate-50 p-3 rounded-xl border border-slate-200">
              <div>
                <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Scheduled Date (Auto 3/day)</label>
                <input id="soc-draft-date" type="date" class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs font-mono bg-white">
              </div>
              <div>
                <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Scheduled Time (BDT)</label>
                <input id="soc-draft-time" type="time" class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs font-mono bg-white">
              </div>
            </div>
          </div>

          <button onclick="approveAndNextSocial()" class="w-full py-3 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-extrabold shadow-sm flex items-center justify-center gap-2">
            <i data-lucide="check-circle-2" class="w-4 h-4"></i>
            Approve &amp; Add to Schedule &rarr; Next Post
          </button>
        </div>
      </div>
    </div>

    <!-- Schedule & Upload Monitor -->
    <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs space-y-4">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 class="text-sm font-extrabold text-slate-900">Scheduled Queue &amp; Upload Monitor</h2>
          <p class="text-[11px] text-slate-500">Live status of upcoming posts, published FB links, and failed retries.</p>
        </div>
        <div class="flex flex-wrap gap-1.5 text-xs font-bold">
          <button onclick="setSocialFilter('ALL')" data-sfilt="ALL" class="soc-filt-btn px-3 py-1.5 rounded-lg bg-emerald-700 text-white">All</button>
          <button onclick="setSocialFilter('SCHEDULED')" data-sfilt="SCHEDULED" class="soc-filt-btn px-3 py-1.5 rounded-lg bg-slate-100 text-slate-700">Scheduled</button>
          <button onclick="setSocialFilter('PUBLISHED')" data-sfilt="PUBLISHED" class="soc-filt-btn px-3 py-1.5 rounded-lg bg-slate-100 text-slate-700">Published</button>
          <button onclick="setSocialFilter('FAILED')" data-sfilt="FAILED" class="soc-filt-btn px-3 py-1.5 rounded-lg bg-slate-100 text-slate-700">Failed</button>
          <button onclick="setSocialFilter('DRAFT')" data-sfilt="DRAFT" class="soc-filt-btn px-3 py-1.5 rounded-lg bg-slate-100 text-slate-700">Drafts</button>
        </div>
      </div>

      <div id="soc-posts-list" class="space-y-3"></div>
    </div>
  </section>
</main>

<script>
const API = <?= json_encode($apiBase) ?>;
let allPending = [];
let stagedRows = [];

function toast(msg, type = 'ok') {
  const box = document.getElementById('toast-box');
  const el = document.createElement('div');
  el.className = `px-4 py-2.5 rounded-xl text-xs font-bold shadow-md border ${type === 'err' ? 'bg-rose-50 text-rose-800 border-rose-200' : 'bg-emerald-50 text-emerald-900 border-emerald-200'}`;
  el.textContent = msg;
  box.appendChild(el);
  setTimeout(() => el.remove(), 3500);
}

function switchTab(name) {
  document.querySelectorAll('.tab-pane').forEach(p => p.classList.remove('active'));
  document.querySelectorAll('.nav-item').forEach(n => n.classList.remove('active'));
  document.getElementById('tab-' + name)?.classList.add('active');
  document.getElementById('nav-' + name)?.classList.add('active');
  if (history.replaceState) history.replaceState(null, '', '#' + name);
  if (name === 'social') loadSocialOverview();
}

function setBtnLoading(btn, loading, loadingLabel = 'Working...') {
  if (!btn) return;
  if (loading) {
    btn.dataset.origHtml = btn.innerHTML;
    btn.disabled = true;
    btn.classList.add('opacity-70', 'cursor-not-allowed');
    btn.innerHTML = `<span class="inline-block w-3.5 h-3.5 border-2 border-current border-t-transparent rounded-full spinner"></span> <span>${loadingLabel}</span>`;
  } else {
    btn.disabled = false;
    btn.classList.remove('opacity-70', 'cursor-not-allowed');
    if (btn.dataset.origHtml) btn.innerHTML = btn.dataset.origHtml;
  }
}

async function manualRefresh(btn) {
  setBtnLoading(btn, true, 'Syncing...');
  try {
    await Promise.all([pollHuntStatus(), loadData(), loadKeywordsLib()]);
    toast('Status & data synced');
  } finally { setBtnLoading(btn, false); }
}

function copyTpl(id) {
  const txt = document.getElementById(id)?.textContent || '';
  navigator.clipboard.writeText(txt).then(() => toast('Template copied!'));
}

async function shuffleKeywords(btn) {
  setBtnLoading(btn, true, 'Loading...');
  try {
    const r = await fetch(`${API}/leads/keywords/shuffle`);
    const j = await r.json();
    const kws = (j.data?.keywords || []).map(x => x.keyword);
    for (let i = 0; i < 5; i++) {
      if (kws[i]) document.getElementById(`kw-${i+1}`).value = kws[i];
    }
    toast('Loaded 5 keywords from database');
  } finally { setBtnLoading(btn, false); }
}

async function startHunt(btn) {
  const keywords = [1,2,3,4,5].map(i => document.getElementById(`kw-${i}`).value.trim()).filter(Boolean);
  if (!keywords.length) return toast('Enter at least 1 keyword', 'err');
  const sources = [];
  if (document.getElementById('src-meta').checked) sources.push('meta_ads');
  if (document.getElementById('src-fb').checked) sources.push('fb_search');
  if (document.getElementById('src-maps').checked) sources.push('google_maps');
  const limit = parseInt(document.getElementById('hunt-limit').value || '20', 10);

  setBtnLoading(btn, true, 'Starting Hunt...');
  try {
    const r = await fetch(`${API}/leads/hunt-request`, {
      method: 'POST', headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({ keywords, sources, limit })
    });
    const j = await r.json();
    if (!j.success) return toast(j.message || 'Failed to queue hunt', 'err');
    toast('Hunt queued for AI Agent!');
    await pollHuntStatus();
  } finally { setBtnLoading(btn, false); }
}

let huntLiveTimer = null;
let liveJobState = { active: false, startMs: 0, found: 0, target: 50 };

function fmtDuration(sec) {
  const s = Math.max(0, Math.floor(sec));
  const m = Math.floor(s / 60);
  const r = s % 60;
  return m > 0 ? `${m}m ${String(r).padStart(2, '0')}s` : `${r}s`;
}

function tickHuntClock() {
  if (!liveJobState.active) return;
  const passed = Math.max(0, Math.floor((Date.now() - liveJobState.startMs) / 1000));
  const elEl = document.getElementById('hunt-elapsed');
  const etaEl = document.getElementById('hunt-eta');
  if (elEl) elEl.textContent = `⏱️ Passed: ${fmtDuration(passed)}`;
  const rem = Math.max(0, liveJobState.target - liveJobState.found);
  const pace = liveJobState.found > 0 ? Math.max(6, passed / liveJobState.found) : 16;
  const etaSec = Math.max(0, Math.round(rem * pace) - (liveJobState.found === 0 ? (passed % 16) : 0));
  if (etaEl) {
    etaEl.textContent = liveJobState.found > 0
      ? `⏳ Est: ~${fmtDuration(etaSec)} (${pace.toFixed(1)}s/lead)`
      : `⏳ Est: ~${fmtDuration(Math.max(30, rem * 16 - passed))}`;
  }
}

function resetHuntPanelUI(locked = false) {
  liveJobState = { active: false, startMs: 0, found: 0, target: 50 };
  const startBtn = document.getElementById('btn-start-hunt');
  const stopBtn = document.getElementById('btn-stop-hunt');
  if (startBtn) {
    startBtn.classList.remove('hidden');
    if (!startBtn.dataset.origHtml) {
      startBtn.disabled = locked;
      startBtn.classList.toggle('opacity-50', locked);
      startBtn.classList.toggle('cursor-not-allowed', locked);
    }
  }
  if (stopBtn) stopBtn.classList.add('hidden');
  document.getElementById('hunt-spinner').classList.add('hidden');
  document.getElementById('hunt-state-pill').textContent = locked ? 'CYCLE OVER' : 'IDLE';
  document.getElementById('hunt-step-text').textContent = locked ? 'Daily 50/50 cycle complete (unlocks 3:00 AM BDT)' : 'Ready to start';
  document.getElementById('hunt-found').textContent = '0';
  document.getElementById('hunt-target').textContent = document.getElementById('hunt-limit')?.value || '20';
  document.getElementById('hunt-skip-web').textContent = '0';
  document.getElementById('hunt-skip-inv').textContent = '0';
  const elEl = document.getElementById('hunt-elapsed');
  if (elEl) elEl.textContent = '⏱️ Passed: 0s';
  document.getElementById('hunt-eta').textContent = locked ? 'Cycle Over' : '⏳ Est: ~5m for 20';
  document.getElementById('hunt-progress-bar').style.width = '0%';
  document.getElementById('hunt-timeline').innerHTML = '<div class="text-slate-400 italic">No timeline events yet.</div>';
  [1,2,3,4,5].forEach(n => {
    const el = document.getElementById(`step-pill-${n}`);
    if (el) el.className = 'px-2 py-1.5 rounded-xl bg-white border border-slate-200 text-slate-400';
  });
}

async function stopHunt(btn) {
  setBtnLoading(btn, true, 'Clearing...');
  try {
    await fetch(`${API}/leads/hunt-request`, {
      method: 'POST', headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({ action: 'stop' })
    });
    resetHuntPanelUI(false);
    toast('Stopped & cleared cleanly — ready for a fresh hunt!');
    await Promise.all([pollHuntStatus(), loadData()]);
  } finally { setBtnLoading(btn, false); }
}

async function pollHuntStatus() {
  const syncSpin = document.getElementById('global-sync-spinner');
  const syncTxt = document.getElementById('global-sync-text');
  if (syncSpin) syncSpin.classList.remove('hidden');
  if (syncTxt) syncTxt.textContent = 'Updating live status...';
  try {
    const qLim = parseInt(document.getElementById('hunt-limit')?.value || '20', 10) || 20;
    const r = await fetch(`${API}/leads/hunt-status?quota=${encodeURIComponent(qLim)}`);
    const j = await r.json();
    const cycle = j.data?.cycle || {};
    const job = j.data?.job;

    // Update 3AM BDT Cycle Banner & Quota Pill
    const fetchedToday = cycle.daily_fetched ?? 0;
    const quota = cycle.daily_quota ?? qLim;
    const locked = !!cycle.daily_locked;
    const pill = document.getElementById('daily-can-gen-pill');
    const resetEl = document.getElementById('cycle-reset-text');
    const banner = document.getElementById('hunter-cycle-banner');
    const startBtn = document.getElementById('btn-start-hunt');
    if (pill) {
      if (locked) {
        pill.textContent = `🔒 Daily Leads: Generated (${fetchedToday}/${quota}) · Cannot Generate`;
        pill.className = 'px-3 py-1 rounded-full font-extrabold bg-rose-50 text-rose-800 border border-rose-200';
      } else if (fetchedToday > 0) {
        pill.textContent = `🟢 Daily Leads: ${fetchedToday}/${quota} · Can Generate (${quota - fetchedToday} left)`;
        pill.className = 'px-3 py-1 rounded-full font-extrabold bg-emerald-50 text-emerald-800 border border-emerald-200';
      } else {
        pill.textContent = `🟢 Daily Leads: Not Generated Yet (0/${quota}) · Can Generate`;
        pill.className = 'px-3 py-1 rounded-full font-extrabold bg-emerald-50 text-emerald-800 border border-emerald-200';
      }
    }
    if (resetEl && cycle.next_reset_bdt) {
      const hrs = Math.floor((cycle.seconds_to_reset || 0) / 3600);
      const mins = Math.floor(((cycle.seconds_to_reset || 0) % 3600) / 60);
      resetEl.textContent = `Resets 3:00 AM BDT (in ${hrs}h ${mins}m)`;
    }
    if (banner) banner.classList.toggle('hidden', !locked);
    if (document.getElementById('hunter-unlock-time') && cycle.next_reset_bdt) {
      document.getElementById('hunter-unlock-time').textContent = `Next unlock: ${cycle.next_reset_bdt}`;
    }
    if (document.getElementById('flow-step1')) {
      document.getElementById('flow-step1').textContent = locked ? `${fetchedToday}/${quota} (Locked until 3AM)` : `${fetchedToday} / ${quota} fetched today`;
    }
    if (!job) {
      resetHuntPanelUI(locked);
      return;
    }

    const stopBtn = document.getElementById('btn-stop-hunt');
    const isActive = ['PENDING', 'RUNNING', 'HUNTING', 'VERIFYING', 'STAGING'].includes(job.status);
    if (startBtn) {
      startBtn.classList.toggle('hidden', isActive);
      if (!isActive && !startBtn.dataset.origHtml) {
        startBtn.disabled = locked;
        startBtn.classList.toggle('opacity-50', locked);
        startBtn.classList.toggle('cursor-not-allowed', locked);
      }
    }
    if (stopBtn) stopBtn.classList.toggle('hidden', !isActive);
    document.getElementById('hunt-spinner').classList.toggle('hidden', !isActive);
    const stepText = (job.current_step || '').toLowerCase();
    const activeStep = job.status === 'COMPLETED' ? 5 : (stepText.includes('stag') ? 4 : (stepText.includes('verify') ? 3 : (job.status === 'RUNNING' ? 2 : (job.status === 'PENDING' ? 1 : 0))));
    [1,2,3,4,5].forEach(n => {
      const el = document.getElementById(`step-pill-${n}`);
      if (!el) return;
      if (n < activeStep || (job.status === 'COMPLETED' && n === 5)) {
        el.className = 'px-2 py-1.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800';
      } else if (n === activeStep && isActive) {
        el.className = 'px-2 py-1.5 rounded-xl bg-amber-50 border border-amber-300 text-amber-800 animate-pulse';
      } else {
        el.className = 'px-2 py-1.5 rounded-xl bg-white border border-slate-200 text-slate-400';
      }
    });
    const elapsedSec = job.elapsed_sec || 0;
    liveJobState = {
      active: isActive,
      startMs: Date.now() - (elapsedSec * 1000),
      found: job.found_count || 0,
      target: job.target_limit || 50,
    };
    if (isActive) {
      tickHuntClock();
    } else {
      const elEl = document.getElementById('hunt-elapsed');
      if (elEl) elEl.textContent = `⏱️ Passed: ${fmtDuration(elapsedSec)}`;
      document.getElementById('hunt-eta').textContent = job.status === 'COMPLETED' ? '✅ Completed!' : 'Stopped';
    }

    document.getElementById('hunt-state-pill').textContent = job.status;
    document.getElementById('hunt-step-text').textContent = `${job.current_keyword || ''} · ${job.current_source || ''} — ${job.current_step || ''}`;
    document.getElementById('hunt-found').textContent = job.found_count;
    document.getElementById('hunt-target').textContent = job.target_limit;
    document.getElementById('hunt-skip-web').textContent = job.skipped_has_website;
    document.getElementById('hunt-skip-inv').textContent = job.skipped_invalid;
    const pct = Math.min(100, Math.round((job.found_count / Math.max(1, job.target_limit)) * 100));
    document.getElementById('hunt-progress-bar').style.width = pct + '%';

    const tl = document.getElementById('hunt-timeline');
    if (job.timeline && job.timeline.length) {
      tl.innerHTML = job.timeline.map(t => `<div class="flex items-center gap-2 bg-white px-3 py-1.5 rounded-lg border border-slate-100"><span class="font-mono text-[10px] text-slate-400">${t.time_bdt || ''}</span><span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 font-bold text-[10px]">${t.step || ''}</span><span class="truncate">${t.detail || ''}</span></div>`).join('');
    }
  } catch (e) {} finally {
    if (syncSpin) syncSpin.classList.add('hidden');
    if (syncTxt) syncTxt.textContent = 'Live synced · ' + new Date().toLocaleTimeString();
  }
}

async function loadData() {
  try {
    const [stRes, ldRes, vpsRes] = await Promise.all([
      fetch(`${API}/leads/staged`).then(r => r.json()),
      fetch(`${API}/leads`).then(r => r.json()),
      fetch(`${API}/vps/status`).then(r => r.json()),
    ]);
    stagedRows = stRes.data?.staged || [];
    const kpi = ldRes.data?.kpi || {};
    allPending = (ldRes.data?.leads || []).filter(l => l.status === 'Pending');
    const logs = ldRes.data?.outreach_logs || [];

    document.getElementById('badge-staged').textContent = stagedRows.length;
    document.getElementById('staged-count-badge').textContent = stagedRows.length;
    document.getElementById('badge-pending').textContent = allPending.length;
    document.getElementById('pending-tbl-count').textContent = allPending.length;

    document.getElementById('ov-staged').textContent = kpi.staged || 0;
    document.getElementById('ov-pending').textContent = kpi.pending || 0;
    document.getElementById('ov-today').textContent = kpi.today_sent || 0;
    document.getElementById('ov-replied').textContent = (kpi.replied || 0) + (kpi.interested || 0);
    if (document.getElementById('flow-step2')) document.getElementById('flow-step2').textContent = `${kpi.staged || 0} staged · ${kpi.pending || 0} pending`;
    if (document.getElementById('flow-step3')) document.getElementById('flow-step3').textContent = `${kpi.today_sent || 0} sent today`;
    if (document.getElementById('flow-step4')) document.getElementById('flow-step4').textContent = `${(kpi.replied || 0) + (kpi.interested || 0)} replied / interested`;
    const vps = vpsRes.data || {};
    document.getElementById('ov-agent').textContent = vps.is_online ? `ONLINE (v${vps.agent_version || '1.1.1'})` : 'OFFLINE';

    // VPS Card
    const ai = vps.agent?.ai_status || {};
    document.getElementById('vps-card').innerHTML = `
      <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
        <div class="p-4 rounded-xl bg-slate-50 border border-slate-100"><div class="text-slate-400">PonnoStack Agent</div><div class="font-extrabold text-sm mt-1">${vps.agent_status || 'OFFLINE'} · v${vps.agent_version || '-'}</div></div>
        <div class="p-4 rounded-xl bg-slate-50 border border-slate-100"><div class="text-slate-400">Gemini AI Brain</div><div class="font-extrabold text-sm mt-1">${ai.gemini_connected ? 'CONNECTED' : 'DISCONNECTED'} (${ai.ai_model || 'gemini-3.5-flash-lite'})</div></div>
        <div class="p-4 rounded-xl bg-slate-50 border border-slate-100"><div class="text-slate-400">Core-VPS Status</div><div class="font-extrabold text-sm mt-1">${vps.vps_status || 'OFFLINE'} (${vps.vps_mode || '-'})</div></div>
      </div>`;

    // Staged table
    const stBody = document.getElementById('staged-tbody');
    stBody.innerHTML = stagedRows.length ? stagedRows.map(s => `
      <tr class="hover:bg-slate-50">
        <td class="p-3"><input type="checkbox" class="staged-chk" value="${s.id}"></td>
        <td class="p-3"><div class="font-bold text-slate-900">${s.page_name}</div><a href="${s.clean_url}" target="_blank" class="text-emerald-700 hover:underline">${s.clean_url}</a></td>
        <td class="p-3"><span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 font-semibold">${s.keyword_matched || ''}</span></td>
        <td class="p-3"><span class="px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 font-bold">${s.source}</span></td>
        <td class="p-3 text-slate-600">${s.ai_reason || ''}</td>
        <td class="p-3 text-right whitespace-nowrap space-x-1">
          <button onclick="quickStageAction('import_selected', ${s.id}, this)" class="px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 font-bold cursor-pointer">Import</button>
          <button onclick="quickStageAction('reject_selected', ${s.id}, this)" class="px-2.5 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 font-bold cursor-pointer">Reject</button>
        </td>
      </tr>`).join('') : `<tr><td colspan="6" class="p-6 text-center text-slate-400">No staged leads waiting for review. Run an AI Hunt in Playbook!</td></tr>`;

    // Pending table
    const pBody = document.getElementById('pending-tbody');
    pBody.innerHTML = allPending.length ? allPending.map((l, idx) => `
      <tr class="hover:bg-slate-50">
        <td class="p-3 text-slate-400 font-bold">${idx + 1}</td>
        <td class="p-3"><div class="font-bold">${l.page_name}</div><a href="${l.clean_url}" target="_blank" class="text-emerald-700 hover:underline">${l.clean_url}</a></td>
        <td class="p-3"><a href="${l.messenger_url}" target="_blank" class="text-blue-600 hover:underline">${l.messenger_url}</a></td>
        <td class="p-3"><span class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 font-bold">${l.status}</span></td>
        <td class="p-3"><button onclick="deleteLead(${l.id})" class="text-rose-600 hover:underline font-bold">Delete</button></td>
      </tr>`).join('') : `<tr><td colspan="5" class="p-6 text-center text-slate-400">Pending queue is empty.</td></tr>`;

    // QuicklyTool
    document.getElementById('qt-today').textContent = kpi.today_sent || 0;
    document.getElementById('qt-pending').textContent = allPending.length;
    document.getElementById('qt-target').textContent = allPending.length ? `${allPending[0].page_name} — ${allPending[0].clean_url}` : 'No pending leads';
    document.getElementById('qt-meta').innerHTML = allPending.length ? `<a href="${allPending[0].clean_url}" target="_blank" class="text-emerald-700 hover:underline font-semibold">Open FB Page</a> · ${allPending[0].notes || allPending[0].niche || ''}` : '';
    document.getElementById('qt-launch-btn').disabled = allPending.length === 0;
    updateQtPreview();

    // Analytics
    document.getElementById('analytics-kpis').innerHTML = [
      ['Pending', kpi.pending || 0], ['Sent Total', kpi.sent || 0], ['Today Sent', kpi.today_sent || 0],
      ['Month Sent', kpi.month_sent || 0], ['Replied', kpi.replied || 0], ['Interested', kpi.interested || 0]
    ].map(([lbl, val]) => `<div class="bg-white p-4 rounded-2xl border border-slate-200"><div class="text-[11px] text-slate-500">${lbl}</div><div class="text-xl font-extrabold text-slate-900 mt-1">${val}</div></div>`).join('');

    document.getElementById('logs-tbody').innerHTML = logs.length ? logs.map(lg => `
      <tr><td class="p-2.5">${lg.sent_date}</td><td class="p-2.5">${lg.sent_time}</td><td class="p-2.5 font-semibold">${lg.page_name || lg.page_url}</td><td class="p-2.5">${lg.template_used}</td></tr>`).join('') : `<tr><td colspan="4" class="p-4 text-center text-slate-400">No outreach logs yet.</td></tr>`;
  } catch (e) {}
}

function toggleAllStaged(master) {
  document.querySelectorAll('.staged-chk').forEach(c => c.checked = master.checked);
}

async function quickStageAction(action, id, btn) {
  setBtnLoading(btn, true, '...');
  try {
    const r = await fetch(`${API}/leads/import`, {
      method: 'POST', headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({ action, ids: [id] })
    });
    const j = await r.json();
    toast(j.message || 'Done');
    await loadData();
  } finally { setBtnLoading(btn, false); }
}

async function importStaged(action, btn) {
  const ids = Array.from(document.querySelectorAll('.staged-chk:checked')).map(c => parseInt(c.value, 10));
  if ((action === 'import_selected' || action === 'reject_selected') && !ids.length) {
    return toast('Select at least 1 lead first', 'err');
  }
  setBtnLoading(btn, true, 'Processing...');
  try {
    const r = await fetch(`${API}/leads/import`, {
      method: 'POST', headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({ action, ids })
    });
    const j = await r.json();
    toast(j.message || 'Done');
    await loadData();
  } finally { setBtnLoading(btn, false); }
}

async function saveManualLinks(btn) {
  const raw = document.getElementById('manual-links-input').value.trim();
  if (!raw) return toast('Paste Facebook URLs first', 'err');
  btn.disabled = true;
  try {
    const r = await fetch(`${API}/leads/add`, {
      method: 'POST', headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({ urls: raw })
    });
    const j = await r.json();
    toast(j.message || 'Saved');
    document.getElementById('manual-links-input').value = '';
    loadData();
  } finally { btn.disabled = false; }
}

async function deleteLead(id) {
  await fetch(`${API}/leads/delete`, { method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({ id }) });
  loadData();
}

async function deleteAllPending(btn) {
  btn.disabled = true;
  try {
    await fetch(`${API}/leads/delete`, { method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({ action: 'delete_all_pending' }) });
    toast('Cleared Pending queue');
    loadData();
  } finally { btn.disabled = false; }
}

function updateQtPreview() {
  const tplKey = document.getElementById('qt-tpl')?.value || 'dm_with_link';
  const tplId = tplKey === 'dm_no_link' ? 'tpl-dm1' : 'tpl-dm2';
  const box = document.getElementById('qt-preview');
  if (box) box.value = document.getElementById(tplId)?.textContent || '';
}

async function openAndCopyNext(btn) {
  if (!allPending.length) return;
  const lead = allPending[0];
  const tplKey = document.getElementById('qt-tpl').value;
  const msg = document.getElementById('qt-preview')?.value || '';
  if (btn) btn.disabled = true;
  try {
    await navigator.clipboard.writeText(msg).catch(() => {});
    window.open(lead.messenger_url, '_blank');
    await markCurrentLead('Sent', tplKey);
  } finally { if (btn) btn.disabled = false; }
}

async function markCurrentLead(status, tpl = 'dm_with_link', btn = null) {
  if (!allPending.length) return;
  const lead = allPending[0];
  if (btn) btn.disabled = true;
  try {
    await fetch(`${API}/leads/status`, {
      method: 'POST', headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({ id: lead.id, status, template_used: tpl })
    });
    toast(`${lead.page_name} marked ${status}`);
    await loadData();
  } finally { if (btn) btn.disabled = false; }
}

let savedKeywordsAll = [];
let libFilter = 'all';
const selectedLibKeywords = new Set();
let researchedKeywords = [];
let resFilter = 'all';
const selectedResKeywords = new Set();

function toggleLibKw(cb) {
  if (cb.checked) selectedLibKeywords.add(cb.value);
  else selectedLibKeywords.delete(cb.value);
  const cntEl = document.getElementById('kw-lib-sel-cnt');
  if (cntEl) cntEl.textContent = selectedLibKeywords.size;
}

function toggleResKw(cb) {
  const key = `${cb.dataset.mt}|${cb.dataset.kw}`;
  if (cb.checked) selectedResKeywords.add(key);
  else selectedResKeywords.delete(key);
}

function setLibFilter(f) {
  libFilter = f;
  document.querySelectorAll('.lib-flt').forEach(b => {
    b.className = b.dataset.f === f
      ? 'lib-flt px-2.5 py-1 rounded-full bg-emerald-700 text-white cursor-pointer'
      : 'lib-flt px-2.5 py-1 rounded-full bg-slate-100 text-slate-600 cursor-pointer';
  });
  renderKeywordsLib();
}

function renderKeywordsLib() {
  const list = libFilter === 'all' ? savedKeywordsAll : savedKeywordsAll.filter(k => k.method_type === libFilter);
  document.getElementById('kw-lib-count').textContent = list.length;
  document.getElementById('kw-lib-grid').innerHTML = list.length ? list.map(k => {
    const isChk = selectedLibKeywords.has(k.keyword) ? 'checked' : '';
    return `
    <div class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl bg-slate-50 border border-slate-200">
      <label class="flex items-center gap-2 min-w-0 cursor-pointer">
        <input type="checkbox" class="kw-lib-chk accent-emerald-700" value="${k.keyword}" ${isChk} onchange="toggleLibKw(this)">
        <span class="truncate font-semibold text-slate-800">${k.keyword}</span>
      </label>
      <div class="flex items-center gap-2 shrink-0">
        <span class="px-1.5 py-0.5 rounded bg-white border border-slate-200 text-[10px] text-slate-500">${k.method_type}</span>
        <button onclick="deleteKeyword(${k.id})" class="text-rose-600 hover:underline text-[11px] font-bold">×</button>
      </div>
    </div>`;
  }).join('') : '<div class="text-slate-400">No keywords in this tag.</div>';
}

async function loadKeywordsLib() {
  try {
    const r = await fetch(`${API}/leads/keywords`);
    const j = await r.json();
    savedKeywordsAll = j.data?.keywords || [];
    renderKeywordsLib();
  } catch (e) {}
}

function setResFilter(f) {
  resFilter = f;
  document.querySelectorAll('.res-flt').forEach(b => {
    b.className = b.dataset.f === f
      ? 'res-flt px-2.5 py-1 rounded-full bg-emerald-700 text-white cursor-pointer'
      : 'res-flt px-2.5 py-1 rounded-full bg-slate-100 text-slate-600 cursor-pointer';
  });
  renderResearched();
}

function renderResearched() {
  const list = resFilter === 'all' ? researchedKeywords : researchedKeywords.filter(k => k.method_type === resFilter);
  document.getElementById('kw-res-list').innerHTML = list.length ? list.map((k, idx) => {
    const key = `${k.method_type}|${k.keyword}`;
    const isChk = selectedResKeywords.has(key) ? 'checked' : '';
    return `
    <label class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 cursor-pointer">
      <span class="flex items-center gap-2 min-w-0">
        <input type="checkbox" class="kw-res-chk accent-emerald-700" data-idx="${idx}" data-kw="${k.keyword}" data-mt="${k.method_type}" ${isChk} onchange="toggleResKw(this)">
        <span class="truncate font-semibold text-slate-800">${k.keyword}</span>
      </span>
      <span class="px-1.5 py-0.5 rounded bg-white border border-slate-200 text-[10px] text-emerald-700 font-bold shrink-0">${k.method_type}</span>
    </label>`;
  }).join('') : '<div class="text-slate-400">No researched keywords for this tag.</div>';
}

async function researchKeywordsAI(btn) {
  const topic = document.getElementById('kw-res-topic').value.trim();
  const st = document.getElementById('kw-res-status');
  const box = document.getElementById('kw-res-box');
  setBtnLoading(btn, true, 'Researching with Gemini...');
  st.classList.remove('hidden');
  st.textContent = 'Gemini AI is researching tagged keywords across Meta Ads, FB Search & Google Maps...';
  try {
    const r = await fetch(`${API}/leads/keywords/research`, {
      method: 'POST', headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({ topic })
    });
    const j = await r.json();
    const bid = j.data?.batch_id;
    let tries = 0;
    const iv = setInterval(async () => {
      tries++;
      const hr = await fetch(`${API}/leads/hunt-status`).then(x => x.json());
      const job = hr.data?.job;
      const readyEv = (job?.timeline || []).find(t => t.step === 'KEYWORDS_READY' && Array.isArray(t.keywords));
      if (job && job.batch_id === bid && readyEv) {
        clearInterval(iv);
        researchedKeywords = readyEv.keywords;
        selectedResKeywords.clear();
        researchedKeywords.forEach(k => selectedResKeywords.add(`${k.method_type}|${k.keyword}`));
        st.textContent = `Found ${researchedKeywords.length} tagged keywords! Filter by tag below and click Import.`;
        box.classList.remove('hidden');
        setResFilter('all');
        setBtnLoading(btn, false);
        toast(`Researched ${researchedKeywords.length} tagged keywords!`);
      } else if (tries >= 12) {
        clearInterval(iv);
        st.textContent = 'Research timed out. Please try again.';
        setBtnLoading(btn, false);
      }
    }, 1500);
  } catch (e) { setBtnLoading(btn, false); }
}

async function importResearched(mode, btn) {
  let payload = [];
  if (mode === 'filtered') {
    payload = resFilter === 'all' ? researchedKeywords : researchedKeywords.filter(k => k.method_type === resFilter);
  } else {
    payload = Array.from(selectedResKeywords).map(s => {
      const idx = s.indexOf('|');
      return { method_type: s.slice(0, idx), keyword: s.slice(idx + 1) };
    });
  }
  if (!payload.length) return toast('No keywords to import', 'err');
  setBtnLoading(btn, true, 'Importing...');
  try {
    const r = await fetch(`${API}/leads/keywords/import`, {
      method: 'POST', headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({ keywords: payload })
    });
    const j = await r.json();
    toast(j.message || 'Imported!');
    await loadKeywordsLib();
  } finally { setBtnLoading(btn, false); }
}

async function saveManualKeywords(btn) {
  const kws = [1,2,3,4,5].map(i => document.getElementById(`mkw-${i}`).value.trim()).filter(Boolean);
  if (!kws.length) return toast('Enter at least 1 keyword', 'err');
  const method_type = document.getElementById('mkw-method').value;
  btn.disabled = true;
  try {
    const r = await fetch(`${API}/leads/keywords/import`, {
      method: 'POST', headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({ keywords: kws, method_type })
    });
    const j = await r.json();
    toast(j.message || 'Keywords imported');
    [1,2,3,4,5].forEach(i => document.getElementById(`mkw-${i}`).value = '');
    loadKeywordsLib();
  } finally { btn.disabled = false; }
}

async function deleteKeyword(id) {
  await fetch(`${API}/leads/keywords/delete`, { method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({ id }) });
  loadKeywordsLib();
}

function loadSelectedIntoHunter() {
  const picked = Array.from(selectedLibKeywords).slice(0, 5);
  if (!picked.length) return toast('Select 1–5 keywords first', 'err');
  for (let i = 0; i < 5; i++) {
    document.getElementById(`kw-${i+1}`).value = picked[i] || '';
  }
  switchTab('playbook');
  toast(`Loaded ${picked.length} keywords into AI Lead Hunter!`);
}

let analyticsMonth = new Date().toISOString().slice(0, 7);
let chartMonthly = null;
let chartWeekly = null;

function shiftAnalyticsMonth(delta) {
  const [y, m] = analyticsMonth.split('-').map(Number);
  const d = new Date(Date.UTC(y, m - 1 + delta, 1));
  analyticsMonth = d.toISOString().slice(0, 7);
  loadAnalytics();
}

async function loadAnalytics() {
  try {
    const r = await fetch(`${API}/leads/analytics?month=${encodeURIComponent(analyticsMonth)}`);
    const j = await r.json();
    const d = j.data || {};
    const s = d.summary || {};
    const dailyMap = d.daily_map || {};
    const weekly = d.weekly_series || [];

    document.getElementById('an-month-label').textContent = d.month || analyticsMonth;
    document.getElementById('an-month-sent').textContent = s.month_sent ?? 0;
    document.getElementById('an-month-avg').textContent = `${s.month_avg ?? 0} / day avg`;
    document.getElementById('an-week-sent').textContent = s.week_sent ?? 0;
    document.getElementById('an-week-avg').textContent = `${s.week_avg ?? 0} / day avg`;
    document.getElementById('an-today-sent').textContent = s.today_sent ?? 0;
    document.getElementById('an-year-sent').textContent = s.year_sent ?? 0;
    document.getElementById('an-year-avg').textContent = `${s.year_avg_mo ?? 0} / mo avg`;

    // Build Monthly Chart
    const daysInMo = d.days_in_month || 30;
    const mLabels = [];
    const mVals = [];
    for (let day = 1; day <= daysInMo; day++) {
      const ds = `${d.month}-${String(day).padStart(2, '0')}`;
      mLabels.push(String(day));
      mVals.push(dailyMap[ds] || 0);
    }
    if (window.Chart) {
      if (chartMonthly) chartMonthly.destroy();
      chartMonthly = new Chart(document.getElementById('chart-monthly'), {
        type: 'bar',
        data: { labels: mLabels, datasets: [{ label: 'Leads Sent', data: mVals, backgroundColor: '#059669', borderRadius: 5 }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
      });

      if (chartWeekly) chartWeekly.destroy();
      chartWeekly = new Chart(document.getElementById('chart-weekly'), {
        type: 'line',
        data: { labels: weekly.map(x => x.label), datasets: [{ label: 'Sent', data: weekly.map(x => x.count), borderColor: '#2563eb', backgroundColor: 'rgba(37,99,235,0.12)', fill: true, tension: 0.3 }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
      });
    }

    // Build Calendar Grid
    const [yr, mo] = (d.month || analyticsMonth).split('-').map(Number);
    const firstDow = new Date(yr, mo - 1, 1).getDay();
    let calHtml = '';
    for (let e = 0; e < firstDow; e++) {
      calHtml += `<div class="p-2 rounded-xl bg-slate-50/60 border border-transparent"></div>`;
    }
    for (let day = 1; day <= daysInMo; day++) {
      const ds = `${d.month}-${String(day).padStart(2, '0')}`;
      const cnt = dailyMap[ds] || 0;
      const cls = cnt >= 35 ? 'bg-emerald-600 text-white border-emerald-700'
        : cnt >= 15 ? 'bg-emerald-100 text-emerald-900 border-emerald-300'
        : cnt > 0 ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
        : 'bg-slate-50 text-slate-500 border-slate-200';
      calHtml += `<div class="p-2 rounded-xl border ${cls} flex flex-col justify-between min-h-[56px]">
        <span class="text-[11px] font-extrabold">${day}</span>
        <span class="text-[10px] font-bold">${cnt > 0 ? cnt + ' sent' : '0'}</span>
      </div>`;
    }
    document.getElementById('an-calendar-grid').innerHTML = calHtml;
  } catch (e) {}
}

// ==================== DEPT 2 · SOCIAL AUTO-POSTER JS ====================
let socialState = {
  posts: [],
  presets: [],
  selectedPreset: 'minimal_saas',
  next_slot: null,
  settings: null,
  activeDraftId: null,
  filter: 'ALL',
  settingsLoaded: false,
};

function selectSocialPreset(presetId) {
  socialState.selectedPreset = presetId;
  renderSocialPresetCards();
}

function renderSocialPresetCards() {
  const box = document.getElementById('soc-preset-cards');
  const sum = document.getElementById('soc-preset-summary');
  if (!box || !socialState.presets.length) return;
  const activeObj = socialState.presets.find(x => x.id === socialState.selectedPreset) || socialState.presets[0];
  if (sum && activeObj) sum.textContent = activeObj.summary;
  box.innerHTML = socialState.presets.map(pr => {
    const active = pr.id === socialState.selectedPreset;
    return `<button type="button" onclick="selectSocialPreset('${pr.id}')"
      class="text-left p-2.5 rounded-xl border text-[11px] font-bold transition ${
        active
          ? 'bg-emerald-50 border-emerald-500 text-emerald-900 shadow-xs'
          : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-50'
      }">${pr.name}</button>`;
  }).join('');
}

function toggleSocialSettings() {
  document.getElementById('social-settings-card')?.classList.toggle('hidden');
}

function setSocialFilter(f) {
  socialState.filter = f;
  document.querySelectorAll('.soc-filt-btn').forEach(b => {
    const active = b.dataset.sfilt === f;
    b.className = 'soc-filt-btn px-3 py-1.5 rounded-lg ' + (active ? 'bg-emerald-700 text-white' : 'bg-slate-100 text-slate-700');
  });
  renderSocialPostsList();
}

async function loadSocialOverview() {
  try {
    const startDate = document.getElementById('soc-start-date')?.value || '';
    const qs = startDate ? `?start_date=${encodeURIComponent(startDate)}` : '';
    const res = await fetch(`${API}/social/overview${qs}`).then(r => r.json());
    if (!res.success || !res.data) return;
    const d = res.data;
    socialState.posts = d.posts || [];
    socialState.next_slot = d.next_slot || null;
    socialState.settings = d.settings || null;
    if (Array.isArray(d.layout_presets) && d.layout_presets.length) {
      socialState.presets = d.layout_presets;
    }

    const kpi = d.kpi || {};
    document.getElementById('soc-kpi-sched').textContent = kpi.scheduled || 0;
    document.getElementById('soc-kpi-pub').textContent = kpi.published || 0;
    document.getElementById('soc-kpi-fail').textContent = kpi.failed || 0;
    document.getElementById('soc-kpi-limit').textContent = `${d.settings?.daily_limit || 3} / day`;
    document.getElementById('badge-social-sched').textContent = kpi.scheduled || 0;

    const fbPill = document.getElementById('social-fb-pill');
    if (d.settings?.fb_page_id && d.settings?.has_fb_token) {
      fbPill.textContent = `FB Connected · Page ${d.settings.fb_page_id}`;
      fbPill.className = 'px-3 py-1.5 rounded-xl text-xs font-bold bg-emerald-50 text-emerald-800 border border-emerald-200';
    } else {
      fbPill.textContent = 'FB Page: Add Page ID & Token in Setup';
      fbPill.className = 'px-3 py-1.5 rounded-xl text-xs font-bold bg-amber-50 text-amber-800 border border-amber-200';
    }

    if (!socialState.settingsLoaded && d.settings) {
      socialState.settingsLoaded = true;
      document.getElementById('soc-caption-prompt').value = d.settings.caption_prompt || d.settings.universal_prompt || '';
      document.getElementById('soc-image-design-prompt').value = d.settings.image_design_prompt || '';
      const defSel = document.getElementById('soc-default-preset');
      defSel.innerHTML = socialState.presets.map(pr => `<option value="${pr.id}">${pr.name}</option>`).join('');
      defSel.value = d.settings.default_layout_preset || 'minimal_saas';
      socialState.selectedPreset = d.settings.default_layout_preset || 'minimal_saas';
      document.getElementById('soc-daily-limit').value = d.settings.daily_limit || 3;
      const slots = d.settings.slot_times || ['10:00', '15:00', '20:00'];
      document.getElementById('soc-slot-1').value = slots[0] || '10:00';
      document.getElementById('soc-slot-2').value = slots[1] || '15:00';
      document.getElementById('soc-slot-3').value = slots[2] || '20:00';
      document.getElementById('soc-fb-page-id').value = d.settings.fb_page_id || '';
      document.getElementById('soc-auto-publish').checked = !!d.settings.auto_publish_enabled;
    }
    renderSocialPresetCards();

    if (d.next_slot) {
      document.getElementById('soc-next-slot-pill').textContent = `Next Auto-Slot: ${d.next_slot.display_label}`;
    }

    const genPost = socialState.posts.find(p => p.status === 'GENERATING');
    const draftPost = socialState.posts.find(p => p.status === 'DRAFT');
    const genBanner = document.getElementById('soc-gen-banner');
    const draftPanel = document.getElementById('soc-draft-panel');

    if (genPost) {
      genBanner.classList.remove('hidden');
      document.getElementById('soc-gen-banner-text').textContent =
        `Generating Post #${genPost.id} (${genPost.regenerate_mode || 'both'} · preset: ${genPost.layout_preset || 'minimal_saas'}) via PonnoStack Agent...`;
    } else {
      genBanner.classList.add('hidden');
    }

    if (draftPost) {
      const isNewDraft = socialState.activeDraftId !== Number(draftPost.id);
      socialState.activeDraftId = Number(draftPost.id);
      draftPanel.classList.remove('hidden');

      const imgEl = document.getElementById('soc-draft-img');
      const noImg = document.getElementById('soc-draft-noimg');
      if (draftPost.image_full_url) {
        imgEl.src = draftPost.image_full_url + '?t=' + Date.now();
        imgEl.classList.remove('hidden');
        noImg.classList.add('hidden');
      } else {
        imgEl.classList.add('hidden');
        noImg.classList.remove('hidden');
      }
      document.getElementById('soc-draft-provider').textContent =
        `${draftPost.layout_preset || 'minimal_saas'}${draftPost.image_provider ? ' · ' + draftPost.image_provider : ''}`;

      if (isNewDraft || !document.getElementById('soc-draft-caption').value.trim()) {
        document.getElementById('soc-draft-caption').value = draftPost.caption || '';
      }
      if (d.next_slot && (isNewDraft || !document.getElementById('soc-draft-date').value)) {
        document.getElementById('soc-draft-date').value = d.next_slot.scheduled_date;
        document.getElementById('soc-draft-time').value = d.next_slot.time_hhmm;
      }
    } else {
      socialState.activeDraftId = null;
      draftPanel.classList.add('hidden');
    }

    renderSocialPostsList();
  } catch (e) {}
}

function renderSocialPostsList() {
  const box = document.getElementById('soc-posts-list');
  if (!box) return;
  const f = socialState.filter;
  const rows = socialState.posts.filter(p => f === 'ALL' || p.status === f);
  if (!rows.length) {
    box.innerHTML = '<div class="py-8 text-center text-xs text-slate-400">No posts in this view yet. Generate your first post above!</div>';
    return;
  }

  const badgeMap = {
    GENERATING: 'bg-amber-100 text-amber-800',
    DRAFT: 'bg-slate-100 text-slate-700',
    SCHEDULED: 'bg-indigo-100 text-indigo-800',
    PUBLISHING: 'bg-blue-100 text-blue-800 animate-pulse',
    PUBLISHED: 'bg-emerald-100 text-emerald-800',
    FAILED: 'bg-rose-100 text-rose-800',
  };

  box.innerHTML = rows.map(p => `
    <div class="p-3.5 rounded-xl border border-slate-200 bg-slate-50/60 flex flex-col sm:flex-row gap-3.5 items-start">
      <div class="w-20 h-20 rounded-xl bg-white border border-slate-200 overflow-hidden shrink-0 flex items-center justify-center">
        ${p.image_full_url
          ? `<img src="${p.image_full_url}" class="w-full h-full object-cover" loading="lazy">`
          : '<span class="text-[10px] text-slate-400">No Img</span>'}
      </div>
      <div class="flex-1 min-w-0 space-y-1.5">
        <div class="flex flex-wrap items-center gap-2">
          <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold ${badgeMap[p.status] || 'bg-slate-100'}">${p.status}</span>
          ${p.scheduled_at_bdt
            ? `<span class="text-[11px] font-bold text-slate-700">📅 ${p.scheduled_at_bdt} BDT (Slot ${p.slot_index}/${socialState.settings?.daily_limit || 3})</span>`
            : `<span class="text-[11px] text-slate-400">Not scheduled yet</span>`}
          ${p.fb_post_url
            ? `<a href="${p.fb_post_url}" target="_blank" class="text-[11px] font-bold text-emerald-700 hover:underline">View on Facebook &rarr;</a>`
            : ''}
        </div>
        <div class="text-xs text-slate-700 whitespace-pre-line line-clamp-3">${(p.caption || p.topic_hint || '(Generating...)').replace(/</g, '&lt;')}</div>
        ${p.error_message ? `<div class="text-[11px] text-rose-700 bg-rose-50 px-2.5 py-1 rounded-lg border border-rose-200">${p.error_message.replace(/</g, '&lt;')}</div>` : ''}
      </div>
      <div class="flex sm:flex-col gap-1.5 shrink-0 text-[11px] font-bold">
        ${['SCHEDULED','FAILED'].includes(p.status)
          ? `<button onclick="socialPostAction(${p.id}, '${p.status === 'FAILED' ? 'retry' : 'post_now'}')" class="px-2.5 py-1.5 rounded-lg bg-emerald-700 text-white hover:bg-emerald-800">${p.status === 'FAILED' ? 'Retry Now' : 'Post Now'}</button>`
          : ''}
        ${['SCHEDULED','FAILED','DRAFT'].includes(p.status)
          ? `<button onclick="editSocialCaption(${p.id})" class="px-2.5 py-1.5 rounded-lg bg-white border border-slate-300 text-slate-700 hover:bg-slate-100">Edit Text</button>`
          : ''}
        <button onclick="deleteSocialPost(${p.id})" class="px-2.5 py-1.5 rounded-lg bg-rose-50 text-rose-700 hover:bg-rose-100">Delete</button>
      </div>
    </div>
  `).join('');
}

async function saveSocialSettings() {
  const payload = {
    caption_prompt: document.getElementById('soc-caption-prompt').value,
    image_design_prompt: document.getElementById('soc-image-design-prompt').value,
    default_layout_preset: document.getElementById('soc-default-preset').value || 'minimal_saas',
    daily_limit: Number(document.getElementById('soc-daily-limit').value || 3),
    slot_times: [
      document.getElementById('soc-slot-1').value || '10:00',
      document.getElementById('soc-slot-2').value || '15:00',
      document.getElementById('soc-slot-3').value || '20:00',
    ],
    fb_page_id: document.getElementById('soc-fb-page-id').value.trim(),
    fb_page_access_token: document.getElementById('soc-fb-token').value.trim(),
    auto_publish_enabled: document.getElementById('soc-auto-publish').checked,
  };
  const res = await fetch(`${API}/social/settings`, {
    method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload)
  }).then(r => r.json());
  if (res.success) {
    document.getElementById('soc-fb-token').value = '';
    toast('Presets & FB Settings saved!');
    loadSocialOverview();
  } else {
    toast(res.message || 'Failed to save settings', 'err');
  }
}

async function startSocialGenerate(mode = 'both') {
  const captionHint = document.getElementById('soc-caption-hint').value.trim();
  const imageHint = document.getElementById('soc-image-hint').value.trim();
  const body = {
    caption_hint: captionHint,
    image_hint: imageHint,
    layout_preset: socialState.selectedPreset || 'minimal_saas',
    regenerate_mode: mode,
  };
  if (mode !== 'both' && socialState.activeDraftId) {
    body.post_id = socialState.activeDraftId;
  }
  const res = await fetch(`${API}/social/generate`, {
    method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body)
  }).then(r => r.json());
  if (res.success) {
    const label = mode === 'image_only' ? 'Regenerating image only...' : (mode === 'caption_only' ? 'Regenerating caption only...' : 'Queued image + caption generation!');
    toast(label);
    loadSocialOverview();
  } else {
    toast(res.message || 'Generation failed', 'err');
  }
}

async function uploadSocialImage(input) {
  if (!input.files || !input.files[0]) return;
  const fd = new FormData();
  fd.append('image', input.files[0]);
  if (socialState.activeDraftId) fd.append('post_id', String(socialState.activeDraftId));
  const res = await fetch(`${API}/social/upload-image`, { method: 'POST', body: fd }).then(r => r.json());
  input.value = '';
  if (res.success) {
    toast('Image uploaded!');
    loadSocialOverview();
  } else {
    toast(res.message || 'Upload failed', 'err');
  }
}

async function approveAndNextSocial() {
  const caption = document.getElementById('soc-draft-caption').value.trim();
  if (!caption) { toast('Please enter a marketing caption', 'err'); return; }
  const res = await fetch(`${API}/social/schedule`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      post_id: socialState.activeDraftId || 0,
      caption,
      scheduled_date: document.getElementById('soc-draft-date').value,
      scheduled_time: document.getElementById('soc-draft-time').value,
    })
  }).then(r => r.json());
  if (res.success) {
    toast(res.message || 'Post scheduled! Ready for next post.');
    socialState.activeDraftId = null;
    document.getElementById('soc-caption-hint').value = '';
    document.getElementById('soc-image-hint').value = '';
    document.getElementById('soc-draft-caption').value = '';
    document.getElementById('soc-draft-date').value = '';
    loadSocialOverview();
  } else {
    toast(res.message || 'Failed to schedule post', 'err');
  }
}

async function discardActiveDraft() {
  if (!socialState.activeDraftId) return;
  await deleteSocialPost(socialState.activeDraftId);
  socialState.activeDraftId = null;
}

async function socialPostAction(postId, action) {
  const res = await fetch(`${API}/social/post-update`, {
    method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ post_id: postId, action })
  }).then(r => r.json());
  if (res.success) { toast(res.message || 'Updated'); loadSocialOverview(); }
  else toast(res.message || 'Error', 'err');
}

async function editSocialCaption(postId) {
  const post = socialState.posts.find(p => Number(p.id) === Number(postId));
  if (!post) return;
  const updated = prompt('Edit Marketing Caption:', post.caption || '');
  if (updated === null || !updated.trim()) return;
  const res = await fetch(`${API}/social/post-update`, {
    method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ post_id: postId, action: 'edit', caption: updated.trim() })
  }).then(r => r.json());
  if (res.success) { toast('Caption updated!'); loadSocialOverview(); }
}

async function deleteSocialPost(postId) {
  if (!confirm('Delete this social post?')) return;
  const res = await fetch(`${API}/social/post-delete`, {
    method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ post_id: postId })
  }).then(r => r.json());
  if (res.success) { toast('Deleted'); loadSocialOverview(); }
}

lucide.createIcons();
if (window.location.hash && document.getElementById('tab-' + window.location.hash.slice(1))) {
  switchTab(window.location.hash.slice(1));
}
loadData();
loadKeywordsLib();
loadAnalytics();
loadSocialOverview();
pollHuntStatus();
setInterval(pollHuntStatus, 4000);
setInterval(loadData, 10000);
setInterval(loadSocialOverview, 5000);
setInterval(tickHuntClock, 1000);
</script>
</body>
</html>
