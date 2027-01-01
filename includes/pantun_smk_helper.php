<?php
/**
 * Shared Engine Pantun Penyemangat Anak SMK (Database + File Cache + Picker per Hari/Tema)
 * Digunakan oleh:
 * - dashboard/siswa.php (Modal konfirmasi KM — membaca dari file cache, 0 beban MySQL)
 * - dashboard/kesiswaan/ (Tab Manajemen Pantun)
 * - dashboard/kurikulum/ (Tab Manajemen Pantun)
 */

if (!function_exists('pantun_smk_cache_path')) {
    function pantun_smk_cache_path(): string {
        return dirname(__DIR__) . '/uploads/_thumb_cache/pantun_smk_cache.json';
    }
}

if (!function_exists('pantun_smk_days_map')) {
    function pantun_smk_days_map(): array {
        return [
            'semua'  => 'Semua Hari',
            'senin'  => 'Senin',
            'selasa' => 'Selasa',
            'rabu'   => 'Rabu',
            'kamis'  => 'Kamis',
            'jumat'  => 'Jumat',
            'sabtu'  => 'Sabtu',
        ];
    }
}

if (!function_exists('pantun_smk_default_themes')) {
    function pantun_smk_default_themes(): array {
        return [
            'Umum',
            'Semangat Belajar',
            'Praktik & Bengkel',
            'Disiplin & Absen',
            'Jumat Berkah',
            'PKL & Industri',
            'Ujian & Asesmen',
            'Kebersihan & Karakter',
        ];
    }
}

if (!function_exists('pantun_smk_today_key')) {
    function pantun_smk_today_key(): string {
        $map = [
            1 => 'senin',
            2 => 'selasa',
            3 => 'rabu',
            4 => 'kamis',
            5 => 'jumat',
            6 => 'sabtu',
            7 => 'semua',
        ];
        $dow = (int)date('N');
        return $map[$dow] ?? 'semua';
    }
}

if (!function_exists('pantun_smk_seed_data')) {
    function pantun_smk_seed_data(): array {
        return [
            ['isi' => "Beli gorengan di kantin depan,\nJangan lupa pakai saus sambal.\nAbsen beres tugas pun aman,\nAnak SMK masa depan handal!", 'tema' => 'Disiplin & Absen', 'hari' => 'semua'],
            ['isi' => "Pagi-pagi dandan udah kece,\nBawa tas berat isinya kunci pas.\nBiar nilai rapor nggak mepet ke C,\nYuk semangat praktik di kelas!", 'tema' => 'Praktik & Bengkel', 'hari' => 'senin'],
            ['isi' => "Ke bengkel nyari obeng kembang,\nMalah ketemu kunci inggris.\nJangan mager apalagi tumbang,\nAnak SMK tuh tangguh dan manis!", 'tema' => 'Praktik & Bengkel', 'hari' => 'selasa'],
            ['isi' => "Makan cilok bumbunya kacang,\nMinum es teh biar nggak gerah.\nWalau tugas numpuk sepanjang jalan,\nTetap gaspol jangan menyerah!", 'tema' => 'Semangat Belajar', 'hari' => 'rabu'],
            ['isi' => "Beli bensin antre di pom,\nPulangnya mampir beli bakwan.\nBiar nanti gaji gede dan makmur,\nYuk rajin belajar dari sekarang kawan!", 'tema' => 'Semangat Belajar', 'hari' => 'semua'],
            ['isi' => "Naik motor helmnya mengkilap,\nLewat gerbang senyum ke satpam.\nAbsen udah beres nggak pakai telat,\nSiap praktik sampai jam pulang!", 'tema' => 'Disiplin & Absen', 'hari' => 'senin'],
            ['isi' => "Nyetel kabel malah kesetrum dikit,\nUntung cuma kaget bukan baper.\nWalau kadang materi agak rumit,\nAnak SMK pasti bisa, anti mager!", 'tema' => 'Praktik & Bengkel', 'hari' => 'kamis'],
            ['isi' => "Bawa bekal nasi sama tempe,\nDimakan bareng pas jam istirahat.\nJangan cuma jago scroll HP,\nSkill praktik juga harus makin hebat!", 'tema' => 'Semangat Belajar', 'hari' => 'rabu'],
            ['isi' => "Main futsal sampai keringetan,\nSepatu bolong tetap semangat.\nRajin masuk tanpa bolos-bolosan,\nBiar lulus langsung dapat kerja cepat!", 'tema' => 'PKL & Industri', 'hari' => 'kamis'],
            ['isi' => "Minum kopi biar nggak ngantuk,\nDuduk depan biar fokus nyatet.\nBiar nanti sukses nggak cuma halu,\nYuk belajar serius jangan mepet!", 'tema' => 'Ujian & Asesmen', 'hari' => 'selasa'],
            ['isi' => "Jalan-jalan ke pasar Cikampek,\nPulangnya beli kerupuk udang.\nJadi KM emang kadang capek,\nTapi pahalanya gede banget, tenang!", 'tema' => 'Jumat Berkah', 'hari' => 'jumat'],
            ['isi' => "Buka laptop niatnya nugas,\nEh malah ketiduran di meja.\nAbsen hari ini udah tuntas,\nSemoga ilmu berkah dan sukses semua!", 'tema' => 'Jumat Berkah', 'hari' => 'jumat'],
        ];
    }
}

