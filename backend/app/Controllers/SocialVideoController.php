<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;

/**
 * Dept 2 · Facebook Native Video Manager & Chunked Uploader (PonnoStack)
 *
 * 100% separate Video Calendar & Queue (default 1 video/day at 18:00 BDT, configurable 1–3/day).
 * Reuses the already-connected Facebook Page ID & Long-Lived Token from `social_settings`.
 * Uses Meta Resumable Chunked Video Upload API (`graph-video.facebook.com/v21.0/{page_id}/videos`:
 * `start` -> `transfer` -> `finish`) so videos up to 100 MB upload smoothly with real live % progress
 * and ZERO permanent video storage on shared hosting disk!
 */
class SocialVideoController extends Controller
{
    private const MAX_VIDEO_BYTES = 104857600; // 100 MB strict cap
    private const DEFAULT_SLOTS = ['18:00'];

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

    private function ensureTables(\PDO $db): void
    {
        $db->exec("
            CREATE TABLE IF NOT EXISTS `social_video_settings` (
                `id` TINYINT UNSIGNED PRIMARY KEY DEFAULT 1,
                `daily_limit` TINYINT UNSIGNED NOT NULL DEFAULT 1,
                `booking_days` TINYINT UNSIGNED NOT NULL DEFAULT 7,
                `slot_times_json` VARCHAR(255) NOT NULL DEFAULT '[\"18:00\"]',
                `published_total_count` INT UNSIGNED NOT NULL DEFAULT 0,
                `last_published_url` VARCHAR(500) DEFAULT '',
                `last_published_at` VARCHAR(64) DEFAULT '',
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $cnt = (int)$db->query("SELECT COUNT(*) FROM `social_video_settings` WHERE `id` = 1")->fetchColumn();
        if ($cnt === 0) {
            $db->exec("INSERT INTO `social_video_settings` (`id`, `daily_limit`, `booking_days`, `slot_times_json`) VALUES (1, 1, 7, '[\"18:00\"]')");
        }

        $db->exec("
            CREATE TABLE IF NOT EXISTS `social_videos` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `title` VARCHAR(255) DEFAULT '',
                `caption` TEXT NULL,
                `file_name` VARCHAR(255) DEFAULT '',
                `file_size_bytes` BIGINT UNSIGNED NOT NULL DEFAULT 0,
                `duration_sec` INT UNSIGNED NOT NULL DEFAULT 0,
                `scheduled_date` DATE NOT NULL,
                `slot_index` TINYINT UNSIGNED NOT NULL DEFAULT 1,
                `scheduled_at_bdt` DATETIME NOT NULL,
                `status` VARCHAR(24) NOT NULL DEFAULT 'FB_SCHEDULED',
                `fb_video_id` VARCHAR(120) DEFAULT '',
                `fb_post_url` VARCHAR(500) DEFAULT '',
                `error_message` TEXT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX `idx_sv_status_dt` (`status`, `scheduled_at_bdt`),
                INDEX `idx_sv_date_slot` (`scheduled_date`, `slot_index`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    private function getSharedFbConfig(\PDO $db): array
    {
        $row = $db->query("SELECT `fb_page_id`, `fb_page_access_token`, `fb_page_info_json` FROM `social_settings` WHERE `id` = 1")->fetch() ?: [];
        $fbInfo = json_decode((string)($row['fb_page_info_json'] ?? '{}'), true);
        if (!is_array($fbInfo)) {
            $fbInfo = [];
        }
        return [
            'fb_page_id' => trim((string)($row['fb_page_id'] ?? '')),
            'fb_page_access_token' => trim((string)($row['fb_page_access_token'] ?? '')),
            'fb_info' => $fbInfo,
        ];
    }

    private function getVideoSettings(\PDO $db): array
    {
        $row = $db->query("SELECT * FROM `social_video_settings` WHERE `id` = 1")->fetch() ?: [];
        $limit = max(1, min(3, (int)($row['daily_limit'] ?? 1)));
        $bookingDays = max(3, min(7, (int)($row['booking_days'] ?? 7)));
        $slots = json_decode((string)($row['slot_times_json'] ?? '[]'), true);
        if (!is_array($slots)) {
            $slots = [];
        }
        $clean = [];
        foreach ($slots as $t) {
            $t = trim((string)$t);
            if (preg_match('/^\d{2}:\d{2}$/', $t)) {
                $clean[] = $t;
            }
        }
        $defaults = ['18:00', '12:30', '21:00'];
        while (count($clean) < $limit) {
            $clean[] = $defaults[count($clean) % count($defaults)];
        }
        $clean = array_slice($clean, 0, $limit);
        sort($clean);

        return [
            'daily_limit' => $limit,
            'booking_days' => $bookingDays,
            'slot_times' => $clean,
            'published_total_count' => (int)($row['published_total_count'] ?? 0),
            'last_published_url' => (string)($row['last_published_url'] ?? ''),
            'last_published_at' => (string)($row['last_published_at'] ?? ''),
        ];
    }

    private function formatDateBn(\DateTimeImmutable $dt): string
    {
        $days = ['রবি', 'সোম', 'মঙ্গল', 'বুধ', 'বৃহস্পতি', 'শুক্র', 'শনি'];
        $months = [
            1 => 'জানু', 2 => 'ফেব্রু', 3 => 'মার্চ', 4 => 'এপ্রিল', 5 => 'মে', 6 => 'জুন',
            7 => 'জুলাই', 8 => 'আগস্ট', 9 => 'সেপ্টে', 10 => 'অক্টো', 11 => 'নভে', 12 => 'ডিসে',
        ];
        $dow = $days[(int)$dt->format('w')] ?? $dt->format('D');
        $mo = $months[(int)$dt->format('n')] ?? $dt->format('M');
        return "{$dow}, " . $dt->format('d') . " {$mo} " . $dt->format('Y');
    }

    private function applyNaturalSlotJitter(string $scheduledAtBdt, array $slotTimes, int $slotIndex): string
    {
        $tz = new \DateTimeZone('Asia/Dhaka');
        try {
            $base = new \DateTimeImmutable($scheduledAtBdt, $tz);
        } catch (\Throwable $e) {
            return $scheduledAtBdt;
        }
        $dayStr = $base->format('Y-m-d');
        $baseMin = ((int)$base->format('H')) * 60 + (int)$base->format('i');

        $maxJitter = 25;
        $sortedMins = [];
        foreach ($slotTimes as $t) {
            if (preg_match('/^(\d{2}):(\d{2})$/', (string)$t, $m)) {
                $sortedMins[] = ((int)$m[1]) * 60 + (int)$m[2];
            }
        }
        sort($sortedMins);
        $idx0 = max(0, $slotIndex - 1);
        if ($idx0 > 0 && isset($sortedMins[$idx0 - 1])) {
            $gapPrev = $baseMin - $sortedMins[$idx0 - 1];
            if ($gapPrev > 0) {
                $maxJitter = min($maxJitter, max(0, (int)floor($gapPrev / 3)));
            }
        }
        if (isset($sortedMins[$idx0 + 1])) {
            $gapNext = $sortedMins[$idx0 + 1] - $baseMin;
            if ($gapNext > 0) {
                $maxJitter = min($maxJitter, max(0, (int)floor($gapNext / 3)));
            }
        }
        if ($maxJitter < 2) {
            return $base->format('Y-m-d H:i:00');
        }

        $newMin = max(15, min(23 * 60 + 45, $baseMin + random_int(-$maxJitter, $maxJitter)));
        $now = new \DateTimeImmutable('now', $tz);
        if ($dayStr === $now->format('Y-m-d')) {
            $minAllowed = ((int)$now->format('H')) * 60 + (int)$now->format('i') + 15;
            if ($minAllowed <= 23 * 60 + 45 && $newMin < $minAllowed) {
                $newMin = min(23 * 60 + 45, max($baseMin, $minAllowed));
            }
        }

        $hh = str_pad((string)intdiv($newMin, 60), 2, '0', STR_PAD_LEFT);
        $mm = str_pad((string)($newMin % 60), 2, '0', STR_PAD_LEFT);
        return "{$dayStr} {$hh}:{$mm}:00";
    }

    private function reconcilePassedVideos(\PDO $db): void
    {
        $tz = new \DateTimeZone('Asia/Dhaka');
        $cutoff = (new \DateTimeImmutable('now', $tz))->modify('-10 minutes')->format('Y-m-d H:i:s');
        $stmt = $db->prepare(
            "SELECT `id`, `fb_video_id`, `scheduled_at_bdt`
             FROM `social_videos`
             WHERE `status` = 'FB_SCHEDULED' AND `fb_video_id` <> '' AND `scheduled_at_bdt` <= ?"
        );
        $stmt->execute([$cutoff]);
        $passed = $stmt->fetchAll();
        if (empty($passed)) {
            return;
        }
        $lastUrl = '';
        $lastAt = '';
        foreach ($passed as $r) {
            $db->prepare("DELETE FROM `social_videos` WHERE `id` = ?")->execute([(int)$r['id']]);
            if (!empty($r['fb_video_id'])) {
                $lastUrl = 'https://www.facebook.com/' . $r['fb_video_id'];
                $lastAt = (string)$r['scheduled_at_bdt'] . ' BDT';
            }
        }
        $db->prepare(
            "UPDATE `social_video_settings`
             SET `published_total_count` = `published_total_count` + ?,
                 `last_published_url` = IF(? <> '', ?, `last_published_url`),
                 `last_published_at` = IF(? <> '', ?, `last_published_at`)
             WHERE `id` = 1"
        )->execute([count($passed), $lastUrl, $lastUrl, $lastAt, $lastAt]);
    }

    /**
     * Separate 3–7 Day BDT Video Slot Calendar (default 1 video/day at 18:00 BDT).
     */
    private function buildVideoSchedule(\PDO $db, array $cfg, int $bookingDays = 7, ?string $startDate = null): array
    {
        $tz = new \DateTimeZone('Asia/Dhaka');
        $now = new \DateTimeImmutable('now', $tz);
        $todayStr = $now->format('Y-m-d');
        $nowPlus15m = $now->modify('+15 minutes');
        $limit = max(1, min(3, (int)$cfg['daily_limit']));
        $slots = $cfg['slot_times'];
        $daysCount = max(3, min(7, $bookingDays));

        if ($startDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
            $cursor = new \DateTimeImmutable($startDate . ' 00:00:00', $tz);
            $todayStart = new \DateTimeImmutable($todayStr . ' 00:00:00', $tz);
            if ($cursor < $todayStart) {
                $cursor = $todayStart;
            }
        } else {
            $cursor = new \DateTimeImmutable($todayStr . ' 00:00:00', $tz);
            $hasOpenToday = false;
            foreach ($slots as $hhmm) {
                $cand = new \DateTimeImmutable("{$todayStr} {$hhmm}:00", $tz);
                if ($cand > $nowPlus15m) {
                    $hasOpenToday = true;
                    break;
                }
            }
            if (!$hasOpenToday) {
                $cursor = $cursor->modify('+1 day');
            }
        }

        $endDateStr = $cursor->modify('+' . ($daysCount + 1) . ' days')->format('Y-m-d');
        $stmt = $db->prepare(
            "SELECT `id`, `title`, `caption`, `file_name`, `scheduled_date`, `slot_index`, `scheduled_at_bdt`, `status`, `fb_video_id`
             FROM `social_videos`
             WHERE `status` IN ('FB_SCHEDULED', 'SCHEDULED')
               AND `scheduled_date` >= ? AND `scheduled_date` <= ?
             ORDER BY `scheduled_date` ASC, `slot_index` ASC"
        );
        $stmt->execute([$cursor->format('Y-m-d'), $endDateStr]);
        $bookedMap = [];
        foreach ($stmt->fetchAll() as $r) {
            $dKey = (string)$r['scheduled_date'];
            $sIdx = (int)$r['slot_index'];
            $label = trim((string)($r['title'] ?: $r['caption'] ?: $r['file_name'] ?: 'Video Post'));
            $bookedMap[$dKey][$sIdx] = [
                'id' => (int)$r['id'],
                'label' => mb_substr(preg_replace('/\s+/u', ' ', $label) ?? $label, 0, 48, 'UTF-8'),
                'scheduled_at_bdt' => (string)$r['scheduled_at_bdt'],
                'fb_video_id' => (string)($r['fb_video_id'] ?? ''),
            ];
        }

        $days = [];
        $nextOpenSlot = null;
        $totalActiveSlots = 0;
        $bookedInWindow = 0;
        $openInWindow = 0;

        for ($d = 0; $d < $daysCount; $d++) {
            $dayDt = $cursor->modify("+{$d} days");
            $dayStr = $dayDt->format('Y-m-d');
            $daySlots = [];
            $dayBooked = 0;
            $dayOpen = 0;

            for ($idx = 1; $idx <= $limit; $idx++) {
                $hhmm = $slots[$idx - 1] ?? '18:00';
                $candDt = new \DateTimeImmutable("{$dayStr} {$hhmm}:00", $tz);
                $bookedPost = $bookedMap[$dayStr][$idx] ?? null;

                if ($bookedPost !== null) {
                    $slotStatus = 'booked';
                    $dayBooked++;
                    $bookedInWindow++;
                    $totalActiveSlots++;
                } elseif ($candDt <= $nowPlus15m) {
                    $slotStatus = 'past';
                } else {
                    $slotStatus = 'open';
                    $dayOpen++;
                    $openInWindow++;
                    $totalActiveSlots++;
                }

                $time12 = $candDt->format('h:i A');
                if ($bookedPost !== null && !empty($bookedPost['scheduled_at_bdt'])) {
                    try {
                        $time12 = (new \DateTimeImmutable((string)$bookedPost['scheduled_at_bdt'], $tz))->format('h:i A');
                    } catch (\Throwable $e) {
                    }
                }

                $slotObj = [
                    'scheduled_date' => $dayStr,
                    'date_label' => $this->formatDateBn($dayDt),
                    'date_short' => $dayDt->format('D, d M'),
                    'day_number' => $d + 1,
                    'slot_index' => $idx,
                    'daily_limit' => $limit,
                    'time_hhmm' => $hhmm,
                    'time_12h' => $time12,
                    'scheduled_at_bdt' => $candDt->format('Y-m-d H:i:s'),
                    'display_label' => $dayDt->format('D, d M Y') . " · {$time12} BDT (Video {$idx}/{$limit})",
                    'status' => $slotStatus,
                    'post' => $bookedPost,
                ];
                if ($slotStatus === 'open' && $nextOpenSlot === null) {
                    $nextOpenSlot = $slotObj;
                }
                $daySlots[] = $slotObj;
            }

            $days[] = [
                'day_number' => $d + 1,
                'date' => $dayStr,
                'is_today' => ($dayStr === $todayStr),
                'date_label' => $this->formatDateBn($dayDt),
                'date_short' => $dayDt->format('D, d M Y'),
                'booked_count' => $dayBooked,
                'open_count' => $dayOpen,
                'daily_limit' => $limit,
                'slots' => $daySlots,
            ];
        }

        return [
            'now_bdt' => $now->format('Y-m-d H:i:s'),
            'now_bdt_label' => $now->format('D, d M Y · h:i A') . ' BDT',
            'start_date' => $cursor->format('Y-m-d'),
            'booking_days' => $daysCount,
            'daily_limit' => $limit,
            'total_slots' => $totalActiveSlots,
            'booked_count' => $bookedInWindow,
            'open_count' => $openInWindow,
            'next_open_slot' => $nextOpenSlot,
            'days' => $days,
        ];
    }

    private function httpPostForm(string $url, array $fields, int $timeout = 90): array
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'status' => 500, 'data' => null, 'error' => 'PHP cURL extension required'];
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $fields,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_USERAGENT => 'PonnoStackVideo/2.7',
        ]);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $decoded = json_decode((string)$raw, true);
        return [
            'ok' => $code >= 200 && $code < 300,
            'status' => $code,
            'data' => is_array($decoded) ? $decoded : null,
            'error' => $err ?: ($code >= 200 && $code < 300 ? '' : substr((string)$raw, 0, 260)),
        ];
    }

    // ==================== ENDPOINTS ====================

    public function overview(): void
    {
        if (!$this->requireAdminOrFail()) {
            return;
        }
        $db = Database::getConnection();
        $this->ensureTables($db);
        $this->reconcilePassedVideos($db);

        $cfg = $this->getVideoSettings($db);
        $fb = $this->getSharedFbConfig($db);
        $days = isset($_GET['days']) ? max(3, min(7, (int)$_GET['days'])) : (int)$cfg['booking_days'];
        $startDate = trim((string)($_GET['start_date'] ?? ''));
        $schedule = $this->buildVideoSchedule($db, $cfg, $days, $startDate ?: null);

        $videos = $db->query("SELECT * FROM `social_videos` ORDER BY `scheduled_at_bdt` ASC LIMIT 100")->fetchAll();
        $kpi = [
            'scheduled' => count($videos),
            'published_total' => (int)$cfg['published_total_count'],
        ];
        $pageId = $fb['fb_page_id'];
        $metaSuiteUrl = $pageId !== ''
            ? "https://business.facebook.com/latest/posts/scheduled_posts?asset_id={$pageId}"
            : 'https://business.facebook.com/latest/posts/scheduled_posts';

        $this->success([
            'meta_suite_url' => $metaSuiteUrl,
            'max_video_mb' => 100,
            'fb_configured' => ($fb['fb_page_id'] !== '' && $fb['fb_page_access_token'] !== ''),
            'fb_info' => $fb['fb_info'],
            'settings' => $cfg,
            'schedule' => $schedule,
            'kpi' => $kpi,
            'videos' => $videos,
        ]);
    }

    public function saveSettings(): void
    {
        if (!$this->requireAdminOrFail()) {
            return;
        }
        $db = Database::getConnection();
        $this->ensureTables($db);
        $body = $this->getJsonBody();

        $limit = max(1, min(3, (int)($body['daily_limit'] ?? 1)));
        $days = max(3, min(7, (int)($body['booking_days'] ?? 7)));
        $rawSlots = is_array($body['slot_times'] ?? null) ? $body['slot_times'] : self::DEFAULT_SLOTS;
        $clean = [];
        foreach ($rawSlots as $t) {
            $t = trim((string)$t);
            if (preg_match('/^\d{2}:\d{2}$/', $t)) {
                $clean[] = $t;
            }
        }
        if (empty($clean)) {
            $clean = self::DEFAULT_SLOTS;
        }
        $clean = array_slice($clean, 0, $limit);
        sort($clean);

        $stmt = $db->prepare("UPDATE `social_video_settings` SET `daily_limit` = ?, `booking_days` = ?, `slot_times_json` = ? WHERE `id` = 1");
        $stmt->execute([$limit, $days, json_encode($clean)]);

        $this->success(['saved' => true], 'Video schedule settings saved!');
    }

    /**
     * Step 1: POST /api/social/video/init
     * Starts Meta Resumable Chunked Video Upload session (`upload_phase=start`) & locks exact BDT slot time.
     */
    public function initUpload(): void
    {
        if (!$this->requireAdminOrFail()) {
            return;
        }
        $db = Database::getConnection();
        $this->ensureTables($db);
        $fb = $this->getSharedFbConfig($db);
        $cfg = $this->getVideoSettings($db);

        if ($fb['fb_page_id'] === '' || $fb['fb_page_access_token'] === '') {
            $this->error('Configure Facebook Page ID & Token in FB Image Poster Setup first.', 422);
            return;
        }

        $body = $this->getJsonBody();
        $fileSize = (int)($body['file_size'] ?? 0);
        if ($fileSize <= 0) {
            $this->error('Valid video file required.', 422);
            return;
        }
        if ($fileSize > self::MAX_VIDEO_BYTES) {
            $this->error('Video exceeds 100 MB limit. Please upload a video under 100 MB.', 422);
            return;
        }

        $postNow = !empty($body['post_now']);
        $customDate = trim((string)($body['scheduled_date'] ?? ''));
        $customTime = trim((string)($body['scheduled_time'] ?? ''));
        $reqSlot = (int)($body['slot_index'] ?? 0);
        $tz = new \DateTimeZone('Asia/Dhaka');
        $now = new \DateTimeImmutable('now', $tz);

        if ($postNow) {
            $schedDate = $now->format('Y-m-d');
            $slotIndex = 1;
            $schedAtBdt = $now->format('Y-m-d H:i:s');
            $schedUnix = null;
        } else {
            $sched = $this->buildVideoSchedule($db, $cfg, 7, $customDate ?: null);
            $chosen = null;
            if ($customDate !== '' && $reqSlot >= 1) {
                foreach ($sched['days'] as $dObj) {
                    if ($dObj['date'] === $customDate) {
                        foreach ($dObj['slots'] as $sl) {
                            if ((int)$sl['slot_index'] === $reqSlot && $sl['status'] === 'open') {
                                $chosen = $sl;
                                break 2;
                            }
                        }
                    }
                }
            }
            if ($chosen === null) {
                $chosen = $sched['next_open_slot'];
            }
            if ($chosen !== null) {
                $schedDate = (string)$chosen['scheduled_date'];
                $slotIndex = (int)$chosen['slot_index'];
                $hhmm = ($customTime !== '' && preg_match('/^\d{2}:\d{2}$/', $customTime) && $customDate === $schedDate)
                    ? $customTime
                    : (string)$chosen['time_hhmm'];
                $schedAtBdt = "{$schedDate} {$hhmm}:00";
            } elseif ($customDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $customDate)) {
                $schedDate = $customDate;
                $slotIndex = 1;
                $hhmm = preg_match('/^\d{2}:\d{2}$/', $customTime) ? $customTime : ($cfg['slot_times'][0] ?? '18:00');
                $schedAtBdt = "{$schedDate} {$hhmm}:00";
            } else {
                $this->error('No open video slot available in this window. Pick a future start date.', 409);
                return;
            }

            $schedAtBdt = $this->applyNaturalSlotJitter($schedAtBdt, $cfg['slot_times'], $slotIndex);
            $schedUnix = (new \DateTimeImmutable($schedAtBdt, $tz))->getTimestamp();
            if ($schedUnix < time() + 660) {
                $schedUnix = time() + 720;
            }
        }

        // Start Meta Resumable Upload Session on graph-video.facebook.com
        $res = $this->httpPostForm("https://graph-video.facebook.com/v21.0/{$fb['fb_page_id']}/videos", [
            'access_token' => $fb['fb_page_access_token'],
            'upload_phase' => 'start',
            'file_size' => (string)$fileSize,
        ], 35);

        if (!$res['ok'] || empty($res['data']['upload_session_id'])) {
            $err = (string)($res['data']['error']['message'] ?? $res['error'] ?: "HTTP {$res['status']}");
            $this->error("Facebook Video Init Error: {$err}", 502);
            return;
        }

        $this->success([
            'upload_session_id' => (string)$res['data']['upload_session_id'],
            'video_id' => (string)($res['data']['video_id'] ?? ''),
            'start_offset' => (int)($res['data']['start_offset'] ?? 0),
            'end_offset' => (int)($res['data']['end_offset'] ?? min($fileSize, 4194304)),
            'scheduled_date' => $schedDate,
            'slot_index' => $slotIndex,
            'scheduled_at_bdt' => $schedAtBdt,
            'scheduled_unix' => $schedUnix,
        ]);
    }

