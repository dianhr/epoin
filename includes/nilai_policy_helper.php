<?php
/**
 * Kebijakan Akses Edit Nilai Wali Kelas & Audit Trail Perubahan Nilai
 * - Default: walas_edit_nilai = '0' (TERKUNCI / Read-Only untuk nilai mapel).
 * - Dapat dibuka sementara (mode darurat) oleh Wakasek Kurikulum / Admin di dashboard/kurikulum/index.php.
 * - Setiap perubahan nilai pada tb_leger_nilai dicatat ke tb_log_perubahan_nilai.
 */

if (!function_exists('nilai_policy_ensure_tables')) {
    function nilai_policy_ensure_tables(mysqli $conn): void
    {
        static $done = false;
        if ($done) return;
        $done = true;

        @$conn->query("
            CREATE TABLE IF NOT EXISTS tb_kurikulum_setting (
                setting_key VARCHAR(80) PRIMARY KEY,
                setting_value VARCHAR(255) NOT NULL DEFAULT '0',
                updated_by VARCHAR(150) DEFAULT NULL,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        @$conn->query("
            INSERT IGNORE INTO tb_kurikulum_setting (setting_key, setting_value, updated_by)
            VALUES ('walas_edit_nilai', '0', 'System Default')
        ");

        @$conn->query("
            CREATE TABLE IF NOT EXISTS tb_log_perubahan_nilai (
                id_log INT AUTO_INCREMENT PRIMARY KEY,
                id_siswa INT NOT NULL,
                id_pelajaran INT NOT NULL,
                semester TINYINT NOT NULL DEFAULT 1,
                tahun_pelajaran VARCHAR(20) NOT NULL DEFAULT '',
                nilai_lama DECIMAL(5,2) DEFAULT NULL,
                nilai_baru DECIMAL(5,2) DEFAULT NULL,
                aksi ENUM('insert','update','delete') NOT NULL DEFAULT 'update',
                diubah_oleh_id INT NOT NULL DEFAULT 0,
                diubah_oleh_nama VARCHAR(150) NOT NULL DEFAULT '',
                diubah_oleh_role VARCHAR(40) NOT NULL DEFAULT '',
                sumber_halaman VARCHAR(120) NOT NULL DEFAULT '',
                ip_address VARCHAR(45) DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_log_created (created_at),
                KEY idx_log_siswa_mapel (id_siswa, id_pelajaran),
                KEY idx_log_role (diubah_oleh_role)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
}

if (!function_exists('nilai_policy_get_info')) {
    function nilai_policy_get_info(mysqli $conn): array
    {
        nilai_policy_ensure_tables($conn);
        $info = [
            'mode'       => 'locked', // 'locked' | 'all' | 'selected'
            'allowed'    => false,
            'kelas_ids'  => [],
            'updated_by' => 'System Default',
            'updated_at' => null,
        ];
        $res = @$conn->query("SELECT setting_key, setting_value, updated_by, updated_at FROM tb_kurikulum_setting WHERE setting_key IN ('walas_edit_nilai', 'walas_edit_nilai_kelas')");
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                if ($row['setting_key'] === 'walas_edit_nilai') {
                    $v = (string)$row['setting_value'];
                    if ($v === '1') {
                        $info['mode']    = 'all';
                        $info['allowed'] = true;
                    } elseif ($v === '2') {
                        $info['mode']    = 'selected';
                        $info['allowed'] = true;
                    } else {
                        $info['mode']    = 'locked';
                        $info['allowed'] = false;
                    }
                    $info['updated_by'] = (string)($row['updated_by'] ?? '-');
                    $info['updated_at'] = $row['updated_at'] ?? null;
                } elseif ($row['setting_key'] === 'walas_edit_nilai_kelas') {
                    $raw = trim((string)($row['setting_value'] ?? ''));
                    if ($raw !== '') {
                        $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $raw)), static fn($x) => $x > 0)));
                        $info['kelas_ids'] = $ids;
                    }
                }
            }
        }
        return $info;
    }
}

if (!function_exists('nilai_policy_walas_can_edit')) {
    function nilai_policy_walas_can_edit(mysqli $conn, int $id_kelas = 0): bool
    {
        $info = nilai_policy_get_info($conn);
        if ($info['mode'] === 'all') {
            return true;
        }
        if ($info['mode'] === 'selected') {
            return ($id_kelas > 0 && in_array($id_kelas, $info['kelas_ids'], true));
        }
        return false;
    }
}

