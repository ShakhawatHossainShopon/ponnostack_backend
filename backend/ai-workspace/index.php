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
<body class="min-h-screen flex flex-col md:flex-row bg-slate-50 text-slate-900 overflow-x-hidden">

<!-- Mobile Top App Bar (md:hidden) -->
<header class="md:hidden sticky top-0 z-40 h-14 px-3 bg-white/95 backdrop-blur border-b border-slate-200 flex items-center justify-between gap-2 shrink-0">
  <div class="flex items-center gap-2.5 min-w-0">
    <button type="button" onclick="toggleMobileSidebar(true)" class="w-9 h-9 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 flex items-center justify-center shrink-0 cursor-pointer" aria-label="Open menu">
      <i data-lucide="menu" class="w-5 h-5"></i>
    </button>
    <div class="min-w-0">
      <div id="mob-top-title" class="text-xs font-extrabold text-slate-900 truncate">AI Workspace</div>
      <div class="text-[10px] font-bold text-emerald-700">v<?= htmlspecialchars($appVersion) ?> · PonnoStack</div>
    </div>
  </div>
  <div class="flex items-center gap-1.5 shrink-0">
    <button type="button" onclick="manualRefresh(this)" class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold flex items-center gap-1 cursor-pointer">
      <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>
    </button>
    <a href="../admin/index.php?page=dashboard" class="px-2.5 py-1.5 rounded-lg bg-emerald-50 text-emerald-800 border border-emerald-200 text-[11px] font-bold">Admin</a>
  </div>
</header>

<!-- Mobile Drawer Backdrop -->
<div id="mobile-drawer-backdrop" onclick="toggleMobileSidebar(false)" class="hidden fixed inset-0 bg-slate-900/50 backdrop-blur-[1px] z-40 md:hidden"></div>