    /**
     * Step 2: POST /api/social/video/chunk (multipart/form-data)
     * Streams a <=4MB chunk directly to Meta (`upload_phase=transfer`) with ZERO permanent disk storage!
     */
    public function uploadChunk(): void
    {
        @set_time_limit(180);
        if (!$this->requireAdminOrFail()) {
            return;
        }
        $db = Database::getConnection();
        $fb = $this->getSharedFbConfig($db);
        if ($fb['fb_page_id'] === '' || $fb['fb_page_access_token'] === '') {
            $this->error('Facebook Page not configured.', 422);
            return;
        }

        $sessionId = trim((string)($_POST['upload_session_id'] ?? ''));
        $startOffset = (string)($_POST['start_offset'] ?? '0');
        if ($sessionId === '' || empty($_FILES['video_file_chunk']) || $_FILES['video_file_chunk']['error'] !== UPLOAD_ERR_OK) {
            $this->error('Missing upload_session_id or video chunk.', 422);
            return;
        }

        $tmpPath = (string)$_FILES['video_file_chunk']['tmp_name'];
        $res = $this->httpPostForm("https://graph-video.facebook.com/v21.0/{$fb['fb_page_id']}/videos", [
            'access_token' => $fb['fb_page_access_token'],
            'upload_phase' => 'transfer',
            'upload_session_id' => $sessionId,
            'start_offset' => $startOffset,
            'video_file_chunk' => new \CURLFile($tmpPath, 'application/octet-stream', 'chunk.mp4'),
        ], 90);

        if (!$res['ok'] || !isset($res['data']['start_offset'])) {
            $err = (string)($res['data']['error']['message'] ?? $res['error'] ?: "HTTP {$res['status']}");
            $this->error("Facebook Chunk Upload Error: {$err}", 502);
            return;
        }

        $this->success([
            'start_offset' => (int)$res['data']['start_offset'],
            'end_offset' => (int)($res['data']['end_offset'] ?? $res['data']['start_offset']),
        ]);
    }

