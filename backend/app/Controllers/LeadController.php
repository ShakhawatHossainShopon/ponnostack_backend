<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Env;

class LeadController extends Controller
{
    private const DEFAULT_DAILY_QUOTA = 20;

    private function getBdtCycleInfo(\PDO $db, ?int $quotaOverride = null): array
    {
        $tzBdt = new \DateTimeZone('Asia/Dhaka');
        $tzUtc = new \DateTimeZone('UTC');
        $nowBdt = new \DateTimeImmutable('now', $tzBdt);
        $opDate = $nowBdt->modify('-3 hours')->format('Y-m-d');
        $cycleStartBdt = new \DateTimeImmutable($opDate . ' 03:00:00', $tzBdt);
        $cycleEndBdt = $cycleStartBdt->modify('+1 day');
        $cycleStartUtc = $cycleStartBdt->setTimezone($tzUtc)->format('Y-m-d H:i:s');

        $quota = ($quotaOverride !== null && $quotaOverride >= 5 && $quotaOverride <= 100)
            ? $quotaOverride
            : self::DEFAULT_DAILY_QUOTA;

        $stmt = $db->prepare("SELECT COUNT(*) FROM `ai_lead_staging` WHERE `created_at` >= ?");
        $stmt->execute([$cycleStartUtc]);
        $fetchedToday = (int)$stmt->fetchColumn();
        $remaining = max(0, $quota - $fetchedToday);

        return [
            'cycle_date'       => $opDate,
            'daily_quota'      => $quota,
            'daily_fetched'    => $fetchedToday,
            'daily_remaining'  => $remaining,
            'daily_locked'     => $fetchedToday >= $quota,
            'next_reset_bdt'   => $cycleEndBdt->format('d M Y, 03:00 A\M') . ' BDT',
            'seconds_to_reset' => max(0, $cycleEndBdt->getTimestamp() - $nowBdt->getTimestamp()),
            'cycle_start_utc'  => $cycleStartUtc,
        ];
    }