<!-- Sidebar (Desktop Sticky + Mobile Slide-Over Drawer) -->
<aside id="ai-sidebar" class="fixed inset-y-0 left-0 z-50 w-72 -translate-x-full md:translate-x-0 md:sticky md:top-0 md:w-64 bg-white border-r border-slate-200 flex flex-col justify-between shrink-0 h-screen overflow-y-auto transition-transform duration-200 ease-out">
  <div>
    <div class="h-16 px-4 md:px-5 flex items-center justify-between border-b border-slate-100">
      <div class="flex items-center space-x-2.5">
        <div class="w-9 h-9 rounded-xl bg-emerald-700 text-white flex items-center justify-center font-extrabold shadow-sm">
          <i data-lucide="bot" class="w-5 h-5"></i>
        </div>
        <div>
          <div class="text-sm font-extrabold text-slate-900 leading-tight">AI Workspace</div>
          <span class="text-[10px] font-bold text-emerald-700 uppercase tracking-wider">v<?= htmlspecialchars($appVersion) ?> · Light Mode</span>
        </div>
      </div>
      <button type="button" onclick="toggleMobileSidebar(false)" class="md:hidden w-8 h-8 rounded-lg bg-slate-100 text-slate-600 flex items-center justify-center cursor-pointer" aria-label="Close menu">
        <i data-lucide="x" class="w-4 h-4"></i>
      </button>
    </div>

    <div class="p-3 space-y-1">
      <div class="px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Workspace</div>
      <button onclick="switchTab('overview')" id="nav-overview" class="nav-item active w-full flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-xs border border-transparent hover:bg-slate-50 text-left cursor-pointer">
        <i data-lucide="layout-dashboard" class="w-4 h-4"></i> Overview
      </button>
      <button onclick="switchTab('vps')" id="nav-vps" class="nav-item w-full flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-xs border border-transparent hover:bg-slate-50 text-left cursor-pointer">
        <i data-lucide="cpu" class="w-4 h-4"></i> VPS &amp; AI Brain
      </button>

      <div class="px-3 pt-4 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Dept 1 · Lead Dept</div>
      <button onclick="switchTab('playbook')" id="nav-playbook" class="nav-item w-full flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-xs border border-transparent hover:bg-slate-50 text-left cursor-pointer">
        <i data-lucide="sparkles" class="w-4 h-4"></i> AI Lead Hunter
      </button>
      <button onclick="switchTab('templates')" id="nav-templates" class="nav-item w-full flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-xs border border-transparent hover:bg-slate-50 text-left cursor-pointer">
        <i data-lucide="message-square-text" class="w-4 h-4"></i> Outreach Templates
      </button>
      <button onclick="switchTab('keywords')" id="nav-keywords" class="nav-item w-full flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-xs border border-transparent hover:bg-slate-50 text-left cursor-pointer">
        <i data-lucide="key-round" class="w-4 h-4"></i> Keywords &amp; AI Research
      </button>
      <button onclick="switchTab('get_fb')" id="nav-get_fb" class="nav-item w-full flex items-center justify-between px-3 py-2.5 rounded-xl text-xs border border-transparent hover:bg-slate-50 text-left cursor-pointer">
        <span class="flex items-center gap-2.5"><i data-lucide="inbox" class="w-4 h-4"></i> Get FB Profile</span>
        <span id="badge-staged" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">0</span>
      </button>
      <button onclick="switchTab('quickly')" id="nav-quickly" class="nav-item w-full flex items-center justify-between px-3 py-2.5 rounded-xl text-xs border border-transparent hover:bg-slate-50 text-left cursor-pointer">
        <span class="flex items-center gap-2.5"><i data-lucide="send" class="w-4 h-4"></i> QuicklyTool</span>
        <span id="badge-pending" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">0</span>
      </button>
      <button onclick="switchTab('analytics')" id="nav-analytics" class="nav-item w-full flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-xs border border-transparent hover:bg-slate-50 text-left cursor-pointer">
        <i data-lucide="bar-chart-3" class="w-4 h-4"></i> Analytics
      </button>

      <div class="px-3 pt-4 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Dept 2 · Social Dept</div>
      <button onclick="switchTab('social')" id="nav-social" class="nav-item w-full flex items-center justify-between px-3 py-2.5 rounded-xl text-xs border border-transparent hover:bg-slate-50 text-left cursor-pointer">
        <span class="flex items-center gap-2.5"><i data-lucide="image" class="w-4 h-4"></i> FB Image Poster</span>
        <span id="badge-social-sched" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-100 text-indigo-800">0</span>
      </button>
      <button onclick="switchTab('social_video')" id="nav-social_video" class="nav-item w-full flex items-center justify-between px-3 py-2.5 rounded-xl text-xs border border-transparent hover:bg-slate-50 text-left cursor-pointer">
        <span class="flex items-center gap-2.5"><i data-lucide="clapperboard" class="w-4 h-4 text-purple-600"></i> FB Video Manager</span>
        <span id="badge-video-sched" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-purple-100 text-purple-800">0</span>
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
<main class="flex-1 min-w-0 p-3 sm:p-5 lg:p-6 max-w-7xl mx-auto w-full overflow-x-hidden pb-20 md:pb-6">
  <!-- Toast Container -->
  <div id="toast-box" class="fixed top-16 md:top-4 right-3 left-3 sm:left-auto sm:right-4 z-[60] space-y-2 max-w-sm"></div>

  <!-- Live Top Sync Bar -->
  <div class="mb-4 flex flex-wrap items-center justify-between gap-2 bg-white px-3 sm:px-4 py-2 rounded-2xl border border-slate-200 shadow-xs text-[11px] sm:text-xs">
    <div class="flex items-center gap-2 min-w-0">
      <span id="global-sync-spinner" class="w-3.5 h-3.5 border-2 border-emerald-600 border-t-transparent rounded-full spinner shrink-0"></span>
      <span id="global-sync-text" class="font-semibold text-slate-600 truncate">Syncing live status...</span>
    </div>
    <div class="flex flex-wrap items-center gap-2">
      <span id="daily-can-gen-pill" class="px-2.5 py-0.5 rounded-full font-extrabold bg-emerald-50 text-emerald-800 border border-emerald-200 text-[10px] sm:text-xs">
        🟢 Can Generate Today (0 / 50)
      </span>
      <span id="cycle-reset-text" class="hidden sm:inline text-slate-500 font-medium text-[11px]">Resets daily at 3:00 AM BDT</span>
      <button onclick="manualRefresh(this)" class="hidden md:inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold cursor-pointer">
        <i data-lucide="refresh-cw" class="w-3 h-3"></i> Refresh
      </button>
    </div>
  </div>

  <!-- TAB: OVERVIEW -->
  <section id="tab-overview" class="tab-pane active space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2.5">
      <div>
        <h1 class="text-lg sm:text-xl font-extrabold text-slate-900">AI Workspace Overview</h1>
        <p class="text-[11px] sm:text-xs text-slate-500">Daily 50-Lead BDT Cycle (Resets 3:00 AM BDT) · End-to-End F-Commerce Outreach</p>
      </div>
      <button onclick="switchTab('playbook')" class="px-3.5 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold shadow-sm cursor-pointer">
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
        <div class="grid grid-cols-2 sm:grid-cols-5 gap-2 text-center text-[10px] font-bold">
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
https://zellomarket.ponnostack.shop/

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
https://zellomarket.ponnostack.shop/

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
    <div class="bg-white p-4 sm:p-6 rounded-2xl border border-slate-200 shadow-xs space-y-4">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-sm font-extrabold text-slate-900">Manual Paste Facebook Page Links</h2>
        <button onclick="saveManualLinks(this)" class="px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold cursor-pointer">✓ Save to Pending Queue</button>
      </div>
      <textarea id="manual-links-input" rows="3" placeholder="Paste one Facebook Page URL per line: https://www.facebook.com/page1" class="w-full p-3 rounded-xl border border-slate-200 text-xs outline-none focus:ring-2 focus:ring-emerald-500"></textarea>

      <div class="flex flex-wrap items-center justify-between gap-2 pt-2">
        <h3 class="text-sm font-bold text-slate-800">Pending Outreach Queue (<span id="pending-tbl-count">0</span>)</h3>
        <button onclick="deleteAllPending(this)" class="px-3 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-bold cursor-pointer">Delete All Pending</button>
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
    <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200 shadow-xs space-y-3">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-sm font-extrabold text-slate-900">Outreach Calendar (Per-Date Leads Sent)</h2>
        <span class="text-[11px] text-slate-500">Every date cell shows exact outreach count</span>
      </div>
      <div class="overflow-x-auto pb-1">
        <div class="min-w-[440px] space-y-2">
          <div class="grid grid-cols-7 gap-2 text-center text-[10px] font-bold uppercase text-slate-400">
            <div>Sun</div><div>Mon</div><div>Tue</div><div>Wed</div><div>Thu</div><div>Fri</div><div>Sat</div>
          </div>
          <div id="an-calendar-grid" class="grid grid-cols-7 gap-2 text-xs"></div>
        </div>
      </div>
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

  <!-- ==================== DEPT 2 · FB AUTO-POSTER (MANUAL, NO AI) ==================== -->
  <section id="tab-social" class="tab-pane space-y-3.5 max-w-5xl">
    <!-- Compact Top Bar -->
    <div class="flex flex-wrap items-center justify-between gap-2.5">
      <div>
        <h1 class="text-lg font-extrabold text-slate-900">Dept 2 · Facebook Native Auto-Scheduler</h1>
        <p class="text-[11px] text-slate-500">Schedules directly on Facebook 24/7 (no laptop needed) · 3 posts/day · zero disk image storage.</p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <span id="social-fb-pill" class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-amber-50 text-amber-800 border border-amber-200">FB Page: Not Configured</span>
        <a id="soc-meta-suite-btn" href="https://business.facebook.com/latest/posts/scheduled_posts" target="_blank"
           class="px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-[11px] font-bold flex items-center gap-1.5 shadow-2xs">
          <i data-lucide="external-link" class="w-3.5 h-3.5"></i> FB Scheduled
        </a>
        <button type="button" onclick="toggleSocialSettings()" class="px-3 py-1.5 rounded-lg bg-white border border-slate-200 hover:bg-slate-50 text-[11px] font-bold text-slate-700 flex items-center gap-1.5 shadow-2xs cursor-pointer">
          <i data-lucide="settings-2" class="w-3.5 h-3.5"></i> Setup
        </button>
      </div>
    </div>

    <!-- Compact Connection + KPI Bar -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-2.5">
      <div class="lg:col-span-7 bg-white px-3.5 py-2.5 rounded-xl border border-slate-200 shadow-2xs flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
        <div class="flex items-start sm:items-center gap-2.5 min-w-0">
          <div id="soc-fb-avatar" class="w-9 h-9 rounded-lg bg-blue-50 border border-blue-200 flex items-center justify-center text-blue-700 font-extrabold text-xs shrink-0 overflow-hidden">FB</div>
          <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-1.5">
              <span id="soc-fb-status-badge" class="px-2 py-0.5 rounded-md text-[10px] font-extrabold bg-amber-50 text-amber-800 border border-amber-200">Not Connected</span>
              <a id="soc-fb-page-link" href="#" target="_blank" class="hidden text-xs font-extrabold text-slate-900 hover:text-emerald-700 truncate"></a>
            </div>
            <div id="soc-fb-meta" class="text-[10px] text-slate-500 break-words mt-0.5">Open Setup to connect your Facebook Page</div>
            <div id="soc-fb-token-meta" class="text-[10px] text-slate-400"></div>
          </div>
        </div>
        <button type="button" onclick="verifySocialFb()" id="btn-verify-fb" class="w-full sm:w-auto px-3 py-1.5 rounded-lg bg-blue-50 hover:bg-blue-100 text-blue-800 border border-blue-200 text-[11px] font-bold shrink-0 cursor-pointer">
          Verify FB
        </button>
      </div>

      <div class="lg:col-span-5 bg-white px-3.5 py-2.5 rounded-xl border border-slate-200 shadow-2xs flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
        <div class="min-w-0">
          <div class="text-[10px] font-bold uppercase text-slate-400">24/7 Schedule Mode</div>
          <div id="soc-agent-badge" class="text-xs font-extrabold text-emerald-700 mt-0.5">🟢 Facebook Native (No Laptop)</div>
          <div id="soc-auto-pub-badge" class="text-[10px] text-slate-500">Direct Meta Schedule · Zero Disk Storage</div>
        </div>
        <div class="grid grid-cols-3 sm:flex items-center gap-1.5 text-center shrink-0">
          <div class="px-2.5 py-1 rounded-lg bg-indigo-50 border border-indigo-100">
            <div id="soc-kpi-sched" class="text-sm font-extrabold text-indigo-900 leading-none">0</div>
            <div class="text-[9px] font-bold text-indigo-600 mt-0.5">Queue</div>
          </div>
          <div class="px-2.5 py-1 rounded-lg bg-emerald-50 border border-emerald-100">
            <div id="soc-kpi-pub" class="text-sm font-extrabold text-emerald-700 leading-none">0</div>
            <div class="text-[9px] font-bold text-emerald-600 mt-0.5">Done</div>
          </div>
          <div class="px-2.5 py-1 rounded-lg bg-rose-50 border border-rose-100">
            <div id="soc-kpi-fail" class="text-sm font-extrabold text-rose-600 leading-none">0</div>
            <div class="text-[9px] font-bold text-rose-500 mt-0.5">Fail</div>
          </div>
        </div>
      </div>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-1.5 rounded-xl bg-slate-100/80 border border-slate-200 text-[11px] text-slate-600">
      <div class="flex flex-wrap items-center gap-3">
        <span><strong id="soc-kpi-limit" class="text-emerald-800">3 / day</strong> · <span id="soc-kpi-days">0 day(s) scheduled</span></span>
        <span id="soc-kpi-last-pub" class="text-slate-500 truncate">Auto-removed from DB after FB post</span>
      </div>
      <span id="soc-next-slot-pill" class="font-extrabold text-indigo-800">Next Slot: Loading...</span>
    </div>

    <!-- Collapsible FB Page & Time Slots Settings (Chrome Autofill Protected) -->
    <div id="social-settings-card" class="hidden bg-white p-4 rounded-xl border border-slate-300 shadow-xs space-y-3">
      <div class="flex items-center justify-between border-b border-slate-100 pb-2">
        <div>
          <h2 class="text-xs font-extrabold text-slate-900">Facebook Page &amp; Daily Schedule Setup</h2>
          <p class="text-[10px] text-slate-500">Numeric Page ID, Long-Lived Access Token, daily limit &amp; BDT slot times.</p>
        </div>
        <button type="button" onclick="toggleSocialSettings()" class="text-xs text-slate-400 hover:text-slate-700 font-bold cursor-pointer">Close &times;</button>
      </div>

      <form autocomplete="off" onsubmit="event.preventDefault(); saveSocialSettings();" class="space-y-3">
        <div class="grid grid-cols-2 md:grid-cols-4 gap-2.5">
          <div>
            <label class="block text-[11px] font-bold text-slate-700 mb-1">Posts / Day</label>
            <input id="soc-daily-limit" type="number" min="1" max="10" value="3" autocomplete="off" class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs font-bold">
          </div>
          <div>
            <label class="block text-[11px] font-bold text-slate-700 mb-1">Slot 1 (BDT)</label>
            <input id="soc-slot-1" type="time" value="10:00" autocomplete="off" class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs font-mono">
          </div>
          <div>
            <label class="block text-[11px] font-bold text-slate-700 mb-1">Slot 2 (BDT)</label>
            <input id="soc-slot-2" type="time" value="15:00" autocomplete="off" class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs font-mono">
          </div>
          <div>
            <label class="block text-[11px] font-bold text-slate-700 mb-1">Slot 3 (BDT)</label>
            <input id="soc-slot-3" type="time" value="20:00" autocomplete="off" class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs font-mono">
          </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-2.5">
          <div>
            <label class="block text-[11px] font-bold text-slate-700 mb-1">Facebook Page ID (Numbers Only)</label>
            <input id="soc-fb-page-id" name="ps_fb_page_num_id" type="text" inputmode="numeric" pattern="[0-9]*" autocomplete="off" data-lpignore="true"
                   placeholder="e.g. 633100373225428" class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs font-mono">
          </div>
          <div>
            <label class="block text-[11px] font-bold text-slate-700 mb-1">Long-Lived Page Access Token</label>
            <input id="soc-fb-token" name="ps_fb_long_token" type="password" autocomplete="new-password" data-lpignore="true"
                   placeholder="Leave blank to keep saved token, or paste EAA..." class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs font-mono">
          </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2.5 pt-1">
          <label class="inline-flex items-center gap-2 text-[11px] font-bold text-slate-700 cursor-pointer">
            <input id="soc-auto-publish" type="checkbox" checked class="rounded border-slate-300 accent-emerald-600">
            Auto-Publish via PonnoStack Agent &amp; auto-delete after publish
          </label>
          <button type="submit" id="btn-soc-save-settings" class="px-4 py-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold shadow-2xs cursor-pointer">
            Save &amp; Verify FB
          </button>
        </div>
      </form>
    </div>

    <!-- ZelloMarket-Style Date-Grouped 3–7 Day Slot Calendar (BDT · Manual, Zero AI) -->
    <div class="bg-white p-3.5 sm:p-4 rounded-xl border border-slate-200 shadow-xs space-y-2.5">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h2 class="text-xs sm:text-sm font-extrabold text-slate-900 flex items-center gap-1.5">
            <i data-lucide="calendar-days" class="w-4 h-4 text-emerald-700"></i>
            <span>Date-Wise Slot Calendar (BDT · &plusmn;25m Natural Random)</span>
          </h2>
          <p id="soc-cal-progress-text" class="text-[10px] text-slate-500 mt-0.5">Loading calendar slots...</p>
        </div>
        <div class="flex flex-wrap items-center gap-1.5">
          <button type="button" onclick="setSocialCalDays(3)" data-socdays="3"
                  class="soc-days-btn px-2.5 py-1 rounded-lg text-[11px] font-extrabold bg-slate-100 text-slate-700 cursor-pointer">3 Days</button>
          <button type="button" onclick="setSocialCalDays(5)" data-socdays="5"
                  class="soc-days-btn px-2.5 py-1 rounded-lg text-[11px] font-extrabold bg-slate-100 text-slate-700 cursor-pointer">5 Days</button>
          <button type="button" onclick="setSocialCalDays(7)" data-socdays="7"
                  class="soc-days-btn px-2.5 py-1 rounded-lg text-[11px] font-extrabold bg-emerald-700 text-white cursor-pointer">7 Days</button>
          <input id="soc-start-date" type="date" onchange="loadSocialOverview(true)" title="Start scheduling from date"
                 class="border border-slate-300 rounded-lg px-2 py-1 text-[11px] font-mono text-slate-700 bg-white">
        </div>
      </div>

      <div class="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden">
        <div id="soc-cal-progress-bar" class="h-full bg-gradient-to-r from-emerald-500 to-teal-600 rounded-full transition-all duration-300" style="width:0%"></div>
      </div>

      <div id="soc-date-calendar-grid" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-7 gap-2">
        <div class="col-span-full py-4 text-center text-xs text-slate-400">Loading 7-day slot calendar...</div>
      </div>
    </div>

    <!-- Compact Responsive Manual Composer (Tight on PC & Mobile) -->
    <div class="bg-white p-3.5 sm:p-4 rounded-xl border border-slate-200 shadow-xs space-y-3">
      <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2.5">
        <div class="flex items-center gap-2">
          <span class="px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 text-[10px] font-extrabold uppercase">Manual Post</span>
          <h2 class="text-xs sm:text-sm font-extrabold text-slate-900">Upload &amp; Book Selected Slot (Next &rarr; Next)</h2>
        </div>
        <div class="flex items-center gap-2">
          <span id="soc-target-slot-banner" class="px-2.5 py-1 rounded-lg bg-indigo-50 text-indigo-800 border border-indigo-200 text-[10px] font-extrabold">Target: Next Open Slot</span>
          <button type="button" id="btn-soc-clear-custom-slot" onclick="clearSocialCustomSlot()" class="hidden text-[10px] font-bold text-slate-500 hover:text-slate-800 underline cursor-pointer">Auto Slot</button>
        </div>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-12 gap-3.5 items-start">
        <!-- Left: Compact Image Dropzone (144px mobile, 176px desktop) -->
        <div class="md:col-span-4 space-y-1.5">
          <label id="soc-dropzone"
                 class="relative block rounded-xl overflow-hidden border-2 border-dashed border-slate-300 hover:border-emerald-500 bg-slate-50 h-36 sm:h-44 flex flex-col items-center justify-center cursor-pointer transition group">
            <img id="soc-manual-preview" src="" alt="Preview" class="w-full h-full object-contain bg-slate-900/5 hidden">
            <div id="soc-manual-placeholder" class="text-center px-3 py-2 space-y-1">
              <div class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-700 mx-auto flex items-center justify-center group-hover:scale-105 transition">
                <i data-lucide="image-plus" class="w-4 h-4"></i>
              </div>
              <div class="text-[11px] font-extrabold text-slate-700">Click / Drop / Paste Image</div>
              <div class="text-[10px] text-slate-400">JPG, PNG, WEBP · max 8MB</div>
            </div>
            <input id="soc-manual-file" type="file" accept="image/*" class="hidden" onchange="previewManualSocialImage(this)">
            <button type="button" onclick="event.preventDefault(); event.stopPropagation(); clearManualSocialImage();" id="btn-clear-manual-img"
                    title="Remove image"
                    class="hidden absolute top-1.5 right-1.5 w-6 h-6 rounded-full bg-slate-900/80 hover:bg-rose-600 text-white text-xs font-bold flex items-center justify-center shadow cursor-pointer">&times;</button>
          </label>
          <div id="soc-img-meta" class="hidden text-[10px] text-slate-500 truncate text-center font-mono"></div>
        </div>

        <!-- Right: Tight Caption + Date/Time + Action Buttons -->
        <div class="md:col-span-8 space-y-2.5">
          <div>
            <div class="flex items-center justify-between mb-1">
              <label class="text-[11px] font-extrabold text-slate-700">Post Caption / Description</label>
              <span id="soc-caption-chars" class="text-[10px] text-slate-400 font-mono">0 chars</span>
            </div>
            <textarea id="soc-manual-caption" rows="4" oninput="document.getElementById('soc-caption-chars').textContent = this.value.length + ' chars'"
                      placeholder="Write your Facebook post caption here... (You can also Ctrl+V an image)"
                      class="w-full border border-slate-300 rounded-xl p-2.5 text-xs leading-relaxed focus:outline-none focus:ring-2 focus:ring-emerald-500/30 resize-y"></textarea>
          </div>

          <div class="grid grid-cols-2 gap-2">
            <div>
              <label class="block text-[10px] font-bold text-slate-500 mb-0.5">Date (Auto 3/day)</label>
              <input id="soc-manual-date" type="date" class="w-full border border-slate-300 rounded-lg px-2 py-1.5 text-xs font-mono bg-slate-50 focus:bg-white">
            </div>
            <div>
              <label class="block text-[10px] font-bold text-slate-500 mb-0.5">Time (BDT)</label>
              <input id="soc-manual-time" type="time" class="w-full border border-slate-300 rounded-lg px-2 py-1.5 text-xs font-mono bg-slate-50 focus:bg-white">
            </div>
          </div>

          <div class="grid grid-cols-3 gap-2 pt-0.5">
            <button type="button" id="btn-soc-schedule" onclick="submitManualSocialPost(false)"
                    class="col-span-2 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-extrabold shadow-2xs flex items-center justify-center gap-1.5 cursor-pointer">
              <i data-lucide="calendar-plus" class="w-3.5 h-3.5"></i>
              <span>Schedule &amp; Next &rarr;</span>
            </button>
            <button type="button" id="btn-soc-postnow" onclick="submitManualSocialPost(true)"
                    class="py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-extrabold shadow-2xs flex items-center justify-center gap-1.5 cursor-pointer">
              <i data-lucide="send" class="w-3.5 h-3.5"></i>
              <span>Post Now</span>
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Scheduled Queue & Upload Monitor -->
    <div class="bg-white p-3.5 sm:p-4 rounded-xl border border-slate-200 shadow-xs space-y-3">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h2 class="text-xs sm:text-sm font-extrabold text-slate-900">Scheduled Queue &amp; Upload Monitor</h2>
          <p class="text-[10px] text-slate-500">Auto-deleted from DB &amp; disk right after Facebook publish succeeds.</p>
        </div>
        <div class="flex flex-wrap gap-1 text-[11px] font-bold">
          <button type="button" onclick="setSocialFilter('ALL')" data-sfilt="ALL" class="soc-filt-btn px-2.5 py-1 rounded-lg bg-emerald-700 text-white cursor-pointer">All</button>
          <button type="button" onclick="setSocialFilter('SCHEDULED')" data-sfilt="SCHEDULED" class="soc-filt-btn px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 cursor-pointer">Scheduled</button>
          <button type="button" onclick="setSocialFilter('FAILED')" data-sfilt="FAILED" class="soc-filt-btn px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 cursor-pointer">Failed</button>
        </div>
      </div>

      <div id="soc-posts-list" class="space-y-2.5"></div>
    </div>
  </section>

  <!-- ==================== DEPT 2 · FB VIDEO MANAGER (100% SEPARATE VIDEO CALENDAR, <=100MB CHUNKED) ==================== -->
  <section id="tab-social_video" class="tab-pane space-y-3.5 max-w-5xl">
    <!-- Compact Top Bar -->
    <div class="flex flex-wrap items-center justify-between gap-2.5">
      <div>
        <h1 class="text-lg font-extrabold text-slate-900 flex items-center gap-2">
          <i data-lucide="clapperboard" class="w-5 h-5 text-purple-600"></i>
          <span>Dept 2 · Facebook Video Manager</span>
        </h1>
        <p class="text-[11px] text-slate-500">100% separate Video Calendar (default 1 video/day at 06:00 PM BDT) · Max 100 MB · 24/7 Facebook Native Schedule.</p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <a id="vid-meta-suite-btn" href="https://business.facebook.com/latest/posts/scheduled_posts" target="_blank"
           class="px-3 py-1.5 rounded-lg bg-purple-600 hover:bg-purple-700 text-white text-[11px] font-bold flex items-center gap-1.5 shadow-2xs">
          <i data-lucide="external-link" class="w-3.5 h-3.5"></i> FB Scheduled
        </a>
        <button type="button" onclick="document.getElementById('vid-settings-card')?.classList.toggle('hidden')"
                class="px-3 py-1.5 rounded-lg bg-white border border-slate-200 hover:bg-slate-50 text-[11px] font-bold text-slate-700 flex items-center gap-1.5 shadow-2xs cursor-pointer">
          <i data-lucide="settings-2" class="w-3.5 h-3.5"></i> Video Slots
        </button>
      </div>
    </div>

    <!-- Shared FB Page + Video KPI Strip -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-2.5">
      <div class="lg:col-span-7 bg-white px-3.5 py-2.5 rounded-xl border border-slate-200 shadow-2xs flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
        <div class="flex items-start sm:items-center gap-2.5 min-w-0">
          <div id="vid-fb-avatar" class="w-9 h-9 rounded-lg bg-purple-50 border border-purple-200 flex items-center justify-center text-purple-700 font-extrabold text-xs shrink-0 overflow-hidden">FB</div>
          <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-1.5">
              <span id="vid-fb-status-badge" class="px-2 py-0.5 rounded-md text-[10px] font-extrabold bg-amber-50 text-amber-800 border border-amber-200">Checking...</span>
              <span id="vid-fb-page-name" class="text-xs font-extrabold text-slate-900 truncate"></span>
            </div>
            <div id="vid-fb-token-meta" class="text-[10px] text-slate-500 mt-0.5"></div>
          </div>
        </div>
        <button type="button" onclick="switchTab('social'); toggleSocialSettings();" class="w-full sm:w-auto px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold shrink-0 cursor-pointer">
          FB Setup
        </button>
      </div>

      <div class="lg:col-span-5 bg-white px-3.5 py-2.5 rounded-xl border border-slate-200 shadow-2xs flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
        <div class="min-w-0">
          <div class="text-[10px] font-bold uppercase text-purple-600">Video Schedule Mode</div>
          <div class="text-xs font-extrabold text-emerald-700 mt-0.5">🟢 FB Native 24/7 (Max 100 MB)</div>
          <div class="text-[10px] text-slate-500">Chunked Direct Stream · Zero Disk Storage</div>
        </div>
        <div class="grid grid-cols-2 sm:flex items-center gap-1.5 text-center shrink-0">
          <div class="px-2.5 py-1 rounded-lg bg-purple-50 border border-purple-100">
            <div id="vid-kpi-sched" class="text-sm font-extrabold text-purple-900 leading-none">0</div>
            <div class="text-[9px] font-bold text-purple-600 mt-0.5">Queued</div>
          </div>
          <div class="px-2.5 py-1 rounded-lg bg-emerald-50 border border-emerald-100">
            <div id="vid-kpi-pub" class="text-sm font-extrabold text-emerald-700 leading-none">0</div>
            <div class="text-[9px] font-bold text-emerald-600 mt-0.5">Published</div>
          </div>
        </div>
      </div>
    </div>

    <!-- Collapsible Video Daily Limit & Time Slots Setup (Separate from Images!) -->
    <div id="vid-settings-card" class="hidden bg-white p-4 rounded-xl border border-purple-200 shadow-xs space-y-3">
      <div class="flex items-center justify-between border-b border-slate-100 pb-2">
        <div>
          <h2 class="text-xs font-extrabold text-slate-900">Video Daily Slot Setup (Separate from Images)</h2>
          <p class="text-[10px] text-slate-500">Default: 1 video/day at 06:00 PM BDT (&plusmn;25m natural random jitter).</p>
        </div>
        <button type="button" onclick="document.getElementById('vid-settings-card').classList.add('hidden')" class="text-xs text-slate-400 hover:text-slate-700 font-bold cursor-pointer">Close &times;</button>
      </div>
      <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
        <div>
          <label class="block text-[11px] font-bold text-slate-700 mb-1">Videos / Day (1–3)</label>
          <input id="vid-set-limit" type="number" min="1" max="3" value="1" class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs font-bold">
        </div>
        <div>
          <label class="block text-[11px] font-bold text-slate-700 mb-1">Video Slot 1 (BDT)</label>
          <input id="vid-set-slot1" type="time" value="18:00" class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs font-mono">
        </div>
        <div>
          <label class="block text-[11px] font-bold text-slate-700 mb-1">Video Slot 2 (Optional)</label>
          <input id="vid-set-slot2" type="time" value="12:30" class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs font-mono">
        </div>
        <div>
          <label class="block text-[11px] font-bold text-slate-700 mb-1">Video Slot 3 (Optional)</label>
          <input id="vid-set-slot3" type="time" value="21:00" class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs font-mono">
        </div>
      </div>
      <div class="flex justify-end">
        <button type="button" id="btn-vid-save-settings" onclick="savePonnoVideoSettings()" class="px-4 py-1.5 rounded-lg bg-purple-600 hover:bg-purple-700 text-white text-xs font-bold cursor-pointer">
          Save Video Slots
        </button>
      </div>
    </div>

    <!-- Separate 3–7 Day Video Slot Calendar -->
    <div class="bg-white p-3.5 sm:p-4 rounded-xl border border-purple-200/80 shadow-xs space-y-2.5">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h2 class="text-xs sm:text-sm font-extrabold text-slate-900 flex items-center gap-1.5">
            <i data-lucide="calendar-days" class="w-4 h-4 text-purple-600"></i>
            <span>Dedicated Video Slot Calendar (BDT · Separate from Images)</span>
          </h2>
          <p id="vid-cal-progress-text" class="text-[10px] text-slate-500 mt-0.5">Loading video calendar...</p>
        </div>
        <div class="flex flex-wrap items-center gap-1.5">
          <button type="button" onclick="setPonnoVideoDays(3)" data-vdays="3" class="vid-days-btn px-2.5 py-1 rounded-lg text-[11px] font-extrabold bg-slate-100 text-slate-700 cursor-pointer">3 Days</button>
          <button type="button" onclick="setPonnoVideoDays(5)" data-vdays="5" class="vid-days-btn px-2.5 py-1 rounded-lg text-[11px] font-extrabold bg-slate-100 text-slate-700 cursor-pointer">5 Days</button>
          <button type="button" onclick="setPonnoVideoDays(7)" data-vdays="7" class="vid-days-btn px-2.5 py-1 rounded-lg text-[11px] font-extrabold bg-purple-600 text-white cursor-pointer">7 Days</button>
          <input id="vid-start-date" type="date" onchange="loadPonnoVideoOverview(true)" class="border border-slate-300 rounded-lg px-2 py-1 text-[11px] font-mono text-slate-700 bg-white">
        </div>
      </div>

      <div class="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden">
        <div id="vid-cal-progress-bar" class="h-full bg-gradient-to-r from-purple-500 to-indigo-600 rounded-full transition-all duration-300" style="width:0%"></div>
      </div>

      <div id="vid-date-calendar-grid" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-7 gap-2">
        <div class="col-span-full py-4 text-center text-xs text-slate-400">Loading 7-day video calendar...</div>
      </div>
    </div>

    <!-- Compact Manual Video Uploader with Real Live Progress Bar -->
    <div class="bg-white p-3.5 sm:p-4 rounded-xl border border-slate-200 shadow-xs space-y-3">
      <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2.5">
        <div class="flex items-center gap-2">
          <span class="px-2 py-0.5 rounded-md bg-purple-100 text-purple-800 text-[10px] font-extrabold uppercase">Video Post</span>
          <h2 class="text-xs sm:text-sm font-extrabold text-slate-900">Upload &amp; Schedule Video (Max 100 MB)</h2>
        </div>
        <div class="flex items-center gap-2">
          <span id="vid-target-slot-banner" class="px-2.5 py-1 rounded-lg bg-purple-50 text-purple-900 border border-purple-200 text-[10px] font-extrabold">Target: Next Open Video Slot</span>
          <button type="button" id="btn-vid-clear-custom-slot" onclick="clearPonnoVideoCustomSlot()" class="hidden text-[10px] font-bold text-slate-500 hover:text-slate-800 underline cursor-pointer">Auto Slot</button>
        </div>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-12 gap-3.5 items-start">
        <!-- Left: Compact Video Dropzone & Preview -->
        <div class="md:col-span-5 space-y-1.5">
          <label id="vid-dropzone" class="relative block rounded-xl overflow-hidden border-2 border-dashed border-slate-300 hover:border-purple-500 bg-slate-50 h-44 sm:h-48 flex flex-col items-center justify-center cursor-pointer transition">
            <video id="vid-preview-player" controls muted playsinline class="w-full h-full object-contain bg-black hidden"></video>
            <div id="vid-placeholder" class="text-center px-3 py-2 space-y-1">
              <div class="w-10 h-10 rounded-xl bg-purple-50 text-purple-700 mx-auto flex items-center justify-center">
                <i data-lucide="video" class="w-5 h-5"></i>
              </div>
              <div class="text-xs font-extrabold text-slate-700">Click or Drop Video Here</div>
              <div class="text-[10px] text-slate-400">MP4, MOV, WEBP/WEBM · Max 100 MB (~2 min)</div>
            </div>
            <input id="vid-file-input" type="file" accept="video/mp4,video/quicktime,video/webm,video/*" class="hidden" onchange="onPonnoVideoFilePicked(this)">
            <button type="button" id="btn-vid-clear-file" onclick="event.preventDefault(); event.stopPropagation(); clearPonnoVideoFile();"
                    class="hidden absolute top-1.5 right-1.5 w-6 h-6 rounded-full bg-slate-900/80 hover:bg-rose-600 text-white text-xs font-bold flex items-center justify-center shadow cursor-pointer">&times;</button>
          </label>
          <div id="vid-file-meta" class="hidden text-[10px] text-slate-600 text-center font-mono bg-slate-100 rounded-lg px-2 py-1 truncate"></div>
        </div>

        <!-- Right: Title, Caption, Date/Time, Live Progress Bar & Actions -->
        <div class="md:col-span-7 space-y-2.5">
          <div>
            <label class="block text-[11px] font-extrabold text-slate-700 mb-1">Video Title (Optional)</label>
            <input id="vid-title-input" type="text" maxlength="200" placeholder="Short catchy video title..."
                   class="w-full border border-slate-300 rounded-xl px-2.5 py-1.5 text-xs focus:outline-none focus:ring-2 focus:ring-purple-500/30">
          </div>
          <div>
            <label class="block text-[11px] font-extrabold text-slate-700 mb-1">Video Caption / Description</label>
            <textarea id="vid-caption-input" rows="3" placeholder="Write your Facebook video caption / hashtags here..."
                      class="w-full border border-slate-300 rounded-xl p-2.5 text-xs leading-relaxed focus:outline-none focus:ring-2 focus:ring-purple-500/30 resize-y"></textarea>
          </div>
          <div class="grid grid-cols-2 gap-2">
            <div>
              <label class="block text-[10px] font-bold text-slate-500 mb-0.5">Video Date (1/day)</label>
              <input id="vid-manual-date" type="date" class="w-full border border-slate-300 rounded-lg px-2 py-1.5 text-xs font-mono bg-slate-50">
            </div>
            <div>
              <label class="block text-[10px] font-bold text-slate-500 mb-0.5">Video Time (BDT)</label>
              <input id="vid-manual-time" type="time" class="w-full border border-slate-300 rounded-lg px-2 py-1.5 text-xs font-mono bg-slate-50">
            </div>
          </div>

          <!-- Real-Time Chunked Upload Progress Box -->
          <div id="vid-progress-box" class="hidden p-3 rounded-xl bg-purple-50 border border-purple-200 space-y-1.5">
            <div class="flex items-center justify-between gap-2 text-[11px]">
              <span id="vid-progress-label" class="font-extrabold text-purple-900 truncate">Starting upload...</span>
              <span id="vid-progress-pct" class="font-mono font-black text-purple-700 shrink-0">0%</span>
            </div>
            <div class="w-full h-2.5 bg-purple-200/70 rounded-full overflow-hidden">
              <div id="vid-progress-bar" class="h-full bg-gradient-to-r from-purple-600 to-indigo-600 rounded-full transition-all duration-150" style="width:0%"></div>
            </div>
            <div class="flex items-center justify-between text-[10px] text-purple-700">
              <span id="vid-progress-detail" class="font-mono">0.0 / 0.0 MB</span>
              <button type="button" onclick="cancelPonnoVideoUpload()" class="px-2 py-0.5 rounded bg-rose-100 hover:bg-rose-200 text-rose-700 font-bold cursor-pointer">Cancel</button>
            </div>
          </div>

          <div id="vid-result-banner" class="hidden p-2.5 rounded-xl text-xs font-bold border"></div>

          <div class="grid grid-cols-3 gap-2 pt-0.5">
            <button type="button" id="btn-vid-schedule" onclick="submitPonnoVideo(false)"
                    class="col-span-2 py-2.5 rounded-xl bg-purple-600 hover:bg-purple-700 text-white text-xs font-extrabold shadow-2xs flex items-center justify-center gap-1.5 cursor-pointer">
              <i data-lucide="calendar-plus" class="w-3.5 h-3.5"></i>
              <span>Schedule Video &rarr;</span>
            </button>
            <button type="button" id="btn-vid-postnow" onclick="submitPonnoVideo(true)"
                    class="py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-extrabold shadow-2xs flex items-center justify-center gap-1.5 cursor-pointer">
              <i data-lucide="send" class="w-3.5 h-3.5"></i>
              <span>Post Now</span>
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Separate Scheduled Videos Queue -->
    <div class="bg-white p-3.5 sm:p-4 rounded-xl border border-slate-200 shadow-xs space-y-2.5">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h2 class="text-xs sm:text-sm font-extrabold text-slate-900">Facebook Native Scheduled Videos</h2>
          <p id="vid-last-pub-info" class="text-[10px] text-slate-500">All videos are scheduled directly on Facebook (24/7, zero server disk storage).</p>
        </div>
      </div>
      <div id="vid-queue-list" class="space-y-2"></div>
    </div>
  </section>
