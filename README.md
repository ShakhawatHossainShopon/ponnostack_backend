# Ponnostack Backend (`v2.2.3`)

Multi-tenant SaaS & e-commerce backend (`backend/`) with Pure Light Mode Admin Portal (`backend/admin/`), Dedicated AI Workspace (`backend/ai-workspace/`), and Personal VPS Bridge (`/api/vps/sync`, `/api/vps/status`, `index.php?page=vps_status`).

## Release Log
- **`v2.2.3`**: Dynamic Daily Quota synced with `Lead Limit` input (`DEFAULT_DAILY_QUOTA = 20`, updates `X/20` or user-entered limit live).
- **`v2.2.2`**: Persist selected keywords (`selectedLibKeywords` & `selectedResKeywords` Sets) when switching tag filter tabs in Keywords & AI Research.
- **`v2.2.1`**: Set default AI Lead Hunter `Lead Limit` to `20` (still editable up to `50` daily quota).
- **`v2.2.0`**: Upgraded Analytics (`GET /api/leads/analytics` + `#analytics`) with Monthly & Weekly focus KPIs, Daily/Monthly averages, Chart.js Monthly & Weekly graphs, and an interactive Per-Date Outreach Calendar.
- **`v2.1.7`**: Live 1-second ticking `Time Passed` (`elapsed_sec` from DB) and dynamic pace-based `Est. Remaining (ETA)` in AI Lead Hunter.
- **`v2.1.6`**: Added explicit Daily Lead Generation status pill (`Not Generated Yet · Can Generate` vs `Generated 50/50 · Cannot Generate`) in the top status bar.
- **`v2.1.5`**: Stop Hunt now wipes all hunt job history & resets the UI immediately to a clean `IDLE` state (`resetHuntPanelUI`) with zero leftover Stop/Finish messages.
- **`v2.1.4`**: Removed upfront `Target Method` input from Gemini Keyword Research; returns tagged keywords across `meta_ads`/`fb_search`/`google_maps` with live tag filter pills & bulk/selective Import.
- **`v2.1.3`**: Hide `Generate Leads` while hunt is active (show `Stop Hunt & Clear` only), and Stop Hunt cleanly deletes partial un-imported batch & resets panel to `IDLE`.
- **`v2.1.2`**: Added `GET /api/leads/known-urls` (cross-run deduplication) and `POST /api/leads/reset` (clean lead/staging/logs reset preserving keywords).
- **`v2.1.1`**: Added 3:00 AM BDT Daily 50-Lead Cycle Lock & Countdown (`LeadController::getBdtCycleInfo`), live Top Sync Loader bar, 4-Step End-to-End Flow cards, Skeleton Loaders, Button Spinners, and 1-Click Staged Row Import/Reject in AI Workspace.
- **`v2.1.0`**: Integrated full PonnoStackLead workflow into Dedicated AI Workspace (`backend/ai-workspace/index.php`), `Migration::run()` tables (`leads`, `outreach_logs`, `keywords`, `ai_lead_staging`, `lead_hunt_jobs`), and `LeadController` + `Routes/leads.php` (5-keyword Playbook AI Hunt, Staging Review & Import, QuicklyTool 1-Click Messenger, and Analytics).
- **`v2.0.2`**: Added AI Brain (Gemini) live status badge & card in `admin/pages/vps_status.php` reading `agent.ai_status`.
- **`v2.0.1`**: Added live `v2.0.1` version badge in `topbar.php` and `vps_status.php`, `core_version` + `agent_version` + per-service `Version` column, and `Loading...` spinner on manual refresh.
- **`v2.0.0`**: Added Personal VPS Status Bridge (`Migration::run()` `vps_core_snapshots`, `VpsController`, `Routes/vps.php`, and `admin/pages/vps_status.php`).
- **`v1.0.0`**: Initial Ponnostack platform backend & admin portal.