if (!function_exists('pantun_smk_ensure_table')) {
    function pantun_smk_ensure_table(mysqli $conn): void {
        static $ensured = false;
        if ($ensured) return;
        $ensured = true;

        @$conn->query("CREATE TABLE IF NOT EXISTS tb_pantun_smk (
            id_pantun INT AUTO_INCREMENT PRIMARY KEY,
            isi_pantun TEXT NOT NULL,
            tema VARCHAR(80) NOT NULL DEFAULT 'Umum',
            hari_target VARCHAR(20) NOT NULL DEFAULT 'semua',
            aktif TINYINT(1) NOT NULL DEFAULT 1,
            dibuat_oleh VARCHAR(100) DEFAULT NULL,
            dibuat_role VARCHAR(30) DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_pantun_aktif_hari (aktif, hari_target)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // Seed 12 pantun awal bila tabel masih kosong
        $resCnt = @$conn->query("SELECT COUNT(*) AS cnt FROM tb_pantun_smk");
        $cnt = $resCnt ? (int)($resCnt->fetch_assoc()['cnt'] ?? 0) : 0;
        if ($cnt === 0) {
            $stmt = @$conn->prepare("INSERT INTO tb_pantun_smk (isi_pantun, tema, hari_target, aktif, dibuat_oleh, dibuat_role) VALUES (?, ?, ?, 1, 'Sistem E-Poin', 'system')");
            if ($stmt) {
                foreach (pantun_smk_seed_data() as $item) {
                    $stmt->bind_param('sss', $item['isi'], $item['tema'], $item['hari']);
                    $stmt->execute();
                }
                $stmt->close();
            }
            pantun_smk_rebuild_cache($conn);
        }
    }
}

if (!function_exists('pantun_smk_rebuild_cache')) {
    function pantun_smk_rebuild_cache(mysqli $conn): array {
        $rows = [];
        $res = @$conn->query("SELECT id_pantun, isi_pantun, tema, hari_target FROM tb_pantun_smk WHERE aktif = 1 ORDER BY id_pantun ASC");
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $rows[] = [
                    'id_pantun'   => (int)$r['id_pantun'],
                    'isi_pantun'  => (string)$r['isi_pantun'],
                    'tema'        => (string)$r['tema'],
                    'hari_target' => (string)$r['hari_target'],
                ];
            }
        }
        $cachePath = pantun_smk_cache_path();
        $cacheDir = dirname($cachePath);
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0755, true);
        }
        @file_put_contents($cachePath, json_encode($rows, JSON_UNESCAPED_UNICODE), LOCK_EX);
        return $rows;
    }
}

if (!function_exists('pantun_smk_pick_today')) {
    function pantun_smk_pick_today(?mysqli $conn = null): array {
        $cachePath = pantun_smk_cache_path();
        $rows = null;

        if (is_file($cachePath) && (time() - (int)@filemtime($cachePath)) < 1800) {
            $raw = @file_get_contents($cachePath);
            $decoded = $raw ? @json_decode($raw, true) : null;
            if (is_array($decoded) && !empty($decoded)) {
                $rows = $decoded;
            }
        }

        if ($rows === null && $conn instanceof mysqli) {
            pantun_smk_ensure_table($conn);
            $rows = pantun_smk_rebuild_cache($conn);
        }

        if (empty($rows)) {
            $seed = pantun_smk_seed_data();
            $pick = $seed[array_rand($seed)];
            return [
                'isi_pantun'  => $pick['isi'],
                'tema'        => $pick['tema'],
                'hari_target' => $pick['hari'],
            ];
        }

        $todayKey = pantun_smk_today_key();
        $todayMatches = array_values(array_filter($rows, function ($r) use ($todayKey) {
            return strtolower((string)($r['hari_target'] ?? 'semua')) === $todayKey;
        }));
        $umumMatches = array_values(array_filter($rows, function ($r) {
            return strtolower((string)($r['hari_target'] ?? 'semua')) === 'semua';
        }));

        // Prioritaskan pantun khusus hari ini (bila ada), atau campur dengan 'semua' bila sedikit
        $pool = !empty($todayMatches) ? $todayMatches : (!empty($umumMatches) ? $umumMatches : $rows);
        return $pool[array_rand($pool)];
    }
}

