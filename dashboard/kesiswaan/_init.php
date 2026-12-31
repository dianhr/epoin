<?php
/**
 * Shared DB schema & auth helpers for Dashboard Wakasek Kesiswaan
 */

require_once __DIR__ . '/../satgas/_init.php';

if (!function_exists('kesiswaan_ensure_tables')) {
    function kesiswaan_ensure_tables($conn)
    {
        static $initialized = false;
        if ($initialized || !$conn) {
            return;
        }
        $initialized = true;

        satgas_ensure_tables($conn);

        $conn->query("
            CREATE TABLE IF NOT EXISTS kesiswaan_pengurus (
                id_pengurus INT AUTO_INCREMENT PRIMARY KEY,
                organisasi ENUM('osis','mpk') NOT NULL,
                id_siswa INT NOT NULL,
                jabatan VARCHAR(100) NOT NULL DEFAULT 'Anggota',
                bidang_sekbid VARCHAR(100) DEFAULT NULL,
                periode VARCHAR(30) DEFAULT NULL,
                status ENUM('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
                catatan VARCHAR(255) DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_org_siswa (organisasi, id_siswa),
                INDEX idx_org_status (organisasi, status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $conn->query("
            CREATE TABLE IF NOT EXISTS kesiswaan_kegiatan (
                id_kegiatan INT AUTO_INCREMENT PRIMARY KEY,
                nama_kegiatan VARCHAR(180) NOT NULL,
                kategori ENUM('OSIS','MPK','Satgas','Ekstrakurikuler','Upacara & Karakter','Lomba & Prestasi','Umum') NOT NULL DEFAULT 'OSIS',
                tanggal_mulai DATE NOT NULL,
                tanggal_selesai DATE DEFAULT NULL,
                lokasi VARCHAR(150) DEFAULT NULL,
                penanggung_jawab VARCHAR(120) DEFAULT NULL,
                target_peserta VARCHAR(120) DEFAULT NULL,
                status ENUM('direncanakan','berlangsung','selesai','dibatalkan') NOT NULL DEFAULT 'direncanakan',
                deskripsi TEXT DEFAULT NULL,
                dibuat_oleh VARCHAR(120) DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_keg_tgl (tanggal_mulai),
                INDEX idx_keg_status (status),
                INDEX idx_keg_kat (kategori)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $conn->query("
            CREATE TABLE IF NOT EXISTS kesiswaan_ekstra_anggota (
                id_anggota INT AUTO_INCREMENT PRIMARY KEY,
                id_ekstra INT NOT NULL,
                id_siswa INT NOT NULL,
                jabatan VARCHAR(80) NOT NULL DEFAULT 'Anggota',
                status ENUM('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_ekstra_siswa (id_ekstra, id_siswa),
                INDEX idx_kea_ekstra (id_ekstra),
                INDEX idx_kea_siswa (id_siswa)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
}

if (!function_exists('kesiswaan_is_authorized')) {
    function kesiswaan_is_authorized()
    {
        $allowed = ['admin', 'kesiswaan', 'wakasek_kesiswaan', 'wakasek kesiswaan', 'waka_kesiswaan'];
        $raw_level = strtolower(trim((string)($_SESSION['level'] ?? '')));
        if ($raw_level !== '') {
            $parts = array_map('trim', explode(',', $raw_level));
            foreach ($parts as $p) {
                if (in_array($p, $allowed, true)) {
                    return true;
                }
            }
        }
        if (!empty($_SESSION['levels']) && is_array($_SESSION['levels'])) {
            foreach ($_SESSION['levels'] as $lv) {
                if (in_array(strtolower(trim((string)$lv)), $allowed, true)) {
                    return true;
                }
            }
        }
        return false;
    }
}
