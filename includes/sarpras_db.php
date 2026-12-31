<?php
/**
 * Database Schema & Auth Helper — Dashboard Sarana & Prasarana (Sarpras)
 * Kompatibel penuh PHP 7.4 & PHP 8.1+.
 */

if (!function_exists('sarpras_ensure_tables')) {
    function sarpras_ensure_tables($conn)
    {
        static $done = false;
        if ($done || !$conn) return;
        $done = true;

        // Auto-daftarkan role 'sarpras' di tb_role jika tabel tb_role ada
        if ($chkRole = @$conn->query("SHOW TABLES LIKE 'tb_role'")) {
            if ($chkRole->num_rows > 0) {
                $stR = @$conn->prepare("SELECT id_role FROM tb_role WHERE LOWER(nama_role) = 'sarpras' LIMIT 1");
                if ($stR) {
                    $stR->execute();
                    $hasRole = ($stR->get_result()->num_rows > 0);
                    $stR->close();
                    if (!$hasRole) {
                        @$conn->query("INSERT INTO tb_role (nama_role, label_role) VALUES ('sarpras', 'Sarana & Prasarana')");
                    }
                }
            }
        }

        // 1. Ruangan, Bengkel & Laboratorium
        @$conn->query("
            CREATE TABLE IF NOT EXISTS sarpras_ruangan (
                id INT AUTO_INCREMENT PRIMARY KEY,
                kode_ruang VARCHAR(40) NOT NULL,
                nama_ruang VARCHAR(120) NOT NULL,
                kategori ENUM('Kelas','Bengkel','Laboratorium','Kantor','Umum') NOT NULL DEFAULT 'Kelas',
                jurusan VARCHAR(80) DEFAULT NULL,
                kapasitas INT DEFAULT 36,
                penanggung_jawab VARCHAR(120) DEFAULT NULL,
                kondisi ENUM('Baik','Rusak Ringan','Rusak Berat') NOT NULL DEFAULT 'Baik',
                keterangan TEXT DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_sarpras_kode_ruang (kode_ruang),
                INDEX idx_sarpras_ruang_kat (kategori)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 2. Inventaris Aset & Barang
        @$conn->query("
            CREATE TABLE IF NOT EXISTS sarpras_inventaris (
                id INT AUTO_INCREMENT PRIMARY KEY,
                kode_barang VARCHAR(60) NOT NULL,
                nama_barang VARCHAR(160) NOT NULL,
                kategori VARCHAR(80) NOT NULL DEFAULT 'Peralatan',
                id_ruangan INT DEFAULT NULL,
                jumlah INT NOT NULL DEFAULT 1,
                satuan VARCHAR(30) NOT NULL DEFAULT 'Unit',
                kondisi ENUM('Baik','Rusak Ringan','Rusak Berat') NOT NULL DEFAULT 'Baik',
                tahun_perolehan SMALLINT DEFAULT NULL,
                sumber_dana VARCHAR(60) NOT NULL DEFAULT 'BOS',
                harga_satuan BIGINT NOT NULL DEFAULT 0,
                merk_spesifikasi VARCHAR(200) DEFAULT NULL,
                status_aset ENUM('Aktif','Dihapuskan') NOT NULL DEFAULT 'Aktif',
                keterangan TEXT DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_sarpras_kode_brg (kode_barang),
                INDEX idx_sarpras_inv_ruang (id_ruangan),
                INDEX idx_sarpras_inv_kondisi (kondisi, status_aset)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 3. Laporan Kerusakan & Tiket Perawatan (Maintenance)
        @$conn->query("
            CREATE TABLE IF NOT EXISTS sarpras_kerusakan (
                id INT AUTO_INCREMENT PRIMARY KEY,
                kode_tiket VARCHAR(40) NOT NULL,
                id_inventaris INT DEFAULT NULL,
                id_ruangan INT DEFAULT NULL,
                nama_lokasi VARCHAR(150) NOT NULL DEFAULT '',
                nama_barang_manual VARCHAR(160) NOT NULL DEFAULT '',
                deskripsi TEXT NOT NULL,
                prioritas ENUM('Rendah','Sedang','Tinggi','Darurat') NOT NULL DEFAULT 'Sedang',
                foto_bukti VARCHAR(255) DEFAULT NULL,
                pelapor_id_guru INT DEFAULT NULL,
                pelapor_nama VARCHAR(120) NOT NULL DEFAULT '',
                pelapor_role VARCHAR(40) NOT NULL DEFAULT 'guru',
                status ENUM('dilaporkan','dicek','perbaikan','selesai') NOT NULL DEFAULT 'dilaporkan',
                catatan_sarpras TEXT DEFAULT NULL,
                teknisi VARCHAR(120) DEFAULT NULL,
                biaya_perbaikan BIGINT NOT NULL DEFAULT 0,
                tanggal_lapor DATE NOT NULL,
                tanggal_selesai DATE DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_sarpras_rusak_status (status, tanggal_lapor),
                INDEX idx_sarpras_rusak_guru (pelapor_id_guru)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 4. Peminjaman & Pengembalian Alat / Ruangan
        @$conn->query("
            CREATE TABLE IF NOT EXISTS sarpras_peminjaman (
                id INT AUTO_INCREMENT PRIMARY KEY,
                id_inventaris INT DEFAULT NULL,
                id_ruangan INT DEFAULT NULL,
                nama_item VARCHAR(160) NOT NULL,
                jumlah INT NOT NULL DEFAULT 1,
                peminjam_nama VARCHAR(120) NOT NULL,
                peminjam_unit VARCHAR(100) DEFAULT NULL,
                tanggal_pinjam DATE NOT NULL,
                batas_kembali DATE NOT NULL,
                tanggal_kembali DATE DEFAULT NULL,
                status ENUM('dipinjam','dikembalikan') NOT NULL DEFAULT 'dipinjam',
                keterangan TEXT DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_sarpras_pinjam_status (status, batas_kembali)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 5. Stok Bahan Habis Pakai (BHP)
        @$conn->query("
            CREATE TABLE IF NOT EXISTS sarpras_bhp (
                id INT AUTO_INCREMENT PRIMARY KEY,
                kode_bhp VARCHAR(40) NOT NULL,
                nama_bahan VARCHAR(160) NOT NULL,
                kategori VARCHAR(80) NOT NULL DEFAULT 'Bahan Praktik',
                stok INT NOT NULL DEFAULT 0,
                stok_minimum INT NOT NULL DEFAULT 5,
                satuan VARCHAR(30) NOT NULL DEFAULT 'Pcs',
                lokasi_simpan VARCHAR(120) DEFAULT NULL,
                updated_by VARCHAR(100) DEFAULT NULL,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_sarpras_bhp (kode_bhp)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 6. Usulan Pengadaan
        @$conn->query("
            CREATE TABLE IF NOT EXISTS sarpras_pengadaan (
                id INT AUTO_INCREMENT PRIMARY KEY,
                judul_usulan VARCHAR(200) NOT NULL,
                kategori ENUM('Aset','BHP','Perbaikan') NOT NULL DEFAULT 'Aset',
                unit_pengaju VARCHAR(120) NOT NULL DEFAULT '',
                jumlah INT NOT NULL DEFAULT 1,
                satuan VARCHAR(30) NOT NULL DEFAULT 'Unit',
                estimasi_biaya BIGINT NOT NULL DEFAULT 0,
                sumber_dana_rencana VARCHAR(60) DEFAULT 'BOS',
                urgensi ENUM('Normal','Penting','Mendesak') NOT NULL DEFAULT 'Normal',
                alasan TEXT DEFAULT NULL,
                status ENUM('diajukan','disetujui','terealisasi','ditolak') NOT NULL DEFAULT 'diajukan',
                catatan_sarpras TEXT DEFAULT NULL,
                tanggal_usulan DATE NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_sarpras_pengadaan_st (status, tanggal_usulan)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 7. Mutasi & Penghapusan Aset
        @$conn->query("
            CREATE TABLE IF NOT EXISTS sarpras_mutasi (
                id INT AUTO_INCREMENT PRIMARY KEY,
                id_inventaris INT NOT NULL,
                jenis ENUM('mutasi','penghapusan') NOT NULL DEFAULT 'mutasi',
                id_ruang_asal INT DEFAULT NULL,
                id_ruang_tujuan INT DEFAULT NULL,
                jumlah INT NOT NULL DEFAULT 1,
                alasan TEXT DEFAULT NULL,
                nomor_ba VARCHAR(80) DEFAULT NULL,
                tanggal DATE NOT NULL,
                petugas VARCHAR(120) DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_sarpras_mutasi_inv (id_inventaris),
                INDEX idx_sarpras_mutasi_tgl (tanggal)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
}

if (!function_exists('sarpras_is_authorized')) {
    function sarpras_is_authorized()
    {
        $lvl = strtolower(trim((string)($_SESSION['level'] ?? '')));
        $roles = isset($_SESSION['roles']) && is_array($_SESSION['roles'])
            ? array_map(static function ($r) { return strtolower(trim((string)$r)); }, $_SESSION['roles'])
            : [];
        $all = array_unique(array_filter(array_merge([$lvl], $roles)));
        $allowed = ['admin', 'administrator', 'sarpras', 'wakasek_sarpras', 'wakasek sarpras', 'waka_sarpras'];
        return !empty(array_intersect($all, $allowed));
    }
}

if (!function_exists('sarpras_fmt_rp')) {
    function sarpras_fmt_rp($angka)
    {
        return 'Rp ' . number_format((float)$angka, 0, ',', '.');
    }
}
