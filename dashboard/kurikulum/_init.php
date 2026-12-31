<?php
/**
 * Shared DB schema & auth helpers for Dashboard Wakasek Kurikulum
 * (SPMI, Manajemen Pelajaran, Kelas, Mapping Kelas, Mapping Pengampu, Generate Jadwal)
 */

if (!function_exists('kurikulum_ensure_tables')) {
    function kurikulum_ensure_tables($conn)
    {
        static $initialized = false;
        if ($initialized || !$conn) {
            return;
        }
        $initialized = true;

        // 1. SPMI (Sistem Penjaminan Mutu Internal - Siklus PPEPP & 8 SNP)
        $conn->query("
            CREATE TABLE IF NOT EXISTS kurikulum_spmi (
                id_spmi INT AUTO_INCREMENT PRIMARY KEY,
                standar_snp VARCHAR(100) NOT NULL,
                siklus_ppepp ENUM('Penetapan','Pelaksanaan','Evaluasi','Pengendalian','Peningkatan') NOT NULL DEFAULT 'Penetapan',
                indikator VARCHAR(255) NOT NULL,
                target_mutu VARCHAR(180) DEFAULT NULL,
                capaian_persen TINYINT NOT NULL DEFAULT 0,
                bukti_dokumen VARCHAR(255) DEFAULT NULL,
                penanggung_jawab VARCHAR(120) DEFAULT NULL,
                status ENUM('belum','proses','tercapai','tindak_lanjut') NOT NULL DEFAULT 'proses',
                catatan TEXT DEFAULT NULL,
                tahun_ajaran VARCHAR(30) DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_spmi_snp (standar_snp),
                INDEX idx_spmi_siklus (siklus_ppepp)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 2. Pengaturan JP/Minggu per Mapel untuk Generator Jadwal
        $conn->query("
            CREATE TABLE IF NOT EXISTS kurikulum_mapel_jp (
                id_jp INT AUTO_INCREMENT PRIMARY KEY,
                id_mapel INT NOT NULL,
                jp_per_minggu TINYINT NOT NULL DEFAULT 2,
                UNIQUE KEY uq_kmj_mapel (id_mapel)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 3. Hasil Generate Jadwal Pelajaran
        $conn->query("
            CREATE TABLE IF NOT EXISTS kurikulum_jadwal (
                id_jadwal INT AUTO_INCREMENT PRIMARY KEY,
                tahun_ajaran VARCHAR(30) NOT NULL DEFAULT '',
                semester TINYINT NOT NULL DEFAULT 1,
                hari ENUM('Senin','Selasa','Rabu','Kamis','Jumat','Sabtu') NOT NULL,
                jam_ke TINYINT NOT NULL,
                id_kelas INT NOT NULL,
                id_mapel INT NOT NULL,
                id_guru INT NOT NULL,
                ruang VARCHAR(60) DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_jadwal_kelas_slot (tahun_ajaran, semester, hari, jam_ke, id_kelas),
                INDEX idx_jadwal_guru_slot (tahun_ajaran, semester, hari, jam_ke, id_guru),
                INDEX idx_jadwal_kelas (id_kelas)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // Pastikan tabel guru_mapel_kelas tersedia
        $conn->query("
            CREATE TABLE IF NOT EXISTS guru_mapel_kelas (
                id INT AUTO_INCREMENT PRIMARY KEY,
                id_guru INT NOT NULL,
                id_kelas INT NOT NULL,
                id_mapel INT NOT NULL,
                INDEX idx_gmk_guru (id_guru),
                INDEX idx_gmk_kelas (id_kelas),
                INDEX idx_gmk_mapel (id_mapel)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 4. Data Laporan Rapor Pendidikan (Import Excel/CSV Kemendikdasmen)
        $conn->query("
            CREATE TABLE IF NOT EXISTS kurikulum_rapor_pendidikan (
                id_rapor INT AUTO_INCREMENT PRIMARY KEY,
                tahun_rapor VARCHAR(10) NOT NULL DEFAULT '2025',
                kode_indikator VARCHAR(30) NOT NULL,
                nama_indikator VARCHAR(255) NOT NULL,
                deskripsi_indikator TEXT DEFAULT NULL,
                capaian VARCHAR(180) DEFAULT NULL,
                kategori_capaian ENUM('Baik','Sedang','Kurang','Lainnya') NOT NULL DEFAULT 'Lainnya',
                skor_sekarang VARCHAR(50) DEFAULT NULL,
                skor_numerik DECIMAL(6,2) DEFAULT NULL,
                definisi_capaian TEXT DEFAULT NULL,
                perubahan_skor VARCHAR(150) DEFAULT NULL,
                arah_perubahan ENUM('Naik','Turun','Tetap','Tidak Tersedia') NOT NULL DEFAULT 'Tidak Tersedia',
                skor_lalu VARCHAR(50) DEFAULT NULL,
                peringkat_provinsi VARCHAR(120) DEFAULT NULL,
                peringkat_nasional VARCHAR(120) DEFAULT NULL,
                sumber_data VARCHAR(150) DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_rapor_th_kode (tahun_rapor, kode_indikator),
                INDEX idx_rapor_kat (kategori_capaian),
                INDEX idx_rapor_arah (arah_perubahan)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 5. Data Rekomendasi Prioritas PBD Rapor Pendidikan
        $conn->query("
            CREATE TABLE IF NOT EXISTS kurikulum_rapor_rekomendasi (
                id_rek INT AUTO_INCREMENT PRIMARY KEY,
                tahun_rapor VARCHAR(10) NOT NULL DEFAULT '2025',
                no_urut INT NOT NULL DEFAULT 0,
                identifikasi VARCHAR(255) NOT NULL,
                capaian VARCHAR(120) DEFAULT NULL,
                skor VARCHAR(50) DEFAULT NULL,
                akar_level1 VARCHAR(255) DEFAULT NULL,
                akar_level2 VARCHAR(255) DEFAULT NULL,
                kegiatan_benahi TEXT DEFAULT NULL,
                inspirasi_benahi TEXT DEFAULT NULL,
                tautan_referensi VARCHAR(255) DEFAULT NULL,
                kegiatan_arkas TEXT DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_rek_th (tahun_rapor)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 6. Rencana RKAS Berbasis Rapor Pendidikan (PBD -> ARKAS)
        $conn->query("
            CREATE TABLE IF NOT EXISTS kurikulum_rkas (
                id_rkas INT AUTO_INCREMENT PRIMARY KEY,
                tahun_rapor VARCHAR(10) NOT NULL DEFAULT '2025',
                tahun_anggaran VARCHAR(10) NOT NULL DEFAULT '2026',
                kode_indikator VARCHAR(30) DEFAULT '',
                standar_snp VARCHAR(100) DEFAULT '',
                masalah_prioritas VARCHAR(255) NOT NULL,
                akar_masalah TEXT DEFAULT NULL,
                kegiatan_benahi VARCHAR(255) NOT NULL,
                kegiatan_arkas VARCHAR(255) NOT NULL,
                uraian_belanja TEXT DEFAULT NULL,
                sumber_dana VARCHAR(60) NOT NULL DEFAULT 'BOS Reguler',
                volume INT NOT NULL DEFAULT 1,
                satuan VARCHAR(40) NOT NULL DEFAULT 'Kegiatan',
                harga_satuan BIGINT NOT NULL DEFAULT 0,
                total_anggaran BIGINT NOT NULL DEFAULT 0,
                triwulan VARCHAR(20) NOT NULL DEFAULT 'TW 1',
                penanggung_jawab VARCHAR(120) DEFAULT '',
                status ENUM('draft','diajukan','disetujui','terealisasi') NOT NULL DEFAULT 'draft',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_rkas_th (tahun_rapor, tahun_anggaran),
                INDEX idx_rkas_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // Sinkronisasi otomatis guru_mapel_kelas -> guru_mapel agar seluruh mapping di Kurikulum langsung aktif di akun Guru
        $cekGmTbl = @$conn->query("SHOW TABLES LIKE 'guru_mapel'");
        $cekGmkTbl = @$conn->query("SHOW TABLES LIKE 'guru_mapel_kelas'");
        if ($cekGmTbl && $cekGmTbl->num_rows > 0 && $cekGmkTbl && $cekGmkTbl->num_rows > 0) {
            @$conn->query("
                INSERT INTO guru_mapel (id_guru, id_mapel)
                SELECT DISTINCT gmk.id_guru, gmk.id_mapel
                FROM guru_mapel_kelas gmk
                WHERE gmk.id_guru > 0 AND gmk.id_mapel > 0
                  AND NOT EXISTS (
                      SELECT 1 FROM guru_mapel gm
                      WHERE gm.id_guru = gmk.id_guru AND gm.id_mapel = gmk.id_mapel
                  )
            ");
        }
    }
}

if (!function_exists('kurikulum_map_kode_ke_snp')) {
    function kurikulum_map_kode_ke_snp($kode)
    {
        $k = strtoupper(trim((string)$kode));
        if (strpos($k, 'A.6') === 0) return 'Standar Penilaian Pendidikan';
        if (strpos($k, 'A.') === 0) return 'Standar Kompetensi Lulusan (SKL)';
        if (strpos($k, 'C.') === 0 || strpos($k, 'D.17.4') === 0 || strpos($k, 'D.17.9') === 0) {
            return 'Standar Pendidik & Tenaga Kependidikan';
        }
        if (strpos($k, 'D.3.2') === 0) return 'Standar Isi';
        if (strpos($k, 'D.17.3') === 0 || strpos($k, 'D.18.3') === 0 || strpos($k, 'E.6') === 0 || strpos($k, 'E.7') === 0) {
            return 'Standar Sarana & Prasarana';
        }
        if (strpos($k, 'D.1') === 0 || strpos($k, 'D.2') === 0 || strpos($k, 'D.3') === 0 || strpos($k, 'D.17') === 0) {
            return 'Standar Proses';
        }
        if (strpos($k, 'E.2') === 0 || strpos($k, 'E.3') === 0) return 'Standar Pembiayaan';
        return 'Standar Pengelolaan';
    }
}

if (!function_exists('kurikulum_is_authorized')) {
    function kurikulum_is_authorized()
    {
        $allowed = ['admin', 'kurikulum', 'wakasek_kurikulum', 'wakasek kurikulum', 'waka_kurikulum'];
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
        if (!empty($_SESSION['roles']) && is_array($_SESSION['roles'])) {
            foreach ($_SESSION['roles'] as $rl) {
                if (in_array(strtolower(trim((string)$rl)), $allowed, true)) {
                    return true;
                }
            }
        }
        return false;
    }
}

if (!function_exists('kurikulum_get_tahun_aktif')) {
    function kurikulum_get_tahun_aktif($conn)
    {
        $ta = date('Y') . '/' . (date('Y') + 1);
        $r = @$conn->query("SELECT tahun_ajaran FROM tb_tahun_ajaran WHERE is_active = 1 LIMIT 1");
        if ($r && $row = $r->fetch_assoc()) {
            if (!empty($row['tahun_ajaran'])) return $row['tahun_ajaran'];
        }
        $r2 = @$conn->query("SELECT tahun_ajaran FROM tb_tahun_ajaran ORDER BY tahun_ajaran DESC LIMIT 1");
        if ($r2 && $row2 = $r2->fetch_assoc()) {
            if (!empty($row2['tahun_ajaran'])) return $row2['tahun_ajaran'];
        }
        return $ta;
    }
}
