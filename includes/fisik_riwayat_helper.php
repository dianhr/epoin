<?php
/**
 * Helper riwayat data fisik siswa per semester & tahun pelajaran (fisik_siswa_riwayat)
 * Kompatibel penuh PHP 7.4 & PHP 8.1+ (aman dengan try/catch).
 */

if (!function_exists('fisik_riwayat_ensure_table')) {
    function fisik_riwayat_ensure_table($conn)
    {
        static $done = false;
        if ($done || !$conn) return;
        $done = true;

        try {
            $conn->query("
                CREATE TABLE IF NOT EXISTS fisik_siswa_riwayat (
                    id_riwayat INT AUTO_INCREMENT PRIMARY KEY,
                    id_siswa INT NOT NULL,
                    id_guru INT DEFAULT NULL,
                    tahun_pelajaran VARCHAR(20) NOT NULL,
                    semester TINYINT NOT NULL DEFAULT 1,
                    tinggi_badan DECIMAL(5,2) NOT NULL DEFAULT 0,
                    berat_badan DECIMAL(5,2) NOT NULL DEFAULT 0,
                    imt DECIMAL(5,2) DEFAULT NULL,
                    kategori_imt VARCHAR(60) DEFAULT NULL,
                    keterangan TEXT DEFAULT NULL,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY uq_fisik_siswa_sem (id_siswa, tahun_pelajaran, semester),
                    INDEX idx_fsr_siswa (id_siswa),
                    INDEX idx_fsr_period (tahun_pelajaran, semester)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        } catch (Throwable $e) {
            // Abaikan bila hak DDL terbatas
        }
    }
}

if (!function_exists('fisik_riwayat_get_active_period')) {
    function fisik_riwayat_get_active_period($conn)
    {
        $tahun = '';
        try {
            $res = $conn->query("SELECT tahun_ajaran FROM tb_tahun_ajaran WHERE is_active = 1 ORDER BY tahun_ajaran DESC LIMIT 1");
            if ($res && ($row = $res->fetch_assoc()) && !empty($row['tahun_ajaran'])) {
                $tahun = trim((string)$row['tahun_ajaran']);
            }
        } catch (Throwable $e) {}

        $month = (int)date('n');
        $year  = (int)date('Y');
        if ($tahun === '') {
            $start = ($month < 7) ? ($year - 1) : $year;
            $tahun = $start . '/' . ($start + 1);
        }
        $semester = ($month >= 7) ? 1 : 2;
        return ['tahun_pelajaran' => $tahun, 'semester' => $semester];
    }
}

if (!function_exists('fisik_riwayat_save_snapshot')) {
    function fisik_riwayat_save_snapshot(
        $conn,
        $id_siswa,
        $tinggi_badan,
        $berat_badan,
        $imt = null,
        $kategori_imt = '',
        $keterangan = '',
        $id_guru = null,
        $tahun_pelajaran = '',
        $semester = 0
    ) {
        $id_siswa = (int)$id_siswa;
        $tinggi   = (float)$tinggi_badan;
        $berat    = (float)$berat_badan;
        if (!$conn || $id_siswa <= 0 || $tinggi <= 0 || $berat <= 0) {
            return false;
        }

        fisik_riwayat_ensure_table($conn);

        $period = fisik_riwayat_get_active_period($conn);
        $tahun  = trim((string)$tahun_pelajaran) !== '' ? trim((string)$tahun_pelajaran) : $period['tahun_pelajaran'];
        $sem    = (int)$semester > 0 ? (int)$semester : (int)$period['semester'];

        if ($imt === null || (float)$imt <= 0) {
            $m   = $tinggi / 100.0;
            $imt = round($berat / ($m * $m), 2);
        } else {
            $imt = round((float)$imt, 2);
        }

        $kat = trim((string)$kategori_imt);
        if ($kat === '') {
            if ($imt < 18.5)      $kat = 'Berat badan kurang';
            elseif ($imt < 25)    $kat = 'Normal';
            elseif ($imt < 30)    $kat = 'Berat badan berlebih';
            else                  $kat = 'Obesitas';
        }

        $id_g = ($id_guru !== null && (int)$id_guru > 0) ? (int)$id_guru : null;
        $ket  = trim((string)$keterangan);

        try {
            $st = $conn->prepare("
                INSERT INTO fisik_siswa_riwayat
                    (id_siswa, id_guru, tahun_pelajaran, semester, tinggi_badan, berat_badan, imt, kategori_imt, keterangan)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    id_guru      = COALESCE(VALUES(id_guru), id_guru),
                    tinggi_badan = VALUES(tinggi_badan),
                    berat_badan  = VALUES(berat_badan),
                    imt          = VALUES(imt),
                    kategori_imt = VALUES(kategori_imt),
                    keterangan   = IF(VALUES(keterangan) != '', VALUES(keterangan), keterangan)
            ");
            if ($st) {
                $st->bind_param('iisidddss', $id_siswa, $id_g, $tahun, $sem, $tinggi, $berat, $imt, $kat, $ket);
                $ok = $st->execute();
                $st->close();
                return $ok;
            }
        } catch (Throwable $e) {
            return false;
        }
        return false;
    }
}
