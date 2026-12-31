-- ============================================================
-- E-Poin SMKN 1 Cikampek — Struktur Database Kosong (Schema Only)
-- Database: epoin2025
-- Generated: 2026-12-31 15:07:41 WIB
-- CATATAN: File ini HANYA berisi struktur tabel (TANPA data siswa/user).
-- ============================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET FOREIGN_KEY_CHECKS = 0;
SET NAMES utf8mb4;

-- Struktur tabel `absensi`
CREATE TABLE IF NOT EXISTS `absensi` (
  `id_absen` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` int(11) NOT NULL,
  `tanggal` date NOT NULL,
  `status` enum('hadir','Izin','Sakit','Alfa','PKL') DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `foto_kondisi` varchar(255) DEFAULT NULL,
  `waktu_kirim` datetime DEFAULT NULL,
  PRIMARY KEY (`id_absen`),
  UNIQUE KEY `id_siswa` (`id_siswa`,`tanggal`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `absensi_guru`
CREATE TABLE IF NOT EXISTS `absensi_guru` (
  `id_absensi_guru` int(11) NOT NULL AUTO_INCREMENT,
  `id_guru` int(11) NOT NULL,
  `id_kelas` int(11) NOT NULL,
  `id_mapel` int(11) NOT NULL,
  `tanggal` date NOT NULL,
  `jam_mulai` time DEFAULT NULL,
  `jam_selesai` time DEFAULT NULL,
  `status_kehadiran` enum('Hadir','Tidak Hadir','Tugas') NOT NULL,
  `materi_pembahasan` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_absensi_guru`),
  UNIQUE KEY `unique_guru_kelas_tanggal` (`id_guru`,`id_kelas`,`tanggal`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `absensi_override`
CREATE TABLE IF NOT EXISTS `absensi_override` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` int(11) NOT NULL,
  `tahun_pelajaran` varchar(20) NOT NULL,
  `semester` int(11) NOT NULL,
  `sakit` int(11) NOT NULL DEFAULT 0,
  `izin` int(11) NOT NULL DEFAULT 0,
  `alfa` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_override` (`id_siswa`,`tahun_pelajaran`,`semester`),
  CONSTRAINT `absensi_override_ibfk_1` FOREIGN KEY (`id_siswa`) REFERENCES `tb_siswa` (`id_siswa`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `asesmen_bpbk`
CREATE TABLE IF NOT EXISTS `asesmen_bpbk` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` int(11) NOT NULL,
  `id_jadwal` int(11) DEFAULT NULL,
  `hasil_asesmen` varchar(255) NOT NULL,
  `tgl_asesmen` datetime NOT NULL,
  `total_skor` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `berita`
CREATE TABLE IF NOT EXISTS `berita` (
  `id_berita` int(11) NOT NULL AUTO_INCREMENT,
  `judul` varchar(255) NOT NULL,
  `slug` varchar(255) DEFAULT NULL,
  `isi` text NOT NULL,
  `ringkasan` text DEFAULT NULL,
  `kategori` varchar(50) DEFAULT 'berita',
  `gambar` varchar(255) DEFAULT NULL,
  `thumbnail` varchar(255) DEFAULT NULL,
  `video_url` varchar(255) DEFAULT NULL,
  `penulis` varchar(100) DEFAULT 'Admin',
  `id_user` int(11) DEFAULT NULL,
  `is_headline` tinyint(1) DEFAULT 0,
  `is_breaking` tinyint(1) DEFAULT 0,
  `status` enum('publish','draft') DEFAULT 'publish',
  `views` int(11) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `published_at` datetime DEFAULT NULL,
  `review_by` int(11) DEFAULT NULL,
  `review_at` datetime DEFAULT NULL,
  `catatan_editor` text DEFAULT NULL,
  PRIMARY KEY (`id_berita`),
  KEY `idx_status` (`status`),
  KEY `idx_kategori` (`kategori`),
  KEY `idx_slug` (`slug`),
  KEY `fk_berita_user` (`id_user`),
  KEY `idx_views` (`views`),
  KEY `idx_published_at` (`published_at`),
  KEY `idx_is_headline` (`is_headline`),
  KEY `idx_is_breaking` (`is_breaking`),
  CONSTRAINT `fk_berita_user` FOREIGN KEY (`id_user`) REFERENCES `tb_user` (`id_user`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `bk_agenda`
CREATE TABLE IF NOT EXISTS `bk_agenda` (
  `id_agenda` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` int(11) NOT NULL,
  `id_user` int(11) DEFAULT NULL,
  `tanggal_visit` datetime NOT NULL,
  `keterangan` text DEFAULT NULL,
  `laporan_hasil` text DEFAULT NULL,
  `status` enum('Dijadwalkan','Selesai','Batal') NOT NULL DEFAULT 'Dijadwalkan',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_agenda`),
  KEY `id_siswa` (`id_siswa`),
  KEY `id_user` (`id_user`),
  CONSTRAINT `bk_agenda_ibfk_1` FOREIGN KEY (`id_siswa`) REFERENCES `tb_siswa` (`id_siswa`) ON DELETE CASCADE,
  CONSTRAINT `bk_agenda_ibfk_2` FOREIGN KEY (`id_user`) REFERENCES `tb_user` (`id_user`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `bk_asesmen`
CREATE TABLE IF NOT EXISTS `bk_asesmen` (
  `id_asesmen` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` int(11) NOT NULL,
  `id_user` int(11) NOT NULL,
  `jenis_asesmen` varchar(100) NOT NULL,
  `tanggal_asesmen` date NOT NULL,
  `hasil` text DEFAULT NULL,
  `catatan` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_asesmen`),
  KEY `id_siswa` (`id_siswa`),
  KEY `id_user` (`id_user`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `bk_catatan`
CREATE TABLE IF NOT EXISTS `bk_catatan` (
  `id_catatan` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` int(11) NOT NULL,
  `id_user_bk` int(11) NOT NULL,
  `tanggal_catatan` datetime NOT NULL,
  `catatan` text NOT NULL,
  `tindak_lanjut` text DEFAULT NULL,
  PRIMARY KEY (`id_catatan`),
  KEY `id_siswa` (`id_siswa`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `bk_jadwal_asesmen`
CREATE TABLE IF NOT EXISTS `bk_jadwal_asesmen` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_jenis_asesmen` int(11) NOT NULL,
  `judul` varchar(255) NOT NULL,
  `deskripsi` text DEFAULT NULL,
  `target_kelas` varchar(500) DEFAULT NULL,
  `tanggal_mulai` date NOT NULL,
  `tanggal_selesai` date DEFAULT NULL,
  `waktu_mulai` time DEFAULT NULL,
  `durasi_menit` int(11) DEFAULT 60,
  `status` enum('aktif','nonaktif','selesai') DEFAULT 'aktif',
  `id_user` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `id_jenis_asesmen` (`id_jenis_asesmen`),
  CONSTRAINT `bk_jadwal_asesmen_ibfk_1` FOREIGN KEY (`id_jenis_asesmen`) REFERENCES `bk_jenis_asesmen` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `bk_jenis_asesmen`
CREATE TABLE IF NOT EXISTS `bk_jenis_asesmen` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama_jenis` varchar(100) NOT NULL,
  `deskripsi` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `bk_kotak_saran`
CREATE TABLE IF NOT EXISTS `bk_kotak_saran` (
  `id_saran` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` int(11) NOT NULL,
  `id_kelas` int(11) DEFAULT NULL,
  `tujuan_unit` varchar(24) NOT NULL DEFAULT 'bk',
  `is_anonim` tinyint(1) NOT NULL DEFAULT 0,
  `skor_kelas_aman` tinyint(4) NOT NULL DEFAULT 4,
  `skor_tanpa_hukuman` tinyint(4) NOT NULL DEFAULT 4,
  `skor_berani_bertanya` tinyint(4) NOT NULL DEFAULT 4,
  `skor_respon_guru` tinyint(4) NOT NULL DEFAULT 4,
  `mapel_terkait` varchar(120) DEFAULT NULL,
  `id_guru_favorit` int(11) DEFAULT NULL,
  `nama_guru_favorit` varchar(150) DEFAULT NULL,
  `saran_masukan` text DEFAULT NULL,
  `kategori_ai` varchar(40) NOT NULL DEFAULT 'umum',
  `urgensi` enum('normal','tinggi','darurat') NOT NULL DEFAULT 'normal',
  `auto_reply` text DEFAULT NULL,
  `status_tindak_lanjut` enum('baru','dibaca','ditindaklanjuti') NOT NULL DEFAULT 'baru',
  `catatan_bk` text DEFAULT NULL,
  `respon_oleh` varchar(120) DEFAULT NULL,
  `respon_at` datetime DEFAULT NULL,
  `is_read_siswa` tinyint(1) NOT NULL DEFAULT 0,
  `hidden_by_siswa` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_saran`),
  KEY `idx_bk_saran_siswa` (`id_siswa`),
  KEY `idx_bk_saran_status` (`status_tindak_lanjut`),
  KEY `idx_bk_saran_created` (`created_at`),
  KEY `idx_bk_saran_unit` (`tujuan_unit`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `bk_kotak_saran_pesan`
CREATE TABLE IF NOT EXISTS `bk_kotak_saran_pesan` (
  `id_pesan` int(11) NOT NULL AUTO_INCREMENT,
  `id_saran` int(11) NOT NULL,
  `pengirim` varchar(24) NOT NULL DEFAULT 'siswa',
  `nama_pengirim` varchar(120) DEFAULT NULL,
  `pesan` text NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_pesan`),
  KEY `idx_saran_pesan` (`id_saran`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `bk_soal_asesmen`
CREATE TABLE IF NOT EXISTS `bk_soal_asesmen` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_jenis_asesmen` int(11) NOT NULL,
  `pertanyaan` text NOT NULL,
  `jenis_soal` enum('pilihan_ganda','isian','esai','benar_salah','skala_likert') DEFAULT 'pilihan_ganda',
  `opsi_a` varchar(500) DEFAULT NULL,
  `opsi_b` varchar(500) DEFAULT NULL,
  `opsi_c` varchar(500) DEFAULT NULL,
  `opsi_d` varchar(500) DEFAULT NULL,
  `jawaban_benar` varchar(5) DEFAULT NULL,
  `bobot` int(11) DEFAULT 1,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  `opsi_e` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `id_jenis_asesmen` (`id_jenis_asesmen`),
  CONSTRAINT `bk_soal_asesmen_ibfk_1` FOREIGN KEY (`id_jenis_asesmen`) REFERENCES `bk_jenis_asesmen` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `bkk_lowongan`
CREATE TABLE IF NOT EXISTS `bkk_lowongan` (
  `id_lowongan` int(11) NOT NULL AUTO_INCREMENT,
  `judul_lowongan` varchar(200) NOT NULL,
  `nama_perusahaan` varchar(180) NOT NULL,
  `posisi` varchar(150) NOT NULL DEFAULT '',
  `jurusan_target` varchar(180) DEFAULT NULL,
  `lokasi` varchar(150) DEFAULT NULL,
  `gaji_info` varchar(100) DEFAULT NULL,
  `kualifikasi` text DEFAULT NULL,
  `deskripsi` text DEFAULT NULL,
  `batas_lamaran` date DEFAULT NULL,
  `link_daftar` varchar(300) DEFAULT NULL,
  `kontak` varchar(120) DEFAULT NULL,
  `status` enum('aktif','tutup') NOT NULL DEFAULT 'aktif',
  `created_by` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_lowongan`),
  KEY `idx_bkk_low_status` (`status`,`batas_lamaran`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `bkk_pencari_kerja`
CREATE TABLE IF NOT EXISTS `bkk_pencari_kerja` (
  `id_pencari` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` int(11) NOT NULL DEFAULT 0,
  `id_lowongan` int(11) NOT NULL DEFAULT 0,
  `nama_lengkap` varchar(160) NOT NULL,
  `nis` varchar(50) DEFAULT NULL,
  `jurusan` varchar(120) DEFAULT NULL,
  `tahun_lulus` varchar(10) DEFAULT NULL,
  `no_hp` varchar(40) DEFAULT NULL,
  `email` varchar(120) DEFAULT NULL,
  `keahlian` varchar(255) DEFAULT NULL,
  `status_lamaran` enum('terdaftar','diproses','wawancara','diterima','ditolak') NOT NULL DEFAULT 'terdaftar',
  `catatan` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_pencari`),
  KEY `idx_bkk_pk_low` (`id_lowongan`),
  KEY `idx_bkk_pk_siswa` (`id_siswa`),
  KEY `idx_bkk_pk_status` (`status_lamaran`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `bkk_penempatan`
CREATE TABLE IF NOT EXISTS `bkk_penempatan` (
  `id_penempatan` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` int(11) NOT NULL DEFAULT 0,
  `nama_lulusan` varchar(160) NOT NULL,
  `nis` varchar(50) DEFAULT NULL,
  `jurusan` varchar(120) DEFAULT NULL,
  `tahun_lulus` varchar(10) DEFAULT NULL,
  `nama_perusahaan` varchar(180) NOT NULL,
  `jabatan` varchar(150) DEFAULT NULL,
  `kota_kerja` varchar(120) DEFAULT NULL,
  `tanggal_mulai` date DEFAULT NULL,
  `status_kerja` enum('bekerja','wirausaha','kuliah') NOT NULL DEFAULT 'bekerja',
  `keterangan` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_penempatan`),
  KEY `idx_bkk_pen_thn` (`tahun_lulus`,`status_kerja`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `bkk_rekrutmen`
CREATE TABLE IF NOT EXISTS `bkk_rekrutmen` (
  `id_rekrutmen` int(11) NOT NULL AUTO_INCREMENT,
  `judul_kegiatan` varchar(200) NOT NULL,
  `nama_perusahaan` varchar(180) NOT NULL,
  `tanggal_kegiatan` date NOT NULL,
  `waktu_kegiatan` varchar(60) DEFAULT NULL,
  `lokasi_tes` varchar(200) DEFAULT NULL,
  `kuota` int(11) NOT NULL DEFAULT 0,
  `persyaratan` text DEFAULT NULL,
  `keterangan` text DEFAULT NULL,
  `status` enum('terjadwal','berlangsung','selesai') NOT NULL DEFAULT 'terjadwal',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_rekrutmen`),
  KEY `idx_bkk_rek_tgl` (`tanggal_kegiatan`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `buku`
CREATE TABLE IF NOT EXISTS `buku` (
  `id_buku` int(11) NOT NULL AUTO_INCREMENT,
  `kode_buku` varchar(50) DEFAULT NULL,
  `judul` varchar(255) DEFAULT NULL,
  `pengarang` varchar(255) DEFAULT NULL,
  `penerbit` varchar(255) DEFAULT NULL,
  `tahun_terbit` year(4) DEFAULT NULL,
  `stok` int(11) DEFAULT 0,
  `tersedia` int(11) DEFAULT 0,
  `lokasi_rak` varchar(50) DEFAULT NULL,
  `cover` varchar(255) DEFAULT NULL,
  `status` enum('tersedia','dipinjam','rusak','hilang') DEFAULT 'tersedia',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_buku`),
  UNIQUE KEY `kode_buku` (`kode_buku`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `cek_fisik_siswa`
CREATE TABLE IF NOT EXISTS `cek_fisik_siswa` (
  `id_cek_fisik` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` int(11) NOT NULL,
  `id_guru` int(11) NOT NULL,
  `kategori_cek` enum('lari_sprint','pull_up','situp','vertical_jump','lari_jarak') NOT NULL,
  `lari_sprint_detik` decimal(5,2) DEFAULT NULL,
  `pull_up_putra_kali` int(11) DEFAULT NULL,
  `gantung_siku_putri_kali` int(11) DEFAULT NULL,
  `jenis_kelamin` enum('L','P') DEFAULT NULL,
  `situp_kali` int(11) DEFAULT NULL,
  `vertical_jump_cm` int(11) DEFAULT NULL,
  `lari_1200m_detik` decimal(6,2) DEFAULT NULL,
  `lari_1000m_detik` decimal(6,2) DEFAULT NULL,
  `keterangan` text DEFAULT NULL,
  `tanggal_input` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_cek_fisik`),
  UNIQUE KEY `unique_cek` (`id_siswa`,`kategori_cek`),
  KEY `id_guru` (`id_guru`),
  KEY `idx_date` (`tanggal_input`),
  CONSTRAINT `cek_fisik_siswa_ibfk_1` FOREIGN KEY (`id_siswa`) REFERENCES `tb_siswa` (`id_siswa`) ON DELETE CASCADE,
  CONSTRAINT `cek_fisik_siswa_ibfk_2` FOREIGN KEY (`id_guru`) REFERENCES `guru` (`id_guru`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Struktur tabel `dapodik_siswa`
CREATE TABLE IF NOT EXISTS `dapodik_siswa` (
  `id_dapodik` int(11) NOT NULL AUTO_INCREMENT,
  `nama` varchar(255) NOT NULL,
  `nipd` varchar(20) DEFAULT NULL,
  `nisn` varchar(10) DEFAULT NULL,
  `nik` varchar(16) DEFAULT NULL,
  `tempat_lahir` varchar(100) DEFAULT NULL,
  `tanggal_lahir` date DEFAULT NULL,
  `jenis_kelamin` enum('L','P') DEFAULT NULL,
  `alamat_jalan` varchar(255) DEFAULT NULL,
  `rt` varchar(5) DEFAULT NULL,
  `rw` varchar(5) DEFAULT NULL,
  `dusun` varchar(100) DEFAULT NULL,
  `kelurahan` varchar(100) DEFAULT NULL,
  `kecamatan` varchar(100) DEFAULT NULL,
  `kode_pos` varchar(10) DEFAULT NULL,
  `nama_ayah` varchar(255) DEFAULT NULL,
  `tahun_lahir_ayah` varchar(4) DEFAULT NULL,
  `pendidikan_ayah` varchar(100) DEFAULT NULL,
  `pekerjaan_ayah` varchar(100) DEFAULT NULL,
  `penghasilan_ayah` varchar(100) DEFAULT NULL,
  `nik_ayah` varchar(16) DEFAULT NULL,
  `nama_ibu` varchar(255) DEFAULT NULL,
  `tahun_lahir_ibu` varchar(4) DEFAULT NULL,
  `pendidikan_ibu` varchar(100) DEFAULT NULL,
  `pekerjaan_ibu` varchar(100) DEFAULT NULL,
  `penghasilan_ibu` varchar(100) DEFAULT NULL,
  `nik_ibu` varchar(16) DEFAULT NULL,
  `rombel` varchar(50) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `penerima_kip` int(11) DEFAULT NULL,
  `no_kks` varchar(20) DEFAULT NULL,
  `no_rekening_bank` varchar(50) DEFAULT NULL,
  `rekening_atas_nama` varchar(255) DEFAULT NULL,
  `layak_pip` int(11) DEFAULT NULL,
  `sekolah_asal` varchar(255) DEFAULT NULL,
  `anak_ke` int(11) DEFAULT NULL,
  `lintang` double DEFAULT NULL,
  `bujur` double DEFAULT NULL,
  `berat_badan` float DEFAULT NULL,
  `tinggi_badan` float DEFAULT NULL,
  `tahun_ajaran` varchar(20) DEFAULT NULL,
  `kelas_rombel` varchar(50) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `agama` varchar(50) DEFAULT NULL,
  `nama_wali` varchar(255) DEFAULT NULL,
  `pekerjaan_wali` varchar(150) DEFAULT NULL,
  `alamat_wali` varchar(255) DEFAULT NULL,
  `status_dalam_keluarga` varchar(60) DEFAULT NULL,
  `tanggal_diterima` date DEFAULT NULL,
  `alamat_orangtua` text DEFAULT NULL,
  `hp` varchar(40) DEFAULT NULL,
  PRIMARY KEY (`id_dapodik`),
  UNIQUE KEY `unique_nisn` (`nisn`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `data_pkl`
CREATE TABLE IF NOT EXISTS `data_pkl` (
  `id_pkl` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` int(11) NOT NULL,
  `id_guru` int(11) NOT NULL,
  `id_perusahaan` int(11) NOT NULL,
  `mulai` date DEFAULT NULL,
  `akhir` date DEFAULT NULL,
  `nilai_pkl` varchar(10) DEFAULT NULL,
  `pembimbing_industri` varchar(150) DEFAULT NULL,
  `catatan_pkl` text DEFAULT NULL,
  PRIMARY KEY (`id_pkl`),
  KEY `fk_data_pkl_siswa` (`id_siswa`),
  KEY `fk_data_pkl_guru` (`id_guru`),
  CONSTRAINT `fk_data_pkl_guru` FOREIGN KEY (`id_guru`) REFERENCES `guru` (`id_guru`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_data_pkl_siswa` FOREIGN KEY (`id_siswa`) REFERENCES `tb_siswa` (`id_siswa`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `evaluasi_hasil`
CREATE TABLE IF NOT EXISTS `evaluasi_hasil` (
  `id_hasil` int(11) NOT NULL AUTO_INCREMENT,
  `id_quiz` int(11) NOT NULL,
  `id_siswa` int(11) NOT NULL,
  `id_kelas` int(11) NOT NULL,
  `nama_siswa` varchar(150) NOT NULL,
  `nis` varchar(50) DEFAULT NULL,
  `jumlah_benar` int(11) NOT NULL DEFAULT 0,
  `jumlah_salah` int(11) NOT NULL DEFAULT 0,
  `total_soal` int(11) NOT NULL DEFAULT 0,
  `skor_total` decimal(8,2) NOT NULL DEFAULT 0.00,
  `skor_maks` decimal(8,2) NOT NULL DEFAULT 0.00,
  `nilai` decimal(6,2) NOT NULL DEFAULT 0.00,
  `jawaban_json` longtext DEFAULT NULL,
  `mulai_at` datetime DEFAULT NULL,
  `selesai_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_hasil`),
  UNIQUE KEY `uq_quiz_siswa` (`id_quiz`,`id_siswa`),
  KEY `idx_hasil_kelas` (`id_quiz`,`id_kelas`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `evaluasi_quiz`
CREATE TABLE IF NOT EXISTS `evaluasi_quiz` (
  `id_quiz` int(11) NOT NULL AUTO_INCREMENT,
  `id_guru` int(11) NOT NULL,
  `id_paket` int(11) NOT NULL,
  `judul_quiz` varchar(200) NOT NULL,
  `deskripsi` text DEFAULT NULL,
  `durasi_menit` int(11) NOT NULL DEFAULT 30,
  `waktu_mulai` datetime DEFAULT NULL,
  `waktu_selesai` datetime DEFAULT NULL,
  `acak_soal` tinyint(1) NOT NULL DEFAULT 0,
  `tampilkan_nilai` tinyint(1) NOT NULL DEFAULT 1,
  `status` enum('draft','aktif','selesai') NOT NULL DEFAULT 'aktif',
  `share_token` varchar(40) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_quiz`),
  UNIQUE KEY `uq_share_token` (`share_token`),
  KEY `idx_id_guru` (`id_guru`),
  KEY `idx_id_paket` (`id_paket`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `evaluasi_quiz_kelas`
CREATE TABLE IF NOT EXISTS `evaluasi_quiz_kelas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_quiz` int(11) NOT NULL,
  `id_kelas` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_quiz_kelas` (`id_quiz`,`id_kelas`),
  KEY `idx_id_kelas` (`id_kelas`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `evaluasi_quiz_soal`
CREATE TABLE IF NOT EXISTS `evaluasi_quiz_soal` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_quiz` int(11) NOT NULL,
  `id_soal` int(11) NOT NULL,
  `id_paket` int(11) NOT NULL DEFAULT 0,
  `urutan` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_quiz_soal` (`id_quiz`,`id_soal`),
  KEY `idx_qs_quiz` (`id_quiz`,`urutan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `evaluasi_sesi_aktif`
CREATE TABLE IF NOT EXISTS `evaluasi_sesi_aktif` (
  `id_sesi` int(11) NOT NULL AUTO_INCREMENT,
  `id_quiz` int(11) NOT NULL,
  `id_siswa` int(11) NOT NULL,
  `id_kelas` int(11) NOT NULL,
  `nama_siswa` varchar(150) NOT NULL,
  `nis` varchar(50) DEFAULT NULL,
  `total_soal` int(11) NOT NULL DEFAULT 0,
  `soal_dijawab` int(11) NOT NULL DEFAULT 0,
  `pelanggaran` int(11) NOT NULL DEFAULT 0,
  `mulai_at` datetime NOT NULL,
  `deadline_at` datetime NOT NULL,
  `last_ping` datetime NOT NULL,
  PRIMARY KEY (`id_sesi`),
  UNIQUE KEY `uq_sesi_quiz_siswa` (`id_quiz`,`id_siswa`),
  KEY `idx_last_ping` (`last_ping`),
  KEY `idx_sesi_quiz` (`id_quiz`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `export_xml`
CREATE TABLE IF NOT EXISTS `export_xml` (
  `id_export` int(11) NOT NULL AUTO_INCREMENT,
  `id_paket` int(11) NOT NULL,
  `id_guru` int(11) NOT NULL,
  `nama_file` varchar(255) NOT NULL,
  `jumlah_soal` int(11) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_export`),
  KEY `id_paket` (`id_paket`),
  KEY `id_guru` (`id_guru`),
  CONSTRAINT `fk_export_paket` FOREIGN KEY (`id_paket`) REFERENCES `paket_soal` (`id_paket`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `fisik_siswa`
CREATE TABLE IF NOT EXISTS `fisik_siswa` (
  `id_fisik` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` int(11) NOT NULL,
  `id_guru` int(11) NOT NULL,
  `tempat_lahir` varchar(100) DEFAULT NULL,
  `tanggal_lahir` date DEFAULT NULL,
  `umur` int(11) DEFAULT NULL,
  `tinggi_badan` decimal(5,2) DEFAULT NULL,
  `berat_badan` decimal(5,2) DEFAULT NULL,
  `imt` decimal(5,2) DEFAULT NULL,
  `kategori_imt` varchar(30) DEFAULT NULL,
  `keterangan` text DEFAULT NULL,
  `tanggal_input` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_fisik`),
  UNIQUE KEY `unique_siswa` (`id_siswa`),
  KEY `idx_fisik_guru` (`id_guru`),
  CONSTRAINT `fk_fisik_guru` FOREIGN KEY (`id_guru`) REFERENCES `guru` (`id_guru`) ON DELETE CASCADE,
  CONSTRAINT `fk_fisik_siswa` FOREIGN KEY (`id_siswa`) REFERENCES `tb_siswa` (`id_siswa`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Struktur tabel `foto_siswa`
CREATE TABLE IF NOT EXISTS `foto_siswa` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nisn` varchar(20) NOT NULL,
  `foto_path` varchar(255) NOT NULL,
  `upload_date` datetime NOT NULL DEFAULT current_timestamp(),
  `is_aktif` tinyint(1) NOT NULL DEFAULT 1,
  `keterangan` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nisn` (`nisn`),
  KEY `nisn_2` (`nisn`),
  CONSTRAINT `foto_siswa_ibfk_1` FOREIGN KEY (`nisn`) REFERENCES `dapodik_siswa` (`nisn`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `guru`
CREATE TABLE IF NOT EXISTS `guru` (
  `id_guru` int(11) NOT NULL AUTO_INCREMENT,
  `nama_guru` varchar(100) NOT NULL,
  `nip` varchar(30) DEFAULT NULL,
  `mapel` varchar(100) DEFAULT NULL,
  `id_mapel` int(11) DEFAULT NULL,
  `id_kelas` int(11) DEFAULT NULL,
  `jumlah_kelas` int(10) unsigned NOT NULL DEFAULT 0,
  `is_pembimbing` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id_guru`),
  UNIQUE KEY `nip` (`nip`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `guru_mapel`
CREATE TABLE IF NOT EXISTS `guru_mapel` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_guru` int(11) NOT NULL,
  `id_mapel` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_guru_mapel` (`id_guru`,`id_mapel`),
  KEY `idx_guru` (`id_guru`),
  KEY `idx_mapel` (`id_mapel`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `guru_mapel_kelas`
CREATE TABLE IF NOT EXISTS `guru_mapel_kelas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_guru` int(11) NOT NULL,
  `id_kelas` int(11) NOT NULL,
  `id_mapel` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_mapping` (`id_guru`,`id_kelas`,`id_mapel`),
  KEY `idx_mapping_kelas` (`id_kelas`),
  KEY `idx_mapping_mapel` (`id_mapel`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `jurusan`
CREATE TABLE IF NOT EXISTS `jurusan` (
  `id_jurusan` int(11) NOT NULL AUTO_INCREMENT,
  `nama_jurusan` varchar(100) NOT NULL,
  PRIMARY KEY (`id_jurusan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `kegiatan`
CREATE TABLE IF NOT EXISTS `kegiatan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `judul` varchar(255) NOT NULL,
  `deskripsi` text DEFAULT NULL,
  `foto` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `kelulusan`
CREATE TABLE IF NOT EXISTS `kelulusan` (
  `id_kelulusan` int(11) NOT NULL AUTO_INCREMENT,
  `nis` varchar(20) NOT NULL,
  `tahun_ajaran` varchar(20) DEFAULT NULL,
  `status` enum('LULUS','TIDAK LULUS') DEFAULT NULL,
  `tanggal_pengumuman` date DEFAULT NULL,
  `keterangan` text DEFAULT NULL,
  PRIMARY KEY (`id_kelulusan`),
  UNIQUE KEY `nis` (`nis`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `kesiswaan_ekstra_anggota`
CREATE TABLE IF NOT EXISTS `kesiswaan_ekstra_anggota` (
  `id_anggota` int(11) NOT NULL AUTO_INCREMENT,
  `id_ekstra` int(11) NOT NULL,
  `id_siswa` int(11) NOT NULL,
  `jabatan` varchar(80) NOT NULL DEFAULT 'Anggota',
  `status` enum('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_anggota`),
  UNIQUE KEY `uq_ekstra_siswa` (`id_ekstra`,`id_siswa`),
  KEY `idx_kea_ekstra` (`id_ekstra`),
  KEY `idx_kea_siswa` (`id_siswa`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `kesiswaan_jenis_pelanggaran`
CREATE TABLE IF NOT EXISTS `kesiswaan_jenis_pelanggaran` (
  `id_jenis` int(11) NOT NULL AUTO_INCREMENT,
  `kode` varchar(30) DEFAULT NULL,
  `kategori` varchar(60) NOT NULL DEFAULT 'Kedisiplinan',
  `nama_pelanggaran` varchar(255) NOT NULL,
  `bobot` int(11) NOT NULL DEFAULT 5,
  `status` enum('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_jenis`),
  KEY `idx_kjp_status` (`status`),
  KEY `idx_kjp_kat` (`kategori`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `kesiswaan_kegiatan`
CREATE TABLE IF NOT EXISTS `kesiswaan_kegiatan` (
  `id_kegiatan` int(11) NOT NULL AUTO_INCREMENT,
  `nama_kegiatan` varchar(180) NOT NULL,
  `kategori` enum('OSIS','MPK','Satgas','Ekstrakurikuler','Upacara & Karakter','Lomba & Prestasi','Umum') NOT NULL DEFAULT 'OSIS',
  `tanggal_mulai` date NOT NULL,
  `tanggal_selesai` date DEFAULT NULL,
  `lokasi` varchar(150) DEFAULT NULL,
  `penanggung_jawab` varchar(120) DEFAULT NULL,
  `target_peserta` varchar(120) DEFAULT NULL,
  `status` enum('direncanakan','berlangsung','selesai','dibatalkan') NOT NULL DEFAULT 'direncanakan',
  `deskripsi` text DEFAULT NULL,
  `dibuat_oleh` varchar(120) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_kegiatan`),
  KEY `idx_keg_tgl` (`tanggal_mulai`),
  KEY `idx_keg_status` (`status`),
  KEY `idx_keg_kat` (`kategori`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `kesiswaan_pengurus`
CREATE TABLE IF NOT EXISTS `kesiswaan_pengurus` (
  `id_pengurus` int(11) NOT NULL AUTO_INCREMENT,
  `organisasi` enum('osis','mpk') NOT NULL,
  `id_siswa` int(11) NOT NULL,
  `jabatan` varchar(100) NOT NULL DEFAULT 'Anggota',
  `bidang_sekbid` varchar(100) DEFAULT NULL,
  `periode` varchar(30) DEFAULT NULL,
  `status` enum('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  `catatan` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_pengurus`),
  UNIQUE KEY `uq_org_siswa` (`organisasi`,`id_siswa`),
  KEY `idx_org_status` (`organisasi`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `komentar_berita`
CREATE TABLE IF NOT EXISTS `komentar_berita` (
  `id_komentar` int(11) NOT NULL AUTO_INCREMENT,
  `id_berita` int(11) NOT NULL,
  `nama_pengirim` varchar(100) NOT NULL,
  `isi_komentar` text NOT NULL,
  `status` enum('pending','approved','spam') NOT NULL DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_komentar`),
  KEY `id_berita` (`id_berita`),
  CONSTRAINT `fk_berita_komentar_berita` FOREIGN KEY (`id_berita`) REFERENCES `berita` (`id_berita`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `konseling`
CREATE TABLE IF NOT EXISTS `konseling` (
  `id_konseling` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` int(11) NOT NULL,
  `id_user` int(11) DEFAULT NULL,
  `tanggal` datetime NOT NULL,
  `kategori` enum('Pribadi','Akademik','Sosial','Karir') NOT NULL,
  `permasalahan` text NOT NULL,
  `tindak_lanjut` text DEFAULT NULL,
  `status` enum('Proses','Selesai','Panggil') NOT NULL DEFAULT 'Proses',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_konseling`),
  KEY `id_siswa` (`id_siswa`),
  KEY `id_user` (`id_user`),
  CONSTRAINT `konseling_ibfk_1` FOREIGN KEY (`id_siswa`) REFERENCES `tb_siswa` (`id_siswa`) ON DELETE CASCADE,
  CONSTRAINT `konseling_ibfk_2` FOREIGN KEY (`id_user`) REFERENCES `tb_user` (`id_user`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `kurikulum_jadwal`
CREATE TABLE IF NOT EXISTS `kurikulum_jadwal` (
  `id_jadwal` int(11) NOT NULL AUTO_INCREMENT,
  `tahun_ajaran` varchar(30) NOT NULL DEFAULT '',
  `semester` tinyint(4) NOT NULL DEFAULT 1,
  `hari` enum('Senin','Selasa','Rabu','Kamis','Jumat','Sabtu') NOT NULL,
  `jam_ke` tinyint(4) NOT NULL,
  `id_kelas` int(11) NOT NULL,
  `id_mapel` int(11) NOT NULL,
  `id_guru` int(11) NOT NULL,
  `ruang` varchar(60) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_jadwal`),
  UNIQUE KEY `uq_jadwal_kelas_slot` (`tahun_ajaran`,`semester`,`hari`,`jam_ke`,`id_kelas`),
  KEY `idx_jadwal_guru_slot` (`tahun_ajaran`,`semester`,`hari`,`jam_ke`,`id_guru`),
  KEY `idx_jadwal_kelas` (`id_kelas`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `kurikulum_kunci_nilai_guru`
CREATE TABLE IF NOT EXISTS `kurikulum_kunci_nilai_guru` (
  `id_guru` int(11) NOT NULL,
  `is_locked` tinyint(1) NOT NULL DEFAULT 0,
  `alasan` varchar(255) DEFAULT NULL,
  `updated_by` varchar(100) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_guru`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `kurikulum_kunci_nilai_guru_cfg`
CREATE TABLE IF NOT EXISTS `kurikulum_kunci_nilai_guru_cfg` (
  `id` tinyint(4) NOT NULL,
  `mode` varchar(30) NOT NULL DEFAULT 'semua_dibuka',
  `alasan` varchar(255) DEFAULT NULL,
  `updated_by` varchar(100) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `kurikulum_kunci_nilai_walas`
CREATE TABLE IF NOT EXISTS `kurikulum_kunci_nilai_walas` (
  `id_kelas` int(11) NOT NULL,
  `is_locked` tinyint(1) NOT NULL DEFAULT 0,
  `alasan` varchar(255) DEFAULT NULL,
  `updated_by` varchar(100) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_kelas`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `kurikulum_kunci_nilai_walas_cfg`
CREATE TABLE IF NOT EXISTS `kurikulum_kunci_nilai_walas_cfg` (
  `id` tinyint(4) NOT NULL,
  `mode` varchar(30) NOT NULL DEFAULT 'semua_dibuka',
  `alasan` varchar(255) DEFAULT NULL,
  `updated_by` varchar(100) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `kurikulum_mapel_jp`
CREATE TABLE IF NOT EXISTS `kurikulum_mapel_jp` (
  `id_jp` int(11) NOT NULL AUTO_INCREMENT,
  `id_mapel` int(11) NOT NULL,
  `jp_per_minggu` tinyint(4) NOT NULL DEFAULT 2,
  PRIMARY KEY (`id_jp`),
  UNIQUE KEY `uq_kmj_mapel` (`id_mapel`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `kurikulum_rapor_pendidikan`
CREATE TABLE IF NOT EXISTS `kurikulum_rapor_pendidikan` (
  `id_rapor` int(11) NOT NULL AUTO_INCREMENT,
  `tahun_rapor` varchar(10) NOT NULL DEFAULT '2025',
  `kode_indikator` varchar(30) NOT NULL,
  `nama_indikator` varchar(255) NOT NULL,
  `deskripsi_indikator` text DEFAULT NULL,
  `capaian` varchar(180) DEFAULT NULL,
  `kategori_capaian` enum('Baik','Sedang','Kurang','Lainnya') NOT NULL DEFAULT 'Lainnya',
  `skor_sekarang` varchar(50) DEFAULT NULL,
  `skor_numerik` decimal(6,2) DEFAULT NULL,
  `definisi_capaian` text DEFAULT NULL,
  `perubahan_skor` varchar(150) DEFAULT NULL,
  `arah_perubahan` enum('Naik','Turun','Tetap','Tidak Tersedia') NOT NULL DEFAULT 'Tidak Tersedia',
  `skor_lalu` varchar(50) DEFAULT NULL,
  `peringkat_provinsi` varchar(120) DEFAULT NULL,
  `peringkat_nasional` varchar(120) DEFAULT NULL,
  `sumber_data` varchar(150) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_rapor`),
  UNIQUE KEY `uq_rapor_th_kode` (`tahun_rapor`,`kode_indikator`),
  KEY `idx_rapor_kat` (`kategori_capaian`),
  KEY `idx_rapor_arah` (`arah_perubahan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `kurikulum_rapor_rekomendasi`
CREATE TABLE IF NOT EXISTS `kurikulum_rapor_rekomendasi` (
  `id_rek` int(11) NOT NULL AUTO_INCREMENT,
  `tahun_rapor` varchar(10) NOT NULL DEFAULT '2025',
  `no_urut` int(11) NOT NULL DEFAULT 0,
  `identifikasi` varchar(255) NOT NULL,
  `capaian` varchar(120) DEFAULT NULL,
  `skor` varchar(50) DEFAULT NULL,
  `akar_level1` varchar(255) DEFAULT NULL,
  `akar_level2` varchar(255) DEFAULT NULL,
  `kegiatan_benahi` text DEFAULT NULL,
  `inspirasi_benahi` text DEFAULT NULL,
  `tautan_referensi` varchar(255) DEFAULT NULL,
  `kegiatan_arkas` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_rek`),
  KEY `idx_rek_th` (`tahun_rapor`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `kurikulum_rkas`
CREATE TABLE IF NOT EXISTS `kurikulum_rkas` (
  `id_rkas` int(11) NOT NULL AUTO_INCREMENT,
  `tahun_rapor` varchar(10) NOT NULL DEFAULT '2025',
  `tahun_anggaran` varchar(10) NOT NULL DEFAULT '2026',
  `kode_indikator` varchar(30) DEFAULT '',
  `standar_snp` varchar(100) DEFAULT '',
  `masalah_prioritas` varchar(255) NOT NULL,
  `akar_masalah` text DEFAULT NULL,
  `kegiatan_benahi` varchar(255) NOT NULL,
  `kegiatan_arkas` varchar(255) NOT NULL,
  `uraian_belanja` text DEFAULT NULL,
  `sumber_dana` varchar(60) NOT NULL DEFAULT 'BOS Reguler',
  `volume` int(11) NOT NULL DEFAULT 1,
  `satuan` varchar(40) NOT NULL DEFAULT 'Kegiatan',
  `harga_satuan` bigint(20) NOT NULL DEFAULT 0,
  `total_anggaran` bigint(20) NOT NULL DEFAULT 0,
  `triwulan` varchar(20) NOT NULL DEFAULT 'TW 1',
  `penanggung_jawab` varchar(120) DEFAULT '',
  `status` enum('draft','diajukan','disetujui','terealisasi') NOT NULL DEFAULT 'draft',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_rkas`),
  KEY `idx_rkas_th` (`tahun_rapor`,`tahun_anggaran`),
  KEY `idx_rkas_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `kurikulum_spmi`
CREATE TABLE IF NOT EXISTS `kurikulum_spmi` (
  `id_spmi` int(11) NOT NULL AUTO_INCREMENT,
  `standar_snp` varchar(100) NOT NULL,
  `siklus_ppepp` enum('Penetapan','Pelaksanaan','Evaluasi','Pengendalian','Peningkatan') NOT NULL DEFAULT 'Penetapan',
  `indikator` varchar(255) NOT NULL,
  `target_mutu` varchar(180) DEFAULT NULL,
  `capaian_persen` tinyint(4) NOT NULL DEFAULT 0,
  `bukti_dokumen` varchar(255) DEFAULT NULL,
  `penanggung_jawab` varchar(120) DEFAULT NULL,
  `status` enum('belum','proses','tercapai','tindak_lanjut') NOT NULL DEFAULT 'proses',
  `catatan` text DEFAULT NULL,
  `tahun_ajaran` varchar(30) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_spmi`),
  KEY `idx_spmi_snp` (`standar_snp`),
  KEY `idx_spmi_siklus` (`siklus_ppepp`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `lms_lab_hasil`
CREATE TABLE IF NOT EXISTS `lms_lab_hasil` (
  `id_hasil` int(11) NOT NULL AUTO_INCREMENT,
  `id_sesi` int(11) NOT NULL,
  `id_siswa` int(11) NOT NULL,
  `id_kelas` int(11) NOT NULL DEFAULT 0,
  `nama_siswa` varchar(150) NOT NULL DEFAULT '',
  `nis` varchar(50) DEFAULT NULL,
  `transkrip_ucapan` text DEFAULT NULL,
  `jawaban_dikte` text DEFAULT NULL,
  `audio_rekaman` varchar(255) DEFAULT NULL,
  `skor_otomatis` decimal(5,2) DEFAULT NULL,
  `nilai_guru` decimal(5,2) DEFAULT NULL,
  `catatan_guru` text DEFAULT NULL,
  `status_kumpul` enum('proses','selesai','dinilai') NOT NULL DEFAULT 'selesai',
  `submitted_at` datetime DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_hasil`),
  UNIQUE KEY `uq_lab_hasil` (`id_sesi`,`id_siswa`),
  KEY `idx_lab_hasil_sesi` (`id_sesi`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `lms_lab_live_peer`
CREATE TABLE IF NOT EXISTS `lms_lab_live_peer` (
  `id_peer` int(11) NOT NULL AUTO_INCREMENT,
  `id_room` int(11) NOT NULL,
  `peer_id` varchar(64) NOT NULL,
  `id_siswa` int(11) NOT NULL DEFAULT 0,
  `nama_peer` varchar(150) NOT NULL DEFAULT 'Siswa',
  `nama_kelas` varchar(80) NOT NULL DEFAULT '',
  `hand_raised` tinyint(1) NOT NULL DEFAULT 0,
  `can_speak` tinyint(1) NOT NULL DEFAULT 0,
  `last_seen` datetime NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_peer`),
  UNIQUE KEY `uq_live_room_peer` (`id_room`,`peer_id`),
  KEY `idx_live_peer_seen` (`id_room`,`last_seen`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `lms_lab_live_room`
CREATE TABLE IF NOT EXISTS `lms_lab_live_room` (
  `id_room` int(11) NOT NULL AUTO_INCREMENT,
  `room_code` varchar(32) NOT NULL,
  `id_guru` int(11) NOT NULL,
  `nama_guru` varchar(150) NOT NULL DEFAULT '',
  `id_kelas` int(11) NOT NULL DEFAULT 0,
  `nama_kelas` varchar(100) NOT NULL DEFAULT '',
  `judul` varchar(200) NOT NULL DEFAULT 'Siaran Audio Kelas',
  `bahasa` varchar(15) NOT NULL DEFAULT 'en-US',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `host_heartbeat` datetime NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_room`),
  UNIQUE KEY `uq_live_room_code` (`room_code`),
  KEY `idx_live_active` (`is_active`,`id_kelas`),
  KEY `idx_live_guru` (`id_guru`,`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `lms_lab_live_signal`
CREATE TABLE IF NOT EXISTS `lms_lab_live_signal` (
  `id_signal` bigint(20) NOT NULL AUTO_INCREMENT,
  `id_room` int(11) NOT NULL,
  `from_peer` varchar(64) NOT NULL,
  `to_peer` varchar(64) NOT NULL,
  `sig_type` enum('offer','answer','ice','bye') NOT NULL,
  `payload` mediumtext NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_signal`),
  KEY `idx_live_sig_lookup` (`id_room`,`to_peer`,`is_read`,`id_signal`),
  KEY `idx_live_sig_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `lms_lab_sesi`
CREATE TABLE IF NOT EXISTS `lms_lab_sesi` (
  `id_sesi` int(11) NOT NULL AUTO_INCREMENT,
  `id_guru` int(11) NOT NULL,
  `id_mapel` int(11) NOT NULL DEFAULT 0,
  `judul` varchar(220) NOT NULL,
  `bahasa` varchar(15) NOT NULL DEFAULT 'en-US',
  `mode_latihan` enum('kombinasi','speaking','dictation','listening') NOT NULL DEFAULT 'kombinasi',
  `instruksi` text DEFAULT NULL,
  `naskah_teks` text NOT NULL,
  `terjemahan` text DEFAULT NULL,
  `audio_path` varchar(255) DEFAULT NULL,
  `kkm` tinyint(4) NOT NULL DEFAULT 75,
  `status` enum('draft','aktif') NOT NULL DEFAULT 'aktif',
  `share_token` varchar(40) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_sesi`),
  UNIQUE KEY `uq_lab_token` (`share_token`),
  KEY `idx_lab_guru` (`id_guru`),
  KEY `idx_lab_bahasa` (`bahasa`),
  KEY `idx_lab_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `lms_lab_sesi_kelas`
CREATE TABLE IF NOT EXISTS `lms_lab_sesi_kelas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_sesi` int(11) NOT NULL,
  `id_kelas` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_lab_sesi_kelas` (`id_sesi`,`id_kelas`),
  KEY `idx_lab_kelas` (`id_kelas`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `lms_materi`
CREATE TABLE IF NOT EXISTS `lms_materi` (
  `id_materi` int(11) NOT NULL AUTO_INCREMENT,
  `id_guru` int(11) NOT NULL,
  `id_mapel` int(11) NOT NULL DEFAULT 0,
  `judul` varchar(220) NOT NULL,
  `deskripsi` text DEFAULT NULL,
  `tipe_materi` enum('pdf','ppt','youtube') NOT NULL DEFAULT 'pdf',
  `file_path` varchar(255) DEFAULT NULL,
  `file_nama_asli` varchar(255) DEFAULT NULL,
  `file_ukuran` int(11) NOT NULL DEFAULT 0,
  `youtube_url` varchar(500) DEFAULT NULL,
  `youtube_id` varchar(32) DEFAULT NULL,
  `embed_url` varchar(500) DEFAULT NULL,
  `status` enum('draft','aktif') NOT NULL DEFAULT 'aktif',
  `wajib_tuntas` tinyint(1) NOT NULL DEFAULT 1,
  `cegah_skip` tinyint(1) NOT NULL DEFAULT 1,
  `minimal_menit_baca` int(11) NOT NULL DEFAULT 3,
  `minimal_persen_tonton` tinyint(4) NOT NULL DEFAULT 80,
  `share_token` varchar(40) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_materi`),
  UNIQUE KEY `uq_lms_token` (`share_token`),
  KEY `idx_lms_guru` (`id_guru`),
  KEY `idx_lms_mapel` (`id_mapel`),
  KEY `idx_lms_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `lms_materi_akses`
CREATE TABLE IF NOT EXISTS `lms_materi_akses` (
  `id_akses` int(11) NOT NULL AUTO_INCREMENT,
  `id_materi` int(11) NOT NULL,
  `id_siswa` int(11) NOT NULL,
  `id_kelas` int(11) NOT NULL DEFAULT 0,
  `nama_siswa` varchar(150) NOT NULL DEFAULT '',
  `nis` varchar(50) DEFAULT NULL,
  `jumlah_buka` int(11) NOT NULL DEFAULT 1,
  `durasi_detik` int(11) NOT NULL DEFAULT 0,
  `detik_terjauh` int(11) NOT NULL DEFAULT 0,
  `persen_progres` tinyint(4) NOT NULL DEFAULT 0,
  `status_tuntas` enum('belum','proses','tuntas') NOT NULL DEFAULT 'proses',
  `tuntas_at` datetime DEFAULT NULL,
  `terakhir_buka` datetime NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_akses`),
  UNIQUE KEY `uq_lms_akses_siswa` (`id_materi`,`id_siswa`),
  KEY `idx_lms_akses_materi` (`id_materi`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `lms_materi_kelas`
CREATE TABLE IF NOT EXISTS `lms_materi_kelas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_materi` int(11) NOT NULL,
  `id_kelas` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_lms_materi_kelas` (`id_materi`,`id_kelas`),
  KEY `idx_lms_kelas` (`id_kelas`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `lms_video_jawaban`
CREATE TABLE IF NOT EXISTS `lms_video_jawaban` (
  `id_jawaban` int(11) NOT NULL AUTO_INCREMENT,
  `id_materi` int(11) NOT NULL,
  `id_pertanyaan` int(11) NOT NULL,
  `id_siswa` int(11) NOT NULL,
  `jawaban` varchar(5) NOT NULL,
  `is_benar` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_jawaban`),
  UNIQUE KEY `uq_lms_vid_ans` (`id_pertanyaan`,`id_siswa`),
  KEY `idx_lms_vj_materi_siswa` (`id_materi`,`id_siswa`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `lms_video_pertanyaan`
CREATE TABLE IF NOT EXISTS `lms_video_pertanyaan` (
  `id_pertanyaan` int(11) NOT NULL AUTO_INCREMENT,
  `id_materi` int(11) NOT NULL,
  `waktu_detik` int(11) NOT NULL DEFAULT 0,
  `pertanyaan` text NOT NULL,
  `opsi_a` varchar(255) NOT NULL DEFAULT '',
  `opsi_b` varchar(255) NOT NULL DEFAULT '',
  `opsi_c` varchar(255) DEFAULT NULL,
  `opsi_d` varchar(255) DEFAULT NULL,
  `jawaban_benar` enum('A','B','C','D') NOT NULL DEFAULT 'A',
  `pembahasan` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_pertanyaan`),
  KEY `idx_lms_vp_materi` (`id_materi`,`waktu_detik`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `log_login`
CREATE TABLE IF NOT EXISTS `log_login` (
  `id_log` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(100) NOT NULL,
  `status` enum('sukses','gagal') NOT NULL,
  `ip_address` varchar(45) NOT NULL,
  `user_agent` text DEFAULT NULL,
  `waktu` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_log`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `lsp_asesmen_detail`
CREATE TABLE IF NOT EXISTS `lsp_asesmen_detail` (
  `id_detail` int(11) NOT NULL AUTO_INCREMENT,
  `id_skema` int(11) NOT NULL,
  `id_unit` int(11) NOT NULL,
  `id_siswa` int(11) NOT NULL,
  `status` enum('K','BK') NOT NULL DEFAULT 'K',
  `nilai` decimal(5,2) DEFAULT NULL,
  `catatan` varchar(255) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_detail`),
  UNIQUE KEY `uq_lsp_asesmen` (`id_skema`,`id_unit`,`id_siswa`),
  KEY `idx_lsp_asesmen_siswa` (`id_siswa`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `lsp_skema`
CREATE TABLE IF NOT EXISTS `lsp_skema` (
  `id_skema` int(11) NOT NULL AUTO_INCREMENT,
  `id_jurusan` int(11) NOT NULL,
  `tahun_pelajaran` varchar(20) NOT NULL DEFAULT '',
  `kode_skema` varchar(80) NOT NULL,
  `nama_skema` varchar(255) NOT NULL,
  `tuk` varchar(180) DEFAULT NULL,
  `tanggal_uji` date DEFAULT NULL,
  `asesor_nama` varchar(150) DEFAULT NULL,
  `asesor_met` varchar(80) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_skema`),
  KEY `idx_lsp_skema_jur` (`id_jurusan`,`tahun_pelajaran`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `lsp_unit_kompetensi`
CREATE TABLE IF NOT EXISTS `lsp_unit_kompetensi` (
  `id_unit` int(11) NOT NULL AUTO_INCREMENT,
  `id_skema` int(11) NOT NULL,
  `kode_unit` varchar(80) NOT NULL,
  `judul_unit` varchar(255) NOT NULL,
  `urutan` int(11) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id_unit`),
  KEY `idx_lsp_unit_skema` (`id_skema`,`urutan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `mapel`
CREATE TABLE IF NOT EXISTS `mapel` (
  `id_mapel` int(11) NOT NULL AUTO_INCREMENT,
  `nama_mapel` varchar(100) NOT NULL,
  `kategori` enum('umum','jurusan','pilihan') NOT NULL DEFAULT 'umum',
  `id_jurusand` int(11) DEFAULT NULL,
  `id_jurusan` int(11) DEFAULT NULL,
  `urutan` int(11) DEFAULT 0,
  PRIMARY KEY (`id_mapel`),
  KEY `idx_kategori` (`kategori`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `mapel_capaian_kompetensi`
CREATE TABLE IF NOT EXISTS `mapel_capaian_kompetensi` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_mapel` int(11) NOT NULL,
  `tingkat_kelas` varchar(3) NOT NULL DEFAULT 'X',
  `semester_tipe` varchar(10) NOT NULL DEFAULT 'ganjil',
  `semester_aktual` int(11) NOT NULL DEFAULT 1,
  `kategori` enum('mencapai','perlu_peningkatan') NOT NULL DEFAULT 'mencapai',
  `urutan` int(11) NOT NULL DEFAULT 0,
  `keterangan` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_capaian` (`id_mapel`,`kategori`,`urutan`),
  CONSTRAINT `fk_capaian_mapel` FOREIGN KEY (`id_mapel`) REFERENCES `mapel` (`id_mapel`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `mapel_items`
CREATE TABLE IF NOT EXISTS `mapel_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_mapel` int(11) NOT NULL,
  `items_json` text NOT NULL,
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_mapel` (`id_mapel`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `mapel_tingkat_jurusan`
CREATE TABLE IF NOT EXISTS `mapel_tingkat_jurusan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_mapel` int(11) NOT NULL,
  `id_jurusan` int(11) DEFAULT NULL,
  `tingkat` varchar(10) NOT NULL,
  `group_key` varchar(50) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `urutan` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_mapel_tingkat_jurusan` (`id_mapel`,`group_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `ml_ews_models`
CREATE TABLE IF NOT EXISTS `ml_ews_models` (
  `id_model` int(11) NOT NULL AUTO_INCREMENT,
  `model_key` varchar(64) NOT NULL DEFAULT 'ews_logreg_v1',
  `algorithm` varchar(120) NOT NULL,
  `features_json` text NOT NULL,
  `weights_json` text NOT NULL,
  `bias` double NOT NULL DEFAULT 0,
  `scaler_json` text NOT NULL,
  `metrics_json` text NOT NULL,
  `sample_total` int(11) NOT NULL DEFAULT 0,
  `sample_pos` int(11) NOT NULL DEFAULT 0,
  `sample_neg` int(11) NOT NULL DEFAULT 0,
  `trained_by` varchar(120) NOT NULL DEFAULT 'Sistem',
  `trained_at` datetime NOT NULL DEFAULT current_timestamp(),
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id_model`),
  KEY `idx_active_key` (`model_key`,`is_active`,`id_model`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `monitoring_kbm`
CREATE TABLE IF NOT EXISTS `monitoring_kbm` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_guru` int(11) NOT NULL,
  `ruangan` varchar(255) NOT NULL,
  `id_pelajaran` int(11) NOT NULL,
  `status` enum('Hadir','Tidak Hadir','Tugas','Terlambat') NOT NULL,
  `nama_tugas` varchar(255) DEFAULT NULL,
  `tanggal` date NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `id_guru` (`id_guru`),
  KEY `id_pelajaran` (`id_pelajaran`),
  CONSTRAINT `monitoring_kbm_ibfk_1` FOREIGN KEY (`id_guru`) REFERENCES `guru` (`id_guru`),
  CONSTRAINT `monitoring_kbm_ibfk_2` FOREIGN KEY (`id_pelajaran`) REFERENCES `tb_pelajaran` (`id_pelajaran`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `nilai_harian`
CREATE TABLE IF NOT EXISTS `nilai_harian` (
  `id_nilai` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` int(11) NOT NULL,
  `id_mapel` int(11) NOT NULL,
  `id_guru` int(11) NOT NULL,
  `tanggal` date NOT NULL,
  `jenis_nilai` varchar(50) NOT NULL COMMENT 'e.g., Tugas, Ulangan, Praktik',
  `keterangan` varchar(255) DEFAULT NULL COMMENT 'e.g., Bab 1, Tugas Kelompok',
  `nilai` decimal(5,2) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_nilai`),
  UNIQUE KEY `unique_entry` (`id_siswa`,`id_mapel`,`tanggal`,`jenis_nilai`,`keterangan`(191)),
  KEY `fk_siswa_harian` (`id_siswa`),
  KEY `fk_mapel_harian` (`id_mapel`),
  KEY `fk_guru_harian` (`id_guru`),
  CONSTRAINT `fk_guru_harian` FOREIGN KEY (`id_guru`) REFERENCES `guru` (`id_guru`) ON DELETE CASCADE,
  CONSTRAINT `fk_mapel_harian` FOREIGN KEY (`id_mapel`) REFERENCES `mapel` (`id_mapel`) ON DELETE CASCADE,
  CONSTRAINT `fk_siswa_harian` FOREIGN KEY (`id_siswa`) REFERENCES `tb_siswa` (`id_siswa`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `observasi_asesor_mapping`
CREATE TABLE IF NOT EXISTS `observasi_asesor_mapping` (
  `id_mapping` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `id_asesor` int(10) unsigned NOT NULL,
  `id_asesi` int(10) unsigned NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_mapping`),
  UNIQUE KEY `uk_asesor_asesi` (`id_asesor`,`id_asesi`),
  KEY `idx_asesor` (`id_asesor`),
  KEY `idx_asesi` (`id_asesi`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `observasi_pbm`
CREATE TABLE IF NOT EXISTS `observasi_pbm` (
  `id_observasi` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `sekolah` varchar(150) NOT NULL DEFAULT '',
  `tahun_pelajaran` varchar(20) NOT NULL DEFAULT '',
  `tanggal_observasi` varchar(100) NOT NULL DEFAULT '',
  `tanggal_sort` date DEFAULT NULL,
  `nama_guru` varchar(150) NOT NULL DEFAULT '',
  `nip_guru` varchar(50) NOT NULL DEFAULT '',
  `kelas_fase_semester` varchar(100) NOT NULL DEFAULT '',
  `mapel` varchar(150) NOT NULL DEFAULT '',
  `supervisor` varchar(150) NOT NULL DEFAULT '',
  `nip_supervisor` varchar(50) NOT NULL DEFAULT '',
  `kepsek` varchar(150) NOT NULL DEFAULT '',
  `nip_kepsek` varchar(50) NOT NULL DEFAULT '',
  `sp_perencanaan` smallint(5) unsigned NOT NULL DEFAULT 0,
  `nilai_perencanaan` decimal(5,2) NOT NULL DEFAULT 0.00,
  `sp_proses` smallint(5) unsigned NOT NULL DEFAULT 0,
  `nilai_proses` decimal(5,2) NOT NULL DEFAULT 0.00,
  `sp_penilaian` smallint(5) unsigned NOT NULL DEFAULT 0,
  `nilai_penilaian` decimal(5,2) NOT NULL DEFAULT 0.00,
  `nilai_rata` decimal(5,2) NOT NULL DEFAULT 0.00,
  `predikat` varchar(2) NOT NULL DEFAULT '',
  `catatan_umum` text DEFAULT NULL,
  `tindak_lanjut` text DEFAULT NULL,
  `jenis` enum('observasi','self_assessment') NOT NULL DEFAULT 'observasi',
  `id_guru` int(10) unsigned DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_observasi`),
  KEY `idx_tp` (`tahun_pelajaran`),
  KEY `idx_guru` (`nip_guru`),
  KEY `idx_tanggal` (`tanggal_sort`),
  KEY `idx_jenis` (`jenis`),
  KEY `idx_id_guru` (`id_guru`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `observasi_pbm_detail`
CREATE TABLE IF NOT EXISTS `observasi_pbm_detail` (
  `id_detail` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `id_observasi` int(10) unsigned NOT NULL,
  `domain` enum('perencanaan','proses','penilaian','pm') NOT NULL,
  `no_butir` tinyint(3) unsigned NOT NULL,
  `skor` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `bukti` text DEFAULT NULL,
  `catatan` text DEFAULT NULL,
  PRIMARY KEY (`id_detail`),
  UNIQUE KEY `uk_observasi_butir` (`id_observasi`,`domain`,`no_butir`),
  CONSTRAINT `fk_obs_detail_header` FOREIGN KEY (`id_observasi`) REFERENCES `observasi_pbm` (`id_observasi`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `paket_soal`
CREATE TABLE IF NOT EXISTS `paket_soal` (
  `id_paket` int(11) NOT NULL AUTO_INCREMENT,
  `id_mapel` int(11) NOT NULL,
  `id_guru` int(11) NOT NULL,
  `nama_paket` varchar(200) NOT NULL,
  `deskripsi` text DEFAULT NULL,
  `semester` tinyint(4) DEFAULT 1,
  `status` enum('draft','aktif') DEFAULT 'draft',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_paket`),
  KEY `id_mapel` (`id_mapel`),
  KEY `id_guru` (`id_guru`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `peminjaman`
CREATE TABLE IF NOT EXISTS `peminjaman` (
  `id_pinjam` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` int(11) DEFAULT NULL,
  `id_pustakawan` int(11) DEFAULT NULL,
  `tanggal_pinjam` date DEFAULT NULL,
  `tanggal_kembali` date DEFAULT NULL,
  `status` enum('dipinjam','dikembalikan') DEFAULT NULL,
  `id_buku` int(11) DEFAULT NULL,
  PRIMARY KEY (`id_pinjam`),
  KEY `fk_peminjaman_buku` (`id_buku`),
  CONSTRAINT `fk_peminjaman_buku` FOREIGN KEY (`id_buku`) REFERENCES `buku` (`id_buku`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `perpus_flipbook`
CREATE TABLE IF NOT EXISTS `perpus_flipbook` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `judul` varchar(255) NOT NULL,
  `kategori` varchar(100) NOT NULL DEFAULT 'Modul Ajar',
  `pengarang` varchar(150) DEFAULT NULL,
  `deskripsi` text DEFAULT NULL,
  `file_pdf` varchar(255) NOT NULL,
  `cover` varchar(255) DEFAULT NULL,
  `jumlah_halaman` int(11) NOT NULL DEFAULT 0,
  `allow_download` tinyint(1) NOT NULL DEFAULT 0,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `catatan_moderasi` varchar(255) DEFAULT NULL,
  `created_by_role` enum('guru','pustakawan','admin') NOT NULL DEFAULT 'guru',
  `created_by_id` int(11) DEFAULT NULL,
  `created_by_name` varchar(150) NOT NULL,
  `approved_by` varchar(150) DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `views` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_fb_status` (`status`),
  KEY `idx_fb_creator` (`created_by_role`,`created_by_id`),
  KEY `idx_fb_kategori` (`kategori`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `perusahaan`
CREATE TABLE IF NOT EXISTS `perusahaan` (
  `id_perusahaan` int(11) NOT NULL AUTO_INCREMENT,
  `nama_perusahaan` varchar(200) NOT NULL,
  `alamat` varchar(255) NOT NULL,
  `pembimbing_industri` varchar(150) NOT NULL,
  PRIMARY KEY (`id_perusahaan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `piket_hidden_siswa`
CREATE TABLE IF NOT EXISTS `piket_hidden_siswa` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` int(11) NOT NULL,
  `hidden_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `id_siswa` (`id_siswa`),
  CONSTRAINT `piket_hidden_siswa_ibfk_1` FOREIGN KEY (`id_siswa`) REFERENCES `tb_siswa` (`id_siswa`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `pjj_tugas`
CREATE TABLE IF NOT EXISTS `pjj_tugas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` varchar(50) NOT NULL,
  `id_mapel` varchar(50) NOT NULL,
  `id_guru` varchar(50) NOT NULL,
  `tanggal_pengerjaan` datetime NOT NULL,
  `foto_mengerjakan` varchar(255) DEFAULT NULL,
  `file_tugas` varchar(255) DEFAULT NULL,
  `created_by` varchar(50) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `pkl_absensi`
CREATE TABLE IF NOT EXISTS `pkl_absensi` (
  `id_absen` int(11) NOT NULL AUTO_INCREMENT,
  `id_pkl` int(11) NOT NULL DEFAULT 0,
  `id_siswa` int(11) NOT NULL,
  `tanggal` date NOT NULL,
  `waktu_absen` datetime NOT NULL,
  `status` enum('hadir','izin','sakit') NOT NULL DEFAULT 'hadir',
  `foto_selfie` varchar(255) DEFAULT NULL,
  `keterangan` text DEFAULT NULL,
  `lokasi` varchar(180) DEFAULT NULL,
  `catatan_pembimbing` text DEFAULT NULL,
  `status_validasi` enum('menunggu','disetujui','ditolak') NOT NULL DEFAULT 'menunggu',
  `validated_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_absen`),
  UNIQUE KEY `uq_pkl_absen_siswa_tgl` (`id_siswa`,`tanggal`),
  KEY `idx_pkl_absen_pkl` (`id_pkl`),
  KEY `idx_pkl_absen_tgl` (`tanggal`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `pkl_jurnal`
CREATE TABLE IF NOT EXISTS `pkl_jurnal` (
  `id_jurnal` int(11) NOT NULL AUTO_INCREMENT,
  `id_pkl` int(11) NOT NULL DEFAULT 0,
  `id_siswa` int(11) NOT NULL,
  `tanggal` date NOT NULL,
  `judul_kegiatan` varchar(180) DEFAULT NULL,
  `kegiatan_harian` text NOT NULL,
  `foto_kegiatan` varchar(255) DEFAULT NULL,
  `catatan_pembimbing` text DEFAULT NULL,
  `status_validasi` enum('menunggu','disetujui','revisi') NOT NULL DEFAULT 'menunggu',
  `validated_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_jurnal`),
  KEY `idx_pkl_jurnal_siswa_tgl` (`id_siswa`,`tanggal`),
  KEY `idx_pkl_jurnal_pkl` (`id_pkl`),
  KEY `idx_pkl_jurnal_tgl` (`tanggal`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `pkl_laporan`
CREATE TABLE IF NOT EXISTS `pkl_laporan` (
  `id_laporan` int(11) NOT NULL AUTO_INCREMENT,
  `id_pkl` int(11) NOT NULL DEFAULT 0,
  `id_siswa` int(11) NOT NULL,
  `judul_laporan` varchar(200) NOT NULL,
  `keterangan` text DEFAULT NULL,
  `file_path` varchar(255) NOT NULL,
  `file_name` varchar(255) NOT NULL,
  `file_size` int(11) NOT NULL DEFAULT 0,
  `file_ext` varchar(20) NOT NULL DEFAULT '',
  `catatan_pembimbing` text DEFAULT NULL,
  `status_validasi` enum('menunggu','disetujui','revisi') NOT NULL DEFAULT 'menunggu',
  `validated_at` datetime DEFAULT NULL,
  `plagiarisme_skor` decimal(5,2) DEFAULT NULL,
  `plagiarisme_checked_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_laporan`),
  KEY `idx_pkl_laporan_siswa` (`id_siswa`),
  KEY `idx_pkl_laporan_pkl` (`id_pkl`),
  KEY `idx_pkl_laporan_status` (`status_validasi`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `pkl_nilai_capaian`
CREATE TABLE IF NOT EXISTS `pkl_nilai_capaian` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_pkl` int(11) NOT NULL,
  `id_capaian` int(11) NOT NULL,
  `deskripsi` text NOT NULL,
  `nilai` decimal(5,2) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pkl_capaian` (`id_pkl`,`id_capaian`),
  KEY `idx_pkl_nilai_pkl` (`id_pkl`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `pkl_template_laporan`
CREATE TABLE IF NOT EXISTS `pkl_template_laporan` (
  `id_template` int(11) NOT NULL AUTO_INCREMENT,
  `nama_template` varchar(200) NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `file_name` varchar(255) NOT NULL,
  `file_size` int(11) NOT NULL DEFAULT 0,
  `file_ext` varchar(20) NOT NULL DEFAULT '',
  `bagian_wajib` text DEFAULT NULL,
  `keterangan` text DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `uploaded_by` varchar(120) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_template`),
  KEY `idx_pkl_tpl_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `poin`
CREATE TABLE IF NOT EXISTS `poin` (
  `id_poin` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` int(11) NOT NULL,
  `keterangan` text NOT NULL,
  `poin` int(11) NOT NULL,
  `tanggal` date DEFAULT curdate(),
  PRIMARY KEY (`id_poin`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `pra_kamus_mapping`
CREATE TABLE IF NOT EXISTS `pra_kamus_mapping` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kata_kunci` varchar(180) NOT NULL,
  `ref_kegiatan_id` int(11) DEFAULT NULL,
  `ref_rekening_id` int(11) DEFAULT NULL,
  `sumber_dana` varchar(60) NOT NULL DEFAULT 'BOSP Reguler',
  `catatan_aturan` varchar(255) DEFAULT NULL,
  `dipakai_count` int(11) NOT NULL DEFAULT 1,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_pra_kamus_kw` (`kata_kunci`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `pra_ref_kegiatan`
CREATE TABLE IF NOT EXISTS `pra_ref_kegiatan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tahun_id` int(11) NOT NULL,
  `sumber_dana` varchar(60) NOT NULL DEFAULT 'BOSP Reguler',
  `kode` varchar(40) NOT NULL,
  `nama_kegiatan` varchar(220) NOT NULL,
  `kategori` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_pra_rk_tahun` (`tahun_id`,`sumber_dana`),
  KEY `idx_pra_rk_kode` (`kode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `pra_ref_rekening`
CREATE TABLE IF NOT EXISTS `pra_ref_rekening` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tahun_id` int(11) NOT NULL,
  `sumber_dana` varchar(60) NOT NULL DEFAULT 'BOSP Reguler',
  `kode` varchar(50) NOT NULL,
  `nama_rekening` varchar(220) NOT NULL,
  `jenis_belanja` enum('BARANG_JASA','MODAL') NOT NULL DEFAULT 'BARANG_JASA',
  PRIMARY KEY (`id`),
  KEY `idx_pra_rr_tahun` (`tahun_id`,`jenis_belanja`),
  KEY `idx_pra_rr_kode` (`kode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `pra_tahun_anggaran`
CREATE TABLE IF NOT EXISTS `pra_tahun_anggaran` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tahun` smallint(6) NOT NULL,
  `pagu_bosp_reguler` bigint(20) NOT NULL DEFAULT 0,
  `pagu_bopd` bigint(20) NOT NULL DEFAULT 0,
  `pagu_lainnya` bigint(20) NOT NULL DEFAULT 0,
  `status_aktif` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_pra_tahun` (`tahun`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `pra_usulan_header`
CREATE TABLE IF NOT EXISTS `pra_usulan_header` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tahun_id` int(11) NOT NULL,
  `bidang` varchar(60) NOT NULL,
  `judul_kegiatan` varchar(220) NOT NULL,
  `akar_masalah_pbd` varchar(220) DEFAULT NULL,
  `jenis_kebutuhan` varchar(80) NOT NULL DEFAULT 'Habis Pakai/ATK',
  `target_bulan` varchar(100) DEFAULT NULL,
  `status` enum('draft','menunggu_mapping','perlu_revisi','menunggu_persetujuan','siap_input_arkas','ditunda') NOT NULL DEFAULT 'menunggu_mapping',
  `catatan_operator` text DEFAULT NULL,
  `catatan_approver` text DEFAULT NULL,
  `created_by` varchar(120) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_pra_uh_tahun_bidang` (`tahun_id`,`bidang`),
  KEY `idx_pra_uh_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `pra_usulan_item`
CREATE TABLE IF NOT EXISTS `pra_usulan_item` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `header_id` int(11) NOT NULL,
  `nama_item` varchar(200) NOT NULL,
  `spesifikasi` varchar(220) DEFAULT NULL,
  `volume` decimal(10,2) NOT NULL DEFAULT 1.00,
  `satuan` varchar(40) NOT NULL DEFAULT 'Unit',
  `harga_satuan` bigint(20) NOT NULL DEFAULT 0,
  `bulan_target` tinyint(4) NOT NULL DEFAULT 1,
  `ref_kegiatan_id` int(11) DEFAULT NULL,
  `ref_rekening_id` int(11) DEFAULT NULL,
  `sumber_dana` varchar(60) NOT NULL DEFAULT 'BOSP Reguler',
  `status_mapping` enum('belum','terpetakan','revisi') NOT NULL DEFAULT 'belum',
  `catatan_item` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_pra_ui_header` (`header_id`),
  KEY `idx_pra_ui_bulan` (`bulan_target`,`sumber_dana`),
  KEY `idx_pra_ui_status` (`status_mapping`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `pustakawan`
CREATE TABLE IF NOT EXISTS `pustakawan` (
  `id_pustakawan` int(11) NOT NULL AUTO_INCREMENT,
  `nama` varchar(100) DEFAULT NULL,
  `username` varchar(100) DEFAULT NULL,
  `password` varchar(255) DEFAULT NULL,
  `foto` varchar(255) DEFAULT NULL,
  `level` enum('admin_perpus','pustakawan') DEFAULT 'pustakawan',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_pustakawan`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `sarpras_bhp`
CREATE TABLE IF NOT EXISTS `sarpras_bhp` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kode_bhp` varchar(40) NOT NULL,
  `nama_bahan` varchar(160) NOT NULL,
  `kategori` varchar(80) NOT NULL DEFAULT 'Bahan Praktik',
  `stok` int(11) NOT NULL DEFAULT 0,
  `stok_minimum` int(11) NOT NULL DEFAULT 5,
  `satuan` varchar(30) NOT NULL DEFAULT 'Pcs',
  `lokasi_simpan` varchar(120) DEFAULT NULL,
  `updated_by` varchar(100) DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_sarpras_bhp` (`kode_bhp`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `sarpras_inventaris`
CREATE TABLE IF NOT EXISTS `sarpras_inventaris` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kode_barang` varchar(60) NOT NULL,
  `nama_barang` varchar(160) NOT NULL,
  `kategori` varchar(80) NOT NULL DEFAULT 'Peralatan',
  `id_ruangan` int(11) DEFAULT NULL,
  `jumlah` int(11) NOT NULL DEFAULT 1,
  `satuan` varchar(30) NOT NULL DEFAULT 'Unit',
  `kondisi` enum('Baik','Rusak Ringan','Rusak Berat') NOT NULL DEFAULT 'Baik',
  `tahun_perolehan` smallint(6) DEFAULT NULL,
  `sumber_dana` varchar(60) NOT NULL DEFAULT 'BOS',
  `harga_satuan` bigint(20) NOT NULL DEFAULT 0,
  `merk_spesifikasi` varchar(200) DEFAULT NULL,
  `status_aset` enum('Aktif','Dihapuskan') NOT NULL DEFAULT 'Aktif',
  `keterangan` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_sarpras_kode_brg` (`kode_barang`),
  KEY `idx_sarpras_inv_ruang` (`id_ruangan`),
  KEY `idx_sarpras_inv_kondisi` (`kondisi`,`status_aset`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `sarpras_kerusakan`
CREATE TABLE IF NOT EXISTS `sarpras_kerusakan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kode_tiket` varchar(40) NOT NULL,
  `id_inventaris` int(11) DEFAULT NULL,
  `id_ruangan` int(11) DEFAULT NULL,
  `nama_lokasi` varchar(150) NOT NULL DEFAULT '',
  `nama_barang_manual` varchar(160) NOT NULL DEFAULT '',
  `deskripsi` text NOT NULL,
  `prioritas` enum('Rendah','Sedang','Tinggi','Darurat') NOT NULL DEFAULT 'Sedang',
  `foto_bukti` varchar(255) DEFAULT NULL,
  `pelapor_id_guru` int(11) DEFAULT NULL,
  `pelapor_nama` varchar(120) NOT NULL DEFAULT '',
  `pelapor_role` varchar(40) NOT NULL DEFAULT 'guru',
  `status` enum('dilaporkan','dicek','perbaikan','selesai') NOT NULL DEFAULT 'dilaporkan',
  `catatan_sarpras` text DEFAULT NULL,
  `teknisi` varchar(120) DEFAULT NULL,
  `biaya_perbaikan` bigint(20) NOT NULL DEFAULT 0,
  `tanggal_lapor` date NOT NULL,
  `tanggal_selesai` date DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_sarpras_rusak_status` (`status`,`tanggal_lapor`),
  KEY `idx_sarpras_rusak_guru` (`pelapor_id_guru`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `sarpras_mutasi`
CREATE TABLE IF NOT EXISTS `sarpras_mutasi` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_inventaris` int(11) NOT NULL,
  `jenis` enum('mutasi','penghapusan') NOT NULL DEFAULT 'mutasi',
  `id_ruang_asal` int(11) DEFAULT NULL,
  `id_ruang_tujuan` int(11) DEFAULT NULL,
  `jumlah` int(11) NOT NULL DEFAULT 1,
  `alasan` text DEFAULT NULL,
  `nomor_ba` varchar(80) DEFAULT NULL,
  `tanggal` date NOT NULL,
  `petugas` varchar(120) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_sarpras_mutasi_inv` (`id_inventaris`),
  KEY `idx_sarpras_mutasi_tgl` (`tanggal`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `sarpras_peminjaman`
CREATE TABLE IF NOT EXISTS `sarpras_peminjaman` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_inventaris` int(11) DEFAULT NULL,
  `id_ruangan` int(11) DEFAULT NULL,
  `nama_item` varchar(160) NOT NULL,
  `jumlah` int(11) NOT NULL DEFAULT 1,
  `peminjam_nama` varchar(120) NOT NULL,
  `peminjam_unit` varchar(100) DEFAULT NULL,
  `tanggal_pinjam` date NOT NULL,
  `batas_kembali` date NOT NULL,
  `tanggal_kembali` date DEFAULT NULL,
  `status` enum('dipinjam','dikembalikan') NOT NULL DEFAULT 'dipinjam',
  `keterangan` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_sarpras_pinjam_status` (`status`,`batas_kembali`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `sarpras_pengadaan`
CREATE TABLE IF NOT EXISTS `sarpras_pengadaan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `judul_usulan` varchar(200) NOT NULL,
  `kategori` enum('Aset','BHP','Perbaikan') NOT NULL DEFAULT 'Aset',
  `unit_pengaju` varchar(120) NOT NULL DEFAULT '',
  `jumlah` int(11) NOT NULL DEFAULT 1,
  `satuan` varchar(30) NOT NULL DEFAULT 'Unit',
  `estimasi_biaya` bigint(20) NOT NULL DEFAULT 0,
  `sumber_dana_rencana` varchar(60) DEFAULT 'BOS',
  `urgensi` enum('Normal','Penting','Mendesak') NOT NULL DEFAULT 'Normal',
  `alasan` text DEFAULT NULL,
  `status` enum('diajukan','disetujui','terealisasi','ditolak') NOT NULL DEFAULT 'diajukan',
  `catatan_sarpras` text DEFAULT NULL,
  `tanggal_usulan` date NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_sarpras_pengadaan_st` (`status`,`tanggal_usulan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `sarpras_ruangan`
CREATE TABLE IF NOT EXISTS `sarpras_ruangan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kode_ruang` varchar(40) NOT NULL,
  `nama_ruang` varchar(120) NOT NULL,
  `kategori` enum('Kelas','Bengkel','Laboratorium','Kantor','Umum') NOT NULL DEFAULT 'Kelas',
  `jurusan` varchar(80) DEFAULT NULL,
  `kapasitas` int(11) DEFAULT 36,
  `penanggung_jawab` varchar(120) DEFAULT NULL,
  `kondisi` enum('Baik','Rusak Ringan','Rusak Berat') NOT NULL DEFAULT 'Baik',
  `keterangan` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_sarpras_kode_ruang` (`kode_ruang`),
  KEY `idx_sarpras_ruang_kat` (`kategori`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `satgas_anggota`
CREATE TABLE IF NOT EXISTS `satgas_anggota` (
  `id_satgas` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` int(11) NOT NULL,
  `jabatan` varchar(80) NOT NULL DEFAULT 'Anggota Satgas',
  `regu` varchar(60) DEFAULT NULL,
  `status` enum('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  `diangkat_oleh` varchar(120) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_satgas`),
  UNIQUE KEY `uq_satgas_siswa` (`id_siswa`),
  KEY `idx_satgas_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `satgas_pelanggaran`
CREATE TABLE IF NOT EXISTS `satgas_pelanggaran` (
  `id_log` int(11) NOT NULL AUTO_INCREMENT,
  `id_poin` int(11) DEFAULT NULL,
  `id_siswa_pelanggar` int(11) NOT NULL,
  `id_siswa_satgas` int(11) NOT NULL DEFAULT 0,
  `nama_pencatat` varchar(120) DEFAULT NULL,
  `keterangan` varchar(255) NOT NULL,
  `poin` int(11) NOT NULL DEFAULT 0,
  `tanggal` date NOT NULL,
  `waktu` time DEFAULT NULL,
  `lokasi` varchar(150) DEFAULT NULL,
  `catatan_kejadian` text DEFAULT NULL,
  `foto_bukti` varchar(255) DEFAULT NULL,
  `status_verifikasi` enum('tercatat','terverifikasi','dibatalkan') NOT NULL DEFAULT 'tercatat',
  `verifikasi_oleh` varchar(120) DEFAULT NULL,
  `verifikasi_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_log`),
  KEY `idx_sp_pelanggar` (`id_siswa_pelanggar`),
  KEY `idx_sp_satgas` (`id_siswa_satgas`),
  KEY `idx_sp_tanggal` (`tanggal`),
  KEY `idx_sp_poin` (`id_poin`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `setting_kelulusan`
CREATE TABLE IF NOT EXISTS `setting_kelulusan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tahun_ajaran` varchar(20) DEFAULT NULL,
  `nama_kepsek` varchar(100) DEFAULT NULL,
  `nip_kepsek` varchar(50) DEFAULT NULL,
  `tanggal_pengumuman` date DEFAULT NULL,
  `status_publish` int(11) DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `tahun_ajaran` (`tahun_ajaran`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `siswa_ekstrakurikuler`
CREATE TABLE IF NOT EXISTS `siswa_ekstrakurikuler` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` int(11) NOT NULL,
  `id_ekstrakurikuler` int(11) NOT NULL,
  `tahun_pelajaran` varchar(10) NOT NULL,
  `semester` int(1) NOT NULL,
  `nilai` varchar(25) NOT NULL COMMENT 'Contoh: Sangat Baik, Baik, Cukup',
  `deskripsi` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_siswa_ekskul_semester` (`id_siswa`,`id_ekstrakurikuler`,`tahun_pelajaran`,`semester`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `siswa_kokurikuler`
CREATE TABLE IF NOT EXISTS `siswa_kokurikuler` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` int(11) NOT NULL,
  `id_kokurikuler` int(11) NOT NULL,
  `tahun_pelajaran` varchar(30) NOT NULL,
  `semester` tinyint(2) NOT NULL DEFAULT 1,
  `keterangan` text DEFAULT NULL,
  `id_guru` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_siswa_koku` (`id_siswa`,`id_kokurikuler`,`tahun_pelajaran`,`semester`),
  KEY `idx_koku_siswa_periode` (`id_siswa`,`tahun_pelajaran`,`semester`),
  KEY `idx_koku_master` (`id_kokurikuler`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `soal`
CREATE TABLE IF NOT EXISTS `soal` (
  `id_soal` int(11) NOT NULL AUTO_INCREMENT,
  `id_paket` int(11) NOT NULL,
  `nomor` int(11) NOT NULL,
  `tipe_soal` enum('multichoice','truefalse','essay') DEFAULT 'multichoice',
  `pertanyaan` longtext NOT NULL,
  `gambar` varchar(255) DEFAULT NULL,
  `opsi_a` text DEFAULT NULL,
  `gambar_a` varchar(255) NOT NULL DEFAULT '',
  `opsi_b` text DEFAULT NULL,
  `gambar_b` varchar(255) NOT NULL DEFAULT '',
  `opsi_c` text DEFAULT NULL,
  `gambar_c` varchar(255) NOT NULL DEFAULT '',
  `opsi_d` text DEFAULT NULL,
  `gambar_d` varchar(255) NOT NULL DEFAULT '',
  `opsi_e` text DEFAULT NULL,
  `gambar_e` varchar(255) NOT NULL DEFAULT '',
  `jawaban` varchar(10) DEFAULT NULL,
  `skor` decimal(5,2) DEFAULT 1.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_soal`),
  KEY `id_paket` (`id_paket`),
  KEY `nomor` (`nomor`),
  CONSTRAINT `fk_soal_paket` FOREIGN KEY (`id_paket`) REFERENCES `paket_soal` (`id_paket`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_admin`
CREATE TABLE IF NOT EXISTS `tb_admin` (
  `id_admin` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL,
  `nama_admin` varchar(255) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `level` varchar(20) NOT NULL DEFAULT 'admin',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_admin`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_bobot_nilai`
CREATE TABLE IF NOT EXISTS `tb_bobot_nilai` (
  `id_bobot` int(11) NOT NULL AUTO_INCREMENT,
  `tahun_pelajaran` varchar(20) NOT NULL,
  `bobot_reguler` decimal(5,2) NOT NULL DEFAULT 0.70 COMMENT 'Bobot rata-rata semester 1-6',
  `bobot_us` decimal(5,2) NOT NULL DEFAULT 0.30 COMMENT 'Bobot nilai US',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_bobot`),
  UNIQUE KEY `tahun_pelajaran` (`tahun_pelajaran`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_ekstrakurikuler`
CREATE TABLE IF NOT EXISTS `tb_ekstrakurikuler` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama_ekstra` varchar(100) NOT NULL,
  `pembina` varchar(100) DEFAULT NULL,
  `jadwal` varchar(255) DEFAULT NULL,
  `deskripsi` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nama_ekstra` (`nama_ekstra`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_exam_node_config`
CREATE TABLE IF NOT EXISTS `tb_exam_node_config` (
  `id` tinyint(4) NOT NULL DEFAULT 1,
  `node_role` enum('master','worker') NOT NULL DEFAULT 'master',
  `hybrid_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `vps_url` varchar(255) NOT NULL DEFAULT '',
  `api_secret` varchar(128) NOT NULL DEFAULT '',
  `redirect_mode` enum('synced','all') NOT NULL DEFAULT 'synced',
  `allowed_ips` text DEFAULT NULL,
  `updated_by` varchar(100) NOT NULL DEFAULT '',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_exam_node_sync`
CREATE TABLE IF NOT EXISTS `tb_exam_node_sync` (
  `id_quiz` int(11) NOT NULL,
  `share_token` varchar(60) NOT NULL DEFAULT '',
  `last_pushed_at` datetime DEFAULT NULL,
  `last_pulled_at` datetime DEFAULT NULL,
  `pushed_soal_count` int(11) NOT NULL DEFAULT 0,
  `pushed_siswa_count` int(11) NOT NULL DEFAULT 0,
  `pulled_hasil_count` int(11) NOT NULL DEFAULT 0,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_quiz`),
  KEY `idx_sync_token` (`share_token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_forum_chat`
CREATE TABLE IF NOT EXISTS `tb_forum_chat` (
  `id_chat` int(11) NOT NULL AUTO_INCREMENT,
  `nis` varchar(20) NOT NULL,
  `nama_siswa` varchar(100) NOT NULL,
  `nama_kelas` varchar(50) NOT NULL,
  `pesan` text NOT NULL,
  `waktu_kirim` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_chat`),
  KEY `nis_index` (`nis`),
  KEY `waktu_index` (`waktu_kirim`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_forum_pesan`
CREATE TABLE IF NOT EXISTS `tb_forum_pesan` (
  `id_pesan` int(11) NOT NULL AUTO_INCREMENT,
  `id_topik` int(11) NOT NULL,
  `nis` varchar(20) NOT NULL,
  `nama_siswa` varchar(100) NOT NULL,
  `nama_kelas` varchar(50) NOT NULL,
  `pesan` text NOT NULL,
  `waktu_kirim` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_pesan`),
  KEY `id_topik` (`id_topik`),
  CONSTRAINT `tb_forum_pesan_ibfk_1` FOREIGN KEY (`id_topik`) REFERENCES `tb_forum_topik` (`id_topik`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_forum_topik`
CREATE TABLE IF NOT EXISTS `tb_forum_topik` (
  `id_topik` int(11) NOT NULL AUTO_INCREMENT,
  `nama_topik` varchar(100) NOT NULL,
  `deskripsi` text DEFAULT NULL,
  `nis_pembuat` varchar(20) NOT NULL,
  `waktu_buat` timestamp NOT NULL DEFAULT current_timestamp(),
  `jumlah_pesan` int(11) DEFAULT 0,
  `status` enum('aktif','arsip') DEFAULT 'aktif',
  PRIMARY KEY (`id_topik`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_hasil_tka_abm`
CREATE TABLE IF NOT EXISTS `tb_hasil_tka_abm` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `jenis` enum('TKA','ABM') NOT NULL DEFAULT 'TKA',
  `id_siswa` int(11) DEFAULT NULL,
  `id_kelas` int(11) DEFAULT NULL,
  `tahun_ajaran` varchar(20) NOT NULL DEFAULT '',
  `nama_file_asli` varchar(255) NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `file_size` int(11) NOT NULL DEFAULT 0,
  `match_method` varchar(30) NOT NULL DEFAULT 'manual',
  `uploaded_by` varchar(120) DEFAULT NULL,
  `uploaded_role` varchar(30) DEFAULT NULL,
  `download_count` int(11) NOT NULL DEFAULT 0,
  `last_viewed_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_tka_abm_jenis_siswa` (`jenis`,`id_siswa`),
  KEY `idx_tka_abm_kelas` (`id_kelas`),
  KEY `idx_tka_abm_jenis_ta` (`jenis`,`tahun_ajaran`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_jenis_nilai`
CREATE TABLE IF NOT EXISTS `tb_jenis_nilai` (
  `id_jenis` int(11) NOT NULL AUTO_INCREMENT,
  `nama_jenis` varchar(100) NOT NULL COMMENT 'Nama jenis nilai (Reguler, US, PKL, dll)',
  `table_name` varchar(100) NOT NULL COMMENT 'Nama tabel sumber nilai',
  `column_siswa` varchar(50) NOT NULL DEFAULT 'id_siswa' COMMENT 'Nama kolom id_siswa',
  `column_mapel` varchar(50) DEFAULT NULL COMMENT 'Nama kolom id_mapel/id_pelajaran',
  `column_nilai` varchar(50) NOT NULL DEFAULT 'nilai' COMMENT 'Nama kolom nilai',
  `semester_info` varchar(50) DEFAULT NULL COMMENT 'Info semester (1-6, US, PKL, dll)',
  `keterangan` text DEFAULT NULL COMMENT 'Keterangan tambahan',
  `is_active` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'Apakah aktif',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_jenis`),
  UNIQUE KEY `unique_jenis` (`nama_jenis`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_jurusan`
CREATE TABLE IF NOT EXISTS `tb_jurusan` (
  `id_jurusan` int(11) NOT NULL AUTO_INCREMENT,
  `nama_jurusan` varchar(100) NOT NULL,
  `kode_jurusan` varchar(20) NOT NULL,
  PRIMARY KEY (`id_jurusan`),
  UNIQUE KEY `kode_jurusan` (`kode_jurusan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_kajur`
CREATE TABLE IF NOT EXISTS `tb_kajur` (
  `id_kajur` int(11) NOT NULL AUTO_INCREMENT,
  `id_guru` int(11) NOT NULL,
  `tanggal_menjabat` date NOT NULL,
  `status` enum('aktif','tidak_aktif') DEFAULT 'aktif',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `id_jurusan` int(11) DEFAULT NULL,
  PRIMARY KEY (`id_kajur`),
  KEY `id_guru` (`id_guru`),
  KEY `fk_kajur_jurusan` (`id_jurusan`),
  CONSTRAINT `fk_kajur_jurusan` FOREIGN KEY (`id_jurusan`) REFERENCES `tb_jurusan` (`id_jurusan`),
  CONSTRAINT `tb_kajur_ibfk_1` FOREIGN KEY (`id_guru`) REFERENCES `guru` (`id_guru`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_kandidat`
CREATE TABLE IF NOT EXISTS `tb_kandidat` (
  `id_kandidat` int(11) NOT NULL AUTO_INCREMENT,
  `nama_kandidat` varchar(100) NOT NULL,
  `foto` varchar(255) NOT NULL,
  `kategori` enum('OSIS','MPK','SATGAS') NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_kandidat`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_kbm_daring_pengumpulan`
CREATE TABLE IF NOT EXISTS `tb_kbm_daring_pengumpulan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_tugas` int(11) NOT NULL,
  `id_siswa` int(11) NOT NULL,
  `catatan_siswa` text DEFAULT NULL,
  `file_jawaban` varchar(255) DEFAULT NULL,
  `file_nama` varchar(255) DEFAULT NULL,
  `submitted_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_kbm_tugas_siswa` (`id_tugas`,`id_siswa`),
  KEY `idx_kbm_sub_tugas` (`id_tugas`),
  KEY `idx_kbm_sub_siswa` (`id_siswa`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_kbm_daring_tugas`
CREATE TABLE IF NOT EXISTS `tb_kbm_daring_tugas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_guru` int(11) NOT NULL,
  `id_kelas` int(11) NOT NULL,
  `id_mapel` int(11) NOT NULL,
  `tanggal` date NOT NULL,
  `judul_tugas` varchar(200) NOT NULL,
  `instruksi_tugas` text NOT NULL,
  `alasan_berhalangan` varchar(150) DEFAULT NULL,
  `batas_waktu` datetime DEFAULT NULL,
  `lampiran_file` varchar(255) DEFAULT NULL,
  `lampiran_nama` varchar(255) DEFAULT NULL,
  `tautan_materi` varchar(500) DEFAULT NULL,
  `status` enum('aktif','selesai') NOT NULL DEFAULT 'aktif',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_kbm_guru_tgl` (`id_guru`,`tanggal`),
  KEY `idx_kbm_kelas_mapel` (`id_kelas`,`id_mapel`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_kelas`
CREATE TABLE IF NOT EXISTS `tb_kelas` (
  `id_kelas` int(11) NOT NULL AUTO_INCREMENT,
  `nama_kelas` varchar(50) NOT NULL,
  `id_jurusan` int(11) DEFAULT NULL,
  `id_km` int(11) DEFAULT NULL COMMENT 'Referensi ke tb_siswa.id_siswa',
  `foto_kelas` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_kelas`),
  UNIQUE KEY `nama_kelas` (`nama_kelas`),
  KEY `tb_kelas_ibfk_2` (`id_km`),
  CONSTRAINT `tb_kelas_ibfk_2` FOREIGN KEY (`id_km`) REFERENCES `tb_siswa` (`id_siswa`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_kelas_km`
CREATE TABLE IF NOT EXISTS `tb_kelas_km` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_kelas` int(11) NOT NULL,
  `id_siswa` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_km` (`id_kelas`,`id_siswa`),
  KEY `fk_km_kelas` (`id_kelas`),
  KEY `fk_km_siswa` (`id_siswa`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_kokurikuler`
CREATE TABLE IF NOT EXISTS `tb_kokurikuler` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama_kegiatan` varchar(200) NOT NULL,
  `deskripsi_default` text DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_kurikulum_setting`
CREATE TABLE IF NOT EXISTS `tb_kurikulum_setting` (
  `setting_key` varchar(80) NOT NULL,
  `setting_value` varchar(255) NOT NULL DEFAULT '0',
  `updated_by` varchar(150) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_leger_nilai`
CREATE TABLE IF NOT EXISTS `tb_leger_nilai` (
  `id_leger` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` int(11) NOT NULL,
  `id_pelajaran` int(11) NOT NULL,
  `semester` int(11) NOT NULL DEFAULT 1,
  `tahun_pelajaran` varchar(20) NOT NULL DEFAULT '2024/2025',
  `nilai` decimal(5,2) DEFAULT NULL,
  PRIMARY KEY (`id_leger`),
  UNIQUE KEY `unique_siswa_pelajaran_semester_tahun` (`id_siswa`,`id_pelajaran`,`semester`,`tahun_pelajaran`),
  KEY `id_pelajaran` (`id_pelajaran`),
  KEY `tahun_pelajaran` (`tahun_pelajaran`),
  CONSTRAINT `tb_leger_nilai_ibfk_1` FOREIGN KEY (`id_siswa`) REFERENCES `tb_siswa` (`id_siswa`) ON DELETE CASCADE,
  CONSTRAINT `tb_leger_nilai_ibfk_2` FOREIGN KEY (`id_pelajaran`) REFERENCES `mapel` (`id_mapel`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_log_perubahan_nilai`
CREATE TABLE IF NOT EXISTS `tb_log_perubahan_nilai` (
  `id_log` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` int(11) NOT NULL,
  `id_pelajaran` int(11) NOT NULL,
  `semester` tinyint(4) NOT NULL DEFAULT 1,
  `tahun_pelajaran` varchar(20) NOT NULL DEFAULT '',
  `nilai_lama` decimal(5,2) DEFAULT NULL,
  `nilai_baru` decimal(5,2) DEFAULT NULL,
  `aksi` enum('insert','update','delete') NOT NULL DEFAULT 'update',
  `diubah_oleh_id` int(11) NOT NULL DEFAULT 0,
  `diubah_oleh_nama` varchar(150) NOT NULL DEFAULT '',
  `diubah_oleh_role` varchar(40) NOT NULL DEFAULT '',
  `sumber_halaman` varchar(120) NOT NULL DEFAULT '',
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_log`),
  KEY `idx_log_created` (`created_at`),
  KEY `idx_log_siswa_mapel` (`id_siswa`,`id_pelajaran`),
  KEY `idx_log_role` (`diubah_oleh_role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_nilai_abm`
CREATE TABLE IF NOT EXISTS `tb_nilai_abm` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` int(11) NOT NULL,
  `id_kelas` int(11) DEFAULT NULL,
  `tahun_ajaran` varchar(20) NOT NULL DEFAULT '',
  `klerikal` decimal(5,2) DEFAULT NULL,
  `mekanik` decimal(5,2) DEFAULT NULL,
  `verbal` decimal(5,2) DEFAULT NULL,
  `spasial` decimal(5,2) DEFAULT NULL,
  `kuantitatif` decimal(5,2) DEFAULT NULL,
  `penggunaan_bahasa` decimal(5,2) DEFAULT NULL,
  `penalaran` decimal(5,2) DEFAULT NULL,
  `bakat_1` varchar(60) DEFAULT NULL,
  `bakat_2` varchar(60) DEFAULT NULL,
  `bakat_3` varchar(60) DEFAULT NULL,
  `tanggal_tes` varchar(60) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_abm_siswa_ta` (`id_siswa`,`tahun_ajaran`),
  KEY `idx_abm_kelas` (`id_kelas`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_nilai_guru_mapel`
CREATE TABLE IF NOT EXISTS `tb_nilai_guru_mapel` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_guru` int(11) NOT NULL,
  `id_siswa` int(11) NOT NULL,
  `id_pelajaran` int(11) NOT NULL,
  `semester` tinyint(4) NOT NULL,
  `tahun_pelajaran` varchar(20) NOT NULL,
  `nilai` int(11) NOT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_guru_nilai` (`id_guru`,`id_siswa`,`id_pelajaran`,`semester`,`tahun_pelajaran`),
  KEY `idx_siswa_mapel` (`id_siswa`,`id_pelajaran`,`semester`,`tahun_pelajaran`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_nilai_tka`
CREATE TABLE IF NOT EXISTS `tb_nilai_tka` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` int(11) DEFAULT NULL,
  `id_kelas` int(11) DEFAULT NULL,
  `tahun_ajaran` varchar(20) NOT NULL DEFAULT '',
  `no_urut` int(11) DEFAULT NULL,
  `nomor_peserta` varchar(50) NOT NULL,
  `nisn` varchar(20) NOT NULL DEFAULT '',
  `nama_peserta` varchar(150) NOT NULL DEFAULT '',
  `ttl` varchar(150) DEFAULT NULL,
  `bind_nilai` varchar(20) DEFAULT NULL,
  `bind_predikat` varchar(30) DEFAULT NULL,
  `bing_nilai` varchar(20) DEFAULT NULL,
  `bing_predikat` varchar(30) DEFAULT NULL,
  `mat_nilai` varchar(20) DEFAULT NULL,
  `mat_predikat` varchar(30) DEFAULT NULL,
  `pil1_mapel` varchar(120) DEFAULT NULL,
  `pil1_nilai` varchar(20) DEFAULT NULL,
  `pil1_predikat` varchar(30) DEFAULT NULL,
  `pil2_mapel` varchar(120) DEFAULT NULL,
  `pil2_nilai` varchar(20) DEFAULT NULL,
  `pil2_predikat` varchar(30) DEFAULT NULL,
  `match_method` varchar(30) NOT NULL DEFAULT 'unmatched',
  `sumber_file` varchar(255) DEFAULT NULL,
  `imported_by` varchar(120) DEFAULT NULL,
  `view_count` int(11) NOT NULL DEFAULT 0,
  `last_viewed_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_tka_peserta_ta` (`nomor_peserta`,`tahun_ajaran`),
  KEY `idx_tka_siswa` (`id_siswa`),
  KEY `idx_tka_kelas` (`id_kelas`),
  KEY `idx_tka_nisn` (`nisn`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_nilai_us`
CREATE TABLE IF NOT EXISTS `tb_nilai_us` (
  `id_nilai_us` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` int(11) NOT NULL,
  `id_mapel` int(11) NOT NULL DEFAULT 0,
  `tahun_pelajaran` varchar(20) NOT NULL DEFAULT '2024/2025',
  `nilai_us` decimal(5,2) DEFAULT NULL,
  `id_guru` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_nilai_us`),
  UNIQUE KEY `unique_siswa_mapel_tahun` (`id_siswa`,`id_mapel`,`tahun_pelajaran`),
  KEY `idx_siswa` (`id_siswa`),
  KEY `idx_mapel` (`id_mapel`),
  KEY `idx_tahun` (`tahun_pelajaran`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_pelajaran`
CREATE TABLE IF NOT EXISTS `tb_pelajaran` (
  `id_pelajaran` int(11) NOT NULL AUTO_INCREMENT,
  `nama_pelajaran` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_pelajaran`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_pemilihan`
CREATE TABLE IF NOT EXISTS `tb_pemilihan` (
  `id_pemilihan` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` int(11) NOT NULL,
  `osis` varchar(100) DEFAULT NULL,
  `mpk` varchar(100) DEFAULT NULL,
  `satgas` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_pemilihan`),
  KEY `id_siswa` (`id_siswa`),
  CONSTRAINT `tb_pemilihan_ibfk_1` FOREIGN KEY (`id_siswa`) REFERENCES `tb_siswa` (`id_siswa`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_pengumuman_kegiatan`
CREATE TABLE IF NOT EXISTS `tb_pengumuman_kegiatan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `judul` varchar(200) NOT NULL,
  `kategori` enum('KBM','Ruangan Khusus','Rekrutmen PT / Industri','Kegiatan Sekolah','Lainnya') NOT NULL DEFAULT 'Kegiatan Sekolah',
  `tanggal_kegiatan` date NOT NULL,
  `tanggal_selesai` date DEFAULT NULL,
  `jam_mulai` time DEFAULT NULL,
  `jam_selesai` time DEFAULT NULL,
  `lokasi_ruangan` varchar(160) DEFAULT NULL,
  `isi_pengumuman` text NOT NULL,
  `penyelenggara` varchar(120) DEFAULT NULL,
  `target_mode` enum('semua','khusus') NOT NULL DEFAULT 'semua',
  `target_roles` varchar(200) NOT NULL DEFAULT '',
  `status` enum('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  `lampiran_pdf` varchar(255) DEFAULT NULL,
  `lampiran_nama` varchar(255) DEFAULT NULL,
  `created_by` varchar(120) DEFAULT NULL,
  `created_role` varchar(50) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_pk_status_tgl` (`status`,`tanggal_kegiatan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_rapor_manual_walas`
CREATE TABLE IF NOT EXISTS `tb_rapor_manual_walas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_kelas` int(11) NOT NULL,
  `id_guru_walas` int(11) NOT NULL,
  `nama_kelas` varchar(100) NOT NULL DEFAULT '',
  `nama_siswa` varchar(200) NOT NULL DEFAULT '',
  `nis_nisn` varchar(100) NOT NULL DEFAULT '',
  `jenis_rapor` varchar(30) NOT NULL DEFAULT 'akhir',
  `payload_json` longtext NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `sent_by` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_rm_walas_active` (`id_guru_walas`,`is_active`),
  KEY `idx_rm_kelas_active` (`id_kelas`,`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_role`
CREATE TABLE IF NOT EXISTS `tb_role` (
  `id_role` int(11) NOT NULL AUTO_INCREMENT,
  `nama_role` varchar(50) NOT NULL,
  `label_role` varchar(50) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_role`),
  UNIQUE KEY `nama_role` (`nama_role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_ruangan`
CREATE TABLE IF NOT EXISTS `tb_ruangan` (
  `id_ruangan` int(11) NOT NULL AUTO_INCREMENT,
  `nama_ruangan` varchar(50) NOT NULL,
  `keterangan` text DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_ruangan`),
  UNIQUE KEY `nama_ruangan` (`nama_ruangan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_setting_rapor`
CREATE TABLE IF NOT EXISTS `tb_setting_rapor` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tanggal_rapor` date DEFAULT NULL,
  `kepala_sekolah` varchar(255) DEFAULT NULL,
  `nip_kepala` varchar(50) DEFAULT NULL,
  `tanggal_cetak_biodata` date DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_siswa`
CREATE TABLE IF NOT EXISTS `tb_siswa` (
  `id_siswa` int(11) NOT NULL AUTO_INCREMENT,
  `nama_siswa` varchar(100) NOT NULL,
  `agama` varchar(20) DEFAULT 'islam',
  `catatan_walas` text DEFAULT NULL,
  `catatan_pelanggaran` int(11) DEFAULT NULL,
  `nis` varchar(50) NOT NULL,
  `nisn` varchar(20) DEFAULT NULL,
  `tempat_lahir` varchar(100) DEFAULT NULL,
  `tanggal_lahir` date DEFAULT NULL,
  `ok_tanggal_lahir` varchar(100) DEFAULT NULL,
  `id_kelas` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  `foto_siswa` varchar(255) DEFAULT NULL,
  `id_dapodik` int(11) DEFAULT NULL,
  `status_aktif` tinyint(1) NOT NULL DEFAULT 1,
  `keterangan_nonaktif` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id_siswa`),
  UNIQUE KEY `nis` (`nis`),
  KEY `id_kelas` (`id_kelas`),
  KEY `id_dapodik` (`id_dapodik`),
  CONSTRAINT `tb_siswa_ibfk_1` FOREIGN KEY (`id_kelas`) REFERENCES `tb_kelas` (`id_kelas`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `tb_siswa_ibfk_2` FOREIGN KEY (`id_dapodik`) REFERENCES `dapodik_siswa` (`id_dapodik`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_tahun_ajaran`
CREATE TABLE IF NOT EXISTS `tb_tahun_ajaran` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tahun_ajaran` varchar(20) NOT NULL,
  `is_active` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `tahun_ajaran` (`tahun_ajaran`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_ujian_praktek`
CREATE TABLE IF NOT EXISTS `tb_ujian_praktek` (
  `id_ujian` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` int(11) NOT NULL,
  `id_mapel` int(11) NOT NULL,
  `semester` tinyint(4) NOT NULL,
  `tahun_pelajaran` varchar(20) NOT NULL,
  `item1_score` decimal(5,2) DEFAULT NULL,
  `item2_score` decimal(5,2) DEFAULT NULL,
  `item3_score` decimal(5,2) DEFAULT NULL,
  `item4_score` decimal(5,2) DEFAULT NULL,
  `item5_score` decimal(5,2) DEFAULT NULL,
  `total_nilai` decimal(5,2) GENERATED ALWAYS AS ((coalesce(`item1_score`,0) + coalesce(`item2_score`,0) + coalesce(`item3_score`,0) + coalesce(`item4_score`,0) + coalesce(`item5_score`,0)) / 5) STORED,
  `catatan` text DEFAULT NULL,
  `input_by` int(11) NOT NULL,
  `input_date` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_ujian`),
  UNIQUE KEY `unique_siswa_mapel_sem_tahun` (`id_siswa`,`id_mapel`,`semester`,`tahun_pelajaran`),
  KEY `fk_siswa` (`id_siswa`),
  KEY `fk_mapel` (`id_mapel`),
  CONSTRAINT `tb_ujian_praktek_ibfk_1` FOREIGN KEY (`id_siswa`) REFERENCES `tb_siswa` (`id_siswa`) ON DELETE CASCADE,
  CONSTRAINT `tb_ujian_praktek_ibfk_2` FOREIGN KEY (`id_mapel`) REFERENCES `mapel` (`id_mapel`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_user`
CREATE TABLE IF NOT EXISTS `tb_user` (
  `id_user` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `nama_user` varchar(100) DEFAULT NULL,
  `level` varchar(50) DEFAULT NULL,
  `id_siswa` int(11) DEFAULT NULL,
  `id_kelas` int(11) DEFAULT NULL,
  `id_guru` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_user`),
  UNIQUE KEY `username` (`username`),
  KEY `id_siswa` (`id_siswa`),
  KEY `id_kelas` (`id_kelas`),
  KEY `idx_id_guru` (`id_guru`),
  CONSTRAINT `fk_user_guru` FOREIGN KEY (`id_guru`) REFERENCES `guru` (`id_guru`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_user_online`
CREATE TABLE IF NOT EXISTS `tb_user_online` (
  `session_id` varchar(128) NOT NULL,
  `id_user` int(11) NOT NULL DEFAULT 0,
  `username` varchar(100) NOT NULL DEFAULT '',
  `nama_user` varchar(150) NOT NULL DEFAULT '',
  `level` varchar(50) NOT NULL DEFAULT '',
  `last_page` varchar(255) NOT NULL DEFAULT '',
  `ip_address` varchar(64) NOT NULL DEFAULT '',
  `last_activity` datetime NOT NULL,
  PRIMARY KEY (`session_id`),
  KEY `idx_last_activity` (`last_activity`),
  KEY `idx_id_user` (`id_user`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_user_roles`
CREATE TABLE IF NOT EXISTS `tb_user_roles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_user` int(11) NOT NULL,
  `nama_role` varchar(50) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_user_role` (`id_user`,`nama_role`),
  KEY `idx_user` (`id_user`),
  KEY `idx_role` (`nama_role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tb_walas`
CREATE TABLE IF NOT EXISTS `tb_walas` (
  `id_walas` int(11) NOT NULL AUTO_INCREMENT,
  `id_kelas` int(11) NOT NULL,
  `id_guru` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_walas`),
  KEY `fk_walas_kelas` (`id_kelas`),
  KEY `fk_walas_guru` (`id_guru`),
  CONSTRAINT `fk_walas_guru` FOREIGN KEY (`id_guru`) REFERENCES `guru` (`id_guru`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_walas_kelas` FOREIGN KEY (`id_kelas`) REFERENCES `tb_kelas` (`id_kelas`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `test_kraepelin`
CREATE TABLE IF NOT EXISTS `test_kraepelin` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` int(11) NOT NULL,
  `skor_total` int(11) NOT NULL,
  `waktu_tempuh` int(11) NOT NULL,
  `speed_score` decimal(10,2) NOT NULL DEFAULT 0.00,
  `accuracy_score` decimal(5,2) NOT NULL DEFAULT 0.00,
  `consistency_score` decimal(5,2) NOT NULL DEFAULT 0.00,
  `tgl_test` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `id_siswa` (`id_siswa`),
  CONSTRAINT `fk_test_kraepelin_siswa` FOREIGN KEY (`id_siswa`) REFERENCES `tb_siswa` (`id_siswa`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tracer_alumni`
CREATE TABLE IF NOT EXISTS `tracer_alumni` (
  `id_alumni` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` int(11) NOT NULL DEFAULT 0,
  `nama_alumni` varchar(160) NOT NULL,
  `nis` varchar(50) DEFAULT NULL,
  `jurusan` varchar(120) DEFAULT NULL,
  `tahun_lulus` varchar(10) DEFAULT NULL,
  `no_hp` varchar(40) DEFAULT NULL,
  `email` varchar(120) DEFAULT NULL,
  `alamat` varchar(255) DEFAULT NULL,
  `status_aktivitas` enum('bekerja','wirausaha','kuliah','mencari_kerja') NOT NULL DEFAULT 'bekerja',
  `nama_instansi` varchar(180) DEFAULT NULL,
  `jabatan_prodi` varchar(150) DEFAULT NULL,
  `kota_instansi` varchar(120) DEFAULT NULL,
  `masa_tunggu_bulan` int(11) NOT NULL DEFAULT 0,
  `kesesuaian_jurusan` enum('sangat_sesuai','sesuai','cukup','tidak_sesuai') NOT NULL DEFAULT 'sesuai',
  `rentang_gaji` varchar(80) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_alumni`),
  KEY `idx_tr_al_thn` (`tahun_lulus`,`status_aktivitas`),
  KEY `idx_tr_al_siswa` (`id_siswa`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tracer_kuesioner`
CREATE TABLE IF NOT EXISTS `tracer_kuesioner` (
  `id_kuesioner` int(11) NOT NULL AUTO_INCREMENT,
  `id_alumni` int(11) NOT NULL DEFAULT 0,
  `id_siswa` int(11) NOT NULL DEFAULT 0,
  `nama_responden` varchar(160) NOT NULL,
  `tahun_lulus` varchar(10) DEFAULT NULL,
  `jurusan` varchar(120) DEFAULT NULL,
  `skor_kurikulum` tinyint(4) NOT NULL DEFAULT 4,
  `skor_kompetensi` tinyint(4) NOT NULL DEFAULT 4,
  `skor_fasilitas` tinyint(4) NOT NULL DEFAULT 4,
  `skor_bkk` tinyint(4) NOT NULL DEFAULT 4,
  `skor_guru` tinyint(4) NOT NULL DEFAULT 4,
  `kompetensi_dibutuhkan` varchar(255) DEFAULT NULL,
  `saran_umpan_balik` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_kuesioner`),
  KEY `idx_tr_kue_thn` (`tahun_lulus`),
  KEY `idx_tr_kue_siswa` (`id_siswa`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tu_jenis_surat`
CREATE TABLE IF NOT EXISTS `tu_jenis_surat` (
  `id_jenis` int(11) NOT NULL AUTO_INCREMENT,
  `nama_jenis` varchar(120) NOT NULL,
  `kode_nomor` varchar(30) NOT NULL DEFAULT '421.5',
  `template_isi` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_jenis`),
  UNIQUE KEY `uq_nama_jenis` (`nama_jenis`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tu_self_assessment`
CREATE TABLE IF NOT EXISTS `tu_self_assessment` (
  `id_assessment` int(11) NOT NULL AUTO_INCREMENT,
  `id_user` int(11) NOT NULL,
  `nama_pegawai` varchar(150) NOT NULL,
  `nip_pegawai` varchar(60) NOT NULL DEFAULT '',
  `jabatan` varchar(120) NOT NULL DEFAULT 'Staf Tata Usaha',
  `periode_bulan` char(7) NOT NULL,
  `skor_skp` decimal(5,2) NOT NULL DEFAULT 0.00,
  `skor_berakhlak` decimal(5,2) NOT NULL DEFAULT 0.00,
  `skor_disiplin` decimal(5,2) NOT NULL DEFAULT 0.00,
  `nilai_akhir` decimal(5,2) NOT NULL DEFAULT 0.00,
  `ekspektasi_hasil` varchar(40) NOT NULL DEFAULT '',
  `ekspektasi_perilaku` varchar(40) NOT NULL DEFAULT '',
  `predikat` varchar(40) NOT NULL DEFAULT '',
  `detail_json` longtext NOT NULL,
  `capaian_utama` text DEFAULT NULL,
  `kendala` text DEFAULT NULL,
  `rencana_perbaikan` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_assessment`),
  UNIQUE KEY `uq_user_periode` (`id_user`,`periode_bulan`),
  KEY `idx_periode` (`periode_bulan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tu_surat`
CREATE TABLE IF NOT EXISTS `tu_surat` (
  `id_surat` int(11) NOT NULL AUTO_INCREMENT,
  `jenis_agenda` enum('layanan_siswa','keluar','masuk') NOT NULL DEFAULT 'layanan_siswa',
  `jenis_surat` varchar(100) NOT NULL DEFAULT '',
  `nomor_surat` varchar(120) NOT NULL DEFAULT '',
  `tanggal_surat` date NOT NULL,
  `tujuan_asal` varchar(200) NOT NULL DEFAULT '',
  `perihal` varchar(255) NOT NULL DEFAULT '',
  `id_siswa` int(11) DEFAULT NULL,
  `keterangan` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_surat`),
  KEY `idx_agenda` (`jenis_agenda`),
  KEY `idx_tanggal` (`tanggal_surat`),
  KEY `idx_siswa` (`id_siswa`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Struktur tabel `tugas_guru`
CREATE TABLE IF NOT EXISTS `tugas_guru` (
  `id_tugas` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` int(11) NOT NULL,
  `tanggal` date NOT NULL,
  `id_guru` int(11) NOT NULL,
  `nama_guru` varchar(100) NOT NULL,
  `nip_guru` varchar(30) DEFAULT NULL,
  `id_mapel` int(11) NOT NULL,
  `id_kelas` int(11) DEFAULT NULL,
  `nama_mapel` varchar(100) NOT NULL,
  `ruangan` varchar(20) DEFAULT NULL,
  `status_tugas` enum('Diberikan','Tidak Ada','Dibatalkan','Guru Berhalangan Hadir') NOT NULL,
  `keterangan` text DEFAULT NULL,
  `dibuat_pada` timestamp NOT NULL DEFAULT current_timestamp(),
  `diupdate_pada` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_tugas`),
  KEY `fk_tugas_guru` (`id_guru`),
  KEY `fk_tugas_mapel` (`id_mapel`),
  KEY `fk_tugas_kelas` (`id_kelas`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

SET FOREIGN_KEY_CHECKS = 1;