    private function getJsonBody(): array
    {
        $raw = file_get_contents('php://input');
        $decoded = json_decode((string)$raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function checkVpsKey(array $body = []): bool
    {
        $expected = trim((string)(Env::get('VPS_API_KEY', '') ?: Env::get('PONNOSTACK_VPS_KEY', '')));
        if ($expected === '') {
            return true;
        }
        $provided = trim((string)($_SERVER['HTTP_X_VPS_KEY'] ?? ''));
        if ($provided === '' && isset($body['vps_key'])) {
            $provided = trim((string)$body['vps_key']);
        }
        return hash_equals($expected, $provided);
    }

    private function normalizeFbUrl(string $raw): array
    {
        $raw = trim($raw);
        $low = strtolower($raw);
        if ($raw === '' || (strpos($low, 'facebook.com/') === false && strpos($low, 'fb.com/') === false)) {
            return ['', ''];
        }
        $parts = parse_url($raw);
        $path = trim((string)($parts['path'] ?? ''), '/');
        $segs = array_values(array_filter(explode('/', $path), function ($s) {
            return $s !== '';
        }));
        if (empty($segs)) {
            return ['', ''];
        }
        $first = strtolower($segs[0]);
        if (in_array($first, ['groups', 'events', 'marketplace', 'watch', 'reel', 'share', 'login', 'help', 'policies', 'ads'], true)) {
            return ['', ''];
        }
        if ($first === 'profile.php') {
            parse_str((string)($parts['query'] ?? ''), $qs);
            $pid = trim((string)($qs['id'] ?? ''));
            if ($pid === '') {
                return ['', ''];
            }
            return ["https://www.facebook.com/profile.php?id={$pid}", "https://m.me/{$pid}"];
        }
        $slug = $segs[0];
        return ["https://www.facebook.com/{$slug}", "https://m.me/{$slug}"];
    }

    public function huntRequest(): void
    {
        $body = $this->getJsonBody();
        $db = Database::getConnection();

        if (($body['action'] ?? '') === 'stop') {
            $activeBatches = $db->query("SELECT `batch_id` FROM `lead_hunt_jobs` WHERE `status` IN ('PENDING', 'RUNNING', 'STOPPED')")->fetchAll(\PDO::FETCH_COLUMN) ?: [];
            if (!empty($activeBatches)) {
                $delStaged = $db->prepare("DELETE FROM `ai_lead_staging` WHERE `batch_id` = ? AND `status` = 'Staged'");
                foreach ($activeBatches as $ab) {
                    $delStaged->execute([(string)$ab]);
                }
            }
            $db->exec("DELETE FROM `lead_hunt_jobs`");
            $this->success(['stopped' => true, 'cleared' => true], 'Hunt stopped and all history cleared');
            return;
        }

        $requestedLimit = max(1, min(100, (int)($body['limit'] ?? self::DEFAULT_DAILY_QUOTA)));
        $cycle = $this->getBdtCycleInfo($db, $requestedLimit);
        if ($cycle['daily_locked']) {
            $this->error("Daily {$requestedLimit}-lead quota reached for {$cycle['cycle_date']}. Unlocks after 3:00 AM BDT ({$cycle['next_reset_bdt']}).", 429);
            return;
        }

        $keywords = array_values(array_filter(array_map('trim', (array)($body['keywords'] ?? []))));
        $keywords = array_slice($keywords, 0, 5);
        if (empty($keywords)) {
            $this->error('Please provide at least 1 keyword', 422);
            return;
        }

        $allowedSources = ['meta_ads', 'fb_search', 'google_maps'];
        $sources = array_values(array_intersect($allowedSources, (array)($body['sources'] ?? $allowedSources)));
        if (empty($sources)) {
            $sources = $allowedSources;
        }
        $limit = $cycle['daily_remaining'];
        $batchId = 'batch_' . date('Ymd_His') . '_' . substr(bin2hex(random_bytes(3)), 0, 6);

        // Cancel any stale PENDING jobs
        $db->exec("UPDATE `lead_hunt_jobs` SET `status` = 'STOPPED' WHERE `status` = 'PENDING'");

        $stmt = $db->prepare("
            INSERT INTO `lead_hunt_jobs`
                (`batch_id`, `keywords_json`, `sources_json`, `target_limit`, `status`, `current_keyword`, `current_source`, `current_step`, `timeline_json`)
            VALUES
                (:bid, :kws, :srcs, :lim, 'PENDING', :ckw, :csrc, 'Queued for AI Agent pickup...', :tl)
        ");
        $initTimeline = [[
            'time_bdt' => date('H:i:s'),
            'step' => 'QUEUED',
            'keyword' => $keywords[0],
            'source' => $sources[0],
            'detail' => 'Hunt queued from Playbook (' . count($keywords) . ' keywords, target=' . $limit . ')',
        ]];
        $stmt->execute([
            ':bid'  => $batchId,
            ':kws'  => json_encode($keywords, JSON_UNESCAPED_UNICODE),
            ':srcs' => json_encode($sources),
            ':lim'  => $limit,
            ':ckw'  => $keywords[0],
            ':csrc' => $sources[0],
            ':tl'   => json_encode($initTimeline, JSON_UNESCAPED_UNICODE),
        ]);

        $this->success([
            'batch_id' => $batchId,
            'keywords' => $keywords,
            'sources'  => $sources,
            'limit'    => $limit,
            'status'   => 'PENDING',
        ], 'Hunt request queued');
    }

    public function huntStatus(): void
    {
        $db = Database::getConnection();
        $row = $db->query("SELECT *, GREATEST(0, TIMESTAMPDIFF(SECOND, `created_at`, UTC_TIMESTAMP())) AS `elapsed_sec` FROM `lead_hunt_jobs` ORDER BY `id` DESC LIMIT 1")->fetch();
        $job = null;
        if ($row) {
            $job = [
                'batch_id'            => $row['batch_id'],
                'keywords'            => json_decode((string)$row['keywords_json'], true) ?: [],
                'sources'             => json_decode((string)$row['sources_json'], true) ?: [],
                'target_limit'        => (int)$row['target_limit'],
                'status'              => $row['status'],
                'found_count'         => (int)$row['found_count'],
                'staged_count'        => (int)$row['staged_count'],
                'skipped_has_website' => (int)$row['skipped_has_website'],
                'skipped_invalid'     => (int)$row['skipped_invalid'],
                'current_keyword'     => $row['current_keyword'],
                'current_source'      => $row['current_source'],
                'current_step'        => $row['current_step'],
                'elapsed_sec'         => (int)($row['elapsed_sec'] ?? 0),
                'timeline'            => json_decode((string)$row['timeline_json'], true) ?: [],
                'updated_at'          => $row['updated_at'],
            ];
        }
        $stagedCount = (int)$db->query("SELECT COUNT(*) FROM `ai_lead_staging` WHERE `status` = 'Staged'")->fetchColumn();
        $quotaParam = isset($_GET['quota']) ? (int)$_GET['quota'] : ($job ? (int)$job['target_limit'] : self::DEFAULT_DAILY_QUOTA);
        $cycle = $this->getBdtCycleInfo($db, $quotaParam);
        $this->success(['job' => $job, 'staged_count' => $stagedCount, 'cycle' => $cycle], 'Hunt status');
    }

    public function huntProgress(): void
    {
        $body = $this->getJsonBody();
        if (!$this->checkVpsKey($body)) {
            $this->error('Unauthorized VPS Key', 401);
            return;
        }
        $batchId = trim((string)($body['batch_id'] ?? ''));
        if ($batchId === '') {
            $this->error('batch_id required', 422);
            return;
        }

        $stateMap = [
            'HUNTING'   => 'RUNNING',
            'VERIFYING' => 'RUNNING',
            'STAGING'   => 'RUNNING',
            'RUNNING'   => 'RUNNING',
            'COMPLETED' => 'COMPLETED',
            'STOPPED'   => 'STOPPED',
            'ERROR'     => 'ERROR',
        ];
        $rawState = strtoupper((string)($body['state'] ?? $body['status'] ?? 'RUNNING'));
        $dbStatus = $stateMap[$rawState] ?? 'RUNNING';

        $db = Database::getConnection();
        $stmt = $db->prepare("
            UPDATE `lead_hunt_jobs`
            SET `status` = :st,
                `found_count` = :fc,
                `staged_count` = :sc,
                `skipped_has_website` = :sw,
                `skipped_invalid` = :si,
                `current_keyword` = :ckw,
                `current_source` = :csrc,
                `current_step` = :cstep,
                `timeline_json` = :tl
            WHERE `batch_id` = :bid
        ");
        $stmt->execute([
            ':st'    => $dbStatus,
            ':fc'    => (int)($body['found_count'] ?? 0),
            ':sc'    => (int)($body['staged_count'] ?? 0),
            ':sw'    => (int)($body['skipped_has_website'] ?? 0),
            ':si'    => (int)($body['skipped_invalid'] ?? 0),
            ':ckw'   => (string)($body['current_keyword'] ?? ''),
            ':csrc'  => (string)($body['current_source'] ?? ''),
            ':cstep' => (string)($body['current_step'] ?? ''),
            ':tl'    => json_encode($body['timeline'] ?? [], JSON_UNESCAPED_UNICODE),
            ':bid'   => $batchId,
        ]);
        $this->success(['updated' => true], 'Progress synced');
    }

    public function stage(): void
    {
        $body = $this->getJsonBody();
        if (!$this->checkVpsKey($body)) {
            $this->error('Unauthorized VPS Key', 401);
            return;
        }
        $batchId = trim((string)($body['batch_id'] ?? 'manual'));
        $leads = $body['leads'] ?? [];
        if (!is_array($leads)) {
            $this->error('Invalid leads array', 422);
            return;
        }

        $db = Database::getConnection();
        $checkLead = $db->prepare("SELECT `id` FROM `leads` WHERE `clean_url` = ? LIMIT 1");
        $checkStaged = $db->prepare("SELECT `id` FROM `ai_lead_staging` WHERE `clean_url` = ? LIMIT 1");
        $insert = $db->prepare("
            INSERT INTO `ai_lead_staging`
                (`batch_id`, `page_name`, `clean_url`, `messenger_url`, `keyword_matched`, `source`, `niche`, `ai_reason`, `status`)
            VALUES
                (:bid, :pname, :curl, :murl, :kw, :src, :niche, :reason, 'Staged')
        ");

        $inserted = 0;
        $skipped = 0;
        foreach ($leads as $item) {
            if (!is_array($item)) {
                continue;
            }
            [$cleanUrl, $msgUrl] = $this->normalizeFbUrl((string)($item['clean_url'] ?? ''));
            if ($cleanUrl === '') {
                $skipped++;
                continue;
            }
            $checkLead->execute([$cleanUrl]);
            if ($checkLead->fetch()) {
                $skipped++;
                continue;
            }
            $checkStaged->execute([$cleanUrl]);
            if ($checkStaged->fetch()) {
                $skipped++;
                continue;
            }
            $src = in_array($item['source'] ?? '', ['meta_ads', 'fb_search', 'google_maps'], true)
                ? (string)$item['source']
                : 'fb_search';
            $insert->execute([
                ':bid'    => $batchId,
                ':pname'  => mb_substr(trim((string)($item['page_name'] ?? 'BD Seller')), 0, 250),
                ':curl'   => $cleanUrl,
                ':murl'   => $msgUrl,
                ':kw'     => mb_substr(trim((string)($item['keyword_matched'] ?? '')), 0, 250),
                ':src'    => $src,
                ':niche'  => mb_substr(trim((string)($item['niche'] ?? 'General')), 0, 115),
                ':reason' => trim((string)($item['ai_reason'] ?? 'Verified BD Facebook seller without website.')),
            ]);
            $inserted++;
        }

        $this->success(['inserted' => $inserted, 'skipped' => $skipped], "Staged {$inserted} leads");
    }

    public function stagedList(): void
    {
        $db = Database::getConnection();
        $rows = $db->query("SELECT * FROM `ai_lead_staging` WHERE `status` = 'Staged' ORDER BY `id` DESC")->fetchAll();
        $pendingCount = (int)$db->query("SELECT COUNT(*) FROM `leads` WHERE `status` = 'Pending'")->fetchColumn();
        $this->success([
            'staged'        => $rows,
            'staged_count'  => count($rows),
            'pending_count' => $pendingCount,
        ], 'Staged leads');
    }

    public function importStaged(): void
    {
        $body = $this->getJsonBody();
        $action = trim((string)($body['action'] ?? 'import_selected'));
        $ids = array_values(array_filter(array_map('intval', (array)($body['ids'] ?? []))));
        $db = Database::getConnection();

        if ($action === 'clear_staged') {
            $db->exec("UPDATE `ai_lead_staging` SET `status` = 'Rejected' WHERE `status` = 'Staged'");
            $this->success(['imported' => 0, 'rejected' => 'all'], 'Cleared staged leads');
            return;
        }
        if ($action === 'reject_selected' && !empty($ids)) {
            $in = implode(',', $ids);
            $db->exec("UPDATE `ai_lead_staging` SET `status` = 'Rejected' WHERE `id` IN ({$in})");
            $this->success(['rejected' => count($ids)], 'Rejected selected leads');
            return;
        }

        if ($action === 'import_all') {
            $rows = $db->query("SELECT * FROM `ai_lead_staging` WHERE `status` = 'Staged' ORDER BY `id` ASC")->fetchAll();
        } else {
            if (empty($ids)) {
                $this->error('No leads selected', 422);
                return;
            }
            $in = implode(',', $ids);
            $rows = $db->query("SELECT * FROM `ai_lead_staging` WHERE `id` IN ({$in}) AND `status` = 'Staged'")->fetchAll();
        }

        $ins = $db->prepare("
            INSERT IGNORE INTO `leads` (`page_name`, `clean_url`, `messenger_url`, `niche`, `status`, `notes`)
            VALUES (:pname, :curl, :murl, :niche, 'Pending', :notes)
        ");
        $markImp = $db->prepare("UPDATE `ai_lead_staging` SET `status` = 'Imported' WHERE `id` = ?");

        $imported = 0;
        $skipped = 0;
        foreach ($rows as $r) {
            $ins->execute([
                ':pname' => $r['page_name'],
                ':curl'  => $r['clean_url'],
                ':murl'  => $r['messenger_url'],
                ':niche' => $r['niche'] ?: 'General',
                ':notes' => '[' . $r['source'] . ' | ' . $r['keyword_matched'] . '] ' . ($r['ai_reason'] ?? ''),
            ]);
            if ($ins->rowCount() > 0) {
                $imported++;
            } else {
                $skipped++;
            }
            $markImp->execute([(int)$r['id']]);
        }

        $this->success(['imported' => $imported, 'skipped' => $skipped], "Imported {$imported} leads to Pending queue");
    }

    public function shuffleKeywords(): void
    {
        $db = Database::getConnection();
        $rows = $db->query("SELECT `keyword`, `method_type` FROM `keywords` WHERE `is_active` = 1 ORDER BY RAND() LIMIT 5")->fetchAll();
        $this->success(['keywords' => $rows], 'Shuffled keywords');
    }

    public function listKeywords(): void
    {
        $db = Database::getConnection();
        $rows = $db->query("SELECT `id`, `method_type`, `keyword`, `created_at` FROM `keywords` WHERE `is_active` = 1 ORDER BY `id` DESC LIMIT 200")->fetchAll();
        $this->success(['keywords' => $rows], 'Keywords list');
    }

    public function importKeywords(): void
    {
        $body = $this->getJsonBody();
        $rawList = $body['keywords'] ?? [];
        if (is_string($rawList)) {
            $rawList = preg_split('/[\r\n,]+/', $rawList) ?: [];
        }
        $defaultMethod = trim((string)($body['method_type'] ?? 'meta_ads'));
        if (!in_array($defaultMethod, ['meta_ads', 'fb_search', 'google_maps'], true)) {
            $defaultMethod = 'meta_ads';
        }
        $db = Database::getConnection();
        $ins = $db->prepare("INSERT IGNORE INTO `keywords` (`method_type`, `keyword`) VALUES (?, ?)");
        $added = 0;
        foreach ((array)$rawList as $item) {
            if (is_array($item)) {
                $clean = mb_substr(trim((string)($item['keyword'] ?? '')), 0, 200);
                $m = trim((string)($item['method_type'] ?? $defaultMethod));
            } else {
                $clean = mb_substr(trim((string)$item), 0, 200);
                $m = $defaultMethod;
            }
            if (!in_array($m, ['meta_ads', 'fb_search', 'google_maps'], true)) {
                $m = $defaultMethod;
            }
            if ($clean === '') {
                continue;
            }
            $ins->execute([$m, $clean]);
            if ($ins->rowCount() > 0) {
                $added++;
            }
        }
        $this->success(['added' => $added], "Imported {$added} keywords");
    }

    public function deleteKeyword(): void
    {
        $body = $this->getJsonBody();
        $id = (int)($body['id'] ?? 0);
        if ($id <= 0) {
            $this->error('Invalid keyword id', 422);
            return;
        }
        Database::getConnection()->prepare("DELETE FROM `keywords` WHERE `id` = ?")->execute([$id]);
        $this->success(['deleted' => $id], 'Keyword deleted');
    }

    public function researchKeywords(): void
    {
        $body = $this->getJsonBody();
        $topic = trim((string)($body['topic'] ?? 'BD F-Commerce')) ?: 'BD F-Commerce';
        $method = trim((string)($body['method_type'] ?? 'meta_ads'));
        if (!in_array($method, ['meta_ads', 'fb_search', 'google_maps'], true)) {
            $method = 'meta_ads';
        }
        $batchId = 'kw_' . date('Ymd_His') . '_' . substr(bin2hex(random_bytes(3)), 0, 6);
        $db = Database::getConnection();
        $db->exec("UPDATE `lead_hunt_jobs` SET `status` = 'STOPPED' WHERE `status` = 'PENDING'");
        $stmt = $db->prepare("
            INSERT INTO `lead_hunt_jobs`
                (`batch_id`, `keywords_json`, `sources_json`, `target_limit`, `status`, `current_keyword`, `current_source`, `current_step`, `timeline_json`)
            VALUES
                (:bid, :kws, :srcs, 8, 'PENDING', :topic, 'gemini_research', 'Queued Gemini keyword research...', '[]')
        ");
        $stmt->execute([
            ':bid'   => $batchId,
            ':kws'   => json_encode([$topic, $method], JSON_UNESCAPED_UNICODE),
            ':srcs'  => json_encode(['keyword_research']),
            ':topic' => $topic,
        ]);
        $this->success(['batch_id' => $batchId], 'Gemini keyword research queued');
    }

    public function listLeads(): void
    {
        $status = trim((string)($_GET['status'] ?? ''));
        $db = Database::getConnection();
        if ($status !== '' && in_array($status, ['Pending', 'Sent', 'Replied', 'Interested', 'Skipped', 'Closed'], true)) {
            $stmt = $db->prepare("SELECT * FROM `leads` WHERE `status` = ? ORDER BY `id` DESC");
            $stmt->execute([$status]);
            $leads = $stmt->fetchAll();
        } else {
            $leads = $db->query("SELECT * FROM `leads` ORDER BY `id` DESC LIMIT 300")->fetchAll();
        }

        $kpi = [
            'staged'     => (int)$db->query("SELECT COUNT(*) FROM `ai_lead_staging` WHERE `status` = 'Staged'")->fetchColumn(),
            'pending'    => (int)$db->query("SELECT COUNT(*) FROM `leads` WHERE `status` = 'Pending'")->fetchColumn(),
            'sent'       => (int)$db->query("SELECT COUNT(*) FROM `leads` WHERE `status` = 'Sent'")->fetchColumn(),
            'replied'    => (int)$db->query("SELECT COUNT(*) FROM `leads` WHERE `status` = 'Replied'")->fetchColumn(),
            'interested' => (int)$db->query("SELECT COUNT(*) FROM `leads` WHERE `status` = 'Interested'")->fetchColumn(),
            'closed'     => (int)$db->query("SELECT COUNT(*) FROM `leads` WHERE `status` = 'Closed'")->fetchColumn(),
            'today_sent' => (int)$db->query("SELECT COUNT(*) FROM `outreach_logs` WHERE `sent_date` = CURDATE()")->fetchColumn(),
            'month_sent' => (int)$db->query("SELECT COUNT(*) FROM `outreach_logs` WHERE MONTH(`sent_date`) = MONTH(CURDATE()) AND YEAR(`sent_date`) = YEAR(CURDATE())")->fetchColumn(),
        ];
        $logs = $db->query("SELECT * FROM `outreach_logs` ORDER BY `id` DESC LIMIT 50")->fetchAll();

        $this->success(['leads' => $leads, 'kpi' => $kpi, 'outreach_logs' => $logs], 'Leads retrieved');
    }

    public function addManual(): void
    {
        $body = $this->getJsonBody();
        $urls = $body['urls'] ?? [];
        if (is_string($urls)) {
            $urls = preg_split('/[\r\n,]+/', $urls) ?: [];
        }
        $niche = trim((string)($body['niche'] ?? 'General')) ?: 'General';
        $db = Database::getConnection();
        $ins = $db->prepare("
            INSERT IGNORE INTO `leads` (`page_name`, `clean_url`, `messenger_url`, `niche`, `status`)
            VALUES (:pname, :curl, :murl, :niche, 'Pending')
        ");

        $added = 0;
        $skipped = 0;
        foreach ($urls as $raw) {
            [$cu, $mu] = $this->normalizeFbUrl((string)$raw);
            if ($cu === '') {
                $skipped++;
                continue;
            }
            $slug = trim((string)parse_url($cu, PHP_URL_PATH), '/');
            $pname = ucwords(str_replace(['-', '_', '.'], ' ', $slug)) ?: 'FB Page';
            $ins->execute([':pname' => $pname, ':curl' => $cu, ':murl' => $mu, ':niche' => $niche]);
            if ($ins->rowCount() > 0) {
                $added++;
            } else {
                $skipped++;
            }
        }
        $this->success(['added' => $added, 'skipped' => $skipped], "Added {$added} leads");
    }

    public function updateStatus(): void
    {
        $body = $this->getJsonBody();
        $id = (int)($body['id'] ?? 0);
        $status = trim((string)($body['status'] ?? ''));
        $tpl = trim((string)($body['template_used'] ?? 'dm_with_link'));
        if ($id <= 0 || !in_array($status, ['Pending', 'Sent', 'Replied', 'Interested', 'Skipped', 'Closed'], true)) {
            $this->error('Invalid lead id or status', 422);
            return;
        }
        $db = Database::getConnection();
        $leadStmt = $db->prepare("SELECT * FROM `leads` WHERE `id` = ? LIMIT 1");
        $leadStmt->execute([$id]);
        $lead = $leadStmt->fetch();
        if (!$lead) {
            $this->error('Lead not found', 404);
            return;
        }

        if ($status === 'Sent') {
            $db->prepare("UPDATE `leads` SET `status` = 'Sent', `sent_at` = NOW() WHERE `id` = ?")->execute([$id]);
            $db->prepare("INSERT INTO `outreach_logs` (`page_url`, `page_name`, `template_used`, `sent_date`, `sent_time`) VALUES (?, ?, ?, CURDATE(), CURTIME())")
                ->execute([$lead['clean_url'], $lead['page_name'], $tpl]);
        } else {
            $db->prepare("UPDATE `leads` SET `status` = ? WHERE `id` = ?")->execute([$status, $id]);
        }
        $this->success(['id' => $id, 'status' => $status], 'Lead status updated');
    }

    public function deleteLead(): void
    {
        $body = $this->getJsonBody();
        $db = Database::getConnection();
        if (($body['action'] ?? '') === 'delete_all_pending') {
            $db->exec("DELETE FROM `leads` WHERE `status` = 'Pending'");
            $this->success(['deleted' => 'all_pending'], 'Cleared Pending queue');
            return;
        }
        $id = (int)($body['id'] ?? 0);
        if ($id <= 0) {
            $this->error('Invalid id', 422);
            return;
        }
        $db->prepare("DELETE FROM `leads` WHERE `id` = ?")->execute([$id]);
        $this->success(['deleted' => $id], 'Lead deleted');
    }

    public function knownUrls(): void
    {
        $db = Database::getConnection();
        $u1 = $db->query("SELECT `clean_url` FROM `leads`")->fetchAll(\PDO::FETCH_COLUMN) ?: [];
        $u2 = $db->query("SELECT `clean_url` FROM `ai_lead_staging`")->fetchAll(\PDO::FETCH_COLUMN) ?: [];
        $all = array_values(array_unique(array_merge($u1, $u2)));
        $this->success(['urls' => $all, 'count' => count($all)], 'Known URLs');
    }

    public function resetAll(): void
    {
        $db = Database::getConnection();
        $db->exec("DELETE FROM `leads`");
        $db->exec("DELETE FROM `ai_lead_staging`");
        $db->exec("DELETE FROM `outreach_logs`");
        $db->exec("DELETE FROM `lead_hunt_jobs`");
        $this->success([
            'leads'           => 0,
            'ai_lead_staging' => 0,
            'outreach_logs'   => 0,
            'lead_hunt_jobs'  => 0,
        ], 'Lead database reset cleanly (keywords preserved)');
    }

    public function analytics(): void
    {
        $db = Database::getConnection();
        $tzBdt = new \DateTimeZone('Asia/Dhaka');
        $nowBdt = new \DateTimeImmutable('now', $tzBdt);
        $ym = trim((string)($_GET['month'] ?? $nowBdt->format('Y-m')));
        if (!preg_match('/^\d{4}-\d{2}$/', $ym)) {
            $ym = $nowBdt->format('Y-m');
        }
        $year = substr($ym, 0, 4);

        $todayStr = $nowBdt->format('Y-m-d');
        $weekStart = $nowBdt->modify('-6 days')->format('Y-m-d');
        $monthStart = $ym . '-01';
        $monthEnd = (new \DateTimeImmutable($monthStart, $tzBdt))->modify('last day of this month')->format('Y-m-d');
        $daysInMonth = (int)(new \DateTimeImmutable($monthStart, $tzBdt))->format('t');
        $daysElapsedInMonth = ($ym === $nowBdt->format('Y-m')) ? max(1, (int)$nowBdt->format('j')) : $daysInMonth;

        $todaySent = (int)$db->query("SELECT COUNT(*) FROM `outreach_logs` WHERE `sent_date` = '{$todayStr}'")->fetchColumn();

        $wStmt = $db->prepare("SELECT COUNT(*) FROM `outreach_logs` WHERE `sent_date` BETWEEN ? AND ?");
        $wStmt->execute([$weekStart, $todayStr]);
        $weekSent = (int)$wStmt->fetchColumn();

        $mStmt = $db->prepare("SELECT COUNT(*) FROM `outreach_logs` WHERE `sent_date` BETWEEN ? AND ?");
        $mStmt->execute([$monthStart, $monthEnd]);
        $monthSent = (int)$mStmt->fetchColumn();

        $yStmt = $db->prepare("SELECT COUNT(*) FROM `outreach_logs` WHERE YEAR(`sent_date`) = ?");
        $yStmt->execute([(int)$year]);
        $yearSent = (int)$yStmt->fetchColumn();

        // Daily counts for selected month (Calendar + Monthly Chart)
        $dStmt = $db->prepare("SELECT `sent_date`, COUNT(*) AS `cnt` FROM `outreach_logs` WHERE `sent_date` BETWEEN ? AND ? GROUP BY `sent_date`");
        $dStmt->execute([$monthStart, $monthEnd]);
        $dailyMap = [];
        foreach ($dStmt->fetchAll() as $r) {
            $dailyMap[(string)$r['sent_date']] = (int)$r['cnt'];
        }

        // Last 7 days series (Weekly Chart)
        $wSeriesStmt = $db->prepare("SELECT `sent_date`, COUNT(*) AS `cnt` FROM `outreach_logs` WHERE `sent_date` BETWEEN ? AND ? GROUP BY `sent_date`");
        $wSeriesStmt->execute([$weekStart, $todayStr]);
        $wMap = [];
        foreach ($wSeriesStmt->fetchAll() as $r) {
            $wMap[(string)$r['sent_date']] = (int)$r['cnt'];
        }
        $weeklySeries = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = $nowBdt->modify("-{$i} days");
            $ds = $d->format('Y-m-d');
            $weeklySeries[] = [
                'date'  => $ds,
                'label' => $d->format('D d'),
                'count' => $wMap[$ds] ?? 0,
            ];
        }

        // Yearly monthly series
        $ymStmt = $db->prepare("SELECT MONTH(`sent_date`) AS `m`, COUNT(*) AS `cnt` FROM `outreach_logs` WHERE YEAR(`sent_date`) = ? GROUP BY MONTH(`sent_date`)");
        $ymStmt->execute([(int)$year]);
        $ymMap = [];
        foreach ($ymStmt->fetchAll() as $r) {
            $ymMap[(int)$r['m']] = (int)$r['cnt'];
        }
        $monthNames = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
        $yearlySeries = [];
        for ($m = 1; $m <= 12; $m++) {
            $yearlySeries[] = ['month' => $monthNames[$m - 1], 'count' => $ymMap[$m] ?? 0];
        }

        // Pipeline status breakdown
        $statusRows = $db->query("SELECT `status`, COUNT(*) AS `cnt` FROM `leads` GROUP BY `status`")->fetchAll();
        $breakdown = ['Pending' => 0, 'Sent' => 0, 'Replied' => 0, 'Interested' => 0, 'Skipped' => 0, 'Closed' => 0];
        foreach ($statusRows as $sr) {
            $breakdown[(string)$sr['status']] = (int)$sr['cnt'];
        }

        $monthsElapsedInYear = ($year === $nowBdt->format('Y')) ? max(1, (int)$nowBdt->format('n')) : 12;

        $this->success([
            'month'             => $ym,
            'year'              => $year,
            'days_in_month'     => $daysInMonth,
            'summary'           => [
                'today_sent'    => $todaySent,
                'week_sent'     => $weekSent,
                'week_avg'      => round($weekSent / 7, 1),
                'month_sent'    => $monthSent,
                'month_avg'     => round($monthSent / $daysElapsedInMonth, 1),
                'year_sent'     => $yearSent,
                'year_avg_mo'   => round($yearSent / $monthsElapsedInYear, 1),
            ],
            'daily_map'         => $dailyMap,
            'weekly_series'     => $weeklySeries,
            'yearly_series'     => $yearlySeries,
            'status_breakdown'  => $breakdown,
        ], 'Analytics retrieved');
    }
}