</main>

<!-- Mobile Bottom Quick Navigation Bar (md:hidden) -->
<nav class="md:hidden fixed bottom-0 inset-x-0 z-40 bg-white/95 backdrop-blur border-t border-slate-200 px-1 py-1.5">
  <div class="grid grid-cols-5 gap-0.5 text-center">
    <button type="button" onclick="switchTab('overview')" id="mob-nav-overview" class="mob-tab-btn flex flex-col items-center justify-center py-1 rounded-lg text-emerald-700 cursor-pointer">
      <i data-lucide="layout-dashboard" class="w-4 h-4"></i>
      <span class="text-[10px] font-bold mt-0.5">Home</span>
    </button>
    <button type="button" onclick="switchTab('playbook')" id="mob-nav-playbook" class="mob-tab-btn flex flex-col items-center justify-center py-1 rounded-lg text-slate-500 cursor-pointer">
      <i data-lucide="sparkles" class="w-4 h-4"></i>
      <span class="text-[10px] font-bold mt-0.5">Hunter</span>
    </button>
    <button type="button" onclick="switchTab('social')" id="mob-nav-social" class="mob-tab-btn flex flex-col items-center justify-center py-1 rounded-lg text-slate-500 cursor-pointer">
      <i data-lucide="image" class="w-4 h-4"></i>
      <span class="text-[10px] font-bold mt-0.5">Image</span>
    </button>
    <button type="button" onclick="switchTab('social_video')" id="mob-nav-social_video" class="mob-tab-btn flex flex-col items-center justify-center py-1 rounded-lg text-slate-500 cursor-pointer">
      <i data-lucide="clapperboard" class="w-4 h-4"></i>
      <span class="text-[10px] font-bold mt-0.5">Video</span>
    </button>
    <button type="button" onclick="toggleMobileSidebar(true)" class="mob-tab-btn flex flex-col items-center justify-center py-1 rounded-lg text-slate-500 cursor-pointer">
      <i data-lucide="menu" class="w-4 h-4"></i>
      <span class="text-[10px] font-bold mt-0.5">Menu</span>
    </button>
  </div>
