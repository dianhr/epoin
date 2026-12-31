<?php
/**
 * Shared DB schema, auth & helper functions for Satgas Kedisiplinan Sekolah
 */

if (!function_exists('satgas_ensure_tables')) {
    function satgas_ensure_tables($conn)
    {
        static $initialized = false;
        if ($initialized || !$conn) {
            return;
        }
        $initialized = true;

        $conn->query("
            CREATE TABLE IF NOT EXISTS satgas_anggota (
                id_satgas INT AUTO_INCREMENT PRIMARY KEY,
                id_siswa INT NOT NULL,
                jabatan VARCHAR(80) NOT NULL DEFAULT 'Anggota Satgas',
                regu VARCHAR(60) DEFAULT NULL,
                status ENUM('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
                diangkat_oleh VARCHAR(120) DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_satgas_siswa (id_siswa),
                INDEX idx_satgas_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $conn->query("
            CREATE TABLE IF NOT EXISTS satgas_pelanggaran (
                id_log INT AUTO_INCREMENT PRIMARY KEY,
                id_poin INT DEFAULT NULL,
                id_siswa_pelanggar INT NOT NULL,
                id_siswa_satgas INT NOT NULL DEFAULT 0,
                nama_pencatat VARCHAR(120) DEFAULT NULL,
                keterangan VARCHAR(255) NOT NULL,
                poin INT NOT NULL DEFAULT 0,
                tanggal DATE NOT NULL,
                waktu TIME DEFAULT NULL,
                lokasi VARCHAR(150) DEFAULT NULL,
                catatan_kejadian TEXT DEFAULT NULL,
                foto_bukti VARCHAR(255) DEFAULT NULL,
                status_verifikasi ENUM('tercatat','terverifikasi','dibatalkan') NOT NULL DEFAULT 'tercatat',
                verifikasi_oleh VARCHAR(120) DEFAULT NULL,
                verifikasi_at DATETIME DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_sp_pelanggar (id_siswa_pelanggar),
                INDEX idx_sp_satgas (id_siswa_satgas),
                INDEX idx_sp_tanggal (tanggal),
                INDEX idx_sp_poin (id_poin)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $conn->query("
            CREATE TABLE IF NOT EXISTS kesiswaan_jenis_pelanggaran (
                id_jenis INT AUTO_INCREMENT PRIMARY KEY,
                kode VARCHAR(30) DEFAULT NULL,
                kategori VARCHAR(60) NOT NULL DEFAULT 'Kedisiplinan',
                nama_pelanggaran VARCHAR(255) NOT NULL,
                bobot INT NOT NULL DEFAULT 5,
                status ENUM('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_kjp_status (status),
                INDEX idx_kjp_kat (kategori)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // Auto-seed awal dari master poin (id_siswa = 0) jika tabel masih kosong
        $chkCnt = @$conn->query("SELECT COUNT(*) AS c FROM kesiswaan_jenis_pelanggaran");
        if ($chkCnt && (int)($chkCnt->fetch_assoc()['c'] ?? 0) === 0) {
            $resSeed = @$conn->query("SELECT DISTINCT keterangan, poin FROM poin WHERE id_siswa = 0 AND keterangan != '' ORDER BY keterangan ASC");
            if ($resSeed && $resSeed->num_rows > 0) {
                $stSeed = $conn->prepare("INSERT INTO kesiswaan_jenis_pelanggaran (kategori, nama_pelanggaran, bobot, status) VALUES ('Kedisiplinan', ?, ?, 'aktif')");
                if ($stSeed) {
                    while ($rs = $resSeed->fetch_assoc()) {
                        $nm = trim((string)$rs['keterangan']);
                        $pt = max(0, (int)$rs['poin']);
                        if ($nm !== '') {
                            $stSeed->bind_param('si', $nm, $pt);
                            $stSeed->execute();
                        }
                    }
                    $stSeed->close();
                }
            }
        }
    }
}

if (!function_exists('satgas_get_master_pelanggaran')) {
    function satgas_get_master_pelanggaran($conn)
    {
        satgas_ensure_tables($conn);
        $list = [];
        $res = @$conn->query("
            SELECT id_jenis, kode, kategori, nama_pelanggaran AS keterangan, bobot AS poin
            FROM kesiswaan_jenis_pelanggaran
            WHERE status = 'aktif'
            ORDER BY kategori ASC, bobot ASC, nama_pelanggaran ASC
        ");
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $list[] = $r;
            }
        }
        if (empty($list)) {
            $res2 = @$conn->query("SELECT DISTINCT keterangan, poin FROM poin WHERE id_siswa = 0 AND keterangan != '' ORDER BY keterangan ASC");
            if ($res2) {
                while ($r2 = $res2->fetch_assoc()) {
                    $r2['kategori'] = 'Umum';
                    $r2['kode'] = '';
                    $list[] = $r2;
                }
            }
        }
        return $list;
    }
}

if (!function_exists('satgas_resolve_bobot')) {
    /**
     * Pastikan bobot pelanggaran mengikuti setting resmi Kesiswaan jika jenis pelanggaran terdaftar.
     */
    function satgas_resolve_bobot($conn, $keterangan, $fallback_poin)
    {
        $ket = trim((string)$keterangan);
        if ($ket === '' || !$conn) {
            return max(0, (int)$fallback_poin);
        }
        $st = @$conn->prepare("SELECT bobot FROM kesiswaan_jenis_pelanggaran WHERE nama_pelanggaran = ? AND status = 'aktif' LIMIT 1");
        if ($st) {
            $st->bind_param('s', $ket);
            if ($st->execute()) {
                $row = $st->get_result()->fetch_assoc();
                $st->close();
                if ($row) {
                    return max(0, (int)$row['bobot']);
                }
            } else {
                $st->close();
            }
        }
        return max(0, (int)$fallback_poin);
    }
}

if (!function_exists('satgas_is_student_member')) {
    function satgas_is_student_member($conn, $id_siswa)
    {
        $id_siswa = (int)$id_siswa;
        if ($id_siswa <= 0 || !$conn) {
            return null;
        }
        satgas_ensure_tables($conn);

        // 1. Cek langsung berdasarkan id_siswa
        $stmt = $conn->prepare("SELECT * FROM satgas_anggota WHERE id_siswa = ? AND status = 'aktif' LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('i', $id_siswa);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                return $row;
            }
        }

        // 2. Fallback: cocokkan via NIS / NISN / (nama_siswa + id_kelas) jika ada duplikat baris tb_siswa
        $stS = $conn->prepare("SELECT nis, nisn, nama_siswa, id_kelas FROM tb_siswa WHERE id_siswa = ? LIMIT 1");
        if ($stS) {
            $stS->bind_param('i', $id_siswa);
            $stS->execute();
            $me = $stS->get_result()->fetch_assoc();
            $stS->close();
            if ($me) {
                $nis = trim((string)($me['nis'] ?? ''));
                $nisn = trim((string)($me['nisn'] ?? ''));
                $nama = trim((string)($me['nama_siswa'] ?? ''));
                $idk = (int)($me['id_kelas'] ?? 0);

                $stF = $conn->prepare("
                    SELECT sa.*
                    FROM satgas_anggota sa
                    INNER JOIN tb_siswa s ON s.id_siswa = sa.id_siswa
                    WHERE sa.status = 'aktif'
                      AND (
                          (? != '' AND TRIM(s.nis) = ?)
                          OR (? != '' AND TRIM(s.nisn) = ?)
                          OR (? != '' AND LOWER(TRIM(s.nama_siswa)) = LOWER(?) AND s.id_kelas = ?)
                      )
                    LIMIT 1
                ");
                if ($stF) {
                    $stF->bind_param('ssssssi', $nis, $nis, $nisn, $nisn, $nama, $nama, $idk);
                    $stF->execute();
                    $rowF = $stF->get_result()->fetch_assoc();
                    $stF->close();
                    if ($rowF) {
                        return $rowF;
                    }
                }
            }
        }

        return null;
    }
}

if (!function_exists('satgas_save_bukti_photo')) {
    function satgas_save_bukti_photo($base64_data, $id_pelanggar, $root_dir)
    {
        $base64_data = trim((string)$base64_data);
        if ($base64_data === '') {
            return ['ok' => true, 'path' => null, 'error' => null];
        }
        if (!preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,(.+)$/is', $base64_data, $m)) {
            return ['ok' => false, 'path' => null, 'error' => 'Format foto bukti tidak valid.'];
        }
        $binary = base64_decode($m[2], true);
        if ($binary === false || strlen($binary) === 0) {
            return ['ok' => false, 'path' => null, 'error' => 'Data foto bukti tidak valid.'];
        }
        if (strlen($binary) > 4 * 1024 * 1024) {
            return ['ok' => false, 'path' => null, 'error' => 'Ukuran foto bukti terlalu besar.'];
        }

        $root_dir = rtrim(str_replace('\\', '/', $root_dir), '/');
        $rel_dir = 'uploads/satgas';
        $abs_dir = $root_dir . '/' . $rel_dir;
        if (!is_dir($abs_dir)) {
            if (!@mkdir($abs_dir, 0775, true) && !is_dir($abs_dir)) {
                return ['ok' => false, 'path' => null, 'error' => 'Gagal membuat folder upload foto bukti.'];
            }
        }

        $filename = 'satgas_' . (int)$id_pelanggar . '_' . date('Ymd_His') . '_' . mt_rand(100, 999) . '.jpg';
        $abs_path = $abs_dir . '/' . $filename;

        if (function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
            $src = @imagecreatefromstring($binary);
            if ($src) {
                $ow = imagesx($src);
                $oh = imagesy($src);
                $maxDim = 640;
                $nw = $ow;
                $nh = $oh;
                if ($ow > $maxDim || $oh > $maxDim) {
                    if ($ow >= $oh) {
                        $nw = $maxDim;
                        $nh = max(1, (int)round(($oh * $maxDim) / $ow));
                    } else {
                        $nh = $maxDim;
                        $nw = max(1, (int)round(($ow * $maxDim) / $oh));
                    }
                }
                $dst = imagecreatetruecolor($nw, $nh);
                $white = imagecolorallocate($dst, 255, 255, 255);
                imagefill($dst, 0, 0, $white);
                imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $ow, $oh);
                imagedestroy($src);
                foreach ([62, 52, 42, 34] as $q) {
                    @imagejpeg($dst, $abs_path, $q);
                    if (@filesize($abs_path) <= 120 * 1024) {
                        break;
                    }
                }
                imagedestroy($dst);
                return ['ok' => true, 'path' => $rel_dir . '/' . $filename, 'error' => null];
            }
        }

        if (@file_put_contents($abs_path, $binary) === false) {
            return ['ok' => false, 'path' => null, 'error' => 'Gagal menyimpan foto bukti ke server.'];
        }
        return ['ok' => true, 'path' => $rel_dir . '/' . $filename, 'error' => null];
    }
}