    /**
     * Step 3: POST /api/social/video/finish
     * Finalizes video on Meta (`upload_phase=finish`) as either Native Scheduled (`scheduled_publish_time`) or Live Now!
     */
    public function finishUpload(): void
    {
        @set_time_limit(180);
        if (!$this->requireAdminOrFail()) {
            return;
        }
        $db = Database::getConnection();
        $this->ensureTables($db);
        $fb = $this->getSharedFbConfig($db);

        $body = $this->getJsonBody();
        $sessionId = trim((string)($body['upload_session_id'] ?? ''));
        $videoId = trim((string)($body['video_id'] ?? ''));
        $title = trim((string)($body['title'] ?? ''));
        $caption = trim((string)($body['caption'] ?? ''));
        $fileName = trim((string)($body['file_name'] ?? 'video.mp4'));
        $fileSize = (int)($body['file_size'] ?? 0);
        $durationSec = (int)($body['duration_sec'] ?? 0);
        $postNow = !empty($body['post_now']);
        $schedDate = trim((string)($body['scheduled_date'] ?? ''));
        $slotIndex = max(1, (int)($body['slot_index'] ?? 1));
        $schedAtBdt = trim((string)($body['scheduled_at_bdt'] ?? ''));
        $schedUnix = isset($body['scheduled_unix']) && $body['scheduled_unix'] !== null ? (int)$body['scheduled_unix'] : null;

        if ($sessionId === '') {
            $this->error('upload_session_id required.', 422);
            return;
        }

        $fields = [
            'access_token' => $fb['fb_page_access_token'],
            'upload_phase' => 'finish',
            'upload_session_id' => $sessionId,
        ];
        if ($title !== '') {
            $fields['title'] = mb_substr($title, 0, 250, 'UTF-8');
        }
        if ($caption !== '') {
            $fields['description'] = $caption;
        }
        if ($postNow) {
            $fields['published'] = 'true';
        } else {
            $ts = $schedUnix ?: (time() + 900);
            if ($ts < time() + 660) {
                $ts = time() + 720;
            }
            $fields['published'] = 'false';
            $fields['scheduled_publish_time'] = (string)$ts;
            $fields['unpublished_content_type'] = 'SCHEDULED';
        }

        $res = $this->httpPostForm("https://graph-video.facebook.com/v21.0/{$fb['fb_page_id']}/videos", $fields, 60);
        if (!$res['ok'] || empty($res['data']['success'])) {
            $err = (string)($res['data']['error']['message'] ?? $res['error'] ?: "HTTP {$res['status']}");
            $this->error("Facebook Video Finish Error: {$err}", 502);
            return;
        }

        $tz = new \DateTimeZone('Asia/Dhaka');
        $now = new \DateTimeImmutable('now', $tz);
        $pageId = $fb['fb_page_id'];

        if ($postNow) {
            $liveUrl = $videoId !== '' ? "https://www.facebook.com/{$pageId}/videos/{$videoId}" : "https://www.facebook.com/{$pageId}";
            $db->prepare(
                "UPDATE `social_video_settings`
                 SET `published_total_count` = `published_total_count` + 1,
                     `last_published_url` = ?, `last_published_at` = ?
                 WHERE `id` = 1"
            )->execute([$liveUrl, $now->format('d M Y, h:i A') . ' BDT']);

            $this->success([
                'published_now' => true,
                'fb_video_id' => $videoId,
                'fb_post_url' => $liveUrl,
            ], 'Video published live on Facebook!');
            return;
        }

        $suiteUrl = "https://business.facebook.com/latest/posts/scheduled_posts?asset_id={$pageId}";
        $ins = $db->prepare(
            "INSERT INTO `social_videos`
                (`title`, `caption`, `file_name`, `file_size_bytes`, `duration_sec`, `scheduled_date`, `slot_index`, `scheduled_at_bdt`, `status`, `fb_video_id`, `fb_post_url`)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'FB_SCHEDULED', ?, ?)"
        );
        $ins->execute([
            mb_substr($title, 0, 250, 'UTF-8'),
            $caption,
            mb_substr($fileName, 0, 250, 'UTF-8'),
            $fileSize,
            $durationSec,
            $schedDate ?: $now->format('Y-m-d'),
            $slotIndex,
            $schedAtBdt ?: $now->format('Y-m-d H:i:s'),
            $videoId,
            $suiteUrl,
        ]);