</nav>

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

const TAB_TITLES = {
  overview: 'AI Workspace Overview',
  vps: 'VPS & AI Brain',
  playbook: 'AI Lead Hunter',
  templates: 'Outreach Templates',
  keywords: 'Keywords & Research',
  get_fb: 'Get FB Profile',
  quickly: 'QuicklyTool',
  analytics: 'Analytics',
  social: 'FB Image Poster',
  social_video: 'FB Video Manager',
};

function toggleMobileSidebar(open) {
  const sb = document.getElementById('ai-sidebar');
  const bd = document.getElementById('mobile-drawer-backdrop');
  if (!sb || !bd) return;
  if (open) {
    sb.classList.remove('-translate-x-full');
    bd.classList.remove('hidden');
  } else {
    sb.classList.add('-translate-x-full');
    bd.classList.add('hidden');
  }
}

function switchTab(name) {
  document.querySelectorAll('.tab-pane').forEach(p => p.classList.remove('active'));
  document.querySelectorAll('.nav-item').forEach(n => n.classList.remove('active'));
  document.getElementById('tab-' + name)?.classList.add('active');
  document.getElementById('nav-' + name)?.classList.add('active');
  document.querySelectorAll('.mob-tab-btn').forEach(b => {
    b.classList.remove('text-emerald-700', 'bg-emerald-50');
    b.classList.add('text-slate-500');
  });
  const mobActive = document.getElementById('mob-nav-' + name);
  if (mobActive) {
    mobActive.classList.remove('text-slate-500');
    mobActive.classList.add('text-emerald-700', 'bg-emerald-50');
  }
  const mTitle = document.getElementById('mob-top-title');
  if (mTitle) mTitle.textContent = TAB_TITLES[name] || 'AI Workspace';
  toggleMobileSidebar(false);
  if (history.replaceState) history.replaceState(null, '', '#' + name);
  if (name === 'social') loadSocialOverview();
  if (name === 'social_video') loadPonnoVideoOverview();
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
        pill.className = 'px-2.5 py-1 rounded-xl font-extrabold bg-rose-50 text-rose-800 border border-rose-200 text-[10px] sm:text-xs leading-snug';
      } else if (fetchedToday > 0) {
        pill.textContent = `🟢 Daily Leads: ${fetchedToday}/${quota} · Can Generate (${quota - fetchedToday} left)`;
        pill.className = 'px-2.5 py-1 rounded-xl font-extrabold bg-emerald-50 text-emerald-800 border border-emerald-200 text-[10px] sm:text-xs leading-snug';
      } else {
        pill.textContent = `🟢 Daily Leads: Not Generated Yet (0/${quota}) · Can Generate`;
        pill.className = 'px-2.5 py-1 rounded-xl font-extrabold bg-emerald-50 text-emerald-800 border border-emerald-200 text-[10px] sm:text-xs leading-snug';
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

// ==================== DEPT 2 · MANUAL FB AUTO-SCHEDULER JS ====================
let socialState = {
  posts: [],
  next_slot: null,
  schedule: null,
  bookingDays: 7,
  customSlot: null, // { scheduled_date, slot_index, time_hhmm, display_label }
  settings: null,
  filter: 'ALL',
  settingsLoaded: false,
  slotInitialized: false,
};

function setSocialCalDays(days) {
  socialState.bookingDays = Math.max(3, Math.min(7, Number(days || 7)));
  socialState.customSlot = null;
  document.querySelectorAll('.soc-days-btn').forEach(b => {
    const active = Number(b.dataset.socdays) === socialState.bookingDays;
    b.className = 'soc-days-btn px-2.5 py-1 rounded-lg text-[11px] font-extrabold cursor-pointer ' +
      (active ? 'bg-emerald-700 text-white shadow-2xs' : 'bg-slate-100 text-slate-700 hover:bg-slate-200');
  });
  loadSocialOverview(true);
}

function pickSocialCalendarSlot(dateStr, slotIndex, timeHhmm, label) {
  socialState.customSlot = { scheduled_date: dateStr, slot_index: slotIndex, time_hhmm: timeHhmm, display_label: label };
  const dInp = document.getElementById('soc-manual-date');
  const tInp = document.getElementById('soc-manual-time');
  if (dInp) dInp.value = dateStr;
  if (tInp) tInp.value = timeHhmm;
  renderSocialDateCalendar(socialState.schedule);
}

function clearSocialCustomSlot() {
  socialState.customSlot = null;
  const next = socialState.schedule?.next_open_slot || socialState.next_slot;
  if (next) {
    const dInp = document.getElementById('soc-manual-date');
    const tInp = document.getElementById('soc-manual-time');
    if (dInp) dInp.value = next.scheduled_date;
    if (tInp) tInp.value = next.time_hhmm;
  }
  renderSocialDateCalendar(socialState.schedule);
}

function renderSocialDateCalendar(sched) {
  if (!sched) return;
  socialState.schedule = sched;
  const pct = sched.total_slots > 0 ? Math.min(100, Math.round((sched.booked_count / sched.total_slots) * 100)) : 0;
  const bar = document.getElementById('soc-cal-progress-bar');
  if (bar) bar.style.width = `${pct}%`;

  const pt = document.getElementById('soc-cal-progress-text');
  if (pt) {
    const f = sched.days?.[0]?.date_short || '';
    const l = sched.days?.length ? sched.days[sched.days.length - 1].date_short : '';
    const rng = f && l ? `${f} – ${l} · ` : '';
    pt.textContent = `${rng}Progress (${sched.booking_days} days): ${sched.booked_count} / ${sched.total_slots} booked · ${sched.open_count} open`;
  }

  const startInp = document.getElementById('soc-start-date');
  if (startInp && !startInp.value && sched.start_date) {
    startInp.value = sched.start_date;
  }

  // Ensure customSlot is still open
  if (socialState.customSlot) {
    let stillOpen = false;
    (sched.days || []).forEach(d => (d.slots || []).forEach(sl => {
      if (sl.scheduled_date === socialState.customSlot.scheduled_date && sl.slot_index === socialState.customSlot.slot_index && sl.status === 'open') {
        stillOpen = true;
      }
    }));
    if (!stillOpen) socialState.customSlot = null;
  }

  const target = socialState.customSlot || sched.next_open_slot || socialState.next_slot;
  const tb = document.getElementById('soc-target-slot-banner');
  const cb = document.getElementById('btn-soc-clear-custom-slot');
  if (tb) tb.textContent = target ? `Booking: ${target.display_label}` : `${sched.booking_days}d window full!`;
  if (cb) cb.classList.toggle('hidden', !socialState.customSlot);

  const grid = document.getElementById('soc-date-calendar-grid');
  if (!grid) return;
  const nextOpen = sched.next_open_slot;
  const escH = s => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

  grid.innerHTML = (sched.days || []).map(day => {
    const shortDayDate = (day.date_short || day.date || '').replace(/\s+\d{4}$/, '');
    const slotsHtml = (day.slots || []).map(sl => {
      const isSelected = socialState.customSlot
        ? (socialState.customSlot.scheduled_date === sl.scheduled_date && socialState.customSlot.slot_index === sl.slot_index)
        : (nextOpen && nextOpen.scheduled_date === sl.scheduled_date && nextOpen.slot_index === sl.slot_index);

      if (sl.status === 'booked' && sl.post) {
        return `
        <div class="p-1.5 rounded-lg bg-emerald-50 border border-emerald-200" title="${escH(sl.post.caption_short)}">
          <div class="flex items-center justify-between">
            <span class="text-[10px] font-black text-emerald-800 leading-none">${escH(sl.time_12h)}</span>
            <span class="text-[9px] font-extrabold text-emerald-700">${sl.post.fb_post_id ? 'FB ✓' : 'Local'}</span>
          </div>
          <div class="text-[9px] text-emerald-700 truncate mt-0.5">${escH(sl.post.caption_short)}</div>
        </div>`;
      }
      if (sl.status === 'past') {
        return `
        <div class="px-2 py-1.5 rounded-lg bg-slate-100/70 border border-slate-200/70 text-[10px] text-slate-400 flex items-center justify-between">
          <span>${escH(sl.time_12h)}</span>
          <span class="text-[9px]">Passed</span>
        </div>`;
      }
      return `
      <button type="button" onclick="pickSocialCalendarSlot('${escH(sl.scheduled_date)}', ${sl.slot_index}, '${escH(sl.time_hhmm)}', '${escH(sl.display_label)}')"
              class="w-full text-left px-2 py-1.5 rounded-lg border text-[10px] flex items-center justify-between transition cursor-pointer ${
                isSelected
                  ? 'bg-indigo-600 text-white border-indigo-700 font-extrabold ring-2 ring-indigo-300'
                  : 'bg-white hover:bg-indigo-50 text-slate-700 border-dashed border-slate-300 font-bold'
              }">
        <span>${escH(sl.time_12h)}</span>
        <span class="text-[9px]">${isSelected ? 'Next ✓' : 'Open'}</span>
      </button>`;
    }).join('');

    return `
    <div class="rounded-xl border ${day.is_today ? 'border-emerald-300 bg-emerald-50/20' : 'border-slate-200 bg-slate-50/50'} p-2 space-y-1.5">
      <div class="flex items-center justify-between gap-1 border-b border-slate-200/80 pb-1">
        <span class="text-[10px] font-black text-slate-900">Day ${day.day_number}${day.is_today ? ' (Today)' : ''} · <span class="text-emerald-700">${escH(shortDayDate)}</span></span>
        <span class="text-[9px] font-bold ${day.open_count === 0 ? 'text-emerald-700' : 'text-slate-500'} shrink-0">${day.booked_count}/${day.daily_limit}</span>
      </div>
      <div class="flex items-center justify-between text-[10px] font-bold text-slate-600 leading-tight">
        <span>${escH(day.date_label)}</span>
        <span class="font-mono text-[9px] text-slate-400">${escH(day.date)}</span>
      </div>
      <div class="space-y-1 pt-0.5">${slotsHtml}</div>
    </div>`;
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

let socialPastedFile = null;

function setManualSocialFile(file) {
  if (!file) return;
  if (!file.type || !file.type.startsWith('image/')) {
    toast('Please select a valid image file (JPG, PNG, WEBP)', 'err');
    return;
  }
  if (file.size > 8 * 1024 * 1024) {
    toast('Image too large (max 8MB)', 'err');
    return;
  }
  socialPastedFile = file;
  const img = document.getElementById('soc-manual-preview');
  const ph = document.getElementById('soc-manual-placeholder');
  const clr = document.getElementById('btn-clear-manual-img');
  const meta = document.getElementById('soc-img-meta');
  const reader = new FileReader();
  reader.onload = e => {
    img.src = e.target.result;
    img.classList.remove('hidden');
    ph.classList.add('hidden');
    clr.classList.remove('hidden');
    if (meta) {
      const kb = Math.max(1, Math.round(file.size / 1024));
      meta.textContent = `${file.name || 'pasted-image.png'} (${kb >= 1024 ? (kb / 1024).toFixed(1) + ' MB' : kb + ' KB'})`;
      meta.classList.remove('hidden');
    }
  };
  reader.readAsDataURL(file);
}

function previewManualSocialImage(input) {
  if (input.files && input.files[0]) {
    setManualSocialFile(input.files[0]);
  }
}

function clearManualSocialImage() {
  socialPastedFile = null;
  const inp = document.getElementById('soc-manual-file');
  const img = document.getElementById('soc-manual-preview');
  const ph = document.getElementById('soc-manual-placeholder');
  const clr = document.getElementById('btn-clear-manual-img');
  const meta = document.getElementById('soc-img-meta');
  if (inp) inp.value = '';
  if (img) { img.src = ''; img.classList.add('hidden'); }
  if (ph) ph.classList.remove('hidden');
  if (clr) clr.classList.add('hidden');
  if (meta) { meta.textContent = ''; meta.classList.add('hidden'); }
}

(function initSocialDropAndPaste() {
  const dz = document.getElementById('soc-dropzone');
  if (dz) {
    ['dragenter', 'dragover'].forEach(ev => dz.addEventListener(ev, e => {
      e.preventDefault();
      dz.classList.add('border-emerald-500', 'bg-emerald-50/40');
    }));
    ['dragleave', 'drop'].forEach(ev => dz.addEventListener(ev, e => {
      e.preventDefault();
      dz.classList.remove('border-emerald-500', 'bg-emerald-50/40');
    }));
    dz.addEventListener('drop', e => {
      const f = e.dataTransfer?.files?.[0];
      if (f) setManualSocialFile(f);
    });
  }
  document.addEventListener('paste', e => {
    const tab = document.getElementById('tab-social');
    if (!tab || !tab.classList.contains('active')) return;
    const items = e.clipboardData?.items || [];
    for (const it of items) {
      if (it.type && it.type.startsWith('image/')) {
        const f = it.getAsFile();
        if (f) { setManualSocialFile(f); toast('Image pasted from clipboard!'); break; }
      }
    }
  });
})();

function formatPonnoTokenExpiryBadge(fb) {
  const rawLabel = String(fb?.token_expires || '').trim();
  const rawTs = fb?.token_expires_at;
  if (rawTs === 0 || rawTs === '0' || rawLabel.toLowerCase() === 'never') {
    return { text: '♾️ Token: Never Expires', cls: 'bg-emerald-100 text-emerald-900 border border-emerald-300' };
  }
  let expMs = 0;
  if (rawTs && Number(rawTs) > 0) {
    expMs = Number(rawTs) * 1000;
  } else if (rawLabel && rawLabel.toLowerCase() !== 'unknown') {
    const parsed = Date.parse(rawLabel + ' 23:59:59 UTC');
    if (!isNaN(parsed)) expMs = parsed;
  }
  if (!expMs) {
    return { text: '🔑 Token Expiry: Click Verify FB', cls: 'bg-slate-100 text-slate-600 border border-slate-200' };
  }
  const diffMs = expMs - Date.now();
  const daysLeft = Math.ceil(diffMs / 86400000);
  const dateTxt = rawLabel || new Date(expMs).toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
  if (diffMs <= 0) {
    return { text: `🔴 TOKEN EXPIRED! (${dateTxt}) — Renew Now`, cls: 'bg-rose-600 text-white border border-rose-700 animate-pulse' };
  }
  if (daysLeft <= 7) {
    return { text: `⚠️ Token expires in ${daysLeft} day(s) (${dateTxt})`, cls: 'bg-rose-100 text-rose-900 border border-rose-300' };
  }
  if (daysLeft <= 15) {
    return { text: `⏳ ${daysLeft} days left · Expires ${dateTxt}`, cls: 'bg-amber-100 text-amber-900 border border-amber-300' };
  }
  return { text: `🔑 ${daysLeft} days left · Expires ${dateTxt}`, cls: 'bg-indigo-100 text-indigo-900 border border-indigo-200' };
}

async function loadSocialOverview(forceSlotUpdate = false) {
  try {
    const startDate = document.getElementById('soc-start-date')?.value || '';
    const params = new URLSearchParams({ days: String(socialState.bookingDays || 7), _t: String(Date.now()) });
    if (startDate) params.set('start_date', startDate);
    const res = await fetch(`${API}/social/overview?${params.toString()}`, { cache: 'no-store' }).then(r => r.json());
    if (!res.success || !res.data) {
      const g = document.getElementById('soc-date-calendar-grid');
      if (g) g.innerHTML = `<div class="col-span-full py-4 text-center text-xs text-rose-600 font-bold">Could not load schedule: ${(res.message || 'Please refresh')}</div>`;
      return;
    }
    const d = res.data;
    socialState.posts = d.posts || [];
    socialState.next_slot = d.next_slot || null;
    socialState.schedule = d.schedule || null;
    socialState.settings = d.settings || null;

    const kpi = d.kpi || {};
    document.getElementById('soc-kpi-sched').textContent = kpi.scheduled || 0;
    document.getElementById('soc-kpi-days').textContent = `${kpi.days_covered || 0} day(s) scheduled`;
    document.getElementById('soc-kpi-pub').textContent = kpi.published_total || 0;
    document.getElementById('soc-kpi-fail').textContent = kpi.failed || 0;
    document.getElementById('soc-kpi-limit').textContent = `${d.settings?.daily_limit || 3} / day`;
    document.getElementById('badge-social-sched').textContent = kpi.scheduled || 0;

    const lastPubEl = document.getElementById('soc-kpi-last-pub');
    if (d.settings?.last_published_url) {
      lastPubEl.innerHTML = `<a href="${d.settings.last_published_url}" target="_blank" class="text-emerald-700 font-bold hover:underline">Last FB Post &rarr;</a> (${d.settings.last_published_at || ''})`;
    }

    // FB Page Info Card
    const fbInfo = d.fb_info || {};
    const agInfo = d.agent_info || {};
    const fbPill = document.getElementById('social-fb-pill');
    const fbStatusBadge = document.getElementById('soc-fb-status-badge');
    const fbPageLink = document.getElementById('soc-fb-page-link');
    const fbMeta = document.getElementById('soc-fb-meta');
    const fbTokenMeta = document.getElementById('soc-fb-token-meta');
    const fbAvatar = document.getElementById('soc-fb-avatar');

    if (fbInfo.connected) {
      fbPill.textContent = `FB Connected · ${fbInfo.name || fbInfo.page_id}`;
      fbPill.className = 'px-3 py-1.5 rounded-xl text-xs font-bold bg-emerald-50 text-emerald-800 border border-emerald-200';
      fbStatusBadge.textContent = '🟢 Facebook Connected';
      fbStatusBadge.className = 'px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-50 text-emerald-800 border border-emerald-200';
      fbPageLink.textContent = fbInfo.name || 'Facebook Page';
      fbPageLink.href = fbInfo.link || `https://facebook.com/${fbInfo.page_id}`;
      fbPageLink.classList.remove('hidden');
      const followers = Number(fbInfo.followers_count || fbInfo.fan_count || 0).toLocaleString();
      fbMeta.textContent = `Page ID: ${fbInfo.page_id}${fbInfo.category ? ' · ' + fbInfo.category : ''} · ${followers} followers`;
      const expBadge = formatPonnoTokenExpiryBadge(fbInfo);
      fbTokenMeta.innerHTML = `<span class="inline-flex flex-wrap items-center gap-1.5 mt-1">` +
        `<span class="px-1.5 py-0.5 rounded-md text-[10px] font-bold ${fbInfo.has_manage_posts ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-rose-50 text-rose-700 border border-rose-200'}">${fbInfo.has_manage_posts ? '✓ pages_manage_posts' : '⚠ Missing pages_manage_posts'}</span>` +
        `<span class="px-2 py-0.5 rounded-md text-[10px] font-extrabold ${expBadge.cls}">${expBadge.text}</span>` +
        `</span>`;
      if (fbInfo.picture_url) {
        fbAvatar.innerHTML = `<img src="${fbInfo.picture_url}" class="w-full h-full object-cover" alt="">`;
      }
    } else if (d.settings?.fb_page_id && d.settings?.has_fb_token) {
      fbPill.textContent = `FB Saved · Page ${d.settings.fb_page_id}`;
      fbPill.className = 'px-3 py-1.5 rounded-xl text-xs font-bold bg-blue-50 text-blue-800 border border-blue-200';
      fbStatusBadge.textContent = fbInfo.error ? '🔴 FB Error' : '🟡 Click Verify FB';
      fbStatusBadge.className = 'px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-50 text-amber-800 border border-amber-200';
      fbPageLink.classList.add('hidden');
      fbMeta.textContent = fbInfo.error || `Page ID: ${d.settings.fb_page_id} (Token saved — click Verify FB)`;
      fbTokenMeta.textContent = '';
    } else {
      fbPill.textContent = 'FB Page: Add Page ID & Token in Setup';
      fbPill.className = 'px-3 py-1.5 rounded-xl text-xs font-bold bg-amber-50 text-amber-800 border border-amber-200';
      fbStatusBadge.textContent = 'Not Connected';
      fbPageLink.classList.add('hidden');
      fbMeta.textContent = 'Open FB Page & Time Slots Setup to connect PonnoStack Facebook Page';
      fbTokenMeta.textContent = '';
    }

    const agBadge = document.getElementById('soc-agent-badge');
    if (agBadge) {
      agBadge.textContent = '🟢 Facebook Native 24/7 (No Laptop)';
      agBadge.className = 'text-xs font-extrabold mt-0.5 text-emerald-700 truncate';
      document.getElementById('soc-auto-pub-badge').textContent = 'Direct Meta Schedule · Zero Disk Storage';
    }
    const suiteBtn = document.getElementById('soc-meta-suite-btn');
    if (suiteBtn && d.meta_suite_url) {
      suiteBtn.href = d.meta_suite_url;
    }

    if (!socialState.settingsLoaded && d.settings) {
      socialState.settingsLoaded = true;
      document.getElementById('soc-daily-limit').value = d.settings.daily_limit || 3;
      const slots = d.settings.slot_times || ['10:00', '15:00', '20:00'];
      document.getElementById('soc-slot-1').value = slots[0] || '10:00';
      document.getElementById('soc-slot-2').value = slots[1] || '15:00';
      document.getElementById('soc-slot-3').value = slots[2] || '20:00';
      document.getElementById('soc-fb-page-id').value = d.settings.fb_page_id || '';
      document.getElementById('soc-auto-publish').checked = !!d.settings.auto_publish_enabled;
    }

    if (d.schedule) {
      renderSocialDateCalendar(d.schedule);
    } else {
      const g = document.getElementById('soc-date-calendar-grid');
      if (g) g.innerHTML = '<div class="col-span-full py-4 text-center text-xs text-amber-700 font-bold">Calendar API updating — please hard refresh (Ctrl+F5) in a few seconds.</div>';
    }
    const autoTarget = socialState.customSlot || d.schedule?.next_open_slot || d.next_slot;
    if (autoTarget) {
      document.getElementById('soc-next-slot-pill').textContent = `Next Auto-Slot: ${autoTarget.display_label}`;
      if (!socialState.slotInitialized || forceSlotUpdate) {
        socialState.slotInitialized = true;
        document.getElementById('soc-manual-date').value = autoTarget.scheduled_date;
        document.getElementById('soc-manual-time').value = autoTarget.time_hhmm;
      }
    }

    renderSocialPostsList();
  } catch (e) {
    console.error('loadSocialOverview error:', e);
    const g = document.getElementById('soc-date-calendar-grid');
    if (g && g.textContent.includes('Loading')) {
      g.innerHTML = `<div class="col-span-full py-4 text-center text-xs text-rose-600 font-bold">Calendar load error: ${String(e?.message || e)}</div>`;
    }
  }
}

function renderSocialPostsList() {
  const box = document.getElementById('soc-posts-list');
  if (!box) return;
  const f = socialState.filter;
  const rows = socialState.posts.filter(p => f === 'ALL' || p.status === f);
  if (!rows.length) {
    box.innerHTML = '<div class="py-8 text-center text-xs text-slate-400">No pending scheduled posts. Upload an image + caption above to schedule!</div>';
    return;
  }

  const badgeMap = {
    SCHEDULED: 'bg-indigo-100 text-indigo-800',
    PUBLISHING: 'bg-blue-100 text-blue-800 animate-pulse',
    FAILED: 'bg-rose-100 text-rose-800',
  };

  box.innerHTML = rows.map(p => {
    const isNative = !!(p.fb_post_id && String(p.fb_post_id).trim() !== '');
    const badgeHtml = isNative
      ? `<span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-100 text-emerald-800 border border-emerald-200">✅ FB NATIVE SCHEDULED</span>`
      : `<span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold ${badgeMap[p.status] || 'bg-slate-100'}">${p.status === 'SCHEDULED' ? '⏳ PUSH TO FB' : p.status}</span>`;
    return `
    <div class="p-3 rounded-xl border border-slate-200 bg-slate-50/60 flex flex-col sm:flex-row gap-3 items-start">
      <div class="w-16 h-16 rounded-xl bg-white border border-slate-200 overflow-hidden shrink-0 flex items-center justify-center">
        ${p.image_full_url
          ? `<img src="${p.image_full_url}" class="w-full h-full object-cover" loading="lazy">`
          : (isNative ? '<span class="text-[10px] font-extrabold text-blue-600 text-center px-1">On Meta<br>Cloud</span>' : '<span class="text-[10px] text-slate-400">Text Only</span>')}
      </div>
      <div class="flex-1 min-w-0 space-y-1">
        <div class="flex flex-wrap items-center gap-2">
          ${badgeHtml}
          ${p.scheduled_at_bdt
            ? `<span class="text-[11px] font-bold text-slate-700">📅 ${p.scheduled_at_bdt} BDT (Slot ${p.slot_index}/${socialState.settings?.daily_limit || 3})</span>`
            : ''}
          ${p.fb_post_url ? `<a href="${p.fb_post_url}" target="_blank" class="text-[10px] font-extrabold text-blue-600 hover:underline">Meta Suite &nearr;</a>` : ''}
        </div>
        <div class="text-xs text-slate-700 whitespace-pre-line line-clamp-3">${(p.caption || '(Image-only post)').replace(/</g, '&lt;')}</div>
        ${p.error_message ? `<div class="text-[11px] text-rose-700 bg-rose-50 px-2.5 py-1 rounded-lg border border-rose-200">${p.error_message.replace(/</g, '&lt;')}</div>` : ''}
      </div>
      <div class="flex sm:flex-col gap-1.5 shrink-0 text-[11px] font-bold">
        ${!isNative ? `<button onclick="syncPonnoSocialToFb(${p.id})" class="px-2.5 py-1 rounded-lg bg-blue-600 text-white hover:bg-blue-700 cursor-pointer">Push to FB</button>` : ''}
        <button onclick="socialPostAction(${p.id}, '${p.status === 'FAILED' ? 'retry' : 'post_now'}')" class="px-2.5 py-1 rounded-lg bg-emerald-700 text-white hover:bg-emerald-800 cursor-pointer">Post Now</button>
        <button onclick="editSocialCaption(${p.id})" class="px-2.5 py-1 rounded-lg bg-white border border-slate-300 text-slate-700 hover:bg-slate-100 cursor-pointer">Edit</button>
        <button onclick="deleteSocialPost(${p.id})" class="px-2.5 py-1 rounded-lg bg-rose-50 text-rose-700 hover:bg-rose-100 cursor-pointer">Delete</button>
      </div>
    </div>`;
  }).join('');
}

async function syncPonnoSocialToFb(postId) {
  toast('Pushing to Facebook Native Schedule...');
  const res = await fetch(`${API}/social/sync-to-fb`, {
    method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ post_id: postId })
  }).then(r => r.json());
  if (res.success) { toast(res.message || 'Scheduled natively on Facebook!'); loadSocialOverview(false); }
  else toast(res.message || 'Failed to push to Facebook', 'err');
}

async function verifySocialFb() {
  const btn = document.getElementById('btn-verify-fb');
  if (btn) { btn.disabled = true; btn.textContent = 'Checking...'; }
  try {
    const res = await fetch(`${API}/social/verify-fb`, { method: 'POST' }).then(r => r.json());
    if (res.success && res.data?.fb_info?.connected) {
      toast(`Connected to Facebook Page: ${res.data.fb_info.name}!`);
    } else {
      toast(res.message || 'Facebook connection check failed', 'err');
    }
    loadSocialOverview(false);
  } finally {
    if (btn) { btn.disabled = false; btn.textContent = 'Verify FB'; }
  }
}

async function saveSocialSettings() {
  const pageId = document.getElementById('soc-fb-page-id').value.trim();
  if (pageId && !/^\d{5,30}$/.test(pageId)) {
    toast('Facebook Page ID must be numbers only (not an email address)', 'err');
    return;
  }
  const btn = document.getElementById('btn-soc-save-settings');
  setBtnLoading(btn, true, 'Verifying...');
  try {
    const payload = {
      daily_limit: Number(document.getElementById('soc-daily-limit').value || 3),
      slot_times: [
        document.getElementById('soc-slot-1').value || '10:00',
        document.getElementById('soc-slot-2').value || '15:00',
        document.getElementById('soc-slot-3').value || '20:00',
      ],
      fb_page_id: pageId,
      fb_page_access_token: document.getElementById('soc-fb-token').value.trim(),
      auto_publish_enabled: document.getElementById('soc-auto-publish').checked,
    };
    const res = await fetch(`${API}/social/settings`, {
      method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload)
    }).then(r => r.json());
    if (res.success) {
      document.getElementById('soc-fb-token').value = '';
      toast(res.data?.fb_info?.connected ? `Connected to ${res.data.fb_info.name}!` : 'Settings saved!');
      loadSocialOverview(true);
    } else {
      toast(res.message || 'Failed to save settings', 'err');
    }
  } catch (e) {
    toast('Network error saving settings', 'err');
  } finally {
    setBtnLoading(btn, false);
  }
}

let socialActionLocked = false;

async function submitManualSocialPost(postNow) {
  if (socialActionLocked) {
    toast('Please wait — current post is still scheduling on Facebook...', 'err');
    return;
  }
  const caption = document.getElementById('soc-manual-caption').value.trim();
  const fileInput = document.getElementById('soc-manual-file');
  const chosenFile = socialPastedFile || (fileInput.files && fileInput.files[0]) || null;
  if (!caption && !chosenFile) {
    toast('Please upload an image or write a caption', 'err');
    return;
  }

  socialActionLocked = true;
  const activeBtn = document.getElementById(postNow ? 'btn-soc-postnow' : 'btn-soc-schedule');
  const otherBtn = document.getElementById(postNow ? 'btn-soc-schedule' : 'btn-soc-postnow');
  setBtnLoading(activeBtn, true, postNow ? 'Posting to FB...' : 'Scheduling on FB...');
  if (otherBtn) {
    otherBtn.disabled = true;
    otherBtn.classList.add('opacity-50', 'pointer-events-none');
  }

  try {
    const fd = new FormData();
    fd.append('caption', caption);
    fd.append('scheduled_date', document.getElementById('soc-manual-date').value);
    fd.append('scheduled_time', document.getElementById('soc-manual-time').value);
    if (!postNow && socialState.customSlot) {
      fd.append('slot_index', String(socialState.customSlot.slot_index));
    }
    if (postNow) fd.append('post_now', '1');
    if (chosenFile) fd.append('image', chosenFile, chosenFile.name || 'post-image.png');

    const res = await fetch(`${API}/social/create`, { method: 'POST', body: fd }).then(r => r.json());
    if (res.success) {
      socialState.customSlot = null;
      toast(res.message || (postNow ? 'Published live on Facebook!' : 'Scheduled on Facebook! Ready for next post.'));
      document.getElementById('soc-manual-caption').value = '';
      const cc = document.getElementById('soc-caption-chars');
      if (cc) cc.textContent = '0 chars';
      clearManualSocialImage();
      await loadSocialOverview(true);
    } else {
      toast(res.message || 'Failed to schedule post on Facebook — please retry', 'err');
    }
  } catch (e) {
    toast('Upload failed — please check connection and retry', 'err');
  } finally {
    socialActionLocked = false;
    setBtnLoading(activeBtn, false);
    if (otherBtn) {
      otherBtn.disabled = false;
      otherBtn.classList.remove('opacity-50', 'pointer-events-none');
    }
  }
}

async function socialPostAction(postId, action) {
  const res = await fetch(`${API}/social/post-update`, {
    method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ post_id: postId, action })
  }).then(r => r.json());
  if (res.success) { toast(res.message || 'Updated'); loadSocialOverview(false); }
  else toast(res.message || 'Error', 'err');
}

