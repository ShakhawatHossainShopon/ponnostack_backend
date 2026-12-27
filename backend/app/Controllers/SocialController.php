<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Env;

class SocialController extends Controller
{
    private function getJsonBody(): array
    {
        $raw = file_get_contents('php://input');
        $decoded = json_decode((string)$raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function requireAdminOrFail(): bool
    {
        if (!Auth::check()) {
            $this->error('Unauthorized: Admin login required', 401);
            return false;
        }
        return true;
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
        if ($provided === '' && isset($_GET['vps_key'])) {
            $provided = trim((string)$_GET['vps_key']);
        }
        return hash_equals($expected, $provided);
    }

    private function getSettingsRow(\PDO $db): array
    {
        $row = $db->query("SELECT * FROM `social_settings` WHERE `id` = 1")->fetch();
        if (!$row) {
            return [
                'daily_limit' => 3,
                'slot_times' => ['10:00', '15:00', '20:00'],
                'fb_page_id' => '',
                'fb_page_access_token' => '',
                'fb_page_info_json' => '',
                'auto_publish_enabled' => 1,
                'published_total_count' => 0,
                'last_published_url' => '',
                'last_published_at' => null,
            ];
        }
        $slots = json_decode((string)($row['slot_times_json'] ?? '[]'), true);
        if (!is_array($slots) || empty($slots)) {
            $slots = ['10:00', '15:00', '20:00'];
        }
        $row['slot_times'] = array_values($slots);
        $row['daily_limit'] = max(1, min(10, (int)($row['daily_limit'] ?? 3)));
        return $row;
    }

    /**
     * Unlimited-days auto-slot finder (3/day default, rolls over to next day automatically with no cap).
     */
    private function computeNextAvailableSlot(\PDO $db, array $cfg, ?string $startDate = null): array
    {
        $tz = new \DateTimeZone('Asia/Dhaka');
        $now = new \DateTimeImmutable('now', $tz);
        $limit = max(1, min(10, (int)$cfg['daily_limit']));
        $slots = $cfg['slot_times'];
        while (count($slots) < $limit) {
            $slots[] = '20:00';
        }
        $slots = array_slice($slots, 0, $limit);

        $cursor = $startDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)
            ? new \DateTimeImmutable($startDate . ' 00:00:00', $tz)
            : new \DateTimeImmutable($now->format('Y-m-d') . ' 00:00:00', $tz);

        $todayStr = $now->format('Y-m-d');
        $nowPlus2m = $now->modify('+2 minutes');

        $stmt = $db->prepare(
            "SELECT `slot_index` FROM `social_posts`
             WHERE `scheduled_date` = ? AND `status` IN ('SCHEDULED','PUBLISHING')"
        );

        // Scan up to 365 days ahead (unlimited scheduling!)
        for ($d = 0; $d < 365; $d++) {
            $dayStr = $cursor->format('Y-m-d');
            $stmt->execute([$dayStr]);
            $usedSlots = array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
            $usedCount = count($usedSlots);

            if ($usedCount < $limit) {
                for ($idx = 1; $idx <= $limit; $idx++) {
                    if (in_array($idx, $usedSlots, true)) {
                        continue;
                    }
                    $hhmm = $slots[$idx - 1] ?? '20:00';
                    if (!preg_match('/^\d{2}:\d{2}$/', $hhmm)) {
                        $hhmm = '20:00';
                    }
                    $candidate = new \DateTimeImmutable("{$dayStr} {$hhmm}:00", $tz);
                    if ($dayStr === $todayStr && $candidate <= $nowPlus2m) {
                        continue;
                    }
                    return [
                        'scheduled_date' => $dayStr,
                        'slot_index' => $idx,
                        'daily_limit' => $limit,
                        'day_used_count' => $usedCount,
                        'time_hhmm' => $hhmm,
                        'scheduled_at_bdt' => $candidate->format('Y-m-d H:i:s'),
                        'display_label' => $candidate->format('D, d M Y · h:i A') . " BDT (Slot {$idx}/{$limit})",
                    ];
                }
            }
            $cursor = $cursor->modify('+1 day');
        }

        $fallback = $now->modify('+1 day');
        return [
            'scheduled_date' => $fallback->format('Y-m-d'),
            'slot_index' => 1,
            'daily_limit' => $limit,
            'day_used_count' => 0,
            'time_hhmm' => $slots[0],
            'scheduled_at_bdt' => $fallback->format('Y-m-d') . ' ' . $slots[0] . ':00',
            'display_label' => $fallback->format('D, d M Y') . " · {$slots[0]} BDT (Slot 1/{$limit})",
        ];
    }

    private function buildPublicImageUrl(string $relPath): string
    {
        if ($relPath === '' || str_starts_with($relPath, 'http://') || str_starts_with($relPath, 'https://')) {
            return $relPath;
        }
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/backend/index.php')), '/');
        return "{$scheme}://{$host}{$scriptDir}/" . ltrim($relPath, '/');
    }

    private function deleteLocalImage(string $relUrl): void
    {
        if ($relUrl !== '' && str_starts_with($relUrl, 'uploads/social/')) {
            $full = dirname(__DIR__, 2) . '/' . $relUrl;
            if (is_file($full)) {
                @unlink($full);
            }
        }
    }

    private function httpGetJson(string $url): array
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 12,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_USERAGENT => 'PonnoStackBackend/2.4',
            ]);
            $raw = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            $decoded = json_decode((string)$raw, true);
            return ['status' => $code, 'data' => is_array($decoded) ? $decoded : []];
        }
        $ctx = stream_context_create([
            'http' => ['timeout' => 12, 'ignore_errors' => true],
            'ssl' => ['verify_peer' => false, 'verify_peer_name' => false],
        ]);
        $raw = @file_get_contents($url, false, $ctx);
        $decoded = json_decode((string)$raw, true);
        return ['status' => is_array($decoded) ? 200 : 500, 'data' => is_array($decoded) ? $decoded : []];
    }

    private function fetchFacebookPageInfo(string $pageId, string $token): array
    {
        $pageId = trim($pageId);
        $token = trim($token);
        if ($pageId === '' || $token === '') {
            return [
                'connected' => false,
                'page_id' => $pageId,
                'name' => '',
                'category' => '',
                'followers_count' => 0,
                'fan_count' => 0,
                'link' => '',
                'picture_url' => '',
                'has_manage_posts' => false,
                'token_expires' => '',
                'error' => 'FB Page ID or Access Token not configured',
                'checked_at' => gmdate('c'),
            ];
        }

        $fields = urlencode('id,name,category,fan_count,followers_count,link,picture.type(normal){url}');
        $rPage = $this->httpGetJson("https://graph.facebook.com/v21.0/{$pageId}?fields={$fields}&access_token=" . urlencode($token));
        $pData = $rPage['data'] ?? [];
        if (($rPage['status'] ?? 0) !== 200 || !empty($pData['error'])) {
            $err = (string)($pData['error']['message'] ?? 'Failed to connect to Facebook Graph API');
            return [
                'connected' => false,
                'page_id' => $pageId,
                'name' => '',
                'category' => '',
                'followers_count' => 0,
                'fan_count' => 0,
                'link' => '',
                'picture_url' => '',
                'has_manage_posts' => false,
                'token_expires' => '',
                'error' => $err,
                'checked_at' => gmdate('c'),
            ];
        }

        $hasManagePosts = false;
        $tokenExpires = 'Unknown';
        $rDbg = $this->httpGetJson(
            'https://graph.facebook.com/v21.0/debug_token?input_token=' . urlencode($token) . '&access_token=' . urlencode($token)
        );
        $dInfo = $rDbg['data']['data'] ?? [];
        if (is_array($dInfo) && !empty($dInfo)) {
            $scopes = is_array($dInfo['scopes'] ?? null) ? $dInfo['scopes'] : [];
            $hasManagePosts = in_array('pages_manage_posts', $scopes, true);
            $exp = $dInfo['expires_at'] ?? null;
            if ($exp === 0 || $exp === '0') {
                $tokenExpires = 'Never';
            } elseif (is_numeric($exp) && (int)$exp > 0) {
                $tokenExpires = gmdate('d M Y', (int)$exp);
            }
        }

        return [
            'connected' => true,
            'page_id' => (string)($pData['id'] ?? $pageId),
            'name' => (string)($pData['name'] ?? 'Facebook Page'),
            'category' => (string)($pData['category'] ?? ''),
            'followers_count' => (int)($pData['followers_count'] ?? 0),
            'fan_count' => (int)($pData['fan_count'] ?? 0),
            'link' => (string)($pData['link'] ?? ("https://www.facebook.com/" . ($pData['id'] ?? $pageId))),
            'picture_url' => (string)($pData['picture']['data']['url'] ?? ''),
            'has_manage_posts' => $hasManagePosts,
            'token_expires' => $tokenExpires,
            'error' => '',
            'checked_at' => gmdate('c'),
        ];
    }

    private function getAgentStatus(\PDO $db): array
    {
        $row = $db->query("SELECT * FROM `vps_core_snapshots` WHERE `id` = 1")->fetch();
        $agentOnline = false;
        $agentVersion = '-';
        if ($row) {
            $hb = !empty($row['last_heartbeat']) ? strtotime((string)$row['last_heartbeat']) : 0;
            $agentOnline = $hb > 0 && (time() - $hb) <= 90 && strtoupper((string)($row['agent_status'] ?? '')) === 'ONLINE';
            $agentVersion = (string)($row['agent_version'] ?? '-');
        }
        return [
            'agent_online' => $agentOnline,
            'agent_version' => $agentVersion,
        ];
    }

    public function overview(): void
    {
        if (!$this->requireAdminOrFail()) {
            return;
        }
        $db = Database::getConnection();
        $cfg = $this->getSettingsRow($db);
        $startDate = trim((string)($_GET['start_date'] ?? ''));
        $nextSlot = $this->computeNextAvailableSlot($db, $cfg, $startDate ?: null);

        $fbInfo = json_decode((string)($cfg['fb_page_info_json'] ?? ''), true);
        if (!is_array($fbInfo) || empty($fbInfo)) {
            $fbInfo = [
                'connected' => false,
                'page_id' => (string)($cfg['fb_page_id'] ?? ''),
                'name' => '',
                'category' => '',
                'followers_count' => 0,
                'fan_count' => 0,
                'link' => '',
                'picture_url' => '',
                'has_manage_posts' => false,
                'token_expires' => '',
                'error' => '',
            ];
        }
        $agentInfo = $this->getAgentStatus($db);

        // Only show active queue (SCHEDULED, PUBLISHING, FAILED — published posts are auto-deleted!)
        $posts = $db->query(
            "SELECT * FROM `social_posts`
             WHERE `status` IN ('SCHEDULED','PUBLISHING','FAILED')
             ORDER BY
                CASE `status`
                    WHEN 'PUBLISHING' THEN 1
                    WHEN 'SCHEDULED' THEN 2
                    ELSE 3
                END,
                COALESCE(`scheduled_at_bdt`, `created_at`) ASC,
                `id` ASC
             LIMIT 300"
        )->fetchAll();

        foreach ($posts as &$p) {
            $p['image_full_url'] = $p['image_url'] ? $this->buildPublicImageUrl((string)$p['image_url']) : '';
        }
        unset($p);

        $kpi = [
            'scheduled' => 0,
            'publishing' => 0,
            'failed' => 0,
            'published_total' => (int)($cfg['published_total_count'] ?? 0),
            'days_covered' => 0,
        ];
        $daysSet = [];
        foreach ($posts as $p) {
            $st = strtolower((string)$p['status']);
            if (isset($kpi[$st])) {
                $kpi[$st]++;
            }
            if (!empty($p['scheduled_date']) && in_array($p['status'], ['SCHEDULED', 'PUBLISHING'], true)) {
                $daysSet[(string)$p['scheduled_date']] = true;
            }
        }
        $kpi['days_covered'] = count($daysSet);

        $this->success([
            'settings' => [
                'daily_limit' => $cfg['daily_limit'],
                'slot_times' => $cfg['slot_times'],
                'fb_page_id' => $cfg['fb_page_id'] ?? '',
                'has_fb_token' => trim((string)($cfg['fb_page_access_token'] ?? '')) !== '',
                'auto_publish_enabled' => (int)($cfg['auto_publish_enabled'] ?? 1) === 1,
                'last_published_url' => $cfg['last_published_url'] ?? '',
                'last_published_at' => $cfg['last_published_at'] ?? null,
            ],
            'fb_info' => $fbInfo,
            'agent_info' => $agentInfo,
            'next_slot' => $nextSlot,
            'kpi' => $kpi,
            'posts' => $posts,
        ]);
    }

    public function saveSettings(): void
    {
        if (!$this->requireAdminOrFail()) {
            return;
        }
        $body = $this->getJsonBody();
        $db = Database::getConnection();
        $existing = $this->getSettingsRow($db);

        $dailyLimit = max(1, min(10, (int)($body['daily_limit'] ?? $existing['daily_limit'] ?? 3)));
        $slotTimes = is_array($body['slot_times'] ?? null) ? $body['slot_times'] : $existing['slot_times'];
        $cleanSlots = [];
        foreach ($slotTimes as $t) {
            $t = trim((string)$t);
            if (preg_match('/^\d{2}:\d{2}$/', $t)) {
                $cleanSlots[] = $t;
            }
        }
        if (empty($cleanSlots)) {
            $cleanSlots = ['10:00', '15:00', '20:00'];
        }

        $fbPageId = trim((string)($body['fb_page_id'] ?? $existing['fb_page_id'] ?? ''));
        if ($fbPageId !== '' && !preg_match('/^\d{5,30}$/', $fbPageId)) {
            $this->error('Invalid Facebook Page ID — please enter numbers only (not an email address).', 422);
            return;
        }
        $newToken = trim((string)($body['fb_page_access_token'] ?? ''));
        $tokenToSave = $newToken !== '' ? $newToken : ($existing['fb_page_access_token'] ?? '');
        $autoPublish = isset($body['auto_publish_enabled'])
            ? ((bool)$body['auto_publish_enabled'] ? 1 : 0)
            : (int)($existing['auto_publish_enabled'] ?? 1);

        $fbInfo = $this->fetchFacebookPageInfo($fbPageId, (string)$tokenToSave);

        $stmt = $db->prepare(
            "UPDATE `social_settings`
             SET `daily_limit` = ?, `slot_times_json` = ?,
                 `fb_page_id` = ?, `fb_page_access_token` = ?, `fb_page_info_json` = ?,
                 `auto_publish_enabled` = ?
             WHERE `id` = 1"
        );
        $stmt->execute([
            $dailyLimit,
            json_encode($cleanSlots),
            $fbPageId,
            $tokenToSave,
            json_encode($fbInfo, JSON_UNESCAPED_UNICODE),
            $autoPublish,
        ]);

        $this->success(['saved' => true, 'fb_info' => $fbInfo], 'Facebook & schedule settings saved');
    }

    public function verifyFacebook(): void
    {
        if (!$this->requireAdminOrFail()) {
            return;
        }
        $db = Database::getConnection();
        $cfg = $this->getSettingsRow($db);
        $fbInfo = $this->fetchFacebookPageInfo(
            (string)($cfg['fb_page_id'] ?? ''),
            (string)($cfg['fb_page_access_token'] ?? '')
        );
        $stmt = $db->prepare("UPDATE `social_settings` SET `fb_page_info_json` = ? WHERE `id` = 1");
        $stmt->execute([json_encode($fbInfo, JSON_UNESCAPED_UNICODE)]);
        $this->success(['fb_info' => $fbInfo], $fbInfo['connected'] ? "Connected to {$fbInfo['name']}" : ($fbInfo['error'] ?: 'Not connected'));
    }

    /**
     * POST /api/social/create (Admin, multipart/form-data)
     * Uploads manual image + caption and schedules directly into the 3/day rollover queue!
     */
    public function createScheduledPost(): void
    {
        if (!$this->requireAdminOrFail()) {
            return;
        }
        $db = Database::getConnection();
        $cfg = $this->getSettingsRow($db);

        $caption = trim((string)($_POST['caption'] ?? ''));
        $customDate = trim((string)($_POST['scheduled_date'] ?? ''));
        $customTime = trim((string)($_POST['scheduled_time'] ?? ''));
        $postNow = !empty($_POST['post_now']);

        $relUrl = '';
        if (!empty($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $tmp = $_FILES['image']['tmp_name'];
            $mime = mime_content_type($tmp) ?: 'image/jpeg';
            $ext = match ($mime) {
                'image/png' => 'png',
                'image/webp' => 'webp',
                default => 'jpg',
            };
            $uploadDir = dirname(__DIR__, 2) . '/uploads/social';
            if (!is_dir($uploadDir)) {
                @mkdir($uploadDir, 0775, true);
            }
            $filename = 'fb_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
            if (!move_uploaded_file($tmp, $uploadDir . '/' . $filename)) {
                $this->error('Failed to save uploaded image', 500);
                return;
            }
            $relUrl = 'uploads/social/' . $filename;
        }

        if ($caption === '' && $relUrl === '') {
            $this->error('Please write a caption or upload an image', 422);
            return;
        }

        $tz = new \DateTimeZone('Asia/Dhaka');
        if ($postNow) {
            $now = new \DateTimeImmutable('now', $tz);
            $schedDate = $now->format('Y-m-d');
            $slotIndex = 1;
            $schedAtBdt = $now->format('Y-m-d H:i:s');
        } else {
            $slot = $this->computeNextAvailableSlot($db, $cfg, $customDate ?: null);
            $schedDate = $slot['scheduled_date'];
            $slotIndex = (int)$slot['slot_index'];
            $schedAtBdt = $slot['scheduled_at_bdt'];

            if ($customDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $customDate) && preg_match('/^\d{2}:\d{2}$/', $customTime)) {
                $cntStmt = $db->prepare(
                    "SELECT COUNT(*) FROM `social_posts`
                     WHERE `scheduled_date` = ? AND `status` IN ('SCHEDULED','PUBLISHING')"
                );
                $cntStmt->execute([$customDate]);
                $existingOnDay = (int)$cntStmt->fetchColumn();
                if ($existingOnDay < (int)$cfg['daily_limit']) {
                    $schedDate = $customDate;
                    $slotIndex = $existingOnDay + 1;
                    $schedAtBdt = "{$customDate} {$customTime}:00";
                }
            }
        }

        $stmt = $db->prepare(
            "INSERT INTO `social_posts`
                (`status`, `caption`, `image_url`, `image_provider`, `scheduled_date`, `slot_index`, `scheduled_at_bdt`)
             VALUES ('SCHEDULED', ?, ?, 'manual_upload', ?, ?, ?)"
        );
        $stmt->execute([$caption, $relUrl, $schedDate, $slotIndex, $schedAtBdt]);
        $postId = (int)$db->lastInsertId();

        $nextSlot = $this->computeNextAvailableSlot($db, $cfg, $schedDate);
        $this->success([
            'post_id' => $postId,
            'scheduled_date' => $schedDate,
            'slot_index' => $slotIndex,
            'scheduled_at_bdt' => $schedAtBdt,
            'next_slot' => $nextSlot,
        ], $postNow
            ? 'Queued for immediate Facebook upload!'
            : "Scheduled for {$schedAtBdt} BDT (Slot {$slotIndex}/{$cfg['daily_limit']})");
    }

    public function updatePost(): void
    {
        if (!$this->requireAdminOrFail()) {
            return;
        }
        $body = $this->getJsonBody();
        $postId = (int)($body['post_id'] ?? 0);
        if ($postId <= 0) {
            $this->error('post_id required', 422);
            return;
        }
        $db = Database::getConnection();
        $action = trim((string)($body['action'] ?? 'edit'));

        if ($action === 'post_now' || $action === 'retry') {
            $tz = new \DateTimeZone('Asia/Dhaka');
            $now = new \DateTimeImmutable('now', $tz);
            $stmt = $db->prepare(
                "UPDATE `social_posts`
                 SET `status` = 'SCHEDULED', `scheduled_date` = COALESCE(`scheduled_date`, ?),
                     `scheduled_at_bdt` = ?, `error_message` = NULL
                 WHERE `id` = ?"
            );
            $stmt->execute([$now->format('Y-m-d'), $now->format('Y-m-d H:i:s'), $postId]);
            $this->success(['post_id' => $postId, 'status' => 'SCHEDULED'], 'Queued for immediate Facebook upload');
            return;
        }

        $caption = trim((string)($body['caption'] ?? ''));
        $schedAt = trim((string)($body['scheduled_at_bdt'] ?? ''));
        if ($caption !== '' && $schedAt !== '') {
            $stmt = $db->prepare("UPDATE `social_posts` SET `caption` = ?, `scheduled_date` = ?, `scheduled_at_bdt` = ? WHERE `id` = ?");
            $stmt->execute([$caption, substr($schedAt, 0, 10), $schedAt, $postId]);
        } elseif ($caption !== '') {
            $stmt = $db->prepare("UPDATE `social_posts` SET `caption` = ? WHERE `id` = ?");
            $stmt->execute([$caption, $postId]);
        }
        $this->success(['post_id' => $postId], 'Post updated');
    }

    public function deletePost(): void
    {
        if (!$this->requireAdminOrFail()) {
            return;
        }
        $body = $this->getJsonBody();
        $postId = (int)($body['post_id'] ?? 0);
        if ($postId <= 0) {
            $this->error('post_id required', 422);
            return;
        }
        $db = Database::getConnection();
        $row = $db->prepare("SELECT `image_url` FROM `social_posts` WHERE `id` = ?");
        $row->execute([$postId]);
        $this->deleteLocalImage((string)($row->fetchColumn() ?: ''));

        $del = $db->prepare("DELETE FROM `social_posts` WHERE `id` = ?");
        $del->execute([$postId]);
        $this->success(['deleted' => true]);
    }

    /**
     * GET /api/social/agent-poll (VPS Agent — due SCHEDULED posts only, zero AI)
     */
    public function agentPoll(): void
    {
        if (!$this->checkVpsKey()) {
            $this->error('Unauthorized VPS key', 401);
            return;
        }
        $db = Database::getConnection();
        $cfg = $this->getSettingsRow($db);

        $duePost = null;
        if ((int)($cfg['auto_publish_enabled'] ?? 1) === 1) {
            $tz = new \DateTimeZone('Asia/Dhaka');
            $nowBdt = (new \DateTimeImmutable('now', $tz))->format('Y-m-d H:i:s');

            $stmt = $db->prepare(
                "SELECT * FROM `social_posts`
                 WHERE `status` = 'SCHEDULED' AND `scheduled_at_bdt` IS NOT NULL AND `scheduled_at_bdt` <= ?
                 ORDER BY `scheduled_at_bdt` ASC LIMIT 1"
            );
            $stmt->execute([$nowBdt]);
            $candidate = $stmt->fetch();
            if ($candidate) {
                $lockStmt = $db->prepare("UPDATE `social_posts` SET `status` = 'PUBLISHING' WHERE `id` = ? AND `status` = 'SCHEDULED'");
                $lockStmt->execute([(int)$candidate['id']]);
                if ($lockStmt->rowCount() > 0) {
                    $candidate['image_full_url'] = $candidate['image_url']
                        ? $this->buildPublicImageUrl((string)$candidate['image_url'])
                        : '';
                    $duePost = $candidate;
                }
            }
        }

        $this->success([
            'due_post' => $duePost,
            'fb_config' => [
                'fb_page_id' => $cfg['fb_page_id'] ?? '',
                'fb_page_access_token' => $cfg['fb_page_access_token'] ?? '',
            ],
        ]);
    }

    /**
     * POST /api/social/publish-result (VPS Agent)
     * On successful Facebook upload: IMMEDIATELY deletes local image + DB row!
     */
    public function publishResult(): void
    {
        $body = $this->getJsonBody();
        if (!$this->checkVpsKey($body)) {
            $this->error('Unauthorized VPS key', 401);
            return;
        }
        $postId = (int)($body['post_id'] ?? 0);
        if ($postId <= 0) {
            $this->error('post_id required', 422);
            return;
        }
        $db = Database::getConnection();

        if (!empty($body['ok'])) {
            $fbPostUrl = trim((string)($body['fb_post_url'] ?? ''));
            $tz = new \DateTimeZone('Asia/Dhaka');
            $pubAt = (new \DateTimeImmutable('now', $tz))->format('Y-m-d H:i:s');

            // 1. Delete uploaded image file from server disk
            $imgStmt = $db->prepare("SELECT `image_url` FROM `social_posts` WHERE `id` = ?");
            $imgStmt->execute([$postId]);
            $this->deleteLocalImage((string)($imgStmt->fetchColumn() ?: ''));

            // 2. Delete published post row from social_posts DB table
            $delStmt = $db->prepare("DELETE FROM `social_posts` WHERE `id` = ?");
            $delStmt->execute([$postId]);

            // 3. Increment lightweight counter in social_settings
            $cntStmt = $db->prepare(
                "UPDATE `social_settings`
                 SET `published_total_count` = COALESCE(`published_total_count`, 0) + 1,
                     `last_published_url` = ?,
                     `last_published_at` = ?
                 WHERE `id` = 1"
            );
            $cntStmt->execute([$fbPostUrl, $pubAt]);

            $this->success(['published' => true, 'deleted_from_db' => true]);
            return;
        }

        $err = trim((string)($body['error'] ?? 'Facebook upload failed'));
        $stmt = $db->prepare("UPDATE `social_posts` SET `status` = 'FAILED', `error_message` = ? WHERE `id` = ?");
        $stmt->execute([$err, $postId]);
        $this->success(['recorded' => true]);
    }
}
