<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Env;

class SocialController extends Controller
{
    public const LAYOUT_PRESETS = [
        'minimal_saas' => [
            'id' => 'minimal_saas',
            'name' => 'Minimal SaaS Clean',
            'summary' => 'Clean white card + emerald accent, big top headline, sleek dashboard/phone mockup in center, website URL footer.',
            'rules' => '1:1 square minimalist light-mode SaaS marketing poster. Pure white/soft-mint background, bold dark-slate headline at top, sleek floating e-commerce store UI mockup in the center, emerald green (#059669) CTA pill at bottom reading "ponnostack.shop". Minimal text, maximum whitespace, crisp studio lighting.',
        ],
        'bold_offer' => [
            'id' => 'bold_offer',
            'name' => 'Bold Offer / Promo Banner',
            'summary' => 'High-contrast emerald gradient banner, oversized hero typography, badge highlight, strong call-to-action button.',
            'rules' => '1:1 square high-converting promotional Facebook ad banner. Rich emerald-to-teal gradient background with subtle geometric grid, bold white display headline, bright amber highlight badge, clean modern e-commerce icons, bottom white CTA button for PonnoStack.',
        ],
        'before_after' => [
            'id' => 'before_after',
            'name' => 'Before vs After Split',
            'summary' => 'Split-screen comparison: left messy inbox/manual orders (red), right clean PonnoStack auto dashboard (emerald).',
            'rules' => '1:1 square split-screen comparison graphic. Left side soft red tint showing chaotic manual inbox/notebook order stress; right side clean bright emerald & white showing organized PonnoStack e-commerce storefront & automated COD orders. Clear visual contrast, modern flat 3D SaaS illustration.',
        ],
        'feature_checklist' => [
            'id' => 'feature_checklist',
            'name' => 'Feature Checklist Card',
            'summary' => 'Clean structured infographic with top title and 3-4 icon checkmarks (COD, Courier, Website, Profit).',
            'rules' => '1:1 square structured SaaS infographic poster on crisp off-white canvas. Top emerald header bar with short bold title, 3-4 clean rounded feature cards with green check icons (Website, COD Tracking, Courier Sync, Auto Profit), subtle PonnoStack footer branding.',
        ],
        'dark_spotlight' => [
            'id' => 'dark_spotlight',
            'name' => 'Dark Premium Spotlight',
            'summary' => 'Sleek dark slate background with glowing emerald rim light and futuristic glassmorphism store showcase.',
            'rules' => '1:1 square premium dark-mode tech poster. Deep charcoal/slate (#0f172a) background with subtle glowing emerald green ambient light, sleek glassmorphism e-commerce analytics & storefront showcase floating in 3D, sharp white headline typography, PonnoStack branding at bottom.',
        ],
        'custom_layout' => [
            'id' => 'custom_layout',
            'name' => 'Custom Layout (Full Control)',
            'summary' => 'Follows your exact Image Prompt & Unique Layout instructions freely without forcing a template.',
            'rules' => 'Follow the user custom image layout, visual style, text placement, and composition instructions verbatim while keeping 1:1 square social-media-ready quality.',
        ],
    ];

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
                'caption_prompt' => '',
                'image_design_prompt' => '',
                'default_layout_preset' => 'minimal_saas',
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
        $row['caption_prompt'] = trim((string)($row['caption_prompt'] ?? '')) ?: (string)($row['universal_prompt'] ?? '');
        $row['image_design_prompt'] = trim((string)($row['image_design_prompt'] ?? '')) ?: (string)($row['universal_prompt'] ?? '');
        $row['default_layout_preset'] = isset(self::LAYOUT_PRESETS[$row['default_layout_preset'] ?? ''])
            ? (string)$row['default_layout_preset']
            : 'minimal_saas';
        return $row;
    }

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

        $kpi = ['draft' => 0, 'generating' => 0, 'scheduled' => 0, 'published' => 0, 'failed' => 0];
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
                'caption_prompt' => $cfg['caption_prompt'],
                'image_design_prompt' => $cfg['image_design_prompt'],
                'default_layout_preset' => $cfg['default_layout_preset'],
                'daily_limit' => $cfg['daily_limit'],
                'slot_times' => $cfg['slot_times'],
                'fb_page_id' => $cfg['fb_page_id'] ?? '',
                'has_fb_token' => trim((string)($cfg['fb_page_access_token'] ?? '')) !== '',
                'auto_publish_enabled' => (int)($cfg['auto_publish_enabled'] ?? 1) === 1,
            ],
            'layout_presets' => array_values(self::LAYOUT_PRESETS),
            'next_slot' => $nextSlot,
            'kpi' => $kpi,
            'day_counts' => $dayCounts,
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

        $captionPrompt = trim((string)($body['caption_prompt'] ?? $existing['caption_prompt']));
        $imageDesignPrompt = trim((string)($body['image_design_prompt'] ?? $existing['image_design_prompt']));
        $defaultPreset = trim((string)($body['default_layout_preset'] ?? $existing['default_layout_preset']));
        if (!isset(self::LAYOUT_PRESETS[$defaultPreset])) {
            $defaultPreset = 'minimal_saas';
        }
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
             SET `universal_prompt` = ?, `caption_prompt` = ?, `image_design_prompt` = ?,
                 `default_layout_preset` = ?, `daily_limit` = ?, `slot_times_json` = ?,
                 `fb_page_id` = ?, `fb_page_access_token` = ?, `auto_publish_enabled` = ?
             WHERE `id` = 1"
        );
        $stmt->execute([
            $captionPrompt,
            $captionPrompt,
            $imageDesignPrompt,
            $defaultPreset,
            $dailyLimit,
            json_encode($cleanSlots),
            $fbPageId,
            $tokenToSave,
            $autoPublish,
        ]);

        $this->success(['saved' => true], 'Presets & Facebook settings saved');
    }

    public function generateDraft(): void
    {
        if (!$this->requireAdminOrFail()) {
            return;
        }
        $body = $this->getJsonBody();
        $db = Database::getConnection();
        $cfg = $this->getSettingsRow($db);

        $postId = (int)($body['post_id'] ?? 0);
        $captionHint = trim((string)($body['caption_hint'] ?? $body['topic_hint'] ?? ''));
        $imageHint = trim((string)($body['image_hint'] ?? ''));
        $layoutPreset = trim((string)($body['layout_preset'] ?? $cfg['default_layout_preset']));
        if (!isset(self::LAYOUT_PRESETS[$layoutPreset])) {
            $layoutPreset = $cfg['default_layout_preset'];
        }
        $regenMode = trim((string)($body['regenerate_mode'] ?? ''));
        if (!in_array($regenMode, ['both', 'image_only', 'caption_only'], true)) {
            $regenMode = !empty($body['regenerate_image_only']) ? 'image_only' : 'both';
        }
        $topicSummary = mb_substr($captionHint !== '' ? $captionHint : $imageHint, 0, 250);

        if ($postId > 0) {
            $stmt = $db->prepare(
                "UPDATE `social_posts`
                 SET `status` = 'GENERATING', `topic_hint` = ?, `caption_hint` = ?, `image_hint` = ?,
                     `layout_preset` = ?, `regenerate_mode` = ?, `regenerate_image_only` = ?, `error_message` = NULL
                 WHERE `id` = ?"
            );
            $stmt->execute([
                $topicSummary,
                $captionHint,
                $imageHint,
                $layoutPreset,
                $regenMode,
                $regenMode === 'image_only' ? 1 : 0,
                $postId,
            ]);
            $this->success(['post_id' => $postId, 'status' => 'GENERATING', 'mode' => $regenMode], 'Regeneration queued for PonnoStack Agent');
            return;
        }

        $stmt = $db->prepare(
            "INSERT INTO `social_posts`
                (`status`, `topic_hint`, `caption_hint`, `image_hint`, `layout_preset`, `regenerate_mode`, `prompt_used`, `regenerate_image_only`)
             VALUES ('GENERATING', ?, ?, ?, ?, ?, ?, 0)"
        );
        $stmt->execute([
            $topicSummary,
            $captionHint,
            $imageHint,
            $layoutPreset,
            $regenMode,
            $cfg['caption_prompt'],
        ]);
        $newId = (int)$db->lastInsertId();

        $this->success(['post_id' => $newId, 'status' => 'GENERATING', 'mode' => $regenMode], 'AI generation queued');
    }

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

    public function agentPoll(): void
    {
        if (!$this->checkVpsKey()) {
            $this->error('Unauthorized VPS key', 401);
            return;
        }
        $db = Database::getConnection();
        $cfg = $this->getSettingsRow($db);

        $genJob = $db->query(
            "SELECT `id`, `topic_hint`, `caption_hint`, `image_hint`, `layout_preset`,
                    `regenerate_mode`, `caption`, `image_prompt`, `regenerate_image_only`
             FROM `social_posts`
             WHERE `status` = 'GENERATING'
             ORDER BY `id` ASC LIMIT 1"
        )->fetch() ?: null;

        if ($genJob) {
            $presetKey = (string)($genJob['layout_preset'] ?? $cfg['default_layout_preset']);
            $presetObj = self::LAYOUT_PRESETS[$presetKey] ?? self::LAYOUT_PRESETS['minimal_saas'];
            $genJob['layout_preset_name'] = $presetObj['name'];
            $genJob['layout_preset_rules'] = $presetObj['rules'];
        }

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
            'caption_prompt' => $cfg['caption_prompt'],
            'image_design_prompt' => $cfg['image_design_prompt'],
            'pending_generation' => $genJob,
            'due_post' => $duePost,
            'fb_config' => [
                'fb_page_id' => $cfg['fb_page_id'] ?? '',
                'fb_page_access_token' => $cfg['fb_page_access_token'] ?? '',
            ],
        ]);
    }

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
        $provider = trim((string)($body['provider'] ?? ''));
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
             SET `status` = 'DRAFT',
                 `caption` = IF(? != '', ?, `caption`),
                 `image_prompt` = IF(? != '', ?, `image_prompt`),
                 `image_url` = IF(? != '', ?, `image_url`),
                 `image_provider` = IF(? != '', ?, `image_provider`),
                 `regenerate_image_only` = 0,
                 `regenerate_mode` = 'both',
                 `error_message` = NULL
             WHERE `id` = ?"
        );
        $stmt->execute([
            $caption, $caption,
            $imagePrompt, $imagePrompt,
            $imgRelUrl, $imgRelUrl,
            $provider, $provider,
            $postId,
        ]);
        $this->success(['post_id' => $postId, 'image_url' => $imgRelUrl]);
    }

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