async function editSocialCaption(postId) {
  const post = socialState.posts.find(p => Number(p.id) === Number(postId));
  if (!post) return;
  const updated = prompt('Edit Post Caption:', post.caption || '');
  if (updated === null || !updated.trim()) return;
  const res = await fetch(`${API}/social/post-update`, {
    method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ post_id: postId, action: 'edit', caption: updated.trim() })
  }).then(r => r.json());
  if (res.success) { toast('Caption updated!'); loadSocialOverview(false); }
}

async function deleteSocialPost(postId) {
  if (!confirm('Delete this scheduled post?')) return;
  const res = await fetch(`${API}/social/post-delete`, {
    method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ post_id: postId })
  }).then(r => r.json());
  if (res.success) { toast('Deleted'); loadSocialOverview(true); }
}

// ==================== DEPT 2 · SEPARATE FB VIDEO MANAGER (CHUNKED <=100MB) ====================
const PONNO_VID_MAX_BYTES = 100 * 1024 * 1024;
const PONNO_VID_CHUNK_BYTES = 4 * 1024 * 1024; // 4 MB safe chunk for shared hosting
let ponnoVidState = {
  days: 7,
  schedule: null,
  customSlot: null,
  settingsLoaded: false,
  slotInitialized: false,
  file: null,
  durationSec: 0,
  videos: [],
  locked: false,
  cancelled: false,
  activeXhr: null,
};