if (!function_exists('nilai_policy_set_walas_mode')) {
    function nilai_policy_set_walas_mode(mysqli $conn, string $mode, array $kelas_ids = [], string $actorName = 'Kurikulum'): bool
    {
        nilai_policy_ensure_tables($conn);
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $kelas_ids), static fn($x) => $x > 0)));

        if ($mode === 'all') {
            $modeVal = '1';
        } elseif ($mode === 'selected' && !empty($cleanIds)) {
            $modeVal = '2';
        } else {
            $modeVal = '0';
        }
        $kelasCsv = implode(',', $cleanIds);

        $st = $conn->prepare("
            INSERT INTO tb_kurikulum_setting (setting_key, setting_value, updated_by)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by), updated_at = CURRENT_TIMESTAMP
        ");
        if (!$st) return false;

        $k1 = 'walas_edit_nilai';
        $st->bind_param('sss', $k1, $modeVal, $actorName);
        $ok1 = $st->execute();

        $k2 = 'walas_edit_nilai_kelas';
        $st->bind_param('sss', $k2, $kelasCsv, $actorName);
        $ok2 = $st->execute();

        $st->close();
        return ($ok1 && $ok2);
    }
}

if (!function_exists('nilai_policy_set_walas_edit')) {
    function nilai_policy_set_walas_edit(mysqli $conn, bool $allow, string $actorName = 'Kurikulum'): bool
    {
        return nilai_policy_set_walas_mode($conn, $allow ? 'all' : 'locked', [], $actorName);
    }
}

if (!function_exists('nilai_policy_get_current_nilai')) {
    function nilai_policy_get_current_nilai(mysqli $conn, int $id_siswa, int $id_pelajaran, int $semester, string $tahun)
    {
        $st = @$conn->prepare("SELECT nilai FROM tb_leger_nilai WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ? LIMIT 1");
        if (!$st) return null;
        $st->bind_param('iiis', $id_siswa, $id_pelajaran, $semester, $tahun);
        $val = null;
        if ($st->execute()) {
            $r = $st->get_result()->fetch_assoc();
            if ($r && $r['nilai'] !== null) {
                $val = (float)$r['nilai'];
            }
        }
        $st->close();
        return $val;
    }
}

if (!function_exists('nilai_policy_log_change')) {
    function nilai_policy_log_change(
        mysqli $conn,
        int $id_siswa,
        int $id_pelajaran,
        int $semester,
        string $tahun,
        $nilai_lama,
        $nilai_baru,
        string $sumber_halaman
    ): void {
        nilai_policy_ensure_tables($conn);

        $oldFloat = ($nilai_lama === null || $nilai_lama === '') ? null : round((float)$nilai_lama, 2);
        $newFloat = ($nilai_baru === null || $nilai_baru === '') ? null : round((float)$nilai_baru, 2);

        // Jangan catat jika nilai sama persis (tidak ada perubahan)
        if ($oldFloat !== null && $newFloat !== null && abs($oldFloat - $newFloat) < 0.001) {
            return;
        }
        if ($oldFloat === null && $newFloat === null) {
            return;
        }

        if ($oldFloat === null && $newFloat !== null) {
            $aksi = 'insert';
        } elseif ($oldFloat !== null && $newFloat === null) {
            $aksi = 'delete';
        } else {
            $aksi = 'update';
        }

        $actorId   = (int)($_SESSION['id_user'] ?? ($_SESSION['id_guru'] ?? 0));
        $actorName = trim((string)($_SESSION['nama_user'] ?? ($_SESSION['username'] ?? 'Unknown')));
        $actorRole = strtolower(trim((string)($_SESSION['level'] ?? 'unknown')));
        $ip        = (string)($_SERVER['REMOTE_ADDR'] ?? '');

        $st = @$conn->prepare("
            INSERT INTO tb_log_perubahan_nilai
                (id_siswa, id_pelajaran, semester, tahun_pelajaran, nilai_lama, nilai_baru, aksi, diubah_oleh_id, diubah_oleh_nama, diubah_oleh_role, sumber_halaman, ip_address)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        if ($st) {
            $st->bind_param(
                'iiisddsissss',
                $id_siswa,
                $id_pelajaran,
                $semester,
                $tahun,
                $oldFloat,
                $newFloat,
                $aksi,
                $actorId,
                $actorName,
                $actorRole,
                $sumber_halaman,
                $ip
            );
            @$st->execute();
            $st->close();
        }
    }
}
