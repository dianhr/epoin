<?php
/**
 * Helper database untuk pengiriman Rapor Manual / Rapor Kosong sementara dari Kurikulum ke Wali Kelas.
 * Menu di akun Wali Kelas hanya muncul selama masih ada data aktif (is_active = 1) untuk id_guru_walas tersebut.
 */

if (!function_exists('rapor_manual_ensure_table')) {
    function rapor_manual_ensure_table(mysqli $conn) {
        static $ensured = false;
        if ($ensured) return;
        $ensured = true;

        @$conn->query("
            CREATE TABLE IF NOT EXISTS tb_rapor_manual_walas (
                id INT AUTO_INCREMENT PRIMARY KEY,
                id_kelas INT NOT NULL,
                id_guru_walas INT NOT NULL,
                nama_kelas VARCHAR(100) NOT NULL DEFAULT '',
                nama_siswa VARCHAR(200) NOT NULL DEFAULT '',
                nis_nisn VARCHAR(100) NOT NULL DEFAULT '',
                jenis_rapor VARCHAR(30) NOT NULL DEFAULT 'akhir',
                payload_json LONGTEXT NOT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                sent_by VARCHAR(100) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_rm_walas_active (id_guru_walas, is_active),
                KEY idx_rm_kelas_active (id_kelas, is_active)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
}

if (!function_exists('rapor_manual_count_for_walas')) {
    function rapor_manual_count_for_walas(mysqli $conn, $id_guru) {
        $id_guru = (int)$id_guru;
        if ($id_guru <= 0) return 0;

        // Cek ringan tanpa DDL berat bila tabel belum ada
        $chk = @$conn->query("SHOW TABLES LIKE 'tb_rapor_manual_walas'");
        if (!$chk || $chk->num_rows === 0) return 0;

        $cnt = 0;
        $st = @$conn->prepare("SELECT COUNT(*) AS jml FROM tb_rapor_manual_walas WHERE id_guru_walas = ? AND is_active = 1");
        if ($st) {
            $st->bind_param('i', $id_guru);
            if ($st->execute() && ($r = $st->get_result()->fetch_assoc())) {
                $cnt = (int)$r['jml'];
            }
            $st->close();
        }
        return $cnt;
    }
}