function fmtVidDuration(sec) {
  const s = Math.max(0, Math.round(Number(sec || 0)));
  return `${String(Math.floor(s / 60)).padStart(2, '0')}:${String(s % 60).padStart(2, '0')}`;
}

function setPonnoVideoDays(days) {
  ponnoVidState.days = Math.max(3, Math.min(7, Number(days || 7)));
  ponnoVidState.customSlot = null;
  document.querySelectorAll('.vid-days-btn').forEach(b => {
    const active = Number(b.dataset.vdays) === ponnoVidState.days;
    b.className = 'vid-days-btn px-2.5 py-1 rounded-lg text-[11px] font-extrabold cursor-pointer ' +
      (active ? 'bg-purple-600 text-white shadow-2xs' : 'bg-slate-100 text-slate-700 hover:bg-slate-200');
  });
  loadPonnoVideoOverview(true);
}

function pickPonnoVideoSlot(dateStr, slotIndex, timeHhmm, label) {
  ponnoVidState.customSlot = { scheduled_date: dateStr, slot_index: slotIndex, time_hhmm: timeHhmm, display_label: label };
  const dInp = document.getElementById('vid-manual-date');
  const tInp = document.getElementById('vid-manual-time');
  if (dInp) dInp.value = dateStr;
  if (tInp) tInp.value = timeHhmm;
  renderPonnoVideoCalendar(ponnoVidState.schedule);
}

