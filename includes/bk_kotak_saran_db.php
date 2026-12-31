<?php
/**
 * Shared DB schema & helpers for Kotak Saran & Survei Kelas Aman Multi-Unit
 * Mendukung routing ke 4 unit: BP/BK (bk), Kesiswaan (kesiswaan), Hubin (hubin), Kurikulum (kurikulum),
 * Smart Assistant (kategori AI, urgensi, auto-reply), percakapan 2 arah, & pengalihan unit.
 */

if (!function_exists('bk_kotak_saran_ensure_tables')) {
    function bk_kotak_saran_ensure_tables($conn)
    {
        static $initialized = false;
        if ($initialized || !$conn) {
            return;
        }
        $initialized = true;

        $conn->query("
            CREATE TABLE IF NOT EXISTS bk_kotak_saran (
                id_saran INT AUTO_INCREMENT PRIMARY KEY,
                id_siswa INT NOT NULL,
                id_kelas INT DEFAULT NULL,
                tujuan_unit VARCHAR(24) NOT NULL DEFAULT 'bk',
                is_anonim TINYINT(1) NOT NULL DEFAULT 0,
                skor_kelas_aman TINYINT NOT NULL DEFAULT 4,
                skor_tanpa_hukuman TINYINT NOT NULL DEFAULT 4,
                skor_berani_bertanya TINYINT NOT NULL DEFAULT 4,
                skor_respon_guru TINYINT NOT NULL DEFAULT 4,
                mapel_terkait VARCHAR(120) DEFAULT NULL,
                id_guru_favorit INT DEFAULT NULL,
                nama_guru_favorit VARCHAR(150) DEFAULT NULL,
                saran_masukan TEXT DEFAULT NULL,
                kategori_ai VARCHAR(40) NOT NULL DEFAULT 'umum',
                urgensi ENUM('normal','tinggi','darurat') NOT NULL DEFAULT 'normal',
                auto_reply TEXT DEFAULT NULL,
                status_tindak_lanjut ENUM('baru','dibaca','ditindaklanjuti') NOT NULL DEFAULT 'baru',
                catatan_bk TEXT DEFAULT NULL,
                respon_oleh VARCHAR(120) DEFAULT NULL,
                respon_at DATETIME DEFAULT NULL,
                is_read_siswa TINYINT(1) NOT NULL DEFAULT 0,
                hidden_by_siswa TINYINT(1) NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_bk_saran_siswa (id_siswa),
                INDEX idx_bk_saran_unit (tujuan_unit),
                INDEX idx_bk_saran_status (status_tindak_lanjut),
                INDEX idx_bk_saran_urgensi (urgensi),
                INDEX idx_bk_saran_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // Tabel percakapan 2 arah (Siswa <-> Asisten Sistem <-> Staf Unit)
        $conn->query("
            CREATE TABLE IF NOT EXISTS bk_kotak_saran_pesan (
                id_pesan INT AUTO_INCREMENT PRIMARY KEY,
                id_saran INT NOT NULL,
                pengirim VARCHAR(24) NOT NULL DEFAULT 'siswa',
                nama_pengirim VARCHAR(120) DEFAULT NULL,
                pesan TEXT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_saran_pesan (id_saran, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // Pastikan kolom tambahan tersedia pada tabel yang sudah dibuat sebelumnya
        $extra_cols = [
            'tujuan_unit'       => "ALTER TABLE bk_kotak_saran ADD COLUMN tujuan_unit VARCHAR(24) NOT NULL DEFAULT 'bk' AFTER id_kelas",
            'id_guru_favorit'   => "ALTER TABLE bk_kotak_saran ADD COLUMN id_guru_favorit INT DEFAULT NULL AFTER mapel_terkait",
            'nama_guru_favorit' => "ALTER TABLE bk_kotak_saran ADD COLUMN nama_guru_favorit VARCHAR(150) DEFAULT NULL AFTER id_guru_favorit",
            'kategori_ai'       => "ALTER TABLE bk_kotak_saran ADD COLUMN kategori_ai VARCHAR(40) NOT NULL DEFAULT 'umum' AFTER saran_masukan",
            'urgensi'           => "ALTER TABLE bk_kotak_saran ADD COLUMN urgensi ENUM('normal','tinggi','darurat') NOT NULL DEFAULT 'normal' AFTER kategori_ai",
            'auto_reply'        => "ALTER TABLE bk_kotak_saran ADD COLUMN auto_reply TEXT DEFAULT NULL AFTER urgensi",
            'respon_oleh'       => "ALTER TABLE bk_kotak_saran ADD COLUMN respon_oleh VARCHAR(120) DEFAULT NULL AFTER catatan_bk",
            'respon_at'         => "ALTER TABLE bk_kotak_saran ADD COLUMN respon_at DATETIME DEFAULT NULL AFTER respon_oleh",
            'is_read_siswa'     => "ALTER TABLE bk_kotak_saran ADD COLUMN is_read_siswa TINYINT(1) NOT NULL DEFAULT 0 AFTER respon_at",
            'hidden_by_siswa'   => "ALTER TABLE bk_kotak_saran ADD COLUMN hidden_by_siswa TINYINT(1) NOT NULL DEFAULT 0 AFTER is_read_siswa",
        ];
        foreach ($extra_cols as $col => $ddl) {
            $chk = @$conn->query("SHOW COLUMNS FROM bk_kotak_saran LIKE '" . $conn->real_escape_string($col) . "'");
            if ($chk && $chk->num_rows === 0) {
                @$conn->query($ddl);
            }
        }

        // Pastikan indeks tujuan_unit ada
        $chkIdx = @$conn->query("SHOW INDEX FROM bk_kotak_saran WHERE Key_name = 'idx_bk_saran_unit'");
        if ($chkIdx && $chkIdx->num_rows === 0) {
            @$conn->query("ALTER TABLE bk_kotak_saran ADD INDEX idx_bk_saran_unit (tujuan_unit)");
        }

        // Pastikan kolom pengirim pada bk_kotak_saran_pesan mendukung semua unit (bukan hanya ENUM lama)
        $chkPeng = @$conn->query("SHOW COLUMNS FROM bk_kotak_saran_pesan LIKE 'pengirim'");
        if ($chkPeng && ($colRow = $chkPeng->fetch_assoc())) {
            if (stripos((string)($colRow['Type'] ?? ''), 'enum') !== false) {
                @$conn->query("ALTER TABLE bk_kotak_saran_pesan MODIFY COLUMN pengirim VARCHAR(24) NOT NULL DEFAULT 'siswa'");
            }
        }
    }
}

if (!function_exists('bk_saran_units')) {
    function bk_saran_units(): array
    {
        return [
            'bk' => [
                'key'         => 'bk',
                'label'       => 'BP / BK',
                'short'       => 'BK',
                'petugas'     => 'Guru BK',
                'asisten'     => 'Asisten BK (Otomatis)',
                'desc'        => 'Masalah yang dihadapi siswa, konseling, & kenyamanan kelas',
                'placeholder' => 'Ceritakan masalah, kendala belajar, atau situasi kelas yang ingin kamu sampaikan ke Guru BK...',
                'topik_ph'    => 'Contoh: Umum / Suasana kelas / Konseling pribadi',
                'icon'        => 'bi-heart-pulse-fill',
                'color'       => '#0b6e63',
                'bg_soft'     => '#e6f6f3',
                'badge'       => 'success',
            ],
            'kesiswaan' => [
                'key'         => 'kesiswaan',
                'label'       => 'Kesiswaan',
                'short'       => 'Kesiswaan',
                'petugas'     => 'Staf Kesiswaan',
                'asisten'     => 'Asisten Kesiswaan (Otomatis)',
                'desc'        => 'Bertanya tentang kegiatan kesiswaan, OSIS/MPK, ekstra, & tata tertib',
                'placeholder' => 'Tuliskan pertanyaan atau masukan terkait kegiatan kesiswaan, OSIS/MPK, ekstrakurikuler, atau tata tertib...',
                'topik_ph'    => 'Contoh: Kegiatan OSIS / Ekstrakurikuler / Lomba / Tata Tertib',
                'icon'        => 'bi-people-fill',
                'color'       => '#2563eb',
                'bg_soft'     => '#eff6ff',
                'badge'       => 'primary',
            ],
            'hubin' => [
                'key'         => 'hubin',
                'label'       => 'Hubin',
                'short'       => 'Hubin',
                'petugas'     => 'Staf Hubin',
                'asisten'     => 'Asisten Hubin (Otomatis)',
                'desc'        => 'Bertanya tentang PKL, perusahaan/DUDI, BKK, & hubungan industri',
                'placeholder' => 'Tuliskan pertanyaan atau kendala terkait PKL, penempatan perusahaan/DUDI, BKK, atau hubungan industri...',
                'topik_ph'    => 'Contoh: Penempatan PKL / Jurnal PKL / Lowongan BKK / DUDI',
                'icon'        => 'bi-briefcase-fill',
                'color'       => '#d97706',
                'bg_soft'     => '#fffbeb',
                'badge'       => 'warning',
            ],
            'kurikulum' => [
                'key'         => 'kurikulum',
                'label'       => 'Kurikulum',
                'short'       => 'Kurikulum',
                'petugas'     => 'Staf Kurikulum',
                'asisten'     => 'Asisten Kurikulum (Otomatis)',
                'desc'        => 'Bertanya terkait kegiatan pembelajaran, jadwal, mapel, ujian, & rapor',
                'placeholder' => 'Tuliskan pertanyaan atau masukan terkait kegiatan pembelajaran, jadwal pelajaran, ujian, atau nilai rapor...',
                'topik_ph'    => 'Contoh: Jadwal Pelajaran / Ujian / Rapor / Mapel Produktif',
                'icon'        => 'bi-book-half',
                'color'       => '#7c3aed',
                'bg_soft'     => '#f5f3ff',
                'badge'       => 'info',
            ],
        ];
    }
}

if (!function_exists('bk_saran_normalize_unit')) {
    function bk_saran_normalize_unit($unit): string
    {
        $u = strtolower(trim((string)$unit));
        $units = bk_saran_units();
        return isset($units[$u]) ? $u : 'bk';
    }
}

if (!function_exists('bk_saran_unit_meta')) {
    function bk_saran_unit_meta($unit): array
    {
        $units = bk_saran_units();
        $key = bk_saran_normalize_unit($unit);
        return $units[$key];
    }
}

if (!function_exists('bk_saran_user_allowed_units')) {
    function bk_saran_user_allowed_units(): array
    {
        $lvl = strtolower(trim((string)($_SESSION['level'] ?? '')));
        $roles = isset($_SESSION['roles']) && is_array($_SESSION['roles'])
            ? array_map(static function ($r) { return strtolower(trim((string)$r)); }, $_SESSION['roles'])
            : [];
        $allRoles = array_unique(array_filter(array_merge([$lvl], $roles)));

        if (in_array('admin', $allRoles, true)) {
            return ['bk', 'kesiswaan', 'hubin', 'kurikulum'];
        }

        $allowed = [];
        if (!empty(array_intersect($allRoles, ['bk', 'bp', 'guru_bk']))) {
            $allowed[] = 'bk';
        }
        if (!empty(array_intersect($allRoles, ['kesiswaan', 'wakasek_kesiswaan']))) {
            $allowed[] = 'kesiswaan';
        }
        if (!empty(array_intersect($allRoles, ['hubin']))) {
            $allowed[] = 'hubin';
        }
        if (!empty(array_intersect($allRoles, ['kurikulum', 'wakasek_kurikulum']))) {
            $allowed[] = 'kurikulum';
        }
        return $allowed;
    }
}

if (!function_exists('bk_saran_count_unit_new')) {
    function bk_saran_count_unit_new(mysqli $conn, string $unit): int
    {
        $u = bk_saran_normalize_unit($unit);
        $cnt = 0;
        if ($st = @$conn->prepare("SELECT COUNT(*) AS c FROM bk_kotak_saran WHERE COALESCE(NULLIF(tujuan_unit, ''), 'bk') = ? AND status_tindak_lanjut = 'baru'")) {
            $st->bind_param('s', $u);
            if ($st->execute() && ($r = $st->get_result()->fetch_assoc())) {
                $cnt = (int)($r['c'] ?? 0);
            }
            $st->close();
        }
        return $cnt;
    }
}

if (!function_exists('bk_saran_fetch_unit_data')) {
    function bk_saran_fetch_unit_data(mysqli $conn, string $unit, int $limit = 150): array
    {
        $u = bk_saran_normalize_unit($unit);
        $limit = max(1, min(500, $limit));

        $rekap = [
            'total' => 0,
            'baru' => 0,
            'avg_aman' => 0.0,
            'avg_tanpa_hukuman' => 0.0,
            'avg_bertanya' => 0.0,
            'avg_respon' => 0.0,
        ];

        if ($stR = @$conn->prepare("
            SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN status_tindak_lanjut = 'baru' THEN 1 ELSE 0 END) AS baru,
                ROUND(AVG(skor_kelas_aman), 2) AS avg_aman,
                ROUND(AVG(skor_tanpa_hukuman), 2) AS avg_tanpa_hukuman,
                ROUND(AVG(skor_berani_bertanya), 2) AS avg_bertanya,
                ROUND(AVG(skor_respon_guru), 2) AS avg_respon
            FROM bk_kotak_saran
            WHERE COALESCE(NULLIF(tujuan_unit, ''), 'bk') = ?
        ")) {
            $stR->bind_param('s', $u);
            if ($stR->execute() && ($row = $stR->get_result()->fetch_assoc())) {
                $rekap['total']             = (int)($row['total'] ?? 0);
                $rekap['baru']              = (int)($row['baru'] ?? 0);
                $rekap['avg_aman']          = (float)($row['avg_aman'] ?? 0);
                $rekap['avg_tanpa_hukuman'] = (float)($row['avg_tanpa_hukuman'] ?? 0);
                $rekap['avg_bertanya']      = (float)($row['avg_bertanya'] ?? 0);
                $rekap['avg_respon']        = (float)($row['avg_respon'] ?? 0);
            }
            $stR->close();
        }

        $items = [];
        if ($stL = @$conn->prepare("
            SELECT ks.*, s.nama_siswa, s.nis, k.nama_kelas,
                   (SELECT COUNT(*) FROM bk_kotak_saran_pesan p WHERE p.id_saran = ks.id_saran) AS jml_pesan
            FROM bk_kotak_saran ks
            LEFT JOIN tb_siswa s ON s.id_siswa = ks.id_siswa
            LEFT JOIN tb_kelas k ON k.id_kelas = COALESCE(ks.id_kelas, s.id_kelas)
            WHERE COALESCE(NULLIF(ks.tujuan_unit, ''), 'bk') = ?
            ORDER BY FIELD(COALESCE(ks.urgensi, 'normal'), 'darurat', 'tinggi', 'normal') ASC, ks.updated_at DESC
            LIMIT ?
        ")) {
            $stL->bind_param('si', $u, $limit);
            if ($stL->execute()) {
                $res = $stL->get_result();
                while ($r = $res->fetch_assoc()) {
                    $items[] = $r;
                }
            }
            $stL->close();
        }

        return ['rekap' => $rekap, 'items' => $items];
    }
}

if (!function_exists('bk_skor_label')) {
    function bk_skor_label($skor)
    {
        $val = (float)$skor;
        if ($val >= 4.25) return ['Sangat Baik', 'success'];
        if ($val >= 3.40) return ['Baik', 'primary'];
        if ($val >= 2.50) return ['Cukup', 'warning'];
        return ['Perlu Perhatian', 'danger'];
    }
}
