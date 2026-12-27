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
        $nowPlus15m = $now->modify('+15 minutes');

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
                    if ($dayStr === $todayStr && $candidate <= $nowPlus15m) {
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

    /**
     * Builds ZelloMarket-style 3–7 day date-grouped BDT slot calendar for PonnoStack manual scheduling.
     */
    private function buildDateSlotSchedule(\PDO $db, array $cfg, int $bookingDays = 7, ?string $startDate = null): array
    {
        $tz = new \DateTimeZone('Asia/Dhaka');
        $now = new \DateTimeImmutable('now', $tz);
        $todayStr = $now->format('Y-m-d');
        $nowPlus15m = $now->modify('+15 minutes');
        $limit = max(1, min(10, (int)$cfg['daily_limit']));
        $slots = $cfg['slot_times'];
        while (count($slots) < $limit) {
            $slots[] = '20:00';
        }
        $slots = array_slice($slots, 0, $limit);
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
            "SELECT `id`, `caption`, `scheduled_date`, `slot_index`, `scheduled_at_bdt`, `status`, `fb_post_id`, `fb_post_url`
             FROM `social_posts`
             WHERE `status` IN ('SCHEDULED','PUBLISHING')
               AND `scheduled_date` >= ? AND `scheduled_date` <= ?
             ORDER BY `scheduled_date` ASC, `slot_index` ASC"
        );
        $stmt->execute([$cursor->format('Y-m-d'), $endDateStr]);
        $bookedMap = [];
        foreach ($stmt->fetchAll() as $r) {
            $dKey = (string)$r['scheduled_date'];
            $sIdx = (int)$r['slot_index'];
            $cap = trim((string)($r['caption'] ?? ''));
            $bookedMap[$dKey][$sIdx] = [
                'id' => (int)$r['id'],
                'caption_short' => $cap !== '' ? mb_substr(preg_replace('/\s+/u', ' ', $cap) ?? $cap, 0, 48, 'UTF-8') : '(Image Post)',
                'scheduled_at_bdt' => (string)$r['scheduled_at_bdt'],
                'status' => (string)$r['status'],
                'fb_post_id' => (string)($r['fb_post_id'] ?? ''),
                'fb_post_url' => (string)($r['fb_post_url'] ?? ''),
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
                $hhmm = $slots[$idx - 1] ?? '20:00';
                if (!preg_match('/^\d{2}:\d{2}$/', $hhmm)) {
                    $hhmm = '20:00';
                }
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
                $bookedTime12 = $time12;
                if ($bookedPost !== null && !empty($bookedPost['scheduled_at_bdt'])) {
                    try {
                        $bDt = new \DateTimeImmutable((string)$bookedPost['scheduled_at_bdt'], $tz);
                        $bookedTime12 = $bDt->format('h:i A');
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
                    'time_12h' => $bookedPost !== null ? $bookedTime12 : $time12,
                    'scheduled_at_bdt' => $candDt->format('Y-m-d H:i:s'),
                    'display_label' => $dayDt->format('D, d M Y') . " · {$time12} BDT (Slot {$idx}/{$limit})",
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
        $tokenExpiresAt = null;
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
                $tokenExpiresAt = 0;
            } elseif (is_numeric($exp) && (int)$exp > 0) {
                $tokenExpiresAt = (int)$exp;
                $tokenExpires = gmdate('d M Y', $tokenExpiresAt);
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
            'token_expires_at' => $tokenExpiresAt,
            'error' => '',
            'checked_at' => gmdate('c'),
        ];
    }

    /**
     * Safely applies a natural random offset (-25 to +25 minutes) to a scheduled BDT slot timestamp.
     * Never changes calendar date, never swaps adjacent slot order, and respects Meta's >=10m rule.
     */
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

        $newMin = $baseMin + random_int(-$maxJitter, $maxJitter);
        $newMin = max(15, min(23 * 60 + 45, $newMin));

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

    private function httpPostForm(string $url, array $fields, int $timeout = 45): array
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
            CURLOPT_USERAGENT => 'PonnoStackSocial/2.5',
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

    /**
     * Publishes immediately (`$scheduledUnixTs === null`) OR natively schedules on Facebook (`scheduled_publish_time`).
     * Supports local uploaded image file (`$localFilePath`) or text-only posts — 24/7 on Meta servers without Laptop!
     */
    private function publishOrScheduleToFacebook(
        string $pageId,
        string $token,
        string $caption,
        ?string $localFilePath,
        ?string $localMime,
        ?string $localFileName,
        ?int $scheduledUnixTs = null
    ): array {
        $pageId = trim($pageId);
        $token = trim($token);
        if ($pageId === '' || $token === '') {
            return ['ok' => false, 'error' => 'FB Page ID and Long-Lived Access Token must be configured in Setup first.'];
        }

        $isScheduled = ($scheduledUnixTs !== null);
        if ($isScheduled) {
            if ($scheduledUnixTs < time() + 660) {
                $scheduledUnixTs = time() + 720; // Meta requires >= 10 minutes ahead
            }
            if ($scheduledUnixTs > time() + (74 * 86400)) {
                return ['ok' => false, 'error' => 'Facebook supports native scheduling up to 75 days ahead.'];
            }
        }

        $hasImage = ($localFilePath !== null && $localFilePath !== '' && is_file($localFilePath));

        // Immediate single-photo post -> direct /{page_id}/photos
        if (!$isScheduled && $hasImage) {
            $fields = [
                'access_token' => $token,
                'published' => 'true',
                'source' => new \CURLFile($localFilePath, $localMime ?: 'image/jpeg', $localFileName ?: 'post.jpg'),
            ];
            if ($caption !== '') {
                $fields['caption'] = $caption;
            }
            $res = $this->httpPostForm("https://graph.facebook.com/v21.0/{$pageId}/photos", $fields, 45);
            if ($res['ok'] && !empty($res['data']['id'])) {
                $fbId = (string)($res['data']['post_id'] ?? $res['data']['id']);
                return ['ok' => true, 'fb_post_id' => $fbId, 'fb_post_url' => "https://www.facebook.com/{$fbId}"];
            }
            $err = (string)($res['data']['error']['message'] ?? $res['error'] ?: "HTTP {$res['status']}");
            return ['ok' => false, 'error' => "Facebook Photo Error ({$res['status']}): {$err}"];
        }

        // Scheduled photo post -> upload unpublished photo node first, then schedule via /{page_id}/feed
        $attachedMediaId = '';
        if ($hasImage) {
            $up = $this->httpPostForm("https://graph.facebook.com/v21.0/{$pageId}/photos", [
                'access_token' => $token,
                'published' => 'false',
                'temporary' => 'true',
                'source' => new \CURLFile($localFilePath, $localMime ?: 'image/jpeg', $localFileName ?: 'post.jpg'),
            ], 45);
            if (!$up['ok'] || empty($up['data']['id'])) {
                $err = (string)($up['data']['error']['message'] ?? $up['error'] ?: "HTTP {$up['status']}");
                return ['ok' => false, 'error' => "Facebook Photo Upload Error ({$up['status']}): {$err}"];
            }
            $attachedMediaId = (string)$up['data']['id'];
        }

        $feedFields = [
            'access_token' => $token,
            'message' => $caption,
        ];
        if ($attachedMediaId !== '') {
            $feedFields['attached_media[0]'] = json_encode(['media_fbid' => $attachedMediaId]);
        }
        if ($isScheduled) {
            $feedFields['published'] = 'false';
            $feedFields['scheduled_publish_time'] = (string)$scheduledUnixTs;
            $feedFields['unpublished_content_type'] = 'SCHEDULED';
        }

        $res = $this->httpPostForm("https://graph.facebook.com/v21.0/{$pageId}/feed", $feedFields, 45);
        if ($res['ok'] && !empty($res['data']['id'])) {
            $fbId = (string)$res['data']['id'];
            $url = $isScheduled
                ? "https://business.facebook.com/latest/posts/scheduled_posts?asset_id={$pageId}"
                : "https://www.facebook.com/{$fbId}";
            return ['ok' => true, 'fb_post_id' => $fbId, 'fb_post_url' => $url];
        }
        $err = (string)($res['data']['error']['message'] ?? $res['error'] ?: "HTTP {$res['status']}");
        return ['ok' => false, 'error' => "Facebook API Error ({$res['status']}): {$err}"];
    }

    private function deleteFacebookPost(string $fbPostId, string $token): void
    {
        if ($fbPostId === '' || $token === '' || !function_exists('curl_init')) {
            return;
        }
        $ch = curl_init("https://graph.facebook.com/v21.0/{$fbPostId}?access_token=" . urlencode($token));
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => 'DELETE',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => false,
        ]);
        curl_exec($ch);
        curl_close($ch);
    }

    private function reconcilePassedFbScheduled(\PDO $db): void
    {
        $tz = new \DateTimeZone('Asia/Dhaka');
        $cutoff = (new \DateTimeImmutable('now', $tz))->modify('-10 minutes')->format('Y-m-d H:i:s');
        $stmt = $db->prepare(
            "SELECT `id`, `image_url`, `fb_post_id`, `scheduled_at_bdt`
             FROM `social_posts`
             WHERE `status` = 'SCHEDULED' AND `fb_post_id` IS NOT NULL AND `fb_post_id` <> ''
               AND `scheduled_at_bdt` IS NOT NULL AND `scheduled_at_bdt` <= ?"
        );
        $stmt->execute([$cutoff]);
        $passed = $stmt->fetchAll();
        if (empty($passed)) {
            return;
        }
        $lastUrl = '';
        $lastAt = '';
        foreach ($passed as $r) {
            $this->deleteLocalImage((string)($r['image_url'] ?? ''));
            $db->prepare("DELETE FROM `social_posts` WHERE `id` = ?")->execute([(int)$r['id']]);
            if (!empty($r['fb_post_id'])) {
                $lastUrl = 'https://www.facebook.com/' . $r['fb_post_id'];
                $lastAt = (string)$r['scheduled_at_bdt'];
            }
        }
        $cnt = count($passed);
        $db->prepare(
            "UPDATE `social_settings`
             SET `published_total_count` = COALESCE(`published_total_count`, 0) + ?,
                 `last_published_url` = IF(? <> '', ?, `last_published_url`),
                 `last_published_at` = IF(? <> '', ?, `last_published_at`)
             WHERE `id` = 1"
        )->execute([$cnt, $lastUrl, $lastUrl, $lastAt, $lastAt]);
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
        $this->reconcilePassedFbScheduled($db);
        $cfg = $this->getSettingsRow($db);
        $startDate = trim((string)($_GET['start_date'] ?? ''));
        $bookingDays = isset($_GET['days']) ? max(3, min(7, (int)$_GET['days'])) : 7;
        $nextSlot = $this->computeNextAvailableSlot($db, $cfg, $startDate ?: null);
        $schedule = $this->buildDateSlotSchedule($db, $cfg, $bookingDays, $startDate ?: null);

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
            'fb_scheduled' => 0,
            'local_pending_sync' => 0,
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
            if ($p['status'] === 'SCHEDULED') {
                if (!empty($p['fb_post_id'])) {
                    $kpi['fb_scheduled']++;
                } else {
                    $kpi['local_pending_sync']++;
                }
            }
            if (!empty($p['scheduled_date']) && in_array($p['status'], ['SCHEDULED', 'PUBLISHING'], true)) {
                $daysSet[(string)$p['scheduled_date']] = true;
            }
        }
        $kpi['days_covered'] = count($daysSet);

        $pageId = trim((string)($cfg['fb_page_id'] ?? ''));
        $metaSuiteUrl = $pageId !== ''
            ? "https://business.facebook.com/latest/posts/scheduled_posts?asset_id={$pageId}"
            : 'https://business.facebook.com/latest/posts/scheduled_posts';

        $this->success([
            'schedule_mode' => 'fb_native',
            'meta_suite_url' => $metaSuiteUrl,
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
            'schedule' => $schedule,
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
     * Uploads manual image + caption DIRECTLY to Facebook Native Scheduled Posts (`scheduled_publish_time`)
     * or publishes immediately — 24/7 on Meta servers (no laptop needed) & zero disk image bloat!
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
        $requestedSlot = isset($_POST['slot_index']) ? (int)$_POST['slot_index'] : 0;
        $postNow = !empty($_POST['post_now']);

        $hasUpload = (!empty($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK);
        $tmpPath = $hasUpload ? (string)$_FILES['image']['tmp_name'] : null;
        $tmpMime = $hasUpload ? (mime_content_type((string)$tmpPath) ?: 'image/jpeg') : null;
        $tmpName = $hasUpload ? ((string)($_FILES['image']['name'] ?: 'post.jpg')) : null;

        if ($caption === '' && !$hasUpload) {
            $this->error('Please write a caption or upload an image', 422);
            return;
        }

        $tz = new \DateTimeZone('Asia/Dhaka');
        $now = new \DateTimeImmutable('now', $tz);
        if ($postNow) {
            $schedDate = $now->format('Y-m-d');
            $slotIndex = 1;
            $schedAtBdt = $now->format('Y-m-d H:i:s');
            $schedUnix = null;
        } else {
            $slot = $this->computeNextAvailableSlot($db, $cfg, $customDate ?: null);
            $schedDate = $slot['scheduled_date'];
            $slotIndex = (int)$slot['slot_index'];
            $schedAtBdt = $slot['scheduled_at_bdt'];

            if ($customDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $customDate) && preg_match('/^\d{2}:\d{2}$/', $customTime)) {
                $usedStmt = $db->prepare(
                    "SELECT `slot_index` FROM `social_posts`
                     WHERE `scheduled_date` = ? AND `status` IN ('SCHEDULED','PUBLISHING')"
                );
                $usedStmt->execute([$customDate]);
                $usedSlots = array_map('intval', $usedStmt->fetchAll(\PDO::FETCH_COLUMN));
                if ($requestedSlot >= 1 && $requestedSlot <= (int)$cfg['daily_limit'] && !in_array($requestedSlot, $usedSlots, true)) {
                    $schedDate = $customDate;
                    $slotIndex = $requestedSlot;
                    $schedAtBdt = "{$customDate} {$customTime}:00";
                } elseif (count($usedSlots) < (int)$cfg['daily_limit']) {
                    $freeIdx = 1;
                    for ($i = 1; $i <= (int)$cfg['daily_limit']; $i++) {
                        if (!in_array($i, $usedSlots, true)) {
                            $freeIdx = $i;
                            break;
                        }
                    }
                    $schedDate = $customDate;
                    $slotIndex = $freeIdx;
                    $schedAtBdt = "{$customDate} {$customTime}:00";
                }
            }
            $schedAtBdt = $this->applyNaturalSlotJitter($schedAtBdt, $cfg['slot_times'], $slotIndex);
            $schedDt = new \DateTimeImmutable($schedAtBdt, $tz);
            $schedUnix = $schedDt->getTimestamp();
        }

        $fbRes = $this->publishOrScheduleToFacebook(
            (string)($cfg['fb_page_id'] ?? ''),
            (string)($cfg['fb_page_access_token'] ?? ''),
            $caption,
            $tmpPath,
            $tmpMime,
            $tmpName,
            $schedUnix
        );

        if (!$fbRes['ok']) {
            $this->error($fbRes['error'] ?: 'Failed to schedule post on Facebook', 502);
            return;
        }

        $fbPostId = (string)($fbRes['fb_post_id'] ?? '');
        $fbPostUrl = (string)($fbRes['fb_post_url'] ?? '');

        if ($postNow) {
            // Immediately published on Facebook — zero DB row & zero disk image kept!
            $db->prepare(
                "UPDATE `social_settings`
                 SET `published_total_count` = COALESCE(`published_total_count`, 0) + 1,
                     `last_published_url` = ?,
                     `last_published_at` = ?
                 WHERE `id` = 1"
            )->execute([$fbPostUrl, $now->format('Y-m-d H:i:s')]);

            $nextSlot = $this->computeNextAvailableSlot($db, $cfg, $schedDate);
            $this->success([
                'published_now' => true,
                'fb_post_id' => $fbPostId,
                'fb_post_url' => $fbPostUrl,
                'next_slot' => $nextSlot,
            ], 'Published live on Facebook! (Auto-cleaned from server)');
            return;
        }

        // Native scheduled on Facebook — store lightweight tracking record (no local image file stored on disk!)
        $stmt = $db->prepare(
            "INSERT INTO `social_posts`
                (`status`, `caption`, `image_url`, `image_provider`, `scheduled_date`, `slot_index`, `scheduled_at_bdt`, `fb_post_id`, `fb_post_url`)
             VALUES ('SCHEDULED', ?, '', 'fb_native', ?, ?, ?, ?, ?)"
        );
        $stmt->execute([$caption, $schedDate, $slotIndex, $schedAtBdt, $fbPostId, $fbPostUrl]);
        $postId = (int)$db->lastInsertId();

        $nextSlot = $this->computeNextAvailableSlot($db, $cfg, $schedDate);
        $this->success([
            'post_id' => $postId,
            'fb_post_id' => $fbPostId,
            'fb_post_url' => $fbPostUrl,
            'scheduled_date' => $schedDate,
            'slot_index' => $slotIndex,
            'scheduled_at_bdt' => $schedAtBdt,
            'next_slot' => $nextSlot,
        ], "Scheduled natively on Facebook for {$schedAtBdt} BDT (Slot {$slotIndex}/{$cfg['daily_limit']})!");
    }

    /**
     * POST /api/social/sync-to-fb (Push any legacy local SCHEDULED post to Facebook Native Schedule)
     */
    public function syncToFacebook(): void
    {
        if (!$this->requireAdminOrFail()) {
            return;
        }
        $body = $this->getJsonBody();
        $postId = (int)($body['post_id'] ?? 0);
        $db = Database::getConnection();
        $cfg = $this->getSettingsRow($db);

        if ($postId > 0) {
            $sel = $db->prepare("SELECT * FROM `social_posts` WHERE `id` = ? AND (`fb_post_id` IS NULL OR `fb_post_id` = '') LIMIT 1");
            $sel->execute([$postId]);
            $row = $sel->fetch();
        } else {
            $row = $db->query("SELECT * FROM `social_posts` WHERE `status` IN ('SCHEDULED','FAILED') AND (`fb_post_id` IS NULL OR `fb_post_id` = '') ORDER BY `scheduled_at_bdt` ASC LIMIT 1")->fetch();
        }
        if (!$row) {
            $this->success(['done' => true], 'All scheduled posts are already on Facebook!');
            return;
        }

        $rel = (string)($row['image_url'] ?? '');
        $fullPath = ($rel !== '' && str_starts_with($rel, 'uploads/social/')) ? (dirname(__DIR__, 2) . '/' . $rel) : null;
        $mime = ($fullPath && is_file($fullPath)) ? (mime_content_type($fullPath) ?: 'image/jpeg') : null;
        $tz = new \DateTimeZone('Asia/Dhaka');
        $jitteredAt = $this->applyNaturalSlotJitter(
            (string)($row['scheduled_at_bdt'] ?: 'now'),
            $cfg['slot_times'],
            (int)($row['slot_index'] ?? 1)
        );
        $dt = new \DateTimeImmutable($jitteredAt, $tz);

        $fbRes = $this->publishOrScheduleToFacebook(
            (string)($cfg['fb_page_id'] ?? ''),
            (string)($cfg['fb_page_access_token'] ?? ''),
            (string)($row['caption'] ?? ''),
            ($fullPath && is_file($fullPath)) ? $fullPath : null,
            $mime,
            $fullPath ? basename($fullPath) : null,
            $dt->getTimestamp()
        );
        if (!$fbRes['ok']) {
            $db->prepare("UPDATE `social_posts` SET `status` = 'FAILED', `error_message` = ? WHERE `id` = ?")
                ->execute([(string)$fbRes['error'], (int)$row['id']]);
            $this->error((string)$fbRes['error'], 502);
            return;
        }

        $this->deleteLocalImage($rel);
        $db->prepare(
            "UPDATE `social_posts` SET `status` = 'SCHEDULED', `scheduled_at_bdt` = ?, `image_url` = '', `image_provider` = 'fb_native', `fb_post_id` = ?, `fb_post_url` = ?, `error_message` = NULL WHERE `id` = ?"
        )->execute([$jitteredAt, (string)$fbRes['fb_post_id'], (string)$fbRes['fb_post_url'], (int)$row['id']]);

        $this->success(['post_id' => (int)$row['id'], 'fb_post_id' => (string)$fbRes['fb_post_id']], 'Pushed to Facebook Native Schedule!');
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
        $cfg = $this->getSettingsRow($db);
        $sel = $db->prepare("SELECT * FROM `social_posts` WHERE `id` = ? LIMIT 1");
        $sel->execute([$postId]);
        $row = $sel->fetch();
        if (!$row) {
            $this->error('Post not found', 404);
            return;
        }

        $action = trim((string)($body['action'] ?? 'edit'));
        $fbPostId = trim((string)($row['fb_post_id'] ?? ''));

        if ($action === 'post_now' || $action === 'retry') {
            $tz = new \DateTimeZone('Asia/Dhaka');
            $now = new \DateTimeImmutable('now', $tz);

            if ($fbPostId !== '') {
                $pub = $this->httpPostForm("https://graph.facebook.com/v21.0/{$fbPostId}", [
                    'is_published' => 'true',
                    'access_token' => (string)($cfg['fb_page_access_token'] ?? ''),
                ], 25);
                if (!$pub['ok']) {
                    $this->error((string)($pub['data']['error']['message'] ?? $pub['error'] ?: 'Facebook publish failed'), 502);
                    return;
                }
                $liveUrl = "https://www.facebook.com/{$fbPostId}";
            } else {
                $rel = (string)($row['image_url'] ?? '');
                $fullPath = ($rel !== '' && str_starts_with($rel, 'uploads/social/')) ? (dirname(__DIR__, 2) . '/' . $rel) : null;
                $mime = ($fullPath && is_file($fullPath)) ? (mime_content_type($fullPath) ?: 'image/jpeg') : null;
                $fbRes = $this->publishOrScheduleToFacebook(
                    (string)($cfg['fb_page_id'] ?? ''),
                    (string)($cfg['fb_page_access_token'] ?? ''),
                    (string)($row['caption'] ?? ''),
                    ($fullPath && is_file($fullPath)) ? $fullPath : null,
                    $mime,
                    $fullPath ? basename($fullPath) : null,
                    null
                );
                if (!$fbRes['ok']) {
                    $db->prepare("UPDATE `social_posts` SET `status` = 'FAILED', `error_message` = ? WHERE `id` = ?")
                        ->execute([(string)$fbRes['error'], $postId]);
                    $this->error((string)$fbRes['error'], 502);
                    return;
                }
                $this->deleteLocalImage($rel);
                $liveUrl = (string)$fbRes['fb_post_url'];
            }

            $db->prepare("DELETE FROM `social_posts` WHERE `id` = ?")->execute([$postId]);
            $db->prepare(
                "UPDATE `social_settings`
                 SET `published_total_count` = COALESCE(`published_total_count`, 0) + 1,
                     `last_published_url` = ?, `last_published_at` = ?
                 WHERE `id` = 1"
            )->execute([$liveUrl, $now->format('Y-m-d H:i:s')]);

            $this->success(['published' => true, 'fb_post_url' => $liveUrl], 'Published live on Facebook!');
            return;
        }

        $caption = trim((string)($body['caption'] ?? ''));
        if ($caption !== '') {
            if ($fbPostId !== '') {
                $this->httpPostForm("https://graph.facebook.com/v21.0/{$fbPostId}", [
                    'message' => $caption,
                    'access_token' => (string)($cfg['fb_page_access_token'] ?? ''),
                ], 20);
            }
            $db->prepare("UPDATE `social_posts` SET `caption` = ? WHERE `id` = ?")->execute([$caption, $postId]);
        }
        $this->success(['post_id' => $postId], 'Post caption updated (synced to Facebook)');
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
        $cfg = $this->getSettingsRow($db);
        $row = $db->prepare("SELECT `image_url`, `fb_post_id` FROM `social_posts` WHERE `id` = ?");
        $row->execute([$postId]);
        $found = $row->fetch();
        if ($found) {
            if (!empty($found['fb_post_id'])) {
                $this->deleteFacebookPost((string)$found['fb_post_id'], (string)($cfg['fb_page_access_token'] ?? ''));
            }
            $this->deleteLocalImage((string)($found['image_url'] ?? ''));
        }

        $del = $db->prepare("DELETE FROM `social_posts` WHERE `id` = ?");
        $del->execute([$postId]);
        $this->success(['deleted' => true], 'Cancelled on Facebook & removed from queue');
    }

    /**
     * GET /api/social/agent-poll (Skips all FB Native scheduled posts so agent never double-posts!)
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
                 WHERE `status` = 'SCHEDULED'
                   AND (`fb_post_id` IS NULL OR `fb_post_id` = '')
                   AND `scheduled_at_bdt` IS NOT NULL AND `scheduled_at_bdt` <= ?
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
