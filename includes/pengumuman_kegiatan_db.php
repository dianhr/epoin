<?php
/**
 * Shared DB Schema, Query Window (H-2, H-1, Hari H) & Banner Renderer — Pengumuman Kegiatan Sekolah
 * Meliputi kegiatan KBM, penggunaan ruangan khusus, rekrutmen PT/industri, dll.
 * Kompatibel penuh PHP 7.4 & PHP 8.1+.
 */

if (!function_exists('pengumuman_kegiatan_ensure_table')) {
    function pengumuman_kegiatan_ensure_table($conn)
    {
        static $done = false;
        if ($done || !$conn) return;
        $done = true;

        @$conn->query("
            CREATE TABLE IF NOT EXISTS tb_pengumuman_kegiatan (
                id INT AUTO_INCREMENT PRIMARY KEY,
                judul VARCHAR(200) NOT NULL,
                kategori ENUM('KBM','Ruangan Khusus','Rekrutmen PT / Industri','Kegiatan Sekolah','Lainnya') NOT NULL DEFAULT 'Kegiatan Sekolah',
                tanggal_kegiatan DATE NOT NULL,
                tanggal_selesai DATE DEFAULT NULL,
                jam_mulai TIME DEFAULT NULL,
                jam_selesai TIME DEFAULT NULL,
                lokasi_ruangan VARCHAR(160) DEFAULT NULL,
                isi_pengumuman TEXT NOT NULL,
                penyelenggara VARCHAR(120) DEFAULT NULL,
                target_mode ENUM('semua','khusus') NOT NULL DEFAULT 'semua',
                target_roles VARCHAR(200) NOT NULL DEFAULT '',
                status ENUM('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
                lampiran_pdf VARCHAR(255) DEFAULT NULL,
                lampiran_nama VARCHAR(255) DEFAULT NULL,
                created_by VARCHAR(120) DEFAULT NULL,
                created_role VARCHAR(50) DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_pk_status_tgl (status, tanggal_kegiatan)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // Auto-migrasi kolom lampiran PDF pada tabel yang sudah ada
        foreach ([
            'lampiran_pdf'  => "ALTER TABLE tb_pengumuman_kegiatan ADD COLUMN lampiran_pdf VARCHAR(255) DEFAULT NULL AFTER status",
            'lampiran_nama' => "ALTER TABLE tb_pengumuman_kegiatan ADD COLUMN lampiran_nama VARCHAR(255) DEFAULT NULL AFTER lampiran_pdf",
        ] as $col => $alterSql) {
            $chk = @$conn->query("SHOW COLUMNS FROM tb_pengumuman_kegiatan LIKE '{$col}'");
            if ($chk && $chk->num_rows === 0) {
                @$conn->query($alterSql);
            }
        }

        // Hapus otomatis pengumuman yang sudah memasuki H+1 beserta file PDF lampirannya
        pengumuman_kegiatan_purge_expired($conn);
    }
}

if (!function_exists('pengumuman_kegiatan_purge_expired')) {
    /**
     * Hapus otomatis pengumuman yang sudah lewat Hari H (memasuki H+1) dari database
     * beserta file PDF lampirannya di disk.
     */
    function pengumuman_kegiatan_purge_expired($conn)
    {
        static $purged = false;
        if ($purged || !$conn) return 0;
        $purged = true;

        $today = date('Y-m-d');
        $expiredIds = [];
        $sqlSel = "
            SELECT id, lampiran_pdf
            FROM tb_pengumuman_kegiatan
            WHERE GREATEST(
                    tanggal_kegiatan,
                    IF(tanggal_selesai IS NOT NULL AND YEAR(tanggal_selesai) > 0, tanggal_selesai, tanggal_kegiatan)
                  ) < ?
        ";
        if ($st = @$conn->prepare($sqlSel)) {
            $st->bind_param('s', $today);
            if ($st->execute()) {
                $res = $st->get_result();
                while ($row = $res->fetch_assoc()) {
                    $expiredIds[] = (int)$row['id'];
                    if (!empty($row['lampiran_pdf'])) {
                        pengumuman_kegiatan_delete_pdf_file($row['lampiran_pdf']);
                    }
                }
            }
            $st->close();
        }

        if (empty($expiredIds)) {
            return 0;
        }

        $idList = implode(',', array_map('intval', $expiredIds));
        @$conn->query("DELETE FROM tb_pengumuman_kegiatan WHERE id IN ({$idList})");
        return count($expiredIds);
    }
}

if (!function_exists('pengumuman_kegiatan_attachment_url')) {
    /**
     * Hasilkan URL web untuk lampiran PDF agar valid dipanggil dari dashboard di kedalaman folder mana pun.
     */
    function pengumuman_kegiatan_attachment_url($relPath)
    {
        $rel = ltrim(str_replace('\\', '/', trim((string)$relPath)), '/');
        if ($rel === '') return '';
        $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
        $projRoot = realpath(dirname(__DIR__));
        if ($docRoot && $projRoot) {
            $docRootNorm = rtrim(str_replace('\\', '/', $docRoot), '/');
            $projRootNorm = rtrim(str_replace('\\', '/', $projRoot), '/');
            if (stripos($projRootNorm, $docRootNorm) === 0) {
                $base = substr($projRootNorm, strlen($docRootNorm));
                $base = '/' . trim($base, '/');
                return ($base === '/' ? '' : $base) . '/' . $rel;
            }
        }
        return '/' . $rel;
    }
}

if (!function_exists('pengumuman_kegiatan_save_pdf')) {
    /**
     * Validasi dan simpan file PDF lampiran surat/dokumen pengumuman (maks 10 MB).
     */
    function pengumuman_kegiatan_save_pdf($file)
    {
        if (!is_array($file) || !isset($file['error']) || (int)$file['error'] === UPLOAD_ERR_NO_FILE) {
            return ['ok' => true, 'skipped' => true, 'path' => null, 'name' => null, 'error' => ''];
        }
        $err = (int)$file['error'];
        if ($err !== UPLOAD_ERR_OK) {
            $errMap = [
                UPLOAD_ERR_INI_SIZE   => 'Ukuran file PDF melebihi batas upload server.',
                UPLOAD_ERR_FORM_SIZE  => 'Ukuran file PDF melebihi batas formulir.',
                UPLOAD_ERR_PARTIAL    => 'Upload file PDF tidak lengkap, silakan coba lagi.',
                UPLOAD_ERR_NO_TMP_DIR => 'Folder sementara upload tidak tersedia di server.',
                UPLOAD_ERR_CANT_WRITE => 'Gagal menulis file PDF ke disk server.',
            ];
            return ['ok' => false, 'skipped' => false, 'path' => null, 'name' => null, 'error' => $errMap[$err] ?? 'Gagal mengunggah file PDF.'];
        }

        $maxBytes = 10 * 1024 * 1024;
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > $maxBytes) {
            return ['ok' => false, 'skipped' => false, 'path' => null, 'name' => null, 'error' => 'Ukuran dokumen PDF maksimal 10 MB.'];
        }

        $origName = trim((string)($file['name'] ?? 'dokumen.pdf'));
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if ($ext !== 'pdf') {
            return ['ok' => false, 'skipped' => false, 'path' => null, 'name' => null, 'error' => 'Dokumen lampiran harus berformat PDF (.pdf).'];
        }

        $tmpPath = (string)($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_file($tmpPath)) {
            return ['ok' => false, 'skipped' => false, 'path' => null, 'name' => null, 'error' => 'File upload sementara tidak ditemukan.'];
        }

        $fh = @fopen($tmpPath, 'rb');
        $head = $fh ? fread($fh, 8) : '';
        if ($fh) fclose($fh);
        if (strpos((string)$head, '%PDF-') !== 0) {
            return ['ok' => false, 'skipped' => false, 'path' => null, 'name' => null, 'error' => 'Isi file tidak valid sebagai dokumen PDF.'];
        }

        $relDir = 'uploads/pengumuman_kegiatan';
        $absDir = dirname(__DIR__) . '/' . $relDir;
        if (!is_dir($absDir) && !@mkdir($absDir, 0775, true)) {
            return ['ok' => false, 'skipped' => false, 'path' => null, 'name' => null, 'error' => 'Folder penyimpanan lampiran PDF tidak dapat dibuat.'];
        }

        try {
            $rand = bin2hex(random_bytes(4));
        } catch (Exception $e) {
            $rand = substr(md5(uniqid('', true)), 0, 8);
        }
        $fileName = 'surat_' . date('Ymd_His') . '_' . $rand . '.pdf';
        $absTarget = $absDir . '/' . $fileName;

        if (!@move_uploaded_file($tmpPath, $absTarget)) {
            return ['ok' => false, 'skipped' => false, 'path' => null, 'name' => null, 'error' => 'Gagal menyimpan file PDF ke folder tujuan.'];
        }

        $cleanOrig = preg_replace('/[^\p{L}\p{N}\s\.\-_()]/u', '', basename($origName));
        if ($cleanOrig === '' || strtolower(pathinfo($cleanOrig, PATHINFO_EXTENSION)) !== 'pdf') {
            $cleanOrig = $fileName;
        }
        if (strlen($cleanOrig) > 200) {
            $cleanOrig = substr($cleanOrig, 0, 196) . '.pdf';
        }

        return [
            'ok'      => true,
            'skipped' => false,
            'path'    => $relDir . '/' . $fileName,
            'name'    => $cleanOrig,
            'error'   => '',
        ];
    }
}

if (!function_exists('pengumuman_kegiatan_delete_pdf_file')) {
    function pengumuman_kegiatan_delete_pdf_file($relPath)
    {
        $rel = ltrim(str_replace('\\', '/', trim((string)$relPath)), '/');
        if ($rel === '' || strpos($rel, 'uploads/pengumuman_kegiatan/') !== 0) return;
        $abs = dirname(__DIR__) . '/' . $rel;
        if (is_file($abs)) {
            @unlink($abs);
        }
    }
}

if (!function_exists('pengumuman_kegiatan_can_manage')) {
    function pengumuman_kegiatan_can_manage()
    {
        $lvl = strtolower(trim((string)($_SESSION['level'] ?? '')));
        $roles = isset($_SESSION['roles']) && is_array($_SESSION['roles'])
            ? array_map(static function ($r) { return strtolower(trim((string)$r)); }, $_SESSION['roles'])
            : [];
        $all = array_unique(array_filter(array_merge([$lvl], $roles)));
        $allowed = [
            'admin', 'administrator',
            'kurikulum', 'wakasek_kurikulum',
            'kesiswaan', 'wakasek_kesiswaan',
            'sarpras', 'wakasek_sarpras',
            'hubin', 'bk', 'bp', 'guru_bk',
            'tu', 'tata_usaha', 'kajur',
        ];
        return !empty(array_intersect($all, $allowed));
    }
}

if (!function_exists('pengumuman_kegiatan_matches_role')) {
    function pengumuman_kegiatan_matches_role($row, $viewerRole = 'semua')
    {
        $role = strtolower(trim((string)$viewerRole));
        $mode = (string)($row['target_mode'] ?? 'semua');
        if ($mode === 'semua' || $role === 'admin' || $role === 'semua') {
            return true;
        }
        $matchTags = [$role];
        if (in_array($role, ['kurikulum', 'kesiswaan', 'sarpras', 'hubin', 'bk', 'tu', 'kajur'], true)) {
            $matchTags[] = 'wakasek';
        }
        if ($role === 'walas') {
            $matchTags[] = 'guru';
        }
        if ($role === 'km') {
            $matchTags[] = 'siswa';
        }
        $matchTags = array_values(array_unique(array_filter($matchTags)));
        $targets = array_filter(array_map('trim', explode(',', strtolower((string)($row['target_roles'] ?? '')))));
        return !empty(array_intersect($matchTags, $targets));
    }
}

if (!function_exists('pengumuman_kegiatan_get_active')) {
    /**
     * Ambil daftar pengumuman kegiatan yang sedang dalam jendela tayang H-2, H-1, atau Hari H
     * sesuai target audience ($viewerRole: 'admin', 'wakasek', 'kurikulum', 'kesiswaan', 'sarpras', 'hubin', 'bk', 'guru', 'walas', 'siswa').
     */
    function pengumuman_kegiatan_get_active($conn, $viewerRole = 'semua')
    {
        pengumuman_kegiatan_ensure_table($conn);
        if (!$conn) return [];

        $today = date('Y-m-d');
        $rows = [];
        $sql = "
            SELECT *
            FROM tb_pengumuman_kegiatan
            WHERE status = 'aktif'
              AND ? BETWEEN DATE_SUB(tanggal_kegiatan, INTERVAL 2 DAY)
                        AND GREATEST(
                            tanggal_kegiatan,
                            IF(tanggal_selesai IS NOT NULL AND YEAR(tanggal_selesai) > 0, tanggal_selesai, tanggal_kegiatan)
                        )
            ORDER BY tanggal_kegiatan ASC, jam_mulai ASC, id DESC
        ";
        if ($st = @$conn->prepare($sql)) {
            $st->bind_param('s', $today);
            if ($st->execute()) {
                $res = $st->get_result();
                while ($w = $res->fetch_assoc()) {
                    if (pengumuman_kegiatan_matches_role($w, $viewerRole)) {
                        $rows[] = $w;
                    }
                }
            }
            $st->close();
        }
        return $rows;
    }
}

if (!function_exists('pengumuman_kegiatan_get_upcoming')) {
    /**
     * Ambil semua pengumuman kegiatan berstatus aktif yang sedang berlangsung atau akan datang
     * (termasuk H-3, H-7, dst.) sesuai target audience.
     */
    function pengumuman_kegiatan_get_upcoming($conn, $viewerRole = 'semua', $includePastDays = 0)
    {
        pengumuman_kegiatan_ensure_table($conn);
        if (!$conn) return [];

        $today = date('Y-m-d');
        $pastDays = max(0, (int)$includePastDays);
        $cutoff = $pastDays > 0 ? date('Y-m-d', strtotime("-{$pastDays} days")) : $today;
        $rows = [];
        $sql = "
            SELECT *
            FROM tb_pengumuman_kegiatan
            WHERE status = 'aktif'
              AND IF(tanggal_selesai IS NOT NULL AND YEAR(tanggal_selesai) > 0, tanggal_selesai, tanggal_kegiatan) >= ?
            ORDER BY tanggal_kegiatan ASC, jam_mulai ASC, id DESC
        ";
        if ($st = @$conn->prepare($sql)) {
            $st->bind_param('s', $cutoff);
            if ($st->execute()) {
                $res = $st->get_result();
                while ($w = $res->fetch_assoc()) {
                    if (pengumuman_kegiatan_matches_role($w, $viewerRole)) {
                        $rows[] = $w;
                    }
                }
            }
            $st->close();
        }
        return $rows;
    }
}

if (!function_exists('pengumuman_kegiatan_countdown_meta')) {
    function pengumuman_kegiatan_countdown_meta($tglMulai, $tglSelesai = null)
    {
        $todayTs = strtotime(date('Y-m-d'));
        $mulaiTs = strtotime((string)$tglMulai);
        $selesaiTs = !empty($tglSelesai) ? strtotime((string)$tglSelesai) : $mulaiTs;
        if ($mulaiTs === false) return ['label' => 'Info', 'bg' => '#e2e8f0', 'fg' => '#334155', 'accent' => '#64748b'];

        $diffDays = (int)round(($mulaiTs - $todayTs) / 86400);
        if ($diffDays <= 0 && $todayTs <= $selesaiTs) {
            return ['label' => 'HARI H (Hari Ini)', 'bg' => '#dc2626', 'fg' => '#ffffff', 'accent' => '#dc2626'];
        }
        if ($diffDays === 1) {
            return ['label' => 'H-1 (Besok)', 'bg' => '#f59e0b', 'fg' => '#1e293b', 'accent' => '#d97706'];
        }
        if ($diffDays === 2) {
            return ['label' => 'H-2 (2 Hari Lagi)', 'bg' => '#0284c7', 'fg' => '#ffffff', 'accent' => '#0284c7'];
        }
        if ($diffDays > 2) {
            return ['label' => 'H-' . $diffDays . ' (Terjadwal)', 'bg' => '#e2e8f0', 'fg' => '#334155', 'accent' => '#64748b'];
        }
        return ['label' => 'Selesai', 'bg' => '#f1f5f9', 'fg' => '#64748b', 'accent' => '#94a3b8'];
    }
}

if (!function_exists('pengumuman_kegiatan_render_banner')) {
    /**
     * Render banner pengumuman kegiatan (H-2, H-1, Hari H, atau semua yang akan datang bila $includeUpcoming = true)
     * yang self-contained (inline CSS aman di Bootstrap maupun non-Bootstrap).
     */
    function pengumuman_kegiatan_render_banner($conn, $viewerRole = 'semua', $manageUrl = '', $includeUpcoming = false, $linkLabel = 'Kelola Pengumuman')
    {
        $items = $includeUpcoming
            ? pengumuman_kegiatan_get_upcoming($conn, $viewerRole)
            : pengumuman_kegiatan_get_active($conn, $viewerRole);
        if (empty($items)) return '';

        $subtitle = $includeUpcoming
            ? 'Info kegiatan KBM, penggunaan ruangan khusus, &amp; agenda sekolah aktif &amp; terjadwal'
            : 'Info kegiatan KBM, penggunaan ruangan khusus, &amp; agenda sekolah (H-2 s.d. Hari H)';

        $html = '<div class="pk-banner-wrap" style="margin-bottom:16px; font-family:\'Plus Jakarta Sans\',\'Segoe UI\',system-ui,sans-serif;">';
        $html .= '<div style="background:linear-gradient(135deg,#fffbeb 0%,#ffffff 55%,#f0f9ff 100%); border:1.5px solid #fcd34d; border-radius:16px; padding:14px 16px; box-shadow:0 6px 20px rgba(217,119,6,0.10);">';
        $html .= '<div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:8px; margin-bottom:10px;">';
        $html .= '<div style="display:flex; align-items:center; gap:8px;">';
        $html .= '<span style="display:inline-flex; align-items:center; justify-content:center; width:30px; height:30px; border-radius:9px; background:#d97706; color:#fff; font-size:0.95rem;">&#128226;</span>';
        $html .= '<div><div style="font-weight:800; font-size:0.95rem; color:#0f172a; line-height:1.2;">Pengumuman Kegiatan Sekolah (' . count($items) . ')</div>';
        $html .= '<div style="font-size:0.75rem; color:#64748b;">' . $subtitle . '</div></div>';
        $html .= '</div>';
        if ($manageUrl !== '') {
            $html .= '<a href="' . htmlspecialchars($manageUrl, ENT_QUOTES, 'UTF-8') . '" style="font-size:0.76rem; font-weight:700; color:#b45309; background:#fef3c7; border:1px solid #fcd34d; border-radius:999px; padding:4px 12px; text-decoration:none;">' . htmlspecialchars($linkLabel, ENT_QUOTES, 'UTF-8') . ' &rarr;</a>';
        }
        $html .= '</div>';

        $html .= '<div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(260px, 1fr)); gap:10px;">';
        foreach ($items as $it) {
            $meta = pengumuman_kegiatan_countdown_meta($it['tanggal_kegiatan'], $it['tanggal_selesai'] ?? null);
            $tglStr = date('d M Y', strtotime($it['tanggal_kegiatan']));
            if (!empty($it['tanggal_selesai']) && $it['tanggal_selesai'] !== $it['tanggal_kegiatan']) {
                $tglStr .= ' s.d. ' . date('d M Y', strtotime($it['tanggal_selesai']));
            }
            $jamStr = '';
            if (!empty($it['jam_mulai'])) {
                $jamStr = substr((string)$it['jam_mulai'], 0, 5);
                if (!empty($it['jam_selesai'])) $jamStr .= ' - ' . substr((string)$it['jam_selesai'], 0, 5);
                $jamStr .= ' WIB';
            }

            $html .= '<div style="background:#fff; border:1px solid #e2e8f0; border-left:4px solid ' . $meta['accent'] . '; border-radius:12px; padding:11px 13px;">';
            $html .= '<div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:6px; margin-bottom:5px;">';
            $html .= '<span style="display:inline-block; padding:2px 9px; border-radius:999px; font-size:0.7rem; font-weight:800; background:' . $meta['bg'] . '; color:' . $meta['fg'] . ';">' . htmlspecialchars($meta['label']) . '</span>';
            $html .= '<span style="display:inline-block; padding:2px 8px; border-radius:999px; font-size:0.7rem; font-weight:700; background:#eff6ff; color:#1d4ed8; border:1px solid #bfdbfe;">' . htmlspecialchars($it['kategori']) . '</span>';
            $html .= '</div>';
            $html .= '<div style="font-weight:800; font-size:0.9rem; color:#0f172a; line-height:1.3; margin-bottom:4px;">' . htmlspecialchars($it['judul']) . '</div>';
            $html .= '<div style="font-size:0.76rem; color:#475569; margin-bottom:5px;">';
            $html .= '<strong>' . htmlspecialchars($tglStr) . '</strong>' . ($jamStr !== '' ? ' &bull; ' . htmlspecialchars($jamStr) : '');
            if (!empty($it['lokasi_ruangan'])) {
                $html .= ' &bull; Ruang: <strong>' . htmlspecialchars($it['lokasi_ruangan']) . '</strong>';
            }
            $html .= '</div>';
            $html .= '<div style="font-size:0.8rem; color:#334155; line-height:1.45; white-space:pre-line;">' . htmlspecialchars($it['isi_pengumuman']) . '</div>';
            if (!empty($it['lampiran_pdf'])) {
                $pdfUrl = pengumuman_kegiatan_attachment_url($it['lampiran_pdf']);
                $pdfName = !empty($it['lampiran_nama']) ? (string)$it['lampiran_nama'] : 'Dokumen Surat Pengumuman.pdf';
                $html .= '<div style="margin-top:8px;">';
                $html .= '<a href="' . htmlspecialchars($pdfUrl, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener" style="display:inline-flex; align-items:center; gap:6px; padding:5px 11px; border-radius:999px; background:#fef2f2; color:#b91c1c; border:1px solid #fecaca; font-size:0.75rem; font-weight:700; text-decoration:none;">&#128196; Lihat Surat / PDF (' . htmlspecialchars($pdfName, ENT_QUOTES, 'UTF-8') . ')</a>';
                $html .= '</div>';
            }
            if (!empty($it['penyelenggara'])) {
                $html .= '<div style="font-size:0.72rem; color:#64748b; margin-top:5px;">Penyelenggara: <strong>' . htmlspecialchars($it['penyelenggara']) . '</strong></div>';
            }
            $html .= '</div>';
        }
        $html .= '</div></div></div>';
        return $html;
    }
}
