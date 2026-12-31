<?php
/**
 * Helper Kunci Pengiriman / Input Nilai Wali Kelas (3 Mode Kebijakan)
 * 1. dikunci_semua : Semua wali kelas dikunci
 * 2. tertentu      : Semua dikunci, kecuali kelas/walas tertentu yang dibuka
 * 3. semua_dibuka  : Semua wali kelas dibuka
 *
 * Dikelola oleh Bidang Kurikulum (dashboard/kurikulum/index.php -> Evaluasi -> Kunci Nilai Walas)
 * dan ditegakkan pada guru/input_nilai_walas.php.
 */

if (!function_exists('kunci_nilai_walas_ensure_table')) {
    function kunci_nilai_walas_ensure_table(mysqli $conn): void
    {
        static $done = false;
        if ($done) return;
        $done = true;
        @$conn->query("
            CREATE TABLE IF NOT EXISTS kurikulum_kunci_nilai_walas_cfg (
                id TINYINT NOT NULL PRIMARY KEY,
                mode VARCHAR(30) NOT NULL DEFAULT 'semua_dibuka',
                alasan VARCHAR(255) DEFAULT NULL,
                updated_by VARCHAR(100) DEFAULT NULL,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        @$conn->query("
            INSERT IGNORE INTO kurikulum_kunci_nilai_walas_cfg (id, mode, alasan, updated_by)
            VALUES (1, 'semua_dibuka', '', 'Sistem')
        ");
        @$conn->query("
            CREATE TABLE IF NOT EXISTS kurikulum_kunci_nilai_walas (
                id_kelas INT NOT NULL PRIMARY KEY,
                is_locked TINYINT(1) NOT NULL DEFAULT 0,
                alasan VARCHAR(255) DEFAULT NULL,
                updated_by VARCHAR(100) DEFAULT NULL,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
}

if (!function_exists('kunci_nilai_walas_get_config')) {
    function kunci_nilai_walas_get_config(mysqli $conn): array
    {
        kunci_nilai_walas_ensure_table($conn);
        $cfg = [
            'mode'        => 'semua_dibuka',
            'alasan'      => '',
            'updated_by'  => '',
            'updated_at'  => '',
            'allowed_ids' => [],
        ];
        if ($r = @$conn->query("SELECT mode, alasan, updated_by, updated_at FROM kurikulum_kunci_nilai_walas_cfg WHERE id = 1 LIMIT 1")) {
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
        // Kelas yang diizinkan (is_locked = 0 pada tabel kurikulum_kunci_nilai_walas)
        if ($ra = @$conn->query("SELECT id_kelas FROM kurikulum_kunci_nilai_walas WHERE is_locked = 0")) {
            while ($rr = $ra->fetch_assoc()) {
                $kid = (int)$rr['id_kelas'];
                if ($kid > 0) $cfg['allowed_ids'][] = $kid;
            }
        }
        return $cfg;
    }
}

if (!function_exists('kunci_nilai_walas_save_config')) {
    function kunci_nilai_walas_save_config(mysqli $conn, string $mode, array $allowed_ids = [], string $alasan = '', string $by = ''): bool
    {
        kunci_nilai_walas_ensure_table($conn);
        if (!in_array($mode, ['dikunci_semua', 'tertentu', 'semua_dibuka'], true)) {
            $mode = 'semua_dibuka';
        }
        $st = @$conn->prepare("
            INSERT INTO kurikulum_kunci_nilai_walas_cfg (id, mode, alasan, updated_by)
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
            @$conn->query("DELETE FROM kurikulum_kunci_nilai_walas");
            $clean_ids = array_values(array_unique(array_filter(array_map('intval', $allowed_ids), function ($v) {
                return $v > 0;
            })));
            if (!empty($clean_ids)) {
                $stI = @$conn->prepare("
                    INSERT INTO kurikulum_kunci_nilai_walas (id_kelas, is_locked, alasan, updated_by)
                    VALUES (?, 0, ?, ?)
                ");
                if ($stI) {
                    foreach ($clean_ids as $kid) {
                        $stI->bind_param('iss', $kid, $alasan, $by);
                        $stI->execute();
                    }
                    $stI->close();
                }
            }
        }
        return true;
    }
}

if (!function_exists('kunci_nilai_walas_status')) {
    function kunci_nilai_walas_status(mysqli $conn, int $id_kelas): array
    {
        $cfg = kunci_nilai_walas_get_config($conn);
        $mode = $cfg['mode'];
        $locked = false;
        if ($mode === 'dikunci_semua') {
            $locked = true;
        } elseif ($mode === 'tertentu') {
            $locked = !in_array($id_kelas, $cfg['allowed_ids'], true);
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
