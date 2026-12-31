<?php
/**
 * Helper Kunci Pengiriman / Input Nilai Guru Mata Pelajaran (3 Mode Kebijakan)
 * 1. dikunci_semua : Semua guru dikunci
 * 2. tertentu      : Semua guru dikunci, kecuali guru tertentu yang dibuka
 * 3. semua_dibuka  : Semua guru dibuka
 *
 * Dikelola oleh Bidang Kurikulum (dashboard/kurikulum/index.php -> Evaluasi -> Kunci Nilai Guru)
 * dan ditegakkan pada guru/input_nilai_mapel.php.
 */

if (!function_exists('kunci_nilai_guru_ensure_table')) {
    function kunci_nilai_guru_ensure_table(mysqli $conn): void
    {
        static $done = false;
        if ($done) return;
        $done = true;
        @$conn->query("
            CREATE TABLE IF NOT EXISTS kurikulum_kunci_nilai_guru_cfg (
                id TINYINT NOT NULL PRIMARY KEY,
                mode VARCHAR(30) NOT NULL DEFAULT 'semua_dibuka',
                alasan VARCHAR(255) DEFAULT NULL,
                updated_by VARCHAR(100) DEFAULT NULL,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        @$conn->query("
            INSERT IGNORE INTO kurikulum_kunci_nilai_guru_cfg (id, mode, alasan, updated_by)
            VALUES (1, 'semua_dibuka', '', 'Sistem')
        ");
        @$conn->query("
            CREATE TABLE IF NOT EXISTS kurikulum_kunci_nilai_guru (
                id_guru INT NOT NULL PRIMARY KEY,
                is_locked TINYINT(1) NOT NULL DEFAULT 0,
                alasan VARCHAR(255) DEFAULT NULL,
                updated_by VARCHAR(100) DEFAULT NULL,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
}

if (!function_exists('kunci_nilai_guru_get_config')) {
    function kunci_nilai_guru_get_config(mysqli $conn): array
    {
        kunci_nilai_guru_ensure_table($conn);
        $cfg = [
            'mode'        => 'semua_dibuka',
            'alasan'      => '',
            'updated_by'  => '',
            'updated_at'  => '',
            'allowed_ids' => [],
        ];
        if ($r = @$conn->query("SELECT mode, alasan, updated_by, updated_at FROM kurikulum_kunci_nilai_guru_cfg WHERE id = 1 LIMIT 1")) {
            if ($row = $r->fetch_assoc()) {
                $m = (string)($row['mode'] ?? 'semua_dibuka');
                if (!in_array($m, ['dikunci_semua', 'tertentu', 'semua_dibuka'], true)) {
                    $m = 'semua_dibuka';
                }
                $cfg['mode']       = $m;
                $cfg['alasan']     = (string)($row['alasan'] ?? '');
                $cfg['updated_by'] = (string)($row['updated_by'] ?? '');
                $cfg['updated_at'] = (string)($row['updated_at'] ?? '');
            }
        }
        if ($ra = @$conn->query("SELECT id_guru FROM kurikulum_kunci_nilai_guru WHERE is_locked = 0")) {
            while ($rr = $ra->fetch_assoc()) {
                $gid = (int)$rr['id_guru'];
                if ($gid > 0) $cfg['allowed_ids'][] = $gid;
            }
        }
        return $cfg;
    }
}

if (!function_exists('kunci_nilai_guru_save_config')) {
    function kunci_nilai_guru_save_config(mysqli $conn, string $mode, array $allowed_ids = [], string $alasan = '', string $by = ''): bool
    {
        kunci_nilai_guru_ensure_table($conn);
        if (!in_array($mode, ['dikunci_semua', 'tertentu', 'semua_dibuka'], true)) {
            $mode = 'semua_dibuka';
        }
        $st = @$conn->prepare("
            INSERT INTO kurikulum_kunci_nilai_guru_cfg (id, mode, alasan, updated_by)
            VALUES (1, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                mode = VALUES(mode),
                alasan = VALUES(alasan),
                updated_by = VALUES(updated_by),
                updated_at = CURRENT_TIMESTAMP
        ");
        if (!$st) return false;
        $st->bind_param('sss', $mode, $alasan, $by);
        $ok = $st->execute();
        $st->close();
        if (!$ok) return false;

        if ($mode === 'tertentu') {
            @$conn->query("DELETE FROM kurikulum_kunci_nilai_guru");
            $clean_ids = array_values(array_unique(array_filter(array_map('intval', $allowed_ids), function ($v) {
                return $v > 0;
            })));
            if (!empty($clean_ids)) {
                $stI = @$conn->prepare("
                    INSERT INTO kurikulum_kunci_nilai_guru (id_guru, is_locked, alasan, updated_by)
                    VALUES (?, 0, ?, ?)
                ");
                if ($stI) {
                    foreach ($clean_ids as $gid) {
                        $stI->bind_param('iss', $gid, $alasan, $by);
                        $stI->execute();
                    }
                    $stI->close();
                }
            }
        }
        return true;
    }
}

if (!function_exists('kunci_nilai_guru_status')) {
    function kunci_nilai_guru_status(mysqli $conn, int $id_guru): array
    {
        $cfg = kunci_nilai_guru_get_config($conn);
        $mode = $cfg['mode'];
        $locked = false;
        if ($mode === 'dikunci_semua') {
            $locked = true;
        } elseif ($mode === 'tertentu') {
            $locked = !in_array($id_guru, $cfg['allowed_ids'], true);
        } else {
            $locked = false;
        }
        return [
            'mode'       => $mode,
            'is_locked'  => $locked,
            'alasan'     => $cfg['alasan'],
            'updated_by' => $cfg['updated_by'],
            'updated_at' => $cfg['updated_at'],
        ];
    }
}
