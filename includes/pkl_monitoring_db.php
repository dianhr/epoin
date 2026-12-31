<?php
/**
 * Shared DB schema & upload helpers for Monitoring PKL
 * (Absensi Foto Selfie & Jurnal Harian Siswa Kelas XII)
 */

if (!function_exists('pkl_monitoring_ensure_tables')) {
    function pkl_monitoring_ensure_tables($conn)
    {
        static $initialized = false;
        if ($initialized || !$conn) {
            return;
        }
        $initialized = true;

        $conn->query("
            CREATE TABLE IF NOT EXISTS pkl_absensi (
                id_absen INT AUTO_INCREMENT PRIMARY KEY,
                id_pkl INT NOT NULL DEFAULT 0,
                id_siswa INT NOT NULL,
                tanggal DATE NOT NULL,
                waktu_absen DATETIME NOT NULL,
                status ENUM('hadir','izin','sakit') NOT NULL DEFAULT 'hadir',
                foto_selfie VARCHAR(255) DEFAULT NULL,
                keterangan TEXT DEFAULT NULL,
                lokasi VARCHAR(180) DEFAULT NULL,
                catatan_pembimbing TEXT DEFAULT NULL,
                status_validasi ENUM('menunggu','disetujui','ditolak') NOT NULL DEFAULT 'menunggu',
                validated_at DATETIME DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_pkl_absen_siswa_tgl (id_siswa, tanggal),
                INDEX idx_pkl_absen_pkl (id_pkl),
                INDEX idx_pkl_absen_tgl (tanggal)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $conn->query("
            CREATE TABLE IF NOT EXISTS pkl_jurnal (
                id_jurnal INT AUTO_INCREMENT PRIMARY KEY,
                id_pkl INT NOT NULL DEFAULT 0,
                id_siswa INT NOT NULL,
                tanggal DATE NOT NULL,
                judul_kegiatan VARCHAR(180) DEFAULT NULL,
                kegiatan_harian TEXT NOT NULL,
                foto_kegiatan VARCHAR(255) DEFAULT NULL,
                catatan_pembimbing TEXT DEFAULT NULL,
                status_validasi ENUM('menunggu','disetujui','revisi') NOT NULL DEFAULT 'menunggu',
                validated_at DATETIME DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_pkl_jurnal_siswa_tgl (id_siswa, tanggal),
                INDEX idx_pkl_jurnal_pkl (id_pkl),
                INDEX idx_pkl_jurnal_tgl (tanggal)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $conn->query("
            CREATE TABLE IF NOT EXISTS pkl_nilai_capaian (
                id INT AUTO_INCREMENT PRIMARY KEY,
                id_pkl INT NOT NULL,
                id_capaian INT NOT NULL,
                deskripsi TEXT NOT NULL,
                nilai DECIMAL(5,2) DEFAULT NULL,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_pkl_capaian (id_pkl, id_capaian),
                INDEX idx_pkl_nilai_pkl (id_pkl)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $conn->query("
            CREATE TABLE IF NOT EXISTS pkl_laporan (
                id_laporan INT AUTO_INCREMENT PRIMARY KEY,
                id_pkl INT NOT NULL DEFAULT 0,
                id_siswa INT NOT NULL,
                judul_laporan VARCHAR(200) NOT NULL,
                keterangan TEXT DEFAULT NULL,
                file_path VARCHAR(255) NOT NULL,
                file_name VARCHAR(255) NOT NULL,
                file_size INT NOT NULL DEFAULT 0,
                file_ext VARCHAR(20) NOT NULL DEFAULT '',
                catatan_pembimbing TEXT DEFAULT NULL,
                status_validasi ENUM('menunggu','disetujui','revisi') NOT NULL DEFAULT 'menunggu',
                validated_at DATETIME DEFAULT NULL,
                plagiarisme_skor DECIMAL(5,2) DEFAULT NULL,
                plagiarisme_checked_at DATETIME DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_pkl_laporan_siswa (id_siswa),
                INDEX idx_pkl_laporan_pkl (id_pkl),
                INDEX idx_pkl_laporan_status (status_validasi)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $lapExtraCols = [
            'plagiarisme_skor'       => "ALTER TABLE pkl_laporan ADD COLUMN plagiarisme_skor DECIMAL(5,2) DEFAULT NULL AFTER validated_at",
            'plagiarisme_checked_at' => "ALTER TABLE pkl_laporan ADD COLUMN plagiarisme_checked_at DATETIME DEFAULT NULL AFTER plagiarisme_skor",
        ];
        foreach ($lapExtraCols as $cName => $ddl) {
            $chkCol = @$conn->query("SHOW COLUMNS FROM pkl_laporan LIKE '" . $conn->real_escape_string($cName) . "'");
            if ($chkCol && $chkCol->num_rows === 0) {
                @$conn->query($ddl);
            }
        }

        $conn->query("
            CREATE TABLE IF NOT EXISTS pkl_template_laporan (
                id_template INT AUTO_INCREMENT PRIMARY KEY,
                nama_template VARCHAR(200) NOT NULL,
                file_path VARCHAR(255) NOT NULL,
                file_name VARCHAR(255) NOT NULL,
                file_size INT NOT NULL DEFAULT 0,
                file_ext VARCHAR(20) NOT NULL DEFAULT '',
                bagian_wajib TEXT DEFAULT NULL,
                keterangan TEXT DEFAULT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                uploaded_by VARCHAR(120) DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_pkl_tpl_active (is_active)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
}

if (!function_exists('pkl_is_kelas_xii')) {
    function pkl_is_kelas_xii($nama_kelas)
    {
        $nama = strtoupper(trim((string)$nama_kelas));
        if ($nama === '') {
            return false;
        }
        if (preg_match('/^(XII|12)(\b|[\s\-_\/])/', $nama)) {
            return true;
        }
        if (preg_match('/\bXII\b/', $nama)) {
            return true;
        }
        return false;
    }
}

if (!function_exists('pkl_compress_and_save_jpeg')) {
    /**
     * Re-compress raw image binary using GD to keep file size small (~40-120 KB).
     */
    function pkl_compress_and_save_jpeg($binary, $abs_path, $max_dim = 720, $quality = 65)
    {
        if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
            return @file_put_contents($abs_path, $binary) !== false;
        }

        $src = @imagecreatefromstring($binary);
        if (!$src) {
            return @file_put_contents($abs_path, $binary) !== false;
        }

        $orig_w = imagesx($src);
        $orig_h = imagesy($src);
        if ($orig_w <= 0 || $orig_h <= 0) {
            imagedestroy($src);
            return false;
        }

        $new_w = $orig_w;
        $new_h = $orig_h;
        if ($orig_w > $max_dim || $orig_h > $max_dim) {
            if ($orig_w >= $orig_h) {
                $new_w = $max_dim;
                $new_h = max(1, (int)round(($orig_h * $max_dim) / $orig_w));
            } else {
                $new_h = $max_dim;
                $new_w = max(1, (int)round(($orig_w * $max_dim) / $orig_h));
            }
        }

        $dst = imagecreatetruecolor($new_w, $new_h);
        $white = imagecolorallocate($dst, 255, 255, 255);
        imagefill($dst, 0, 0, $white);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $new_w, $new_h, $orig_w, $orig_h);
        imagedestroy($src);

        // Adaptive quality loop so final file stays small (<= 140 KB)
        $qualities = [$quality, 55, 45, 38];
        $saved = false;
        foreach ($qualities as $q) {
            $saved = @imagejpeg($dst, $abs_path, $q);
            if ($saved && @filesize($abs_path) <= 140 * 1024) {
                break;
            }
        }
        imagedestroy($dst);
        return $saved;
    }
}

if (!function_exists('pkl_save_image_upload')) {
    /**
     * Save image from camera base64 data URI (or optional $_FILES when explicitly passed)
     * with automatic server-side JPEG compression.
     *
     * @param array|null  $file_entry  $_FILES['...'] or null (pass null to enforce camera-only)
     * @param string      $base64_data Data URI string or empty
     * @param string      $prefix      Filename prefix (e.g. 'selfie' or 'jurnal')
     * @param int         $id_siswa    Student ID
     * @param string      $sub_folder  Relative folder inside uploads/pkl/ (e.g. 'selfie' or 'jurnal')
     * @param string      $root_dir    Project root absolute path
     * @return array ['ok' => bool, 'path' => string|null, 'error' => string|null]
     */
    function pkl_save_image_upload($file_entry, $base64_data, $prefix, $id_siswa, $sub_folder, $root_dir)
    {
        $root_dir = rtrim(str_replace('\\', '/', $root_dir), '/');
        $rel_dir = 'uploads/pkl/' . trim($sub_folder, '/');
        $abs_dir = $root_dir . '/' . $rel_dir;

        if (!is_dir($abs_dir)) {
            if (!@mkdir($abs_dir, 0775, true) && !is_dir($abs_dir)) {
                return ['ok' => false, 'path' => null, 'error' => 'Gagal membuat folder penyimpanan foto.'];
            }
        }

        $max_bytes = 5 * 1024 * 1024; // 5 MB raw limit before compression
        $stamp = date('Ymd_His') . '_' . mt_rand(100, 999);

        // Priority 1: Base64 data URI from live camera capture
        $base64_data = trim((string)$base64_data);
        if ($base64_data !== '' && preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,(.+)$/is', $base64_data, $m)) {
            $binary = base64_decode($m[2], true);
            if ($binary === false || strlen($binary) === 0) {
                return ['ok' => false, 'path' => null, 'error' => 'Data foto kamera tidak valid.'];
            }
            if (strlen($binary) > $max_bytes) {
                return ['ok' => false, 'path' => null, 'error' => 'Ukuran foto kamera terlalu besar.'];
            }
            $filename = $prefix . '_' . (int)$id_siswa . '_' . $stamp . '.jpg';
            $abs_path = $abs_dir . '/' . $filename;
            if (!pkl_compress_and_save_jpeg($binary, $abs_path, 720, 65)) {
                return ['ok' => false, 'path' => null, 'error' => 'Gagal mengompres dan menyimpan foto kamera ke server.'];
            }
            return ['ok' => true, 'path' => $rel_dir . '/' . $filename, 'error' => null];
        }

        // Priority 2: Standard $_FILES upload (only when caller explicitly allows it)
        if (is_array($file_entry) && isset($file_entry['error']) && $file_entry['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($file_entry['error'] !== UPLOAD_ERR_OK) {
                return ['ok' => false, 'path' => null, 'error' => 'Upload foto gagal (kode error: ' . (int)$file_entry['error'] . ').'];
            }
            if ((int)$file_entry['size'] > $max_bytes) {
                return ['ok' => false, 'path' => null, 'error' => 'Ukuran foto maksimal 5 MB.'];
            }
            $mime = function_exists('mime_content_type') ? @mime_content_type($file_entry['tmp_name']) : '';
            $allowed = ['image/jpeg', 'image/png', 'image/webp'];
            if (!in_array($mime, $allowed, true)) {
                return ['ok' => false, 'path' => null, 'error' => 'Format foto harus JPG, PNG, atau WEBP.'];
            }
            $raw = @file_get_contents($file_entry['tmp_name']);
            if ($raw === false) {
                return ['ok' => false, 'path' => null, 'error' => 'Gagal membaca file foto.'];
            }
            $filename = $prefix . '_' . (int)$id_siswa . '_' . $stamp . '.jpg';
            $abs_path = $abs_dir . '/' . $filename;
            if (!pkl_compress_and_save_jpeg($raw, $abs_path, 720, 65)) {
                return ['ok' => false, 'path' => null, 'error' => 'Gagal mengompres dan menyimpan foto ke server.'];
            }
            return ['ok' => true, 'path' => $rel_dir . '/' . $filename, 'error' => null];
        }

        return ['ok' => true, 'path' => null, 'error' => null];
    }
}

if (!function_exists('pkl_get_leger_semester_setting')) {
    function pkl_ensure_kurikulum_setting_table(mysqli $conn): void
    {
        @$conn->query("
            CREATE TABLE IF NOT EXISTS tb_kurikulum_setting (
                setting_key VARCHAR(80) PRIMARY KEY,
                setting_value TEXT NULL,
                updated_by VARCHAR(120) NULL,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }

    function pkl_get_leger_semester_setting(mysqli $conn): string
    {
        pkl_ensure_kurikulum_setting_table($conn);
        $val = 'auto';
        if ($st = @$conn->prepare("SELECT setting_value FROM tb_kurikulum_setting WHERE setting_key = 'pkl_leger_semester' LIMIT 1")) {
            if ($st->execute() && ($r = $st->get_result()->fetch_assoc())) {
                $v = trim((string)($r['setting_value'] ?? 'auto'));
                if ($v === 'auto' || in_array($v, ['1', '2', '3', '4', '5', '6'], true)) {
                    $val = $v;
                }
            }
            $st->close();
        }
        return $val;
    }

    function pkl_save_leger_semester_setting(mysqli $conn, string $val, string $actor = 'Kurikulum'): bool
    {
        pkl_ensure_kurikulum_setting_table($conn);
        $v = trim($val);
        if ($v !== 'auto' && !in_array($v, ['1', '2', '3', '4', '5', '6'], true)) {
            $v = 'auto';
        }
        $st = @$conn->prepare("
            INSERT INTO tb_kurikulum_setting (setting_key, setting_value, updated_by)
            VALUES ('pkl_leger_semester', ?, ?)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)
        ");
        if (!$st) return false;
        $st->bind_param('ss', $v, $actor);
        $ok = $st->execute();
        $st->close();
        return $ok;
    }
}

if (!function_exists('pkl_sync_nilai_to_leger')) {
    /**
     * Sinkronisasi otomatis nilai rata-rata PKL (dari 4 komponen capaian kompetensi)
     * ke tabel tb_leger_nilai pada mapel PKL yang sesuai dengan tingkat/jurusan siswa.
     */
    function pkl_sync_nilai_to_leger(
        mysqli $conn,
        int $id_siswa,
        float $nilai_rata,
        string $tahun_pelajaran = '',
        int $semester_override = 0,
        string $sumber = 'pkl_sync'
    ): array {
        if ($id_siswa <= 0 || $nilai_rata < 0 || $nilai_rata > 100) {
            return ['ok' => false, 'message' => 'Parameter siswa atau nilai tidak valid.'];
        }

        // 1. Ambil info kelas & jurusan siswa
        $nama_kelas = '';
        $id_jurusan = 0;
        if ($stS = @$conn->prepare("
            SELECT k.nama_kelas, k.id_jurusan
            FROM tb_siswa s
            LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
            WHERE s.id_siswa = ? LIMIT 1
        ")) {
            $stS->bind_param('i', $id_siswa);
            if ($stS->execute() && ($rs = $stS->get_result()->fetch_assoc())) {
                $nama_kelas = trim((string)($rs['nama_kelas'] ?? ''));
                $id_jurusan = (int)($rs['id_jurusan'] ?? 0);
            }
            $stS->close();
        }

        // 2. Cari id_pelajaran mapel PKL sesuai group_key kelas -> jurusan -> fallback global
        $pkl_where = "(LOWER(m.nama_mapel) LIKE '%pkl%' OR LOWER(m.nama_mapel) LIKE '%praktik kerja%' OR LOWER(m.nama_mapel) LIKE '%praktek kerja%' OR LOWER(m.nama_mapel) LIKE '%prakerin%')";
        $id_mapel_pkl = 0;

        $group_key = '';
        if ($nama_kelas !== '' && preg_match('/^(XII|XI|X)[^A-Za-z]*([A-Za-z]+)/i', $nama_kelas, $mt)) {
            $group_key = strtoupper($mt[1]) . '-' . strtoupper($mt[2]);
        }

        if ($group_key !== '') {
            if ($stM1 = @$conn->prepare("
                SELECT m.id_mapel
                FROM mapel_tingkat_jurusan mtj
                INNER JOIN mapel m ON m.id_mapel = mtj.id_mapel
                WHERE mtj.group_key = ? AND {$pkl_where}
                ORDER BY mtj.urutan ASC, m.id_mapel ASC
                LIMIT 1
            ")) {
                $stM1->bind_param('s', $group_key);
                if ($stM1->execute() && ($rm1 = $stM1->get_result()->fetch_assoc())) {
                    $id_mapel_pkl = (int)$rm1['id_mapel'];
                }
                $stM1->close();
            }
        }

        if ($id_mapel_pkl <= 0 && $id_jurusan > 0) {
            if ($stM2 = @$conn->prepare("SELECT m.id_mapel FROM mapel m WHERE m.id_jurusan = ? AND {$pkl_where} ORDER BY m.id_mapel ASC LIMIT 1")) {
                $stM2->bind_param('i', $id_jurusan);
                if ($stM2->execute() && ($rm2 = $stM2->get_result()->fetch_assoc())) {
                    $id_mapel_pkl = (int)$rm2['id_mapel'];
                }
                $stM2->close();
            }
        }

        if ($id_mapel_pkl <= 0) {
            if ($rm3 = @$conn->query("SELECT m.id_mapel FROM mapel m WHERE {$pkl_where} ORDER BY m.id_mapel ASC LIMIT 1")) {
                if ($row3 = $rm3->fetch_assoc()) {
                    $id_mapel_pkl = (int)$row3['id_mapel'];
                }
            }
        }

        if ($id_mapel_pkl <= 0) {
            return ['ok' => false, 'message' => 'Mata pelajaran PKL tidak ditemukan pada master mapel.'];
        }

        // 3. Tentukan tahun pelajaran aktif jika kosong
        $tp = trim($tahun_pelajaran);
        if ($tp === '') {
            if ($resTa = @$conn->query("SELECT tahun_ajaran FROM tb_tahun_ajaran WHERE is_active = 1 LIMIT 1")) {
                if ($rta = $resTa->fetch_assoc()) {
                    $tp = trim((string)($rta['tahun_ajaran'] ?? ''));
                }
            }
            if ($tp === '') {
                $y = (int)date('Y');
                $tp = ((int)date('n') >= 7) ? ($y . '/' . ($y + 1)) : (($y - 1) . '/' . $y);
            }
        }

        // 4. Tentukan semester (1-6): prioritas override -> setting Kurikulum (tb_kurikulum_setting) -> otomatis tingkat + bulan
        $sem = ($semester_override >= 1 && $semester_override <= 6) ? $semester_override : 0;
        if ($sem === 0) {
            $cfgSem = pkl_get_leger_semester_setting($conn);
            if (in_array($cfgSem, ['1', '2', '3', '4', '5', '6'], true)) {
                $sem = (int)$cfgSem;
            }
        }
        if ($sem === 0) {
            $isGanjil = ((int)date('n') >= 7);
            if ($nama_kelas !== '' && preg_match('/^(?:kelas\s+)?(XII|XI|X|12|11|10)(?:[\s\-_\.\/]|(?![IVX\d])|$)/i', $nama_kelas, $mg)) {
                $tg = strtoupper($mg[1]);
                if ($tg === 'XII' || $tg === '12') {
                    $sem = $isGanjil ? 5 : 6;
                } elseif ($tg === 'XI' || $tg === '11') {
                    $sem = $isGanjil ? 3 : 4;
                } else {
                    $sem = $isGanjil ? 1 : 2;
                }
            } else {
                $sem = $isGanjil ? 5 : 6;
            }
        }

        $nilaiInt = (int)round($nilai_rata);

        // 5. Upsert atomik ke tb_leger_nilai + audit log jika tersedia
        $policyPath = __DIR__ . '/nilai_policy_helper.php';
        $oldVal = null;
        if (is_file($policyPath)) {
            require_once $policyPath;
            if (function_exists('nilai_policy_get_current_nilai')) {
                $oldVal = nilai_policy_get_current_nilai($conn, $id_siswa, $id_mapel_pkl, $sem, $tp);
            }
        }

        $stUp = @$conn->prepare("
            INSERT INTO tb_leger_nilai (id_siswa, id_pelajaran, semester, tahun_pelajaran, nilai)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)
        ");
        if (!$stUp) {
            return ['ok' => false, 'message' => 'Gagal menyiapkan simpan ke tb_leger_nilai: ' . $conn->error];
        }
        $stUp->bind_param('iiisi', $id_siswa, $id_mapel_pkl, $sem, $tp, $nilaiInt);
        $ok = $stUp->execute();
        $err = $stUp->error;
        $stUp->close();

        if ($ok && function_exists('nilai_policy_log_change')) {
            nilai_policy_log_change($conn, $id_siswa, $id_mapel_pkl, $sem, $tp, $oldVal, $nilaiInt, $sumber);
        }

        return [
            'ok'              => $ok,
            'id_pelajaran'    => $id_mapel_pkl,
            'semester'        => $sem,
            'tahun_pelajaran' => $tp,
            'nilai'           => $nilaiInt,
            'message'         => $ok ? "Nilai rata-rata PKL ({$nilaiInt}) tersinkron ke leger Semester {$sem}." : $err,
        ];
    }
}

if (!function_exists('pkl_sync_all_to_leger')) {
    /**
     * Sinkronisasi massal seluruh nilai PKL (rata-rata 4 komponen pkl_nilai_capaian / fallback data_pkl.nilai_pkl)
     * ke tb_leger_nilai sesuai setting semester PKL dari Kurikulum.
     */
    function pkl_sync_all_to_leger(mysqli $conn, string $tahun_pelajaran = '', int $semester_override = 0, string $sumber = 'dashboard/kurikulum/index.php'): array
    {
        pkl_monitoring_ensure_tables($conn);
        $synced = 0;
        $skipped = 0;

        $res = @$conn->query("
            SELECT dp.id_pkl, dp.id_siswa, dp.nilai_pkl,
                   (SELECT AVG(pnc.nilai) FROM pkl_nilai_capaian pnc WHERE pnc.id_pkl = dp.id_pkl AND pnc.nilai IS NOT NULL) AS avg_cap
            FROM data_pkl dp
            WHERE dp.id_siswa > 0
        ");
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $sid = (int)$r['id_siswa'];
                $val = null;
                if ($r['avg_cap'] !== null && is_numeric($r['avg_cap'])) {
                    $val = (float)$r['avg_cap'];
                } elseif ($r['nilai_pkl'] !== null && $r['nilai_pkl'] !== '' && is_numeric($r['nilai_pkl'])) {
                    $val = (float)$r['nilai_pkl'];
                }
                if ($val === null || $val < 0 || $val > 100) {
                    $skipped++;
                    continue;
                }
                $sr = pkl_sync_nilai_to_leger($conn, $sid, $val, $tahun_pelajaran, $semester_override, $sumber);
                if (!empty($sr['ok'])) $synced++;
                else $skipped++;
            }
        }
        return ['ok' => true, 'synced' => $synced, 'skipped' => $skipped];
    }
}

if (!function_exists('pkl_save_laporan_file')) {
    /**
     * Validasi dan simpan file upload Laporan PKL (PDF/DOC/DOCX, maks 5 MB) ke uploads/pkl_laporan/.
     */
    function pkl_save_laporan_file(array $file, int $id_siswa): array
    {
        if (empty($file['tmp_name']) || !isset($file['error']) || (int)$file['error'] !== UPLOAD_ERR_OK) {
            if (isset($file['error']) && in_array((int)$file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                return ['ok' => false, 'code' => 'too_large', 'message' => 'Ukuran file laporan melebihi batas maksimal 5 MB. Silakan kompres gambar terlebih dahulu mengikuti panduan di bawah.'];
            }
            return ['ok' => false, 'message' => 'File laporan gagal diunggah. Pastikan file dipilih dan ukurannya maksimal 5 MB.'];
        }
        $maxBytes = 5 * 1024 * 1024; // 5 MB
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > $maxBytes) {
            return ['ok' => false, 'code' => 'too_large', 'message' => 'Ukuran file laporan maksimal 5 MB (file kamu ' . number_format($size / 1048576, 2) . ' MB). Silakan kompres gambar di Word/PDF mengikuti panduan di bawah lalu unggah kembali.'];
        }
        $origName = basename((string)($file['name'] ?? 'laporan.pdf'));
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $allowedExt = ['pdf', 'doc', 'docx'];
        if (!in_array($ext, $allowedExt, true)) {
            return ['ok' => false, 'message' => 'Format file tidak didukung. Gunakan file PDF, DOC, atau DOCX.'];
        }

        $rootDir = dirname(__DIR__);
        $relDir = 'uploads/pkl_laporan';
        $absDir = $rootDir . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'pkl_laporan';
        if (!is_dir($absDir)) {
            @mkdir($absDir, 0755, true);
        }
        if (!is_file($absDir . DIRECTORY_SEPARATOR . 'index.html')) {
            @file_put_contents($absDir . DIRECTORY_SEPARATOR . 'index.html', '');
        }

        $safeSlug = preg_replace('/[^a-zA-Z0-9_\-]+/', '_', pathinfo($origName, PATHINFO_FILENAME));
        $safeSlug = trim(substr((string)$safeSlug, 0, 50), '_');
        if ($safeSlug === '') $safeSlug = 'laporan_pkl';
        $storedName = 'laporan_' . $id_siswa . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '_' . $safeSlug . '.' . $ext;
        $absPath = $absDir . DIRECTORY_SEPARATOR . $storedName;

        if (!@move_uploaded_file($file['tmp_name'], $absPath)) {
            return ['ok' => false, 'message' => 'Gagal menyimpan file laporan ke server.'];
        }

        return [
            'ok' => true,
            'rel_path' => $relDir . '/' . $storedName,
            'file_name' => $origName,
            'file_size' => $size,
            'file_ext' => $ext,
        ];
    }
}

if (!function_exists('pkl_default_bagian_wajib')) {
    function pkl_default_bagian_wajib(): array
    {
        return [
            'Lembar Pengesahan',
            'Kata Pengantar',
            'Daftar Isi',
            'BAB I',
            'Latar Belakang',
            'Tujuan',
            'BAB II',
            'BAB III',
            'BAB IV',
            'Kesimpulan',
            'Saran',
            'Daftar Pustaka',
            'Lampiran',
        ];
    }
}

if (!function_exists('pkl_get_active_template')) {
    function pkl_get_active_template(mysqli $conn): ?array
    {
        pkl_monitoring_ensure_tables($conn);
        $res = @$conn->query("SELECT * FROM pkl_template_laporan WHERE is_active = 1 ORDER BY id_template DESC LIMIT 1");
        if ($res && ($row = $res->fetch_assoc())) {
            return $row;
        }
        return null;
    }
}

if (!function_exists('pkl_save_template_file')) {
    function pkl_save_template_file(array $file): array
    {
        if (empty($file['tmp_name']) || !isset($file['error']) || (int)$file['error'] !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'message' => 'File template gagal diunggah. Pastikan file dipilih dan ukurannya sesuai.'];
        }
        $maxBytes = 15 * 1024 * 1024; // 15 MB
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > $maxBytes) {
            return ['ok' => false, 'message' => 'Ukuran file template maksimal 15 MB.'];
        }
        $origName = basename((string)($file['name'] ?? 'template_laporan_pkl.docx'));
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $allowedExt = ['docx', 'pdf', 'doc'];
        if (!in_array($ext, $allowedExt, true)) {
            return ['ok' => false, 'message' => 'Format file tidak didukung. Gunakan DOCX, PDF, atau DOC.'];
        }

        $rootDir = dirname(__DIR__);
        $relDir = 'uploads/pkl_template';
        $absDir = $rootDir . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'pkl_template';
        if (!is_dir($absDir)) {
            @mkdir($absDir, 0755, true);
        }
        if (!is_file($absDir . DIRECTORY_SEPARATOR . 'index.html')) {
            @file_put_contents($absDir . DIRECTORY_SEPARATOR . 'index.html', '');
        }

        $safeSlug = preg_replace('/[^a-zA-Z0-9_\-]+/', '_', pathinfo($origName, PATHINFO_FILENAME));
        $safeSlug = trim(substr((string)$safeSlug, 0, 50), '_');
        if ($safeSlug === '') $safeSlug = 'template_laporan_pkl';
        $storedName = 'template_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '_' . $safeSlug . '.' . $ext;
        $absPath = $absDir . DIRECTORY_SEPARATOR . $storedName;

        if (!@move_uploaded_file($file['tmp_name'], $absPath)) {
            return ['ok' => false, 'message' => 'Gagal menyimpan file template ke server.'];
        }

        return [
            'ok' => true,
            'rel_path' => $relDir . '/' . $storedName,
            'file_name' => $origName,
            'file_size' => $size,
            'file_ext' => $ext,
        ];
    }
}
