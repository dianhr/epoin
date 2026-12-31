<?php
/**
 * Konfigurasi & Tabel Hybrid Exam Node (Master Sekolah <-> Worker VPS Ujian)
 *
 * Untuk VPS Worker, buat file opsional `exam_node/node_role.php` berisi:
 * <?php return ['role' => 'worker', 'api_secret' => 'ISI_SECRET_YANG_SAMA_DENGAN_MASTER', 'allowed_ips' => []];
 */

if (!function_exists('exam_node_ensure_tables')) {
    function exam_node_ensure_tables(mysqli $conn): void
    {
        static $done = false;
        if ($done) return;
        $done = true;

        @$conn->query("
            CREATE TABLE IF NOT EXISTS tb_exam_node_config (
                id TINYINT PRIMARY KEY DEFAULT 1,
                node_role ENUM('master','worker') NOT NULL DEFAULT 'master',
                hybrid_enabled TINYINT(1) NOT NULL DEFAULT 0,
                vps_url VARCHAR(255) NOT NULL DEFAULT '',
                api_secret VARCHAR(128) NOT NULL DEFAULT '',
                redirect_mode ENUM('synced','all') NOT NULL DEFAULT 'synced',
                allowed_ips TEXT NULL,
                updated_by VARCHAR(100) NOT NULL DEFAULT '',
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        @$conn->query("
            CREATE TABLE IF NOT EXISTS tb_exam_node_sync (
                id_quiz INT PRIMARY KEY,
                share_token VARCHAR(60) NOT NULL DEFAULT '',
                last_pushed_at DATETIME NULL,
                last_pulled_at DATETIME NULL,
                pushed_soal_count INT NOT NULL DEFAULT 0,
                pushed_siswa_count INT NOT NULL DEFAULT 0,
                pulled_hasil_count INT NOT NULL DEFAULT 0,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_sync_token (share_token)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // Pastikan baris default id=1 tersedia
        $res = @$conn->query("SELECT id FROM tb_exam_node_config WHERE id = 1 LIMIT 1");
        if (!$res || $res->num_rows === 0) {
            try {
                $genSecret = bin2hex(random_bytes(24));
            } catch (Throwable $e) {
                $genSecret = hash('sha256', uniqid('en_', true) . mt_rand());
            }
            if ($st = @$conn->prepare("INSERT IGNORE INTO tb_exam_node_config (id, node_role, hybrid_enabled, vps_url, api_secret, redirect_mode) VALUES (1, 'master', 0, '', ?, 'synced')")) {
                $st->bind_param('s', $genSecret);
                $st->execute();
                $st->close();
            }
        }
    }
}

if (!function_exists('exam_node_get_config')) {
    function exam_node_get_config(mysqli $conn): array
    {
        exam_node_ensure_tables($conn);

        $cfg = [
            'node_role'      => 'master',
            'hybrid_enabled' => 0,
            'vps_url'        => '',
            'api_secret'     => '',
            'redirect_mode'  => 'synced',
            'allowed_ips'    => '',
            'updated_by'     => '',
            'updated_at'     => null,
            'role_locked_by_file' => false,
        ];

        if ($res = @$conn->query("SELECT * FROM tb_exam_node_config WHERE id = 1 LIMIT 1")) {
            if ($row = $res->fetch_assoc()) {
                $cfg['node_role']      = ($row['node_role'] === 'worker') ? 'worker' : 'master';
                $cfg['hybrid_enabled'] = (int)($row['hybrid_enabled'] ?? 0);
                $cfg['vps_url']        = rtrim(trim((string)($row['vps_url'] ?? '')), '/');
                $cfg['api_secret']     = trim((string)($row['api_secret'] ?? ''));
                $cfg['redirect_mode']  = ($row['redirect_mode'] === 'all') ? 'all' : 'synced';
                $cfg['allowed_ips']    = trim((string)($row['allowed_ips'] ?? ''));
                $cfg['updated_by']     = (string)($row['updated_by'] ?? '');
                $cfg['updated_at']     = $row['updated_at'] ?? null;
            }
        }

        // Override lokal via file (sangat praktis untuk deployment VPS Worker)
        $roleFile = __DIR__ . '/node_role.php';
        if (is_file($roleFile)) {
            $fileCfg = @include $roleFile;
            if (is_array($fileCfg)) {
                $cfg['role_locked_by_file'] = true;
                if (!empty($fileCfg['role']) && in_array($fileCfg['role'], ['master', 'worker'], true)) {
                    $cfg['node_role'] = $fileCfg['role'];
                }
                if (isset($fileCfg['api_secret']) && trim((string)$fileCfg['api_secret']) !== '') {
                    $cfg['api_secret'] = trim((string)$fileCfg['api_secret']);
                }
                if (isset($fileCfg['allowed_ips'])) {
                    $cfg['allowed_ips'] = is_array($fileCfg['allowed_ips'])
                        ? implode(',', $fileCfg['allowed_ips'])
                        : trim((string)$fileCfg['allowed_ips']);
                }
            }
        }

        return $cfg;
    }
}

if (!function_exists('exam_node_save_config')) {
    function exam_node_save_config(mysqli $conn, array $data, string $actor = 'Admin'): bool
    {
        exam_node_ensure_tables($conn);
        $role     = (($data['node_role'] ?? 'master') === 'worker') ? 'worker' : 'master';
        $enabled  = !empty($data['hybrid_enabled']) ? 1 : 0;
        $vpsUrl   = rtrim(trim((string)($data['vps_url'] ?? '')), '/');
        $secret   = trim((string)($data['api_secret'] ?? ''));
        $redMode  = (($data['redirect_mode'] ?? 'synced') === 'all') ? 'all' : 'synced';
        $allowIps = trim((string)($data['allowed_ips'] ?? ''));

        $st = $conn->prepare("
            UPDATE tb_exam_node_config
            SET node_role = ?, hybrid_enabled = ?, vps_url = ?, api_secret = ?, redirect_mode = ?, allowed_ips = ?, updated_by = ?
            WHERE id = 1
        ");
        if (!$st) return false;
        $st->bind_param('sisssss', $role, $enabled, $vpsUrl, $secret, $redMode, $allowIps, $actor);
        $ok = $st->execute();
        $st->close();
        return $ok;
    }
}