        $this->success([
            'id' => (int)$db->lastInsertId(),
            'fb_video_id' => $videoId,
            'fb_post_url' => $suiteUrl,
            'scheduled_at_bdt' => $schedAtBdt,
        ], "Video natively scheduled on Facebook for {$schedAtBdt} BDT!");
    }

    public function updateVideo(): void
    {
        if (!$this->requireAdminOrFail()) {
            return;
        }
        $db = Database::getConnection();
        $this->ensureTables($db);
        $fb = $this->getSharedFbConfig($db);
        $body = $this->getJsonBody();
        $id = (int)($body['video_row_id'] ?? 0);
        $action = trim((string)($body['action'] ?? 'edit'));

        $sel = $db->prepare("SELECT * FROM `social_videos` WHERE `id` = ? LIMIT 1");
        $sel->execute([$id]);
        $row = $sel->fetch();
        if (!$row) {
            $this->error('Video not found', 404);
            return;
        }
        $fbVid = trim((string)($row['fb_video_id'] ?? ''));

        if ($action === 'post_now') {
            if ($fbVid !== '') {
                $pub = $this->httpPostForm("https://graph.facebook.com/v21.0/{$fbVid}", [
                    'published' => 'true',
                    'access_token' => $fb['fb_page_access_token'],
                ], 30);
                if (!$pub['ok']) {
                    $err = (string)($pub['data']['error']['message'] ?? $pub['error'] ?: 'Facebook publish failed');
                    $this->error($err, 502);
                    return;
                }
            }
            $tz = new \DateTimeZone('Asia/Dhaka');
            $nowLbl = (new \DateTimeImmutable('now', $tz))->format('d M Y, h:i A') . ' BDT';
            $liveUrl = $fbVid !== '' ? "https://www.facebook.com/{$fb['fb_page_id']}/videos/{$fbVid}" : '';
            $db->prepare("DELETE FROM `social_videos` WHERE `id` = ?")->execute([$id]);
            $db->prepare("UPDATE `social_video_settings` SET `published_total_count` = `published_total_count` + 1, `last_published_url` = ?, `last_published_at` = ? WHERE `id` = 1")
                ->execute([$liveUrl, $nowLbl]);
            $this->success(['published' => true], 'Video published live on Facebook!');
            return;
        }

        $newCap = trim((string)($body['caption'] ?? ''));
        if ($newCap !== '') {
            if ($fbVid !== '') {
                $this->httpPostForm("https://graph.facebook.com/v21.0/{$fbVid}", [
                    'description' => $newCap,
                    'access_token' => $fb['fb_page_access_token'],
                ], 25);
            }
            $db->prepare("UPDATE `social_videos` SET `caption` = ? WHERE `id` = ?")->execute([$newCap, $id]);
        }
        $this->success(['updated' => true], 'Video caption updated!');
    }

    public function deleteVideo(): void
    {
        if (!$this->requireAdminOrFail()) {
            return;
        }
        $db = Database::getConnection();
        $this->ensureTables($db);
        $fb = $this->getSharedFbConfig($db);
        $body = $this->getJsonBody();
        $id = (int)($body['video_row_id'] ?? 0);

        $sel = $db->prepare("SELECT `fb_video_id` FROM `social_videos` WHERE `id` = ? LIMIT 1");
        $sel->execute([$id]);
        $fbVid = trim((string)($sel->fetchColumn() ?: ''));
        if ($fbVid !== '' && $fb['fb_page_access_token'] !== '' && function_exists('curl_init')) {
            $ch = curl_init("https://graph.facebook.com/v21.0/{$fbVid}?access_token=" . urlencode($fb['fb_page_access_token']));
            curl_setopt_array($ch, [
                CURLOPT_CUSTOMREQUEST => 'DELETE',
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 15,
                CURLOPT_SSL_VERIFYPEER => false,
            ]);
            curl_exec($ch);
            curl_close($ch);
        }
        $db->prepare("DELETE FROM `social_videos` WHERE `id` = ?")->execute([$id]);
        $this->success(['deleted' => true], 'Scheduled video cancelled on Facebook & removed!');
    }
}