function clearPonnoVideoCustomSlot() {
  ponnoVidState.customSlot = null;
  const next = ponnoVidState.schedule?.next_open_slot;
  if (next) {
    document.getElementById('vid-manual-date').value = next.scheduled_date;
    document.getElementById('vid-manual-time').value = next.time_hhmm;
  }
  renderPonnoVideoCalendar(ponnoVidState.schedule);
}

function onPonnoVideoFilePicked(input) {
  const f = input.files?.[0];
  if (!f) return;
  if (!f.type || !f.type.startsWith('video/')) {
    toast('Please select a valid video file (MP4, MOV, WEBM)', 'err');
    input.value = '';
    return;
  }
  if (f.size > PONNO_VID_MAX_BYTES) {
    toast(`Video is ${(f.size / 1048576).toFixed(1)} MB — max allowed is 100 MB!`, 'err');
    input.value = '';
    return;
  }
  ponnoVidState.file = f;
  ponnoVidState.durationSec = 0;
  const player = document.getElementById('vid-preview-player');
  const ph = document.getElementById('vid-placeholder');
  const clr = document.getElementById('btn-vid-clear-file');
  const meta = document.getElementById('vid-file-meta');
  const objUrl = URL.createObjectURL(f);
  player.src = objUrl;
  player.onloadedmetadata = () => {
    ponnoVidState.durationSec = Math.round(player.duration || 0);
    if (meta) {
      meta.textContent = `${f.name} · ${(f.size / 1048576).toFixed(1)} MB · ${fmtVidDuration(ponnoVidState.durationSec)}`;
      meta.classList.remove('hidden');
    }
  };
  player.classList.remove('hidden');
  ph.classList.add('hidden');
  clr.classList.remove('hidden');
  if (meta) {
    meta.textContent = `${f.name} · ${(f.size / 1048576).toFixed(1)} MB`;
    meta.classList.remove('hidden');
  }
}

function clearPonnoVideoFile() {
  ponnoVidState.file = null;
  ponnoVidState.durationSec = 0;
  const inp = document.getElementById('vid-file-input');
  const player = document.getElementById('vid-preview-player');
  const ph = document.getElementById('vid-placeholder');
  const clr = document.getElementById('btn-vid-clear-file');
  const meta = document.getElementById('vid-file-meta');
  if (inp) inp.value = '';
  if (player) { player.pause(); player.src = ''; player.classList.add('hidden'); }
  if (ph) ph.classList.remove('hidden');
  if (clr) clr.classList.add('hidden');
  if (meta) { meta.textContent = ''; meta.classList.add('hidden'); }
}

function renderPonnoVideoCalendar(sched) {
  if (!sched) return;
  ponnoVidState.schedule = sched;
  const pct = sched.total_slots > 0 ? Math.min(100, Math.round((sched.booked_count / sched.total_slots) * 100)) : 0;
  const bar = document.getElementById('vid-cal-progress-bar');
  if (bar) bar.style.width = `${pct}%`;
  const pt = document.getElementById('vid-cal-progress-text');
  if (pt) {
    const f = sched.days?.[0]?.date_short || '';
    const l = sched.days?.length ? sched.days[sched.days.length - 1].date_short : '';
    pt.textContent = `${f && l ? f + ' – ' + l + ' · ' : ''}Videos (${sched.booking_days}d · ${sched.daily_limit}/day): ${sched.booked_count}/${sched.total_slots} booked · ${sched.open_count} open`;
  }
  const sInp = document.getElementById('vid-start-date');
  if (sInp && !sInp.value && sched.start_date) sInp.value = sched.start_date;

  if (ponnoVidState.customSlot) {
    let stillOpen = false;
    (sched.days || []).forEach(d => (d.slots || []).forEach(sl => {
      if (sl.scheduled_date === ponnoVidState.customSlot.scheduled_date && sl.slot_index === ponnoVidState.customSlot.slot_index && sl.status === 'open') stillOpen = true;
    }));
    if (!stillOpen) ponnoVidState.customSlot = null;
  }

  const target = ponnoVidState.customSlot || sched.next_open_slot;
  const tb = document.getElementById('vid-target-slot-banner');
  const cb = document.getElementById('btn-vid-clear-custom-slot');
  if (tb) tb.textContent = target ? `Video Slot: ${target.display_label}` : `${sched.booking_days}d video window full!`;
  if (cb) cb.classList.toggle('hidden', !ponnoVidState.customSlot);

  const grid = document.getElementById('vid-date-calendar-grid');
  if (!grid) return;
  const nextOpen = sched.next_open_slot;
  const escH = s => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

  grid.innerHTML = (sched.days || []).map(day => {
    const shortD = (day.date_short || day.date || '').replace(/\s+\d{4}$/, '');
    const slotsHtml = (day.slots || []).map(sl => {
      const isSel = ponnoVidState.customSlot
        ? (ponnoVidState.customSlot.scheduled_date === sl.scheduled_date && ponnoVidState.customSlot.slot_index === sl.slot_index)
        : (nextOpen && nextOpen.scheduled_date === sl.scheduled_date && nextOpen.slot_index === sl.slot_index);
      if (sl.status === 'booked' && sl.post) {
        return `<div class="p-1.5 rounded-lg bg-purple-50 border border-purple-200" title="${escH(sl.post.label)}">
          <div class="flex items-center justify-between"><span class="text-[10px] font-black text-purple-900">🎬 ${escH(sl.time_12h)}</span><span class="text-[9px] font-extrabold text-emerald-700">FB ✓</span></div>
          <div class="text-[9px] text-purple-700 truncate mt-0.5">${escH(sl.post.label)}</div>
        </div>`;
      }
      if (sl.status === 'past') {
        return `<div class="px-2 py-1.5 rounded-lg bg-slate-100/70 border border-slate-200/70 text-[10px] text-slate-400 flex items-center justify-between"><span>${escH(sl.time_12h)}</span><span class="text-[9px]">Passed</span></div>`;
      }
      return `<button type="button" onclick="pickPonnoVideoSlot('${escH(sl.scheduled_date)}', ${sl.slot_index}, '${escH(sl.time_hhmm)}', '${escH(sl.display_label)}')"
        class="w-full text-left px-2 py-1.5 rounded-lg border text-[10px] flex items-center justify-between transition cursor-pointer ${
          isSel ? 'bg-purple-600 text-white border-purple-700 font-extrabold ring-2 ring-purple-300' : 'bg-white hover:bg-purple-50 text-slate-700 border-dashed border-slate-300 font-bold'
        }"><span>🎬 ${escH(sl.time_12h)}</span><span class="text-[9px]">${isSel ? 'Next ✓' : 'Open'}</span></button>`;
    }).join('');
    return `<div class="rounded-xl border ${day.is_today ? 'border-purple-300 bg-purple-50/20' : 'border-slate-200 bg-slate-50/50'} p-2 space-y-1.5">
      <div class="flex items-center justify-between gap-1 border-b border-slate-200/80 pb-1">
        <span class="text-[10px] font-black text-slate-900">Day ${day.day_number}${day.is_today ? ' (Today)' : ''} · <span class="text-purple-700">${escH(shortD)}</span></span>
        <span class="text-[9px] font-bold text-slate-500 shrink-0">${day.booked_count}/${day.daily_limit}</span>
      </div>
      <div class="flex items-center justify-between text-[10px] font-bold text-slate-600 leading-tight">
        <span>${escH(day.date_label)}</span><span class="font-mono text-[9px] text-slate-400">${escH(day.date)}</span>
      </div>
      <div class="space-y-1 pt-0.5">${slotsHtml}</div>
    </div>`;
  }).join('');
}

async function loadPonnoVideoOverview(forceSlotUpdate = false) {
  try {
    const startDate = document.getElementById('vid-start-date')?.value || '';
    const params = new URLSearchParams({ days: String(ponnoVidState.days || 7), _t: String(Date.now()) });
    if (startDate) params.set('start_date', startDate);
    const res = await fetch(`${API}/social/video/overview?${params.toString()}`, { cache: 'no-store' }).then(r => r.json());
    if (!res.success || !res.data) return;
    const d = res.data;
    ponnoVidState.videos = d.videos || [];

    document.getElementById('vid-kpi-sched').textContent = d.kpi?.scheduled || 0;
    document.getElementById('vid-kpi-pub').textContent = d.kpi?.published_total || 0;
    document.getElementById('badge-video-sched').textContent = d.kpi?.scheduled || 0;
    const suiteBtn = document.getElementById('vid-meta-suite-btn');
    if (suiteBtn && d.meta_suite_url) suiteBtn.href = d.meta_suite_url;

    const fb = d.fb_info || {};
    const stB = document.getElementById('vid-fb-status-badge');
    const nm = document.getElementById('vid-fb-page-name');
    const tm = document.getElementById('vid-fb-token-meta');
    const av = document.getElementById('vid-fb-avatar');
    if (fb.connected) {
      stB.textContent = '🟢 Connected';
      stB.className = 'px-1.5 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-50 text-emerald-800 border border-emerald-200';
      nm.textContent = fb.name || fb.page_id || '';
      const expB = formatPonnoTokenExpiryBadge(fb);
      tm.innerHTML = `<span class="px-2 py-0.5 rounded-md text-[10px] font-extrabold ${expB.cls}">${expB.text}</span>`;
      if (fb.picture_url) av.innerHTML = `<img src="${fb.picture_url}" class="w-full h-full object-cover" alt="">`;
    } else {
      stB.textContent = 'FB Not Connected';
      nm.textContent = 'Connect Page in FB Image Poster Setup';
      tm.textContent = '';
    }

    if (d.settings?.last_published_url) {
      document.getElementById('vid-last-pub-info').innerHTML = `Last published video: <a href="${d.settings.last_published_url}" target="_blank" class="text-purple-700 font-bold hover:underline">View on FB &rarr;</a> (${d.settings.last_published_at || ''})`;
    }
    if (!ponnoVidState.settingsLoaded && d.settings) {
      ponnoVidState.settingsLoaded = true;
      document.getElementById('vid-set-limit').value = d.settings.daily_limit || 1;
      const sl = d.settings.slot_times || ['18:00'];
      document.getElementById('vid-set-slot1').value = sl[0] || '18:00';
      if (sl[1]) document.getElementById('vid-set-slot2').value = sl[1];
      if (sl[2]) document.getElementById('vid-set-slot3').value = sl[2];
    }

    if (d.schedule) {
      renderPonnoVideoCalendar(d.schedule);
      const tgt = ponnoVidState.customSlot || d.schedule.next_open_slot;
      if (tgt && (!ponnoVidState.slotInitialized || forceSlotUpdate)) {
        ponnoVidState.slotInitialized = true;
        document.getElementById('vid-manual-date').value = tgt.scheduled_date;
        document.getElementById('vid-manual-time').value = tgt.time_hhmm;
      }
    }

    const qBox = document.getElementById('vid-queue-list');
    if (qBox) {
      if (!ponnoVidState.videos.length) {
        qBox.innerHTML = '<div class="py-6 text-center text-xs text-slate-400">No scheduled videos yet. Upload a video above to schedule!</div>';
      } else {
        qBox.innerHTML = ponnoVidState.videos.map(v => `
          <div class="p-3 rounded-xl border border-slate-200 bg-slate-50/70 flex flex-col sm:flex-row gap-3 items-start justify-between">
            <div class="min-w-0 space-y-1 flex-1">
              <div class="flex flex-wrap items-center gap-1.5">
                <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-purple-100 text-purple-800 border border-purple-200">🎬 FB VIDEO SCHEDULED</span>
                <span class="text-[11px] font-bold text-slate-700">📅 ${v.scheduled_at_bdt} BDT</span>
                <span class="text-[10px] font-mono text-slate-500">${(Number(v.file_size_bytes || 0) / 1048576).toFixed(1)} MB${v.duration_sec ? ' · ' + fmtVidDuration(v.duration_sec) : ''}</span>
                ${v.fb_post_url ? `<a href="${v.fb_post_url}" target="_blank" class="text-[10px] font-extrabold text-purple-700 hover:underline">Meta Suite &nearr;</a>` : ''}
              </div>
              ${v.title ? `<div class="text-xs font-extrabold text-slate-900">${String(v.title).replace(/</g, '&lt;')}</div>` : ''}
              <div class="text-xs text-slate-600 whitespace-pre-line line-clamp-2">${String(v.caption || v.file_name || '').replace(/</g, '&lt;')}</div>
            </div>
            <div class="flex sm:flex-col gap-1.5 shrink-0 text-[11px] font-bold">
              <button onclick="ponnoVideoAction(${v.id}, 'post_now')" class="px-2.5 py-1 rounded-lg bg-emerald-700 text-white hover:bg-emerald-800 cursor-pointer">Post Now</button>
              <button onclick="editPonnoVideoCaption(${v.id})" class="px-2.5 py-1 rounded-lg bg-white border border-slate-300 text-slate-700 hover:bg-slate-100 cursor-pointer">Edit</button>
              <button onclick="deletePonnoVideo(${v.id})" class="px-2.5 py-1 rounded-lg bg-rose-50 text-rose-700 hover:bg-rose-100 cursor-pointer">Delete</button>
            </div>
          </div>`).join('');
      }
    }
  } catch (e) { console.error('Video overview error:', e); }
}

