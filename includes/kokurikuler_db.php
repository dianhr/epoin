<?php
/**
 * Helper database untuk Manajemen Kokurikuler (Kurikulum -> Walas -> Cetak Rapor)
 * Tabel:
 *  1. tb_kokurikuler       : Master jenis & deskripsi default kegiatan kokurikuler (dikelola Kurikulum)
 *  2. siswa_kokurikuler    : Isian kegiatan kokurikuler per siswa per tahun_pelajaran & semester (diisi Walas)
 */

if (!function_exists('kokurikuler_ensure_tables')) {
    function kokurikuler_ensure_tables(mysqli $conn) {
        static $ensured = false;
        if ($ensured) return;
        $ensured = true;

        @$conn->query("
            CREATE TABLE IF NOT EXISTS tb_kokurikuler (
                id INT AUTO_INCREMENT PRIMARY KEY,
                nama_kegiatan VARCHAR(200) NOT NULL,
                deskripsi_default TEXT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        @$conn->query("
            CREATE TABLE IF NOT EXISTS siswa_kokurikuler (
                id INT AUTO_INCREMENT PRIMARY KEY,
                id_siswa INT NOT NULL,
                id_kokurikuler INT NOT NULL,
                tahun_pelajaran VARCHAR(30) NOT NULL,
                semester TINYINT(2) NOT NULL DEFAULT 1,
                keterangan TEXT NULL,
                id_guru INT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_siswa_koku (id_siswa, id_kokurikuler, tahun_pelajaran, semester),
                KEY idx_koku_siswa_periode (id_siswa, tahun_pelajaran, semester),
                KEY idx_koku_master (id_kokurikuler)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
}

if (!function_exists('kokurikuler_get_list')) {
    function kokurikuler_get_list(mysqli $conn, $only_active = false) {
        kokurikuler_ensure_tables($conn);
        $list = [];
        $sql = $only_active
            ? "SELECT id, nama_kegiatan, deskripsi_default, is_active, created_at, updated_at FROM tb_kokurikuler WHERE is_active = 1 ORDER BY nama_kegiatan ASC"
            : "SELECT k.id, k.nama_kegiatan, k.deskripsi_default, k.is_active, k.created_at, k.updated_at,
                      (SELECT COUNT(*) FROM siswa_kokurikuler sk WHERE sk.id_kokurikuler = k.id) AS jml_terpakai
               FROM tb_kokurikuler k
               ORDER BY k.is_active DESC, k.nama_kegiatan ASC";
        if ($res = @$conn->query($sql)) {
            while ($r = $res->fetch_assoc()) {
                $list[] = $r;
            }
        }
        return $list;
    }
}