if (!function_exists('pantun_smk_handle_post')) {
    function pantun_smk_handle_post(mysqli $conn, string $roleLabel, string $userName): ?array {
        $action = (string)($_POST['action'] ?? '');
        if (!in_array($action, ['pantun_add', 'pantun_edit', 'pantun_toggle', 'pantun_delete'], true)) {
            return null;
        }

        pantun_smk_ensure_table($conn);
        $validDays = array_keys(pantun_smk_days_map());

        if ($action === 'pantun_add') {
            $isi = trim((string)($_POST['isi_pantun'] ?? ''));
            $tema = trim((string)($_POST['tema'] ?? 'Umum'));
            $temaCustom = trim((string)($_POST['tema_custom'] ?? ''));
            if ($tema === '__custom__' && $temaCustom !== '') {
                $tema = $temaCustom;
            }
            if ($tema === '') $tema = 'Umum';
            $hari = strtolower(trim((string)($_POST['hari_target'] ?? 'semua')));
            if (!in_array($hari, $validDays, true)) $hari = 'semua';
            $aktif = isset($_POST['aktif']) ? 1 : 0;

            if ($isi === '') {
                return ['type' => 'danger', 'msg' => 'Isi pantun tidak boleh kosong.'];
            }

            $stmt = $conn->prepare("INSERT INTO tb_pantun_smk (isi_pantun, tema, hari_target, aktif, dibuat_oleh, dibuat_role) VALUES (?, ?, ?, ?, ?, ?)");
            if ($stmt) {
                $stmt->bind_param('sssiss', $isi, $tema, $hari, $aktif, $userName, $roleLabel);
                $stmt->execute();
                $stmt->close();
                pantun_smk_rebuild_cache($conn);
                return ['type' => 'success', 'msg' => 'Pantun baru berhasil ditambahkan dan langsung aktif di cache KM.'];
            }
            return ['type' => 'danger', 'msg' => 'Gagal menambahkan pantun.'];
        }

        if ($action === 'pantun_edit') {
            $id = (int)($_POST['id_pantun'] ?? 0);
            $isi = trim((string)($_POST['isi_pantun'] ?? ''));
            $tema = trim((string)($_POST['tema'] ?? 'Umum'));
            if ($tema === '') $tema = 'Umum';
            $hari = strtolower(trim((string)($_POST['hari_target'] ?? 'semua')));
            if (!in_array($hari, $validDays, true)) $hari = 'semua';
            $aktif = isset($_POST['aktif']) ? 1 : 0;

            if ($id <= 0 || $isi === '') {
                return ['type' => 'danger', 'msg' => 'Data pantun tidak valid.'];
            }

            $stmt = $conn->prepare("UPDATE tb_pantun_smk SET isi_pantun = ?, tema = ?, hari_target = ?, aktif = ? WHERE id_pantun = ?");
            if ($stmt) {
                $stmt->bind_param('sssii', $isi, $tema, $hari, $aktif, $id);
                $stmt->execute();
                $stmt->close();
                pantun_smk_rebuild_cache($conn);
                return ['type' => 'success', 'msg' => 'Pantun berhasil diperbarui.'];
            }
            return ['type' => 'danger', 'msg' => 'Gagal memperbarui pantun.'];
        }

        if ($action === 'pantun_toggle') {
            $id = (int)($_POST['id_pantun'] ?? 0);
            if ($id > 0) {
                $stmt = $conn->prepare("UPDATE tb_pantun_smk SET aktif = IF(aktif = 1, 0, 1) WHERE id_pantun = ?");
                if ($stmt) {
                    $stmt->bind_param('i', $id);
                    $stmt->execute();
                    $stmt->close();
                    pantun_smk_rebuild_cache($conn);
                    return ['type' => 'success', 'msg' => 'Status tayang pantun berhasil diubah.'];
                }
            }
            return ['type' => 'danger', 'msg' => 'Gagal mengubah status pantun.'];
        }

        if ($action === 'pantun_delete') {
            $id = (int)($_POST['id_pantun'] ?? 0);
            if ($id > 0) {
                $stmt = $conn->prepare("DELETE FROM tb_pantun_smk WHERE id_pantun = ?");
                if ($stmt) {
                    $stmt->bind_param('i', $id);
                    $stmt->execute();
                    $stmt->close();
                    pantun_smk_rebuild_cache($conn);
                    return ['type' => 'success', 'msg' => 'Pantun berhasil dihapus.'];
                }
            }
            return ['type' => 'danger', 'msg' => 'Gagal menghapus pantun.'];
        }

        return null;
    }
}
