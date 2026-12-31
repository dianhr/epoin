<?php
/**
 * Shared database schema & helpers for Bursa Kerja Khusus (BKK) & Tracer Study.
 * Digunakan bersama oleh Portal Hubin (hubin/bkk.php, hubin/tracer_study.php)
 * dan Portal Siswa/Alumni (pages/osis/dashboard.php, pages/osis/bkk.php, pages/osis/tracer_study.php).
 */

if (!function_exists('bkk_tracer_ensure_tables')) {
    function bkk_tracer_ensure_tables(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        // 1. BKK: Pendataan Lowongan Kerja
        $conn->query("
            CREATE TABLE IF NOT EXISTS bkk_lowongan (
                id_lowongan INT AUTO_INCREMENT PRIMARY KEY,
                judul_lowongan VARCHAR(200) NOT NULL,
                nama_perusahaan VARCHAR(180) NOT NULL,
                posisi VARCHAR(150) NOT NULL DEFAULT '',
                jurusan_target VARCHAR(180) NULL,
                lokasi VARCHAR(150) NULL,
                gaji_info VARCHAR(100) NULL,
                kualifikasi TEXT NULL,
                deskripsi TEXT NULL,
                batas_lamaran DATE NULL,
                link_daftar VARCHAR(300) NULL,
                kontak VARCHAR(120) NULL,
                status ENUM('aktif','tutup') NOT NULL DEFAULT 'aktif',
                created_by VARCHAR(100) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_bkk_low_status (status, batas_lamaran)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 2. BKK: Informasi Rekrutmen / Jadwal Tes & Walk-in Interview
        $conn->query("
            CREATE TABLE IF NOT EXISTS bkk_rekrutmen (
                id_rekrutmen INT AUTO_INCREMENT PRIMARY KEY,
                judul_kegiatan VARCHAR(200) NOT NULL,
                nama_perusahaan VARCHAR(180) NOT NULL,
                tanggal_kegiatan DATE NOT NULL,
                waktu_kegiatan VARCHAR(60) NULL,
                lokasi_tes VARCHAR(200) NULL,
                kuota INT NOT NULL DEFAULT 0,
                persyaratan TEXT NULL,
                keterangan TEXT NULL,
                status ENUM('terjadwal','berlangsung','selesai') NOT NULL DEFAULT 'terjadwal',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_bkk_rek_tgl (tanggal_kegiatan, status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 3. BKK: Data Pencari Kerja & Pelamar
        $conn->query("
            CREATE TABLE IF NOT EXISTS bkk_pencari_kerja (
                id_pencari INT AUTO_INCREMENT PRIMARY KEY,
                id_siswa INT NOT NULL DEFAULT 0,
                id_lowongan INT NOT NULL DEFAULT 0,
                nama_lengkap VARCHAR(160) NOT NULL,
                nis VARCHAR(50) NULL,
                jurusan VARCHAR(120) NULL,
                tahun_lulus VARCHAR(10) NULL,
                no_hp VARCHAR(40) NULL,
                email VARCHAR(120) NULL,
                keahlian VARCHAR(255) NULL,
                status_lamaran ENUM('terdaftar','diproses','wawancara','diterima','ditolak') NOT NULL DEFAULT 'terdaftar',
                catatan TEXT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_bkk_pk_low (id_lowongan),
                KEY idx_bkk_pk_siswa (id_siswa),
                KEY idx_bkk_pk_status (status_lamaran)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 4. BKK: Penempatan Lulusan
        $conn->query("
            CREATE TABLE IF NOT EXISTS bkk_penempatan (
                id_penempatan INT AUTO_INCREMENT PRIMARY KEY,
                id_siswa INT NOT NULL DEFAULT 0,
                nama_lulusan VARCHAR(160) NOT NULL,
                nis VARCHAR(50) NULL,
                jurusan VARCHAR(120) NULL,
                tahun_lulus VARCHAR(10) NULL,
                nama_perusahaan VARCHAR(180) NOT NULL,
                jabatan VARCHAR(150) NULL,
                kota_kerja VARCHAR(120) NULL,
                tanggal_mulai DATE NULL,
                status_kerja ENUM('bekerja','wirausaha','kuliah') NOT NULL DEFAULT 'bekerja',
                keterangan TEXT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_bkk_pen_thn (tahun_lulus, status_kerja)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 5. Tracer Study: Pendataan Alumni, Data Alumni Bekerja & Masa Tunggu Kerja
        $conn->query("
            CREATE TABLE IF NOT EXISTS tracer_alumni (
                id_alumni INT AUTO_INCREMENT PRIMARY KEY,
                id_siswa INT NOT NULL DEFAULT 0,
                nama_alumni VARCHAR(160) NOT NULL,
                nis VARCHAR(50) NULL,
                jurusan VARCHAR(120) NULL,
                tahun_lulus VARCHAR(10) NULL,
                no_hp VARCHAR(40) NULL,
                email VARCHAR(120) NULL,
                alamat VARCHAR(255) NULL,
                status_aktivitas ENUM('bekerja','wirausaha','kuliah','mencari_kerja') NOT NULL DEFAULT 'bekerja',
                nama_instansi VARCHAR(180) NULL,
                jabatan_prodi VARCHAR(150) NULL,
                kota_instansi VARCHAR(120) NULL,
                masa_tunggu_bulan INT NOT NULL DEFAULT 0,
                kesesuaian_jurusan ENUM('sangat_sesuai','sesuai','cukup','tidak_sesuai') NOT NULL DEFAULT 'sesuai',
                rentang_gaji VARCHAR(80) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_tr_al_thn (tahun_lulus, status_aktivitas),
                KEY idx_tr_al_siswa (id_siswa)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 6. Tracer Study: Kuesioner Lulusan & Umpan Balik Lulusan
        $conn->query("
            CREATE TABLE IF NOT EXISTS tracer_kuesioner (
                id_kuesioner INT AUTO_INCREMENT PRIMARY KEY,
                id_alumni INT NOT NULL DEFAULT 0,
                id_siswa INT NOT NULL DEFAULT 0,
                nama_responden VARCHAR(160) NOT NULL,
                tahun_lulus VARCHAR(10) NULL,
                jurusan VARCHAR(120) NULL,
                skor_kurikulum TINYINT NOT NULL DEFAULT 4,
                skor_kompetensi TINYINT NOT NULL DEFAULT 4,
                skor_fasilitas TINYINT NOT NULL DEFAULT 4,
                skor_bkk TINYINT NOT NULL DEFAULT 4,
                skor_guru TINYINT NOT NULL DEFAULT 4,
                kompetensi_dibutuhkan VARCHAR(255) NULL,
                saran_umpan_balik TEXT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_tr_kue_thn (tahun_lulus),
                KEY idx_tr_kue_siswa (id_siswa)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
}
