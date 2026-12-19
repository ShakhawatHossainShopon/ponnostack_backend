<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Env;

class VpsController extends Controller
{
    public function sync(): void
    {
        $raw = file_get_contents('php://input');
        $body = json_decode((string)$raw, true);

        $expectedKey = trim((string)(Env::get('VPS_API_KEY', '') ?: Env::get('PONNOSTACK_VPS_KEY', '')));
        if ($expectedKey === '') {
            $this->error('Server VPS_API_KEY / PONNOSTACK_VPS_KEY not configured in .env', 401);
            return;
        }

        $providedKey = trim((string)($_SERVER['HTTP_X_VPS_KEY'] ?? ''));
        if ($providedKey === '' && function_exists('getallheaders')) {
            foreach (getallheaders() as $hName => $hVal) {
                if (strtolower((string)$hName) === 'x-vps-key') {
                    $providedKey = trim((string)$hVal);
                    break;
                }
            }
        }
        if ($providedKey === '' && is_array($body) && isset($body['vps_key'])) {
            $providedKey = trim((string)$body['vps_key']);
        }

        if (!hash_equals($expectedKey, $providedKey)) {
            $this->error('Unauthorized VPS Key (mismatch)', 401);
            return;
        }

        if (!is_array($body)) {
            $this->error('Invalid JSON payload', 422);
            return;
        }

        $agent = is_array($body['agent_status'] ?? null) ? $body['agent_status'] : [];
        $core = is_array($body['core_vps'] ?? null) ? $body['core_vps'] : [];

        $agentName = (string)($agent['service'] ?? 'ponnostack_agent');
        $agentVersion = isset($agent['version']) ? (string)$agent['version'] : null;
        $agentStatus = strtoupper((string)($agent['status'] ?? 'ONLINE'));
        $vpsStatus = strtoupper((string)($core['vps_status'] ?? 'ONLINE'));
        $vpsMode = isset($core['vps_mode']) ? (string)$core['vps_mode'] : null;

        $db = Database::getConnection();
        $stmt = $db->prepare("
            INSERT INTO `vps_core_snapshots`
                (`id`, `agent_name`, `agent_version`, `agent_status`, `vps_status`, `vps_mode`, `core_json`, `agent_json`, `last_heartbeat`, `updated_at`)
            VALUES
                (1, :aname, :aver, :astat, :vstat, :vmode, :cjson, :ajson, UTC_TIMESTAMP(), UTC_TIMESTAMP())
            ON DUPLICATE KEY UPDATE
                `agent_name` = VALUES(`agent_name`),
                `agent_version` = VALUES(`agent_version`),
                `agent_status` = VALUES(`agent_status`),
                `vps_status` = VALUES(`vps_status`),
                `vps_mode` = VALUES(`vps_mode`),
                `core_json` = VALUES(`core_json`),
                `agent_json` = VALUES(`agent_json`),
                `last_heartbeat` = UTC_TIMESTAMP(),
                `updated_at` = UTC_TIMESTAMP()
        ");
        $stmt->execute([
            ':aname' => $agentName,
            ':aver'  => $agentVersion,
            ':astat' => $agentStatus,
            ':vstat' => $vpsStatus,
            ':vmode' => $vpsMode,
            ':cjson' => !empty($core) ? json_encode($core) : null,
            ':ajson' => !empty($agent) ? json_encode($agent) : null,
        ]);

        $this->success(['synced' => true], 'VPS snapshot synced');
    }

    public function status(): void
    {
        $db = Database::getConnection();
        $row = $db->query("SELECT *, TIMESTAMPDIFF(SECOND, `last_heartbeat`, UTC_TIMESTAMP()) AS `heartbeat_age_sec` FROM `vps_core_snapshots` WHERE `id` = 1 LIMIT 1")->fetch();

        if (!$row) {
            $this->success([
                'is_online' => false,
                'agent_name' => 'ponnostack_agent',
                'agent_version' => null,
                'agent_status' => 'OFFLINE',
                'vps_status' => 'OFFLINE',
                'vps_mode' => null,
                'heartbeat_age_sec' => null,
                'last_heartbeat' => null,
                'agent' => null,
                'core_vps' => null,
            ], 'No VPS heartbeat recorded yet');
            return;
        }

        $age = $row['heartbeat_age_sec'] !== null ? (int)$row['heartbeat_age_sec'] : null;
        $isOnline = ($age !== null && $age >= 0 && $age <= 30);

        $this->success([
            'is_online' => $isOnline,
            'agent_name' => $row['agent_name'],
            'agent_version' => $row['agent_version'],
            'agent_status' => $isOnline ? $row['agent_status'] : 'OFFLINE',
            'vps_status' => $isOnline ? $row['vps_status'] : 'OFFLINE',
            'vps_mode' => $row['vps_mode'],
            'heartbeat_age_sec' => $age,
            'last_heartbeat' => $row['last_heartbeat'],
            'agent' => !empty($row['agent_json']) ? json_decode((string)$row['agent_json'], true) : null,
            'core_vps' => !empty($row['core_json']) ? json_decode((string)$row['core_json'], true) : null,
        ], 'VPS status retrieved');
    }
}
