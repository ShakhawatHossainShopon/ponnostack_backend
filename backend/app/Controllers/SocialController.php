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
                'universal_prompt' => '',
                'daily_limit' => 3,
                'slot_times' => ['10:00', '15:00', '20:00'],
                'fb_page_id' => '',
                'fb_page_access_token' => '',
                'auto_publish_enabled' => 1,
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
     * Auto-calculates next available (date, slot_index, time, scheduled_at_bdt)
     * enforcing the daily limit (default 3/day) and rolling over cleanly to the next day once full.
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
        $nowPlus5m = $now->modify('+5 minutes');

        // Scan up to 60 days ahead to find the first open slot
        $stmt = $db->prepare(
            "SELECT `slot_index` FROM `social_posts`
             WHERE `scheduled_date` = ? AND `status` IN ('SCHEDULED','PUBLISHING','PUBLISHED')"
        );

        for ($d = 0; $d < 60; $d++) {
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
                    // Skip slots already in the past for today
                    if ($dayStr === $todayStr && $candidate <= $nowPlus5m) {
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

    /**
     * GET /api/social/overview (Admin)
     */
    public function overview(): void
    {
        if (!$this->requireAdminOrFail()) {
            return;
        }
        $db = Database::getConnection();
        $cfg = $this->getSettingsRow($db);
        $startDate = trim((string)($_GET['start_date'] ?? ''));
        $nextSlot = $this->computeNextAvailableSlot($db, $cfg, $startDate ?: null);

        $posts = $db->query(
            "SELECT * FROM `social_posts`
             ORDER BY
                CASE `status`
                    WHEN 'GENERATING' THEN 1
                    WHEN 'DRAFT' THEN 2
                    WHEN 'PUBLISHING' THEN 3
                    WHEN 'SCHEDULED' THEN 4
                    WHEN 'FAILED' THEN 5
                    ELSE 6
                END,
                COALESCE(`scheduled_at_bdt`, `created_at`) ASC,
                `id` DESC
             LIMIT 150"
        )->fetchAll();

        foreach ($posts as &$p) {
            $p['image_full_url'] = $p['image_url'] ? $this->buildPublicImageUrl((string)$p['image_url']) : '';
        }
        unset($p);

        $kpi = [
            'draft' => 0,
            'generating' => 0,
            'scheduled' => 0,
            'published' => 0,
            'failed' => 0,
        ];
        $dayCounts = [];
        foreach ($posts as $p) {
            $st = strtolower((string)$p['status']);
            if (isset($kpi[$st])) {
                $kpi[$st]++;
            }
            if (!empty($p['scheduled_date']) && in_array($p['status'], ['SCHEDULED', 'PUBLISHING', 'PUBLISHED'], true)) {
                $d = (string)$p['scheduled_date'];
                $dayCounts[$d] = ($dayCounts[$d] ?? 0) + 1;
            }
        }

        $this->success([
            'settings' => [
                'universal_prompt' => $cfg['universal_prompt'],
                'daily_limit' => $cfg['daily_limit'],
                'slot_times' => $cfg['slot_times'],
                'fb_page_id' => $cfg['fb_page_id'] ?? '',
                'has_fb_token' => trim((string)($cfg['fb_page_access_token'] ?? '')) !== '',
                'auto_publish_enabled' => (int)($cfg['auto_publish_enabled'] ?? 1) === 1,
            ],
            'next_slot' => $nextSlot,
            'kpi' => $kpi,
            'day_counts' => $dayCounts,
            'posts' => $posts,
        ]);
    }

    /**
     * POST /api/social/settings (Admin)
     */
    public function saveSettings(): void
    {
        if (!$this->requireAdminOrFail()) {
            return;
        }
        $body = $this->getJsonBody();
        $db = Database::getConnection();
        $existing = $this->getSettingsRow($db);

        $prompt = trim((string)($body['universal_prompt'] ?? $existing['universal_prompt']));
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
        $newToken = trim((string)($body['fb_page_access_token'] ?? ''));
        $tokenToSave = $newToken !== '' ? $newToken : ($existing['fb_page_access_token'] ?? '');
        $autoPublish = isset($body['auto_publish_enabled'])
            ? ((bool)$body['auto_publish_enabled'] ? 1 : 0)
            : (int)($existing['auto_publish_enabled'] ?? 1);

        $stmt = $db->prepare(
            "UPDATE `social_settings`
             SET `universal_prompt` = ?, `daily_limit` = ?, `slot_times_json` = ?,
                 `fb_page_id` = ?, `fb_page_access_token` = ?, `auto_publish_enabled` = ?
             WHERE `id` = 1"
        );
        $stmt->execute([
            $prompt,
            $dailyLimit,
            json_encode($cleanSlots),
            $fbPageId,
            $tokenToSave,
            $autoPublish,
        ]);

        $this->success(['saved' => true], 'Social settings updated');
    }

    /**
     * POST /api/social/generate (Admin) — queues a new AI image+caption draft (or regenerates image)
     */
    public function generateDraft(): void
    {
        if (!$this->requireAdminOrFail()) {
            return;
        }
        $body = $this->getJsonBody();
        $db = Database::getConnection();
        $cfg = $this->getSettingsRow($db);

        $postId = (int)($body['post_id'] ?? 0);
        $topicHint = trim((string)($body['topic_hint'] ?? ''));
        $regenImageOnly = !empty($body['regenerate_image_only']);

        if ($postId > 0) {
            $stmt = $db->prepare(
                "UPDATE `social_posts`
                 SET `status` = 'GENERATING', `topic_hint` = ?, `regenerate_image_only` = ?, `error_message` = NULL
                 WHERE `id` = ?"
            );
            $stmt->execute([$topicHint, $regenImageOnly ? 1 : 0, $postId]);
            $this->success(['post_id' => $postId, 'status' => 'GENERATING'], 'Regeneration queued for PonnoStack Agent');
            return;
        }

        $stmt = $db->prepare(
            "INSERT INTO `social_posts` (`status`, `topic_hint`, `prompt_used`, `regenerate_image_only`)
             VALUES ('GENERATING', ?, ?, 0)"
        );
        $stmt->execute([$topicHint, $cfg['universal_prompt']]);
        $newId = (int)$db->lastInsertId();

        $this->success(['post_id' => $newId, 'status' => 'GENERATING'], 'AI image & caption generation queued');
    }

    /**
     * POST /api/social/upload-image (Admin) — optional manual image upload for a draft/new post
     */
    public function uploadImage(): void
    {
        if (!$this->requireAdminOrFail()) {
            return;
        }
        if (empty($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
            $this->error('Please choose a valid image file', 422);
            return;
        }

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
        $filename = 'manual_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
        $dest = $uploadDir . '/' . $filename;
        if (!move_uploaded_file($tmp, $dest)) {
            $this->error('Failed to save uploaded image', 500);
            return;
        }

        $relUrl = 'uploads/social/' . $filename;
        $postId = (int)($_POST['post_id'] ?? 0);
        $db = Database::getConnection();

        if ($postId > 0) {
            $stmt = $db->prepare("UPDATE `social_posts` SET `image_url` = ?, `image_provider` = 'manual_upload' WHERE `id` = ?");
            $stmt->execute([$relUrl, $postId]);
        } else {
            $stmt = $db->prepare("INSERT INTO `social_posts` (`status`, `image_url`, `image_provider`) VALUES ('DRAFT', ?, 'manual_upload')");
            $stmt->execute([$relUrl]);
            $postId = (int)$db->lastInsertId();
        }

        $this->success([
            'post_id' => $postId,
            'image_url' => $relUrl,
            'image_full_url' => $this->buildPublicImageUrl($relUrl),
        ], 'Image uploaded');
    }

    /**
     * POST /api/social/schedule (Admin) — approves draft into the 3/day rollover schedule & returns next slot!
     */
    public function schedulePost(): void
    {
        if (!$this->requireAdminOrFail()) {
            return;
        }
        $body = $this->getJsonBody();
        $db = Database::getConnection();
        $cfg = $this->getSettingsRow($db);

        $postId = (int)($body['post_id'] ?? 0);
        $caption = trim((string)($body['caption'] ?? ''));
        $customDate = trim((string)($body['scheduled_date'] ?? ''));
        $customTime = trim((string)($body['scheduled_time'] ?? ''));

        if ($caption === '') {
            $this->error('Marketing caption cannot be empty', 422);
            return;
        }

        // Auto-assign 3-per-day slot unless custom date+time provided
        $slot = $this->computeNextAvailableSlot($db, $cfg, $customDate ?: null);
        $schedDate = $slot['scheduled_date'];
        $slotIndex = (int)$slot['slot_index'];
        $schedAtBdt = $slot['scheduled_at_bdt'];

        if ($customDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $customDate) && preg_match('/^\d{2}:\d{2}$/', $customTime)) {
            $cntStmt = $db->prepare(
                "SELECT COUNT(*) FROM `social_posts`
                 WHERE `scheduled_date` = ? AND `id` != ? AND `status` IN ('SCHEDULED','PUBLISHING','PUBLISHED')"
            );
            $cntStmt->execute([$customDate, $postId]);
            $existingOnDay = (int)$cntStmt->fetchColumn();
            if ($existingOnDay < (int)$cfg['daily_limit']) {
                $schedDate = $customDate;
                $slotIndex = $existingOnDay + 1;
                $schedAtBdt = "{$customDate} {$customTime}:00";
            }
            // If customDate already hit the 3/day limit, $slot already rolled over to the next open day!
        }

        if ($postId > 0) {
            $stmt = $db->prepare(
                "UPDATE `social_posts`
                 SET `caption` = ?, `status` = 'SCHEDULED', `scheduled_date` = ?,
                     `slot_index` = ?, `scheduled_at_bdt` = ?, `error_message` = NULL
                 WHERE `id` = ?"
            );
            $stmt->execute([$caption, $schedDate, $slotIndex, $schedAtBdt, $postId]);
        } else {
            $stmt = $db->prepare(
                "INSERT INTO `social_posts` (`status`, `caption`, `scheduled_date`, `slot_index`, `scheduled_at_bdt`)
                 VALUES ('SCHEDULED', ?, ?, ?, ?)"
            );
            $stmt->execute([$caption, $schedDate, $slotIndex, $schedAtBdt]);
            $postId = (int)$db->lastInsertId();
        }

        $nextSlot = $this->computeNextAvailableSlot($db, $cfg, $schedDate);
        $this->success([
            'post_id' => $postId,
            'scheduled_date' => $schedDate,
            'slot_index' => $slotIndex,
            'scheduled_at_bdt' => $schedAtBdt,
            'next_slot' => $nextSlot,
        ], "Scheduled for {$schedAtBdt} BDT (Slot {$slotIndex}/{$cfg['daily_limit']})");
    }

    /**
     * POST /api/social/post-update (Admin) — edit caption, reschedule, retry, or post now
     */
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
            $nowBdt = (new \DateTimeImmutable('now', $tz))->format('Y-m-d H:i:s');
            $todayBdt = (new \DateTimeImmutable('now', $tz))->format('Y-m-d');
            $stmt = $db->prepare(
                "UPDATE `social_posts`
                 SET `status` = 'SCHEDULED', `scheduled_date` = COALESCE(`scheduled_date`, ?),
                     `scheduled_at_bdt` = ?, `error_message` = NULL
                 WHERE `id` = ?"
            );
            $stmt->execute([$todayBdt, $nowBdt, $postId]);
            $this->success(['post_id' => $postId, 'status' => 'SCHEDULED'], 'Queued for immediate Facebook upload by Agent');
            return;
        }

        $caption = trim((string)($body['caption'] ?? ''));
        $schedAt = trim((string)($body['scheduled_at_bdt'] ?? ''));
        if ($caption !== '' && $schedAt !== '') {
            $schedDate = substr($schedAt, 0, 10);
            $stmt = $db->prepare("UPDATE `social_posts` SET `caption` = ?, `scheduled_date` = ?, `scheduled_at_bdt` = ? WHERE `id` = ?");
            $stmt->execute([$caption, $schedDate, $schedAt, $postId]);
        } elseif ($caption !== '') {
            $stmt = $db->prepare("UPDATE `social_posts` SET `caption` = ? WHERE `id` = ?");
            $stmt->execute([$caption, $postId]);
        }
        $this->success(['post_id' => $postId], 'Post updated');
    }

    /**
     * POST /api/social/post-delete (Admin)
     */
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
        $img = (string)($row->fetchColumn() ?: '');
        if ($img !== '' && str_starts_with($img, 'uploads/social/')) {
            $full = dirname(__DIR__, 2) . '/' . $img;
            if (is_file($full)) {
                @unlink($full);
            }
        }
        $del = $db->prepare("DELETE FROM `social_posts` WHERE `id` = ?");
        $del->execute([$postId]);
        $this->success(['deleted' => true]);
    }

    /**
     * GET /api/social/agent-poll (VPS Agent)
     */
    public function agentPoll(): void
    {
        if (!$this->checkVpsKey()) {
            $this->error('Unauthorized VPS key', 401);
            return;
        }
        $db = Database::getConnection();
        $cfg = $this->getSettingsRow($db);

        // 1. Check for oldest GENERATING job
        $genJob = $db->query(
            "SELECT `id`, `topic_hint`, `caption`, `image_prompt`, `regenerate_image_only`
             FROM `social_posts`
             WHERE `status` = 'GENERATING'
             ORDER BY `id` ASC LIMIT 1"
        )->fetch() ?: null;

        // 2. Check for oldest due SCHEDULED post (when auto_publish_enabled=1)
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
            'universal_prompt' => $cfg['universal_prompt'],
            'pending_generation' => $genJob,
            'due_post' => $duePost,
            'fb_config' => [
                'fb_page_id' => $cfg['fb_page_id'] ?? '',
                'fb_page_access_token' => $cfg['fb_page_access_token'] ?? '',
            ],
        ]);
    }

    /**
     * POST /api/social/generation-result (VPS Agent)
     */
    public function generationResult(): void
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

        if (empty($body['ok'])) {
            $err = trim((string)($body['error'] ?? 'AI generation failed'));
            $stmt = $db->prepare("UPDATE `social_posts` SET `status` = 'FAILED', `error_message` = ? WHERE `id` = ?");
            $stmt->execute([$err, $postId]);
            $this->success(['recorded' => true]);
            return;
        }

        $caption = trim((string)($body['caption'] ?? ''));
        $imagePrompt = trim((string)($body['image_prompt'] ?? ''));
        $provider = trim((string)($body['provider'] ?? 'gemini'));
        $imgRelUrl = '';

        $b64 = (string)($body['image_base64'] ?? '');
        if ($b64 !== '') {
            $bytes = base64_decode($b64, true);
            if ($bytes !== false && strlen($bytes) > 500) {
                $mime = strtolower((string)($body['image_mime'] ?? 'image/png'));
                $ext = str_contains($mime, 'jpeg') || str_contains($mime, 'jpg') ? 'jpg' : (str_contains($mime, 'webp') ? 'webp' : 'png');
                $uploadDir = dirname(__DIR__, 2) . '/uploads/social';
                if (!is_dir($uploadDir)) {
                    @mkdir($uploadDir, 0775, true);
                }
                $filename = "post_{$postId}_" . time() . ".{$ext}";
                file_put_contents($uploadDir . '/' . $filename, $bytes);
                $imgRelUrl = 'uploads/social/' . $filename;
            }
        }

        $stmt = $db->prepare(
            "UPDATE `social_posts`
             SET `status` = 'DRAFT', `caption` = ?, `image_prompt` = ?,
                 `image_url` = IF(? != '', ?, `image_url`),
                 `image_provider` = ?, `regenerate_image_only` = 0, `error_message` = NULL
             WHERE `id` = ?"
        );
        $stmt->execute([$caption, $imagePrompt, $imgRelUrl, $imgRelUrl, $provider, $postId]);
        $this->success(['post_id' => $postId, 'image_url' => $imgRelUrl]);
    }

    /**
     * POST /api/social/publish-result (VPS Agent)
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
            $fbPostId = trim((string)($body['fb_post_id'] ?? ''));
            $fbPostUrl = trim((string)($body['fb_post_url'] ?? ''));
            $tz = new \DateTimeZone('Asia/Dhaka');
            $pubAt = (new \DateTimeImmutable('now', $tz))->format('Y-m-d H:i:s');
            $stmt = $db->prepare(
                "UPDATE `social_posts`
                 SET `status` = 'PUBLISHED', `fb_post_id` = ?, `fb_post_url` = ?,
                     `published_at` = ?, `error_message` = NULL
                 WHERE `id` = ?"
            );
            $stmt->execute([$fbPostId, $fbPostUrl, $pubAt, $postId]);
        } else {
            $err = trim((string)($body['error'] ?? 'Facebook upload failed'));
            $stmt = $db->prepare(
                "UPDATE `social_posts`
                 SET `status` = 'FAILED', `error_message` = ?
                 WHERE `id` = ?"
            );
            $stmt->execute([$err, $postId]);
        }
        $this->success(['recorded' => true]);
    }
}