async function savePonnoVideoSettings() {
  const limit = Math.max(1, Math.min(3, Number(document.getElementById('vid-set-limit').value || 1)));
  const slots = [
    document.getElementById('vid-set-slot1').value || '18:00',
    document.getElementById('vid-set-slot2').value || '12:30',
    document.getElementById('vid-set-slot3').value || '21:00',
  ].slice(0, limit);
  const res = await fetch(`${API}/social/video/settings`, {
    method: 'POST', headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ daily_limit: limit, booking_days: ponnoVidState.days, slot_times: slots })
  }).then(r => r.json());
  if (res.success) { toast('Video slot settings saved!'); loadPonnoVideoOverview(true); }
  else toast(res.message || 'Failed to save video settings', 'err');
}

function setPonnoVidProgress(visible, pct, label, detail) {
  const box = document.getElementById('vid-progress-box');
  if (!box) return;
  box.classList.toggle('hidden', !visible);
  if (visible) {
    document.getElementById('vid-progress-bar').style.width = `${Math.max(0, Math.min(100, pct))}%`;
    document.getElementById('vid-progress-pct').textContent = `${Math.round(pct)}%`;
    document.getElementById('vid-progress-label').textContent = label || 'Uploading...';
    document.getElementById('vid-progress-detail').textContent = detail || '';
  }
}

function cancelPonnoVideoUpload() {
  ponnoVidState.cancelled = true;
  if (ponnoVidState.activeXhr) {
    try { ponnoVidState.activeXhr.abort(); } catch (e) {}
  }
}

function uploadPonnoChunkXhr(url, fd, onProgress) {
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    ponnoVidState.activeXhr = xhr;
    xhr.open('POST', url, true);
    xhr.upload.onprogress = e => { if (e.lengthComputable && onProgress) onProgress(e.loaded, e.total); };
    xhr.onload = () => {
      ponnoVidState.activeXhr = null;
      try { resolve(JSON.parse(xhr.responseText || '{}')); } catch (err) { reject(new Error('Invalid server response')); }
    };
    xhr.onerror = () => { ponnoVidState.activeXhr = null; reject(new Error('Network error uploading video chunk')); };
    xhr.onabort = () => { ponnoVidState.activeXhr = null; reject(new Error('UPLOAD_CANCELLED')); };
    xhr.send(fd);
  });
}

async function submitPonnoVideo(postNow) {
  if (ponnoVidState.locked) {
    toast('Wait until the current video finishes scheduling on Facebook!', 'err');
    return;
  }
  const file = ponnoVidState.file;
  if (!file) { toast('Please select a video file first (max 100 MB)', 'err'); return; }
  if (file.size > PONNO_VID_MAX_BYTES) { toast('Video exceeds 100 MB limit!', 'err'); return; }

  ponnoVidState.locked = true;
  ponnoVidState.cancelled = false;
  const activeBtn = document.getElementById(postNow ? 'btn-vid-postnow' : 'btn-vid-schedule');
  const otherBtn = document.getElementById(postNow ? 'btn-vid-schedule' : 'btn-vid-postnow');
  setBtnLoading(activeBtn, true, 'Uploading...');
  if (otherBtn) { otherBtn.disabled = true; otherBtn.classList.add('opacity-50', 'pointer-events-none'); }

  const totalMB = (file.size / 1048576).toFixed(1);
  setPonnoVidProgress(true, 2, 'Step 1/3 · Initializing Facebook video session...', `0.0 / ${totalMB} MB`);

  try {
    // Step 1: Init session
    const initRes = await fetch(`${API}/social/video/init`, {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        file_size: file.size,
        file_name: file.name,
        post_now: !!postNow,
        scheduled_date: document.getElementById('vid-manual-date').value,
        scheduled_time: document.getElementById('vid-manual-time').value,
        slot_index: ponnoVidState.customSlot ? ponnoVidState.customSlot.slot_index : 0,
      })
    }).then(r => r.json());
    if (!initRes.success || !initRes.data?.upload_session_id) {
      throw new Error(initRes.message || 'Could not start Facebook video upload session');
    }

    const sess = initRes.data;
    let startOffset = Number(sess.start_offset || 0);
    let endOffset = Number(sess.end_offset || Math.min(file.size, PONNO_VID_CHUNK_BYTES));
    let chunkNo = 0;

    // Step 2: Stream <=4MB chunks with live progress bar
    while (startOffset < file.size) {
      if (ponnoVidState.cancelled) throw new Error('UPLOAD_CANCELLED');
      chunkNo++;
      const sliceEnd = Math.min(file.size, Math.min(endOffset > startOffset ? endOffset : startOffset + PONNO_VID_CHUNK_BYTES, startOffset + PONNO_VID_CHUNK_BYTES));
      const chunkBlob = file.slice(startOffset, sliceEnd);
      const fd = new FormData();
      fd.append('upload_session_id', sess.upload_session_id);
      fd.append('start_offset', String(startOffset));
      fd.append('video_file_chunk', chunkBlob, 'chunk.mp4');

      const cRes = await uploadPonnoChunkXhr(`${API}/social/video/chunk`, fd, (loaded) => {
        const sentBytes = Math.min(file.size, startOffset + loaded);
        const pct = 5 + (sentBytes / file.size) * 87;
        setPonnoVidProgress(true, pct, `Step 2/3 · Uploading to Facebook (Chunk #${chunkNo})...`, `${(sentBytes / 1048576).toFixed(1)} / ${totalMB} MB`);
      });
      if (!cRes.success || !cRes.data) {
        throw new Error(cRes.message || 'Chunk transfer failed');
      }
      const nextStart = Number(cRes.data.start_offset);
      const nextEnd = Number(cRes.data.end_offset);
      if (nextStart <= startOffset && nextStart < file.size) {
        throw new Error('Facebook upload offset stalled — please retry');
      }
      startOffset = nextStart;
      endOffset = nextEnd;
      if (startOffset === endOffset) break;
    }

    if (ponnoVidState.cancelled) throw new Error('UPLOAD_CANCELLED');

    // Step 3: Finish & Schedule natively on Facebook
    setPonnoVidProgress(true, 96, postNow ? 'Step 3/3 · Publishing live on Facebook...' : 'Step 3/3 · Finalizing schedule on Facebook...', `${totalMB} / ${totalMB} MB`);
    const finRes = await fetch(`${API}/social/video/finish`, {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        upload_session_id: sess.upload_session_id,
        video_id: sess.video_id,
        title: document.getElementById('vid-title-input').value.trim(),
        caption: document.getElementById('vid-caption-input').value.trim(),
        file_name: file.name,
        file_size: file.size,
        duration_sec: ponnoVidState.durationSec || 0,
        post_now: !!postNow,
        scheduled_date: sess.scheduled_date,
        slot_index: sess.slot_index,
        scheduled_at_bdt: sess.scheduled_at_bdt,
        scheduled_unix: sess.scheduled_unix,
      })
    }).then(r => r.json());
    if (!finRes.success) {
      throw new Error(finRes.message || 'Facebook failed to finalize video');
    }

    setPonnoVidProgress(true, 100, postNow ? 'Done! Uploaded to Facebook!' : 'Done! Scheduled on Facebook!', `${totalMB} / ${totalMB} MB`);
    toast(finRes.message || 'Video scheduled natively on Facebook!');
    const rb = document.getElementById('vid-result-banner');
    if (rb) {
      const fUrl = finRes.data?.fb_post_url ? `<a href="${finRes.data.fb_post_url}" target="_blank" class="underline text-purple-700 ml-1">Open on Facebook &nearr;</a>` : '';
      rb.className = 'p-2.5 rounded-xl text-xs font-bold border bg-emerald-50 text-emerald-900 border-emerald-200';
      rb.innerHTML = postNow
        ? `✅ Uploaded to Facebook! ${fUrl}<div class="text-[11px] font-medium text-emerald-700 mt-0.5">⏳ Facebook encodes HD videos in 1–2 minutes before showing on the Page feed.</div>`
        : `✅ ${finRes.message || 'Scheduled natively on Facebook!'} ${fUrl}`;
    }
    document.getElementById('vid-title-input').value = '';
    document.getElementById('vid-caption-input').value = '';
    ponnoVidState.customSlot = null;
    clearPonnoVideoFile();
    setTimeout(() => setPonnoVidProgress(false), 1800);
    await loadPonnoVideoOverview(true);
  } catch (err) {
    const msg = String(err?.message) === 'UPLOAD_CANCELLED' ? 'Video upload cancelled' : (err?.message || 'Video upload failed');
    toast(msg, 'err');
    const rb = document.getElementById('vid-result-banner');
    if (rb) {
      rb.className = 'p-2.5 rounded-xl text-xs font-bold border bg-rose-50 text-rose-800 border-rose-200';
      rb.textContent = `❌ ${msg}`;
    }
    setPonnoVidProgress(false);
  } finally {
    ponnoVidState.locked = false;
    setBtnLoading(activeBtn, false);
    if (otherBtn) { otherBtn.disabled = false; otherBtn.classList.remove('opacity-50', 'pointer-events-none'); }
  }
}

async function ponnoVideoAction(id, action) {
  const res = await fetch(`${API}/social/video/update`, {
    method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ video_row_id: id, action })
  }).then(r => r.json());
  if (res.success) { toast(res.message || 'Updated'); loadPonnoVideoOverview(true); }
  else toast(res.message || 'Error', 'err');
}

async function editPonnoVideoCaption(id) {
  const v = ponnoVidState.videos.find(x => Number(x.id) === Number(id));
  if (!v) return;
  const updated = prompt('Edit Video Caption:', v.caption || '');
  if (updated === null || !updated.trim()) return;
  const res = await fetch(`${API}/social/video/update`, {
    method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ video_row_id: id, action: 'edit', caption: updated.trim() })
  }).then(r => r.json());
  if (res.success) { toast('Video caption updated!'); loadPonnoVideoOverview(false); }
}

async function deletePonnoVideo(id) {
  if (!confirm('Cancel this scheduled video on Facebook and remove it?')) return;
  const res = await fetch(`${API}/social/video/delete`, {
    method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ video_row_id: id })
  }).then(r => r.json());
  if (res.success) { toast('Video deleted'); loadPonnoVideoOverview(true); }
}

lucide.createIcons();
if (window.location.hash && document.getElementById('tab-' + window.location.hash.slice(1))) {
  switchTab(window.location.hash.slice(1));
}
loadData();
loadKeywordsLib();
loadAnalytics();
loadSocialOverview();
loadPonnoVideoOverview();
pollHuntStatus();
setInterval(pollHuntStatus, 4000);
setInterval(loadData, 10000);
setInterval(loadSocialOverview, 10000);
setInterval(tickHuntClock, 1000);
</script>
</body>
</html>
