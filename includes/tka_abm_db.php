<?php
/**
 * Shared DB schema, auth helpers, & smart filename matcher untuk Hasil PDF TKA (Kelas XII) & ABM (Kelas XI).
 * Kompatibel penuh dengan PHP 7.4 dan PHP 8.1+.
 */

if (!function_exists('tka_abm_ensure_tables')) {
    function tka_abm_ensure_tables($conn)
    {
        static $initialized = false;
        if ($initialized || !$conn) {
            return;
        }
        $initialized = true;

        @$conn->query("
            CREATE TABLE IF NOT EXISTS tb_hasil_tka_abm (
                id INT AUTO_INCREMENT PRIMARY KEY,
                jenis ENUM('TKA','ABM') NOT NULL DEFAULT 'TKA',
                id_siswa INT DEFAULT NULL,
                id_kelas INT DEFAULT NULL,
                tahun_ajaran VARCHAR(20) NOT NULL DEFAULT '',
                nama_file_asli VARCHAR(255) NOT NULL,
                file_path VARCHAR(255) NOT NULL,
                file_size INT NOT NULL DEFAULT 0,
                match_method VARCHAR(30) NOT NULL DEFAULT 'manual',
                uploaded_by VARCHAR(120) DEFAULT NULL,
                uploaded_role VARCHAR(30) DEFAULT NULL,
                download_count INT NOT NULL DEFAULT 0,
                last_viewed_at DATETIME DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_tka_abm_jenis_siswa (jenis, id_siswa),
                INDEX idx_tka_abm_kelas (id_kelas),
                INDEX idx_tka_abm_jenis_ta (jenis, tahun_ajaran)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        @$conn->query("
            CREATE TABLE IF NOT EXISTS tb_nilai_tka (
                id INT AUTO_INCREMENT PRIMARY KEY,
                id_siswa INT DEFAULT NULL,
                id_kelas INT DEFAULT NULL,
                tahun_ajaran VARCHAR(20) NOT NULL DEFAULT '',
                no_urut INT DEFAULT NULL,
                nomor_peserta VARCHAR(50) NOT NULL,
                nisn VARCHAR(20) NOT NULL DEFAULT '',
                nama_peserta VARCHAR(150) NOT NULL DEFAULT '',
                ttl VARCHAR(150) DEFAULT NULL,
                bind_nilai VARCHAR(20) DEFAULT NULL,
                bind_predikat VARCHAR(30) DEFAULT NULL,
                bing_nilai VARCHAR(20) DEFAULT NULL,
                bing_predikat VARCHAR(30) DEFAULT NULL,
                mat_nilai VARCHAR(20) DEFAULT NULL,
                mat_predikat VARCHAR(30) DEFAULT NULL,
                pil1_mapel VARCHAR(120) DEFAULT NULL,
                pil1_nilai VARCHAR(20) DEFAULT NULL,
                pil1_predikat VARCHAR(30) DEFAULT NULL,
                pil2_mapel VARCHAR(120) DEFAULT NULL,
                pil2_nilai VARCHAR(20) DEFAULT NULL,
                pil2_predikat VARCHAR(30) DEFAULT NULL,
                match_method VARCHAR(30) NOT NULL DEFAULT 'unmatched',
                sumber_file VARCHAR(255) DEFAULT NULL,
                imported_by VARCHAR(120) DEFAULT NULL,
                view_count INT NOT NULL DEFAULT 0,
                last_viewed_at DATETIME DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_tka_peserta_ta (nomor_peserta, tahun_ajaran),
                INDEX idx_tka_siswa (id_siswa),
                INDEX idx_tka_kelas (id_kelas),
                INDEX idx_tka_nisn (nisn)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        @$conn->query("
            CREATE TABLE IF NOT EXISTS tb_nilai_abm (
                id INT AUTO_INCREMENT PRIMARY KEY,
                id_siswa INT NOT NULL,
                id_kelas INT DEFAULT NULL,
                tahun_ajaran VARCHAR(20) NOT NULL DEFAULT '',
                klerikal DECIMAL(5,2) DEFAULT NULL,
                mekanik DECIMAL(5,2) DEFAULT NULL,
                verbal DECIMAL(5,2) DEFAULT NULL,
                spasial DECIMAL(5,2) DEFAULT NULL,
                kuantitatif DECIMAL(5,2) DEFAULT NULL,
                penggunaan_bahasa DECIMAL(5,2) DEFAULT NULL,
                penalaran DECIMAL(5,2) DEFAULT NULL,
                bakat_1 VARCHAR(60) DEFAULT NULL,
                bakat_2 VARCHAR(60) DEFAULT NULL,
                bakat_3 VARCHAR(60) DEFAULT NULL,
                tanggal_tes VARCHAR(60) DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_abm_siswa_ta (id_siswa, tahun_ajaran),
                INDEX idx_abm_kelas (id_kelas)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
}

if (!function_exists('tka_abm_predikat_badge')) {
    function tka_abm_predikat_badge($predikat): array
    {
        $p = strtolower(trim((string)$predikat));
        if ($p === 'istimewa') return ['Istimewa', 'primary', '#dbeafe', '#1d4ed8'];
        if ($p === 'baik')     return ['Baik', 'success', '#dcfce7', '#166534'];
        if ($p === 'memadai')  return ['Memadai', 'info', '#e0f2fe', '#0369a1'];
        if ($p === 'kurang')   return ['Kurang', 'danger', '#fee2e2', '#991b1b'];
        return ['-', 'secondary', '#f1f5f9', '#64748b'];
    }
}

if (!function_exists('tka_abm_upload_root')) {
    function tka_abm_upload_root(): string
    {
        $root = dirname(__DIR__) . '/uploads/tka_abm';
        if (!is_dir($root)) {
            @mkdir($root, 0777, true);
            @chmod($root, 0777);
        }
        foreach (['tka', 'abm'] as $sub) {
            $dir = $root . '/' . $sub;
            if (!is_dir($dir)) {
                @mkdir($dir, 0777, true);
                @chmod($dir, 0777);
            }
        }
        // Blokir akses langsung ke folder PDF agar semua akses lewat endpoint terautentikasi
        $ht = $root . '/.htaccess';
        if (!is_file($ht)) {
            @file_put_contents($ht, "Options -Indexes\n<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n");
        }
        return $root;
    }
}

if (!function_exists('tka_abm_get_user_access')) {
    /**
     * Mengembalikan info hak akses user aktif:
     * - can_manage : true untuk Admin, Kurikulum, BP/BK
     * - can_view   : true untuk Admin, Kurikulum, BP/BK, atau Wali Kelas
     * - is_walas   : true jika akses sebagai Wali Kelas saja
     * - walas_kelas_ids : daftar id_kelas perwalian (jika walas)
     * - role_label : label peran untuk tampilan/log
     * - back_url   : URL kembali ke dashboard asal
     */
    function tka_abm_get_user_access($conn): array
    {
        $lvl = strtolower(trim((string)($_SESSION['level'] ?? '')));
        $roles = isset($_SESSION['roles']) && is_array($_SESSION['roles'])
            ? array_map(static function ($r) { return strtolower(trim((string)$r)); }, $_SESSION['roles'])
            : [];
        $allRoles = array_unique(array_filter(array_merge([$lvl], $roles)));

        $isAdmin     = in_array('admin', $allRoles, true);
        $isKurikulum = !empty(array_intersect($allRoles, ['kurikulum', 'wakasek_kurikulum']));
        $isBk        = !empty(array_intersect($allRoles, ['bk', 'bp', 'guru_bk']));
        $isKesiswaan = !empty(array_intersect($allRoles, ['kesiswaan', 'wakasek_kesiswaan']));

        // Aksi penuh (hapus, cetak, bulk cetak, download) KHUSUS untuk role aktif Admin, Kurikulum & BP/BK
        $isActiveKurikulumOrBk = in_array($lvl, ['admin', 'administrator', 'kurikulum', 'wakasek_kurikulum', 'bk', 'bp', 'guru_bk'], true);

        $canManage = ($isAdmin || $isKurikulum || $isBk);
        $canAnalytics = ($canManage || $isKesiswaan);
        $walasKelasIds = [];

        $idGuru = (int)($_SESSION['id_guru'] ?? 0);
        if ($idGuru > 0 && $conn) {
            try {
                $chkW = @$conn->query("SHOW TABLES LIKE 'tb_walas'");
                if ($chkW && $chkW->num_rows > 0) {
                    if ($stW = @$conn->prepare("SELECT id_kelas FROM tb_walas WHERE id_guru = ?")) {
                        $stW->bind_param('i', $idGuru);
                        if ($stW->execute()) {
                            $resW = $stW->get_result();
                            while ($rw = $resW->fetch_assoc()) {
                                $idk = (int)($rw['id_kelas'] ?? 0);
                                if ($idk > 0) $walasKelasIds[] = $idk;
                            }
                        }
                        $stW->close();
                    }
                }
                if ($stG = @$conn->prepare("SELECT id_kelas FROM guru WHERE id_guru = ? AND id_kelas IS NOT NULL AND id_kelas > 0")) {
                    $stG->bind_param('i', $idGuru);
                    if ($stG->execute()) {
                        $resG = $stG->get_result();
                        while ($rg = $resG->fetch_assoc()) {
                            $idk = (int)($rg['id_kelas'] ?? 0);
                            if ($idk > 0) $walasKelasIds[] = $idk;
                        }
                    }
                    $stG->close();
                }
            } catch (Throwable $e) {
                // ignore
            }
        }
        $walasKelasIds = array_values(array_unique($walasKelasIds));
        $isWalasOnly = (!$canManage && (!empty($walasKelasIds) || in_array('walas', $allRoles, true)));

        // Tentukan back_url dan label berdasarkan role aktif
        $backUrl = '../admin.php';
        $roleLabel = 'Admin';
        if ($lvl === 'kurikulum' || $lvl === 'wakasek_kurikulum') {
            $backUrl = '../kurikulum/index.php';
            $roleLabel = 'Kurikulum';
        } elseif (in_array($lvl, ['bk', 'bp', 'guru_bk'], true)) {
            $backUrl = '../bp/index.php';
            $roleLabel = 'BP / BK';
        } elseif ($lvl === 'kesiswaan' || $lvl === 'wakasek_kesiswaan') {
            $backUrl = '../kesiswaan/index.php';
            $roleLabel = 'Kesiswaan';
        } elseif ($lvl === 'walas' || $lvl === 'guru') {
            $backUrl = '../../guru/index.php';
            $roleLabel = 'Wali Kelas';
        } elseif ($isKurikulum) {
            $backUrl = '../kurikulum/index.php';
            $roleLabel = 'Kurikulum';
        } elseif ($isBk) {
            $backUrl = '../bp/index.php';
            $roleLabel = 'BP / BK';
        } elseif ($isKesiswaan) {
            $backUrl = '../kesiswaan/index.php';
            $roleLabel = 'Kesiswaan';
        }

        return [
            'can_manage'       => $canManage,
            'can_kurikulum_bk' => $isActiveKurikulumOrBk,
            'can_analytics'    => $canAnalytics,
            'can_view'         => ($canManage || $isWalasOnly || $isKesiswaan),
            'is_walas_only'    => $isWalasOnly,
            'is_kesiswaan'     => $isKesiswaan,
            'walas_kelas_ids'  => $walasKelasIds,
            'role_label'       => $roleLabel,
            'back_url'         => $backUrl,
        ];
    }
}

if (!function_exists('tka_abm_detect_tingkat')) {
    /**
     * Mendeteksi tingkat kelas ('X', 'XI', 'XII', atau '') dari nama_kelas.
     */
    function tka_abm_detect_tingkat(string $namaKelas): string
    {
        $u = strtoupper(trim($namaKelas));
        if (preg_match('/^(XII|12)\b/', $u)) return 'XII';
        if (preg_match('/^(XI|11)\b/', $u))  return 'XI';
        if (preg_match('/^(X|10)\b/', $u))   return 'X';
        return '';
    }
}

if (!function_exists('tka_abm_normalize_name')) {
    function tka_abm_normalize_name(string $str): string
    {
        $s = strtolower($str);
        $s = preg_replace('/[^a-z0-9]+/', ' ', $s);
        return trim((string)$s);
    }
}

if (!function_exists('tka_abm_build_student_index')) {
    /**
     * Membangun indeks seluruh siswa (NISN, NIS, Nama) termasuk fallback NISN dari dapodik_siswa.
     */
    function tka_abm_build_student_index($conn): array
    {
        $hasNisnCol = false;
        try {
            $chk = @$conn->query("SHOW COLUMNS FROM tb_siswa LIKE 'nisn'");
            $hasNisnCol = ($chk && $chk->num_rows > 0);
        } catch (Throwable $e) {
            $hasNisnCol = false;
        }

        $selNisn = $hasNisnCol ? 's.nisn' : "'' AS nisn";
        $students = [];
        $byNisn = [];
        $byNis  = [];

        $sql = "
            SELECT s.id_siswa, s.nama_siswa, s.nis, {$selNisn}, s.id_kelas, k.nama_kelas
            FROM tb_siswa s
            LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
            ORDER BY k.nama_kelas ASC, s.nama_siswa ASC
        ";
        if ($res = @$conn->query($sql)) {
            while ($r = $res->fetch_assoc()) {
                $id = (int)$r['id_siswa'];
                $nis  = preg_replace('/\D+/', '', (string)($r['nis'] ?? ''));
                $nisn = preg_replace('/\D+/', '', (string)($r['nisn'] ?? ''));
                $namaNorm = tka_abm_normalize_name((string)($r['nama_siswa'] ?? ''));
                $tingkat  = tka_abm_detect_tingkat((string)($r['nama_kelas'] ?? ''));

                $item = [
                    'id_siswa'   => $id,
                    'id_kelas'   => (int)($r['id_kelas'] ?? 0),
                    'nama_siswa' => (string)($r['nama_siswa'] ?? ''),
                    'nama_kelas' => (string)($r['nama_kelas'] ?? ''),
                    'tingkat'    => $tingkat,
                    'nis'        => $nis,
                    'nisn'       => $nisn,
                    'nama_norm'  => $namaNorm,
                ];
                $students[$id] = $item;
                if ($nisn !== '' && strlen($nisn) >= 8) {
                    $byNisn[$nisn] = $id;
                }
                if ($nis !== '' && strlen($nis) >= 4) {
                    $byNis[$nis] = $id;
                }
            }
        }

        // Lengkapi NISN dari tabel dapodik_siswa jika ada
        try {
            $chkDp = @$conn->query("SHOW TABLES LIKE 'dapodik_siswa'");
            if ($chkDp && $chkDp->num_rows > 0) {
                $resDp = @$conn->query("SELECT nisn, nipd, nama FROM dapodik_siswa WHERE nisn IS NOT NULL AND nisn != ''");
                if ($resDp) {
                    $nameToIds = [];
                    foreach ($students as $sid => $st) {
                        if ($st['nama_norm'] !== '') {
                            $nameToIds[$st['nama_norm']][] = $sid;
                        }
                    }
                    while ($dp = $resDp->fetch_assoc()) {
                        $dpNisn = preg_replace('/\D+/', '', (string)($dp['nisn'] ?? ''));
                        if (strlen($dpNisn) < 8 || isset($byNisn[$dpNisn])) continue;

                        $dpNipd = preg_replace('/\D+/', '', (string)($dp['nipd'] ?? ''));
                        $matchedSid = 0;
                        if ($dpNipd !== '' && isset($byNis[$dpNipd])) {
                            $matchedSid = $byNis[$dpNipd];
                        } else {
                            $dpNama = tka_abm_normalize_name((string)($dp['nama'] ?? ''));
                            if ($dpNama !== '' && isset($nameToIds[$dpNama]) && count($nameToIds[$dpNama]) === 1) {
                                $matchedSid = $nameToIds[$dpNama][0];
                            }
                        }
                        if ($matchedSid > 0 && isset($students[$matchedSid])) {
                            $students[$matchedSid]['nisn'] = $dpNisn;
                            $byNisn[$dpNisn] = $matchedSid;
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            // abaikan jika dapodik_siswa tidak ada
        }

        return [
            'students' => $students,
            'by_nisn'  => $byNisn,
            'by_nis'   => $byNis,
        ];
    }
}

if (!function_exists('tka_abm_match_student')) {
    /**
     * Mencocokkan nama file PDF ke siswa berdasarkan NISN -> NIS -> Nama Siswa.
     * Memprioritaskan tingkat yang sesuai (XII untuk TKA, XI untuk ABM).
     */
    function tka_abm_match_student(string $filename, array $index, string $jenis = 'TKA'): ?array
    {
        $base = pathinfo($filename, PATHINFO_FILENAME);
        $expectedTingkat = ($jenis === 'ABM') ? 'XI' : 'XII';

        // 1. Cari semua rangkaian angka 4..12 digit di nama file
        if (preg_match_all('/\d{4,12}/', $base, $m)) {
            $nums = $m[0];
            // Cek NISN dulu (umumnya 10 digit)
            foreach ($nums as $num) {
                if (isset($index['by_nisn'][$num])) {
                    $sid = $index['by_nisn'][$num];
                    return ['student' => $index['students'][$sid], 'method' => 'nisn'];
                }
                // Kadang NISN 10 digit tanpa leading zero (9 digit)
                if (strlen($num) === 9 && isset($index['by_nisn']['0' . $num])) {
                    $sid = $index['by_nisn']['0' . $num];
                    return ['student' => $index['students'][$sid], 'method' => 'nisn'];
                }
            }
            // Cek NIS
            foreach ($nums as $num) {
                if (isset($index['by_nis'][$num])) {
                    $sid = $index['by_nis'][$num];
                    return ['student' => $index['students'][$sid], 'method' => 'nis'];
                }
            }
        }

        // 2. Pencocokan Nama Siswa (exact, compact tanpa spasi, atau substring nama lengkap)
        $baseNorm = tka_abm_normalize_name($base);
        // Bersihkan kata umum non-nama dan angka NISN/NIS
        $cleanNorm = trim((string)preg_replace('/\b(tka|abm|hasil|laporan|sertifikat|nilai|kelas|xii|xi|x|smk|smkn|202\d)\b/', ' ', $baseNorm));
        $cleanNorm = trim((string)preg_replace('/\b\d{4,12}\b/', ' ', $cleanNorm));
        $cleanNorm = trim((string)preg_replace('/\s+/', ' ', $cleanNorm));
        $cleanCompact = str_replace(' ', '', $cleanNorm);

        if (strlen($cleanNorm) >= 4) {
            $bestMatch = null;
            $bestScore = 0;

            foreach ($index['students'] as $st) {
                $nm = $st['nama_norm'];
                if (strlen($nm) < 4) continue;
                $nmCompact = str_replace(' ', '', $nm);

                $score = 0;
                if ($nm === $cleanNorm || $nm === $baseNorm || ($cleanCompact !== '' && $nmCompact === $cleanCompact)) {
                    $score = 100;
                } elseif (strpos(' ' . $baseNorm . ' ', ' ' . $nm . ' ') !== false) {
                    $score = 80 + min(15, strlen($nm));
                } elseif (strlen($cleanNorm) >= 6 && strpos(' ' . $nm . ' ', ' ' . $cleanNorm . ' ') !== false) {
                    $score = 65 + min(10, strlen($cleanNorm));
                }

                if ($score > 0) {
                    // Bonus jika tingkat kelas sesuai jenis asesmen
                    if ($st['tingkat'] === $expectedTingkat) {
                        $score += 20;
                    }
                    if ($score > $bestScore) {
                        $bestScore = $score;
                        $bestMatch = $st;
                    }
                }
            }

            if ($bestMatch !== null && $bestScore >= 75) {
                return ['student' => $bestMatch, 'method' => 'nama'];
            }
        }

        return null;
    }
}

if (!function_exists('tka_abm_is_valid_pdf_bytes')) {
    function tka_abm_is_valid_pdf_bytes(string $filePath): bool
    {
        if (!is_file($filePath) || filesize($filePath) < 16) return false;
        $fh = @fopen($filePath, 'rb');
        if (!$fh) return false;
        $head = fread($fh, 10);
        fclose($fh);
        return (is_string($head) && strpos($head, '%PDF-') !== false);
    }
}

if (!function_exists('tka_abm_save_record')) {
    /**
     * Menyimpan file PDF (dari path sumber lokal / tmp) ke uploads/tka_abm/{tka|abm}/ dan database.
     * Jika siswa sudah memiliki file untuk jenis yang sama, file lama diganti agar tidak duplikat.
     */
    function tka_abm_save_record(
        $conn,
        string $sourcePath,
        string $origName,
        string $jenis,
        string $tahunAjaran,
        ?int $idSiswa,
        ?int $idKelas,
        string $matchMethod,
        string $uploadedBy,
        string $uploadedRole
    ): array {
        $jenis = strtoupper($jenis) === 'ABM' ? 'ABM' : 'TKA';
        $subDir = strtolower($jenis);
        $root = tka_abm_upload_root();

        if (!tka_abm_is_valid_pdf_bytes($sourcePath)) {
            return ['ok' => false, 'error' => 'File bukan dokumen PDF yang valid: ' . $origName];
        }

        $safeBase = preg_replace('/[^a-zA-Z0-9._-]+/', '_', basename($origName));
        if (strtolower(pathinfo($safeBase, PATHINFO_EXTENSION)) !== 'pdf') {
            $safeBase .= '.pdf';
        }
        $uniqueName = date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '_' . substr($safeBase, -80);
        $relPath = $subDir . '/' . $uniqueName;
        $destPath = $root . '/' . $relPath;

        $destDir = $root . '/' . $subDir;
        if (!is_dir($destDir) || !is_writable($destDir)) {
            return ['ok' => false, 'error' => 'Folder penyimpanan tidak dapat ditulis (periksa permission uploads/tka_abm/' . $subDir . ').'];
        }

        $savedFile = false;
        if (is_uploaded_file($sourcePath)) {
            $savedFile = @move_uploaded_file($sourcePath, $destPath);
        }
        if (!$savedFile) {
            $savedFile = @copy($sourcePath, $destPath);
        }
        if (!$savedFile) {
            return ['ok' => false, 'error' => 'Gagal menyimpan file PDF ke server: ' . $origName];
        }
        $fileSize = (int)@filesize($destPath);

        // Jika sudah ada record untuk (jenis, id_siswa), update dan hapus file lama
        if ($idSiswa !== null && $idSiswa > 0) {
            $oldId = 0;
            $oldPath = '';
            if ($stOld = @$conn->prepare("SELECT id, file_path FROM tb_hasil_tka_abm WHERE jenis = ? AND id_siswa = ? LIMIT 1")) {
                $stOld->bind_param('si', $jenis, $idSiswa);
                if ($stOld->execute() && ($ro = $stOld->get_result()->fetch_assoc())) {
                    $oldId = (int)$ro['id'];
                    $oldPath = (string)($ro['file_path'] ?? '');
                }
                $stOld->close();
            }

            if ($oldId > 0) {
                $stUpd = @$conn->prepare("
                    UPDATE tb_hasil_tka_abm
                    SET id_kelas = ?, tahun_ajaran = ?, nama_file_asli = ?, file_path = ?, file_size = ?,
                        match_method = ?, uploaded_by = ?, uploaded_role = ?, updated_at = NOW()
                    WHERE id = ?
                ");
                if ($stUpd) {
                    $stUpd->bind_param('isssisssi', $idKelas, $tahunAjaran, $origName, $relPath, $fileSize, $matchMethod, $uploadedBy, $uploadedRole, $oldId);
                    $ok = $stUpd->execute();
                    $stUpd->close();
                    if ($ok) {
                        if ($oldPath !== '' && $oldPath !== $relPath) {
                            $oldFull = $root . '/' . ltrim($oldPath, '/');
                            if (is_file($oldFull)) @unlink($oldFull);
                        }
                        return ['ok' => true, 'id' => $oldId, 'replaced' => true];
                    }
                }
                @unlink($destPath);
                return ['ok' => false, 'error' => 'Gagal memperbarui data PDF di database.'];
            }
        }

        // Insert baru
        $idSiswaVal = ($idSiswa !== null && $idSiswa > 0) ? $idSiswa : 0;
        $idKelasVal = ($idKelas !== null && $idKelas > 0) ? $idKelas : 0;
        $stIns = @$conn->prepare("
            INSERT INTO tb_hasil_tka_abm
                (jenis, id_siswa, id_kelas, tahun_ajaran, nama_file_asli, file_path, file_size, match_method, uploaded_by, uploaded_role)
            VALUES (?, NULLIF(?, 0), NULLIF(?, 0), ?, ?, ?, ?, ?, ?, ?)
        ");
        if ($stIns) {
            $stIns->bind_param('siisssisss', $jenis, $idSiswaVal, $idKelasVal, $tahunAjaran, $origName, $relPath, $fileSize, $matchMethod, $uploadedBy, $uploadedRole);
            if ($stIns->execute()) {
                $newId = (int)$stIns->insert_id;
                $stIns->close();
                return ['ok' => true, 'id' => $newId, 'replaced' => false];
            }
            $err = $stIns->error;
            $stIns->close();
            @unlink($destPath);
            return ['ok' => false, 'error' => 'Gagal menyimpan ke database: ' . $err];
        }

        @unlink($destPath);
        return ['ok' => false, 'error' => 'Gagal menyiapkan query penyimpanan PDF.'];
    }
}
