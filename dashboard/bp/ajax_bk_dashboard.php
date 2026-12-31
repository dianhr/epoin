<?php
session_start();
include '../../config/koneksi.php';
include '../../includes/bk_kotak_saran_db.php';
include '../../includes/bk_saran_assistant_helper.php';

header('Content-Type: application/json; charset=utf-8');

// Proteksi multi-role: izinkan BK/BP atau Admin (baik role aktif maupun daftar roles user)
$session_level = strtolower(trim((string)($_SESSION['level'] ?? '')));
$session_roles = isset($_SESSION['roles']) && is_array($_SESSION['roles'])
    ? array_map(function ($r) { return strtolower(trim((string)$r)); }, $_SESSION['roles'])
    : [];
$allowed_bk_roles = ['bk', 'bp', 'guru_bk', 'admin'];
$has_bk_access = in_array($session_level, $allowed_bk_roles, true) || !empty(array_intersect($session_roles, $allowed_bk_roles));
if (!$has_bk_access) {
    echo json_encode(['status' => 'error', 'message' => 'Akses ditolak.']);
    exit;
}

bk_kotak_saran_ensure_tables($conn);

$action = $_REQUEST['action'] ?? '';

if ($action === 'train_ews_model') {
    require_once dirname(__DIR__, 2) . '/includes/bk_ews_ml_helper.php';
    $trainedBy = trim((string)($_SESSION['nama_user'] ?? 'Guru BK'));
    $resTrain = bk_ews_train_model($conn, $trainedBy);
    echo json_encode($resTrain, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'load_tab') {
    $tab = trim((string)($_GET['tab'] ?? 'ringkasan'));
    $allowedTabs = ['ringkasan', 'ews', 'alamat', 'saran'];
    if (!in_array($tab, $allowedTabs, true)) {
        echo json_encode(['status' => 'error', 'message' => 'Tab tidak valid.']);
        exit;
    }
    $bk_load_tabs = [$tab];
    require __DIR__ . '/api/data_loader.php';
    $modFile = __DIR__ . '/modules/tab_' . $tab . '.php';
    if (!is_file($modFile)) {
        echo json_encode(['status' => 'error', 'message' => 'Modul tab tidak ditemukan.']);
        exit;
    }
    ob_start();
    include $modFile;
    $html = ob_get_clean();
    echo json_encode([
        'status' => 'success',
        'tab'    => $tab,
        'html'   => $html,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'detail_siswa') {
    $id_siswa = isset($_GET['id_siswa']) ? (int)$_GET['id_siswa'] : 0;
    $periode  = isset($_GET['periode']) ? trim((string)$_GET['periode']) : 'semua';
    if ($id_siswa <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'ID siswa tidak valid.']);
        exit;
    }

    // Cek keberadaan tabel tb_walas agar query tidak gagal jika tabel tidak ada
    $hasTbWalas = false;
    if ($chkW = @$conn->query("SHOW TABLES LIKE 'tb_walas'")) {
        $hasTbWalas = ($chkW->num_rows > 0);
    }

    if ($hasTbWalas) {
        $sqlSiswa = "
            SELECT s.*, k.nama_kelas, j.nama_jurusan,
                   COALESCE(g.nama_guru, g2.nama_guru) AS nama_walas
            FROM tb_siswa s
            LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
            LEFT JOIN jurusan j ON j.id_jurusan = k.id_jurusan
            LEFT JOIN tb_walas w ON w.id_kelas = k.id_kelas
            LEFT JOIN guru g ON g.id_guru = w.id_guru
            LEFT JOIN guru g2 ON g2.id_kelas = k.id_kelas
            WHERE s.id_siswa = ?
            LIMIT 1
        ";
    } else {
        $sqlSiswa = "
            SELECT s.*, k.nama_kelas, j.nama_jurusan,
                   g2.nama_guru AS nama_walas
            FROM tb_siswa s
            LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
            LEFT JOIN jurusan j ON j.id_jurusan = k.id_jurusan
            LEFT JOIN guru g2 ON g2.id_kelas = k.id_kelas
            WHERE s.id_siswa = ?
            LIMIT 1
        ";
    }

    $stmt = $conn->prepare($sqlSiswa);
    if (!$stmt) {
        echo json_encode(['status' => 'error', 'message' => 'Gagal memuat data siswa: ' . $conn->error]);
        exit;
    }
    $stmt->bind_param('i', $id_siswa);
    $stmt->execute();
    $siswa = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$siswa) {
        echo json_encode(['status' => 'error', 'message' => 'Data siswa tidak ditemukan.']);
        exit;
    }

    // Deteksi kolom dapodik_siswa agar aman
    $dpCols = [];
    if ($rcDp = @$conn->query("SHOW COLUMNS FROM dapodik_siswa")) {
        while ($cDp = $rcDp->fetch_assoc()) $dpCols[$cDp['Field']] = true;
    }
    $dpOrderSql = isset($dpCols['updated_at']) ? 'ORDER BY updated_at DESC, id_dapodik DESC' : 'ORDER BY id_dapodik DESC';

    // Ambil detail terbaru dari dapodik_siswa (prioritas: NISN -> NIPD/NIS -> Nama)
    $dapodik = [];
    $nisVal  = trim((string)($siswa['nis'] ?? ''));
    $nisnVal = trim((string)($siswa['nisn'] ?? ''));
    $namaVal = trim((string)($siswa['nama_siswa'] ?? ''));

    if (!empty($dpCols)) {
        if ($nisnVal !== '' && isset($dpCols['nisn'])) {
            $stD = @$conn->prepare("SELECT * FROM dapodik_siswa WHERE TRIM(nisn) = ? $dpOrderSql LIMIT 1");
            if ($stD) {
                $stD->bind_param('s', $nisnVal);
                if ($stD->execute() && ($rD = $stD->get_result()->fetch_assoc())) $dapodik = $rD;
                $stD->close();
            }
        }
        if (empty($dapodik) && $nisVal !== '' && isset($dpCols['nipd'])) {
            $stD = @$conn->prepare("SELECT * FROM dapodik_siswa WHERE TRIM(nipd) = ? $dpOrderSql LIMIT 1");
            if ($stD) {
                $stD->bind_param('s', $nisVal);
                if ($stD->execute() && ($rD = $stD->get_result()->fetch_assoc())) $dapodik = $rD;
                $stD->close();
            }
        }
        if (empty($dapodik) && $namaVal !== '' && isset($dpCols['nama'])) {
            $stD = @$conn->prepare("SELECT * FROM dapodik_siswa WHERE LOWER(TRIM(nama)) = LOWER(?) $dpOrderSql LIMIT 1");
            if ($stD) {
                $stD->bind_param('s', $namaVal);
                if ($stD->execute() && ($rD = $stD->get_result()->fetch_assoc())) $dapodik = $rD;
                $stD->close();
            }
        }
    }

    $cleanStr = function ($v) {
        $s = trim((string)($v ?? ''));
        return ($s === '' || $s === '-') ? '' : $s;
    };

    $nisn_final   = $cleanStr($dapodik['nisn'] ?? '') ?: $nisnVal;
    $nik_final    = $cleanStr($dapodik['nik'] ?? '');
    $jk_raw       = strtoupper($cleanStr($dapodik['jenis_kelamin'] ?? ($siswa['jenis_kelamin'] ?? '')));
    $jk_label     = ($jk_raw === 'L' || $jk_raw === 'LAKI-LAKI') ? 'Laki-laki' : (($jk_raw === 'P' || $jk_raw === 'PEREMPUAN') ? 'Perempuan' : '-');
    $agama_final  = $cleanStr($dapodik['agama'] ?? ($siswa['agama'] ?? ''));
    $agama_label  = $agama_final !== '' ? ucwords(strtolower($agama_final)) : '-';
    $tempat_lhr   = $cleanStr($dapodik['tempat_lahir'] ?? ($siswa['tempat_lahir'] ?? ''));
    $tgl_lhr_raw  = $cleanStr($dapodik['tanggal_lahir'] ?? ($siswa['tanggal_lahir'] ?? ''));
    $bulanIndo    = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    $tgl_lhr_fmt  = '';
    if ($tgl_lhr_raw !== '' && $tgl_lhr_raw !== '0000-00-00' && ($tsL = strtotime($tgl_lhr_raw))) {
        $tgl_lhr_fmt = (int)date('j', $tsL) . ' ' . $bulanIndo[(int)date('n', $tsL)] . ' ' . date('Y', $tsL);
    }
    $ttl_label    = ($tempat_lhr !== '' && $tgl_lhr_fmt !== '') ? ($tempat_lhr . ', ' . $tgl_lhr_fmt) : ($tempat_lhr ?: ($tgl_lhr_fmt ?: '-'));
    $anak_ke      = (isset($dapodik['anak_ke']) && $dapodik['anak_ke'] !== null && $dapodik['anak_ke'] !== '') ? (string)(int)$dapodik['anak_ke'] : '-';
    $sekolah_asal = $cleanStr($dapodik['sekolah_asal'] ?? '') ?: '-';
    $rombel_dp    = $cleanStr($dapodik['kelas_rombel'] ?? ($dapodik['rombel'] ?? '')) ?: '-';
    $ta_dp        = $cleanStr($dapodik['tahun_ajaran'] ?? '') ?: '-';
    $tinggi_bdn   = (isset($dapodik['tinggi_badan']) && is_numeric($dapodik['tinggi_badan']) && (float)$dapodik['tinggi_badan'] > 0) ? rtrim(rtrim(number_format((float)$dapodik['tinggi_badan'], 2, '.', ''), '0'), '.') . ' cm' : '-';
    $berat_bdn    = (isset($dapodik['berat_badan']) && is_numeric($dapodik['berat_badan']) && (float)$dapodik['berat_badan'] > 0) ? rtrim(rtrim(number_format((float)$dapodik['berat_badan'], 2, '.', ''), '0'), '.') . ' kg' : '-';

    $alamat_jalan = $cleanStr($dapodik['alamat_jalan'] ?? '') ?: $cleanStr($siswa['alamat'] ?? '');
    $rt           = $cleanStr($dapodik['rt'] ?? ($siswa['rt'] ?? ''));
    $rw           = $cleanStr($dapodik['rw'] ?? ($siswa['rw'] ?? ''));
    if ($rt === '0') $rt = '';
    if ($rw === '0') $rw = '';
    $dusun        = $cleanStr($dapodik['dusun'] ?? ($siswa['dusun'] ?? ''));
    $kelurahan    = $cleanStr($dapodik['kelurahan'] ?? ($siswa['kelurahan'] ?? ''));
    $kecamatan    = $cleanStr($dapodik['kecamatan'] ?? ($siswa['kecamatan'] ?? ''));
    $kode_pos     = $cleanStr($dapodik['kode_pos'] ?? ($siswa['kode_pos'] ?? ''));
    if ($kode_pos === '0') $kode_pos = '';

    $parts = [];
    if ($alamat_jalan !== '') $parts[] = $alamat_jalan;
    $rtRw = [];
    if ($rt !== '') $rtRw[] = 'RT ' . $rt;
    if ($rw !== '') $rtRw[] = 'RW ' . $rw;
    if (!empty($rtRw)) $parts[] = implode('/', $rtRw);
    if ($dusun !== '') $parts[] = preg_match('/^(dusun|dsn\.?)\b/i', $dusun) ? $dusun : ('Dusun ' . $dusun);
    if ($kelurahan !== '') $parts[] = preg_match('/^(desa|kel\.?|desa\/kel\.?)\b/i', $kelurahan) ? $kelurahan : ('Desa/Kel. ' . $kelurahan);
    if ($kecamatan !== '') $parts[] = preg_match('/^kec\.?\b/i', $kecamatan) ? $kecamatan : ('Kec. ' . $kecamatan);
    if ($kode_pos !== '') $parts[] = 'Kode Pos ' . $kode_pos;
    $alamat_lengkap = !empty($parts) ? implode(', ', $parts) : '-';

    $no_hp          = $cleanStr($dapodik['hp'] ?? ($dapodik['telepon'] ?? ($siswa['no_hp'] ?? ($siswa['hp'] ?? '')))) ?: '-';
    $nama_ayah      = $cleanStr($dapodik['nama_ayah'] ?? ($siswa['nama_ayah'] ?? '')) ?: '-';
    $pekerjaan_ayah = $cleanStr($dapodik['pekerjaan_ayah'] ?? '') ?: '-';
    $nama_ibu       = $cleanStr($dapodik['nama_ibu'] ?? ($siswa['nama_ibu'] ?? '')) ?: '-';
    $pekerjaan_ibu  = $cleanStr($dapodik['pekerjaan_ibu'] ?? '') ?: '-';
    $nama_wali      = $cleanStr($dapodik['nama_wali'] ?? '') ?: '-';
    $pekerjaan_wali = $cleanStr($dapodik['pekerjaan_wali'] ?? '') ?: '-';
    $alamat_wali    = $cleanStr($dapodik['alamat_wali'] ?? '') ?: '-';
    $lintang        = (isset($dapodik['lintang']) && is_numeric($dapodik['lintang'])) ? (float)$dapodik['lintang'] : 0.0;
    $bujur          = (isset($dapodik['bujur']) && is_numeric($dapodik['bujur'])) ? (float)$dapodik['bujur'] : 0.0;
    $has_coord      = ($lintang != 0.0 && $bujur != 0.0);
    $maps_url       = $has_coord ? ('https://www.google.com/maps?q=' . urlencode($lintang . ',' . $bujur)) : '';
    $maps_embed_url = $has_coord ? ('https://maps.google.com/maps?q=' . urlencode($lintang . ',' . $bujur) . '&z=15&output=embed') : '';
    $penerima_kip   = (!empty($dapodik['penerima_kip']) && (int)$dapodik['penerima_kip'] === 1) ? 'Ya' : 'Tidak';
    $layak_pip      = (!empty($dapodik['layak_pip']) && (int)$dapodik['layak_pip'] === 1) ? 'Ya' : 'Tidak';
    $no_kks         = $cleanStr($dapodik['no_kks'] ?? '');
    if ($no_kks === '0') $no_kks = '';
    $no_rekening    = $cleanStr($dapodik['no_rekening_bank'] ?? '') ?: '-';
    $rek_atas_nama  = $cleanStr($dapodik['rekening_atas_nama'] ?? '') ?: '-';

    // Filter periode presensi
    $absen_cond = '';
    if ($periode === 'hari_ini') {
        $absen_cond = " AND tanggal = '" . $conn->real_escape_string(date('Y-m-d')) . "'";
    } elseif ($periode === 'bulan_ini') {
        $absen_cond = " AND DATE_FORMAT(tanggal, '%Y-%m') = '" . $conn->real_escape_string(date('Y-m')) . "'";
    } elseif ($periode === '30_hari') {
        $absen_cond = " AND tanggal >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
    }

    // Rekap presensi siswa
    $presensi_rekap = ['hadir' => 0, 'izin' => 0, 'sakit' => 0, 'alfa' => 0, 'total' => 0, 'persen_hadir' => 0, 'periode' => $periode];
    $stP = $conn->prepare("
        SELECT
            SUM(CASE WHEN LOWER(status) = 'hadir' THEN 1 ELSE 0 END) AS hadir,
            SUM(CASE WHEN LOWER(status) = 'izin' THEN 1 ELSE 0 END) AS izin,
            SUM(CASE WHEN LOWER(status) = 'sakit' THEN 1 ELSE 0 END) AS sakit,
            SUM(CASE WHEN LOWER(status) IN ('alfa','alpa') THEN 1 ELSE 0 END) AS alfa,
            COUNT(*) AS total
        FROM absensi
        WHERE id_siswa = ? $absen_cond
    ");
    if ($stP) {
        $stP->bind_param('i', $id_siswa);
        $stP->execute();
        if ($rp = $stP->get_result()->fetch_assoc()) {
            $presensi_rekap['hadir'] = (int)($rp['hadir'] ?? 0);
            $presensi_rekap['izin'] = (int)($rp['izin'] ?? 0);
            $presensi_rekap['sakit'] = (int)($rp['sakit'] ?? 0);
            $presensi_rekap['alfa'] = (int)($rp['alfa'] ?? 0);
            $presensi_rekap['total'] = (int)($rp['total'] ?? 0);
            $presensi_rekap['persen_hadir'] = $presensi_rekap['total'] > 0
                ? round(($presensi_rekap['hadir'] / $presensi_rekap['total']) * 100, 1)
                : 0;
        }
        $stP->close();
    }

    // Riwayat presensi terbaru (50 catatan terakhir)
    $riwayat_presensi = [];
    $hariIndo = ['Sun'=>'Minggu','Mon'=>'Senin','Tue'=>'Selasa','Wed'=>'Rabu','Thu'=>'Kamis','Fri'=>'Jumat','Sat'=>'Sabtu'];
    $stR = $conn->prepare("
        SELECT tanggal, status
        FROM absensi
        WHERE id_siswa = ? $absen_cond
        ORDER BY tanggal DESC
        LIMIT 50
    ");
    if ($stR) {
        $stR->bind_param('i', $id_siswa);
        $stR->execute();
        $resR = $stR->get_result();
        while ($rowR = $resR->fetch_assoc()) {
            $tsR = strtotime($rowR['tanggal']);
            $rowR['tanggal_fmt'] = $tsR ? ($hariIndo[date('D', $tsR)] . ', ' . date('d/m/Y', $tsR)) : $rowR['tanggal'];
            $riwayat_presensi[] = $rowR;
        }
        $stR->close();
    }

    // Total poin pelanggaran
    $total_poin_pelanggaran = 0;
    $stPoin = $conn->prepare("SELECT COALESCE(SUM(poin), 0) AS total FROM poin WHERE id_siswa = ?");
    if ($stPoin) {
        $stPoin->bind_param('i', $id_siswa);
        $stPoin->execute();
        $total_poin_pelanggaran = (int)($stPoin->get_result()->fetch_assoc()['total'] ?? 0);
        $stPoin->close();
    }

    // Resolve URL foto siswa (relatif terhadap dashboard/bp/)
    $foto_raw = trim((string)($siswa['foto_siswa'] ?? ''));
    $foto_url = '';
    if ($foto_raw !== '') {
        $root_dir = dirname(__DIR__, 2);
        $clean_rel = ltrim(str_replace('\\', '/', $foto_raw), '/');
        $candidates = [
            $clean_rel,
            'uploads/foto_siswa/' . basename($clean_rel),
            'uploads/siswa/' . basename($clean_rel),
        ];
        foreach ($candidates as $cand) {
            if (is_file($root_dir . '/' . $cand)) {
                $foto_url = '../../' . $cand;
                break;
            }
        }
    }

    echo json_encode([
        'status' => 'success',
        'dapodik_synced' => !empty($dapodik),
        'siswa' => [
            'id_siswa' => (int)$siswa['id_siswa'],
            'nama_siswa' => $siswa['nama_siswa'] ?? '-',
            'nis' => $nisVal ?: '-',
            'nisn' => $nisn_final ?: '-',
            'nik' => $nik_final ?: '-',
            'jenis_kelamin' => $jk_label,
            'agama' => $agama_label,
            'ttl' => $ttl_label,
            'anak_ke' => $anak_ke,
            'sekolah_asal' => $sekolah_asal,
            'rombel_dapodik' => $rombel_dp,
            'tahun_ajaran' => $ta_dp,
            'tinggi_badan' => $tinggi_bdn,
            'berat_badan' => $berat_bdn,
            'nama_kelas' => $siswa['nama_kelas'] ?? '-',
            'nama_jurusan' => $siswa['nama_jurusan'] ?? '-',
            'nama_walas' => $siswa['nama_walas'] ?? '-',
            'catatan_walas' => $siswa['catatan_walas'] ?? '',
            'total_poin_pelanggaran' => $total_poin_pelanggaran,
            'foto_url' => $foto_url,
            'penerima_kip' => $penerima_kip,
            'layak_pip' => $layak_pip,
            'no_kks' => $no_kks ?: '-',
            'no_rekening_bank' => $no_rekening,
            'rekening_atas_nama' => $rek_atas_nama,
        ],
        'alamat' => [
            'alamat_lengkap' => $alamat_lengkap,
            'alamat_jalan' => $alamat_jalan ?: '-',
            'rt' => $rt ?: '-',
            'rw' => $rw ?: '-',
            'dusun' => $dusun ?: '-',
            'kelurahan' => $kelurahan ?: '-',
            'kecamatan' => $kecamatan ?: '-',
            'kode_pos' => $kode_pos ?: '-',
            'koordinat' => $has_coord ? ($lintang . ', ' . $bujur) : '-',
            'no_hp' => $no_hp,
            'nama_ayah' => $nama_ayah,
            'pekerjaan_ayah' => $pekerjaan_ayah,
            'nama_ibu' => $nama_ibu,
            'pekerjaan_ibu' => $pekerjaan_ibu,
            'nama_wali' => $nama_wali,
            'pekerjaan_wali' => $pekerjaan_wali,
            'alamat_wali' => $alamat_wali,
            'maps_url' => $maps_url,
            'maps_embed_url' => $maps_embed_url,
        ],
        'presensi' => $presensi_rekap,
        'riwayat_presensi' => $riwayat_presensi,
    ]);
    exit;
}

if ($action === 'cari_siswa') {
    $q        = trim((string)($_GET['q'] ?? ''));
    $id_kelas = isset($_GET['id_kelas']) ? (int)$_GET['id_kelas'] : 0;
    $periode  = isset($_GET['periode']) ? trim((string)$_GET['periode']) : 'semua';
    $page     = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
    $per_page = 20;
    $offset   = ($page - 1) * $per_page;

    // Deteksi kolom aktual tb_siswa & dapodik_siswa agar query tidak pernah gagal jika kolom alamat/nisn/updated_at tidak ada
    $tbSiswaCols = [];
    if ($rc = @$conn->query("SHOW COLUMNS FROM tb_siswa")) {
        while ($c = $rc->fetch_assoc()) $tbSiswaCols[$c['Field']] = true;
    }
    $hasSiswaNisn   = isset($tbSiswaCols['nisn']);
    $hasSiswaAlamat = isset($tbSiswaCols['alamat']);
    $hasSiswaNoHp   = isset($tbSiswaCols['no_hp']);
    $hasSiswaHp     = isset($tbSiswaCols['hp']);
    $hasSiswaTelp   = isset($tbSiswaCols['telepon']);

    $dpCols = [];
    if ($rc2 = @$conn->query("SHOW COLUMNS FROM dapodik_siswa")) {
        while ($c2 = $rc2->fetch_assoc()) $dpCols[$c2['Field']] = true;
    }
    $dpOrderSql = isset($dpCols['updated_at']) ? 'ORDER BY updated_at DESC, id_dapodik DESC' : 'ORDER BY id_dapodik DESC';

    $absen_where = '';
    if ($periode === 'hari_ini') {
        $absen_where = "WHERE tanggal = '" . $conn->real_escape_string(date('Y-m-d')) . "'";
    } elseif ($periode === 'bulan_ini') {
        $absen_where = "WHERE DATE_FORMAT(tanggal, '%Y-%m') = '" . $conn->real_escape_string(date('Y-m')) . "'";
    } elseif ($periode === '30_hari') {
        $absen_where = "WHERE tanggal >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
    }

    $where = [];
    $params = [];
    $types = '';

    if ($q !== '') {
        $like = '%' . $q . '%';
        if ($hasSiswaNisn) {
            $where[] = "(s.nama_siswa LIKE ? OR s.nis LIKE ? OR s.nisn LIKE ?)";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $types .= 'sss';
        } else {
            $where[] = "(s.nama_siswa LIKE ? OR s.nis LIKE ?)";
            $params[] = $like;
            $params[] = $like;
            $types .= 'ss';
        }
    }
    if ($id_kelas > 0) {
        $where[] = "s.id_kelas = ?";
        $params[] = $id_kelas;
        $types .= 'i';
    }

    $whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

    // Hitung total siswa sesuai filter
    $total_rows = 0;
    $stCnt = $conn->prepare("SELECT COUNT(*) AS c FROM tb_siswa s $whereSql");
    if ($stCnt) {
        if ($types !== '') $stCnt->bind_param($types, ...$params);
        if ($stCnt->execute()) {
            $total_rows = (int)($stCnt->get_result()->fetch_assoc()['c'] ?? 0);
        }
        $stCnt->close();
    }
    $total_pages = max(1, (int)ceil($total_rows / $per_page));
    if ($page > $total_pages) {
        $page = $total_pages;
        $offset = ($page - 1) * $per_page;
    }

    $selNisn   = $hasSiswaNisn ? "s.nisn" : "'' AS nisn";
    $selAlamat = $hasSiswaAlamat ? "s.alamat" : "'' AS alamat";
    $hpColsSql = [];
    if ($hasSiswaNoHp) $hpColsSql[] = "NULLIF(TRIM(s.no_hp), '')";
    if ($hasSiswaHp)   $hpColsSql[] = "NULLIF(TRIM(s.hp), '')";
    if ($hasSiswaTelp) $hpColsSql[] = "NULLIF(TRIM(s.telepon), '')";
    $selNoHp = !empty($hpColsSql) ? ("COALESCE(" . implode(', ', $hpColsSql) . ", '') AS no_hp") : "'' AS no_hp";

    $sql = "
        SELECT s.id_siswa, s.nama_siswa, s.nis, $selNisn, $selAlamat, $selNoHp,
               k.nama_kelas, j.nama_jurusan,
               COALESCE(ab.hadir, 0) AS hadir,
               COALESCE(ab.izin, 0) AS izin,
               COALESCE(ab.sakit, 0) AS sakit,
               COALESCE(ab.alfa, 0) AS alfa
        FROM tb_siswa s
        LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
        LEFT JOIN jurusan j ON j.id_jurusan = k.id_jurusan
        LEFT JOIN (
            SELECT id_siswa,
                   SUM(CASE WHEN LOWER(status) = 'hadir' THEN 1 ELSE 0 END) AS hadir,
                   SUM(CASE WHEN LOWER(status) = 'izin' THEN 1 ELSE 0 END) AS izin,
                   SUM(CASE WHEN LOWER(status) = 'sakit' THEN 1 ELSE 0 END) AS sakit,
                   SUM(CASE WHEN LOWER(status) IN ('alfa','alpa') THEN 1 ELSE 0 END) AS alfa
            FROM absensi
            $absen_where
            GROUP BY id_siswa
        ) ab ON ab.id_siswa = s.id_siswa
        $whereSql
        ORDER BY COALESCE(ab.alfa, 0) DESC, s.nama_siswa ASC
        LIMIT ? OFFSET ?
    ";

    $rows = [];
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $qParams = $params;
        $qParams[] = $per_page;
        $qParams[] = $offset;
        $qTypes = $types . 'ii';
        $stmt->bind_param($qTypes, ...$qParams);
        if ($stmt->execute()) {
            $res = $stmt->get_result();
            while ($r = $res->fetch_assoc()) {
                $total = (int)$r['hadir'] + (int)$r['izin'] + (int)$r['sakit'] + (int)$r['alfa'];
                $r['persen_hadir'] = $total > 0 ? round(((int)$r['hadir'] / $total) * 100, 1) : 0;
                $r['maps_url'] = '';
                $r['wa_url'] = '';
                $rows[] = $r;
            }
        }
        $stmt->close();
    }

    // Lengkapi alamat & koordinat dari dapodik_siswa terbaru (prioritas NISN -> NIPD -> Nama)
    if (!empty($rows) && !empty($dpCols)) {
        $nisList  = [];
        $nisnList = [];
        $namaList = [];
        foreach ($rows as $rw) {
            $n  = trim((string)($rw['nis'] ?? ''));
            $nn = trim((string)($rw['nisn'] ?? ''));
            $nm = strtolower(trim((string)($rw['nama_siswa'] ?? '')));
            if ($n !== '')  $nisList[]  = "'" . $conn->real_escape_string($n) . "'";
            if ($nn !== '') $nisnList[] = "'" . $conn->real_escape_string($nn) . "'";
            if ($nm !== '') $namaList[] = "'" . $conn->real_escape_string($nm) . "'";
        }
        $conds = [];
        if (!empty($nisList) && isset($dpCols['nipd']))  $conds[] = "TRIM(nipd) IN (" . implode(',', array_unique($nisList)) . ")";
        if (!empty($nisnList) && isset($dpCols['nisn'])) $conds[] = "TRIM(nisn) IN (" . implode(',', array_unique($nisnList)) . ")";
        if (!empty($namaList) && isset($dpCols['nama'])) $conds[] = "LOWER(TRIM(nama)) IN (" . implode(',', array_unique($namaList)) . ")";

        $dpByNisn = [];
        $dpByNipd = [];
        $dpByNama = [];
        if (!empty($conds)) {
            $dpSql = "SELECT * FROM dapodik_siswa WHERE " . implode(' OR ', $conds) . " $dpOrderSql";
            if ($rDp = @$conn->query($dpSql)) {
                while ($dp = $rDp->fetch_assoc()) {
                    $kNisn = trim((string)($dp['nisn'] ?? ''));
                    $kNipd = trim((string)($dp['nipd'] ?? ''));
                    $kNama = strtolower(trim((string)($dp['nama'] ?? '')));
                    if ($kNisn !== '' && !isset($dpByNisn[$kNisn])) $dpByNisn[$kNisn] = $dp;
                    if ($kNipd !== '' && !isset($dpByNipd[$kNipd])) $dpByNipd[$kNipd] = $dp;
                    if ($kNama !== '' && !isset($dpByNama[$kNama])) $dpByNama[$kNama] = $dp;
                }
            }
        }

        foreach ($rows as &$rw) {
            $kNisn = trim((string)($rw['nisn'] ?? ''));
            $kNipd = trim((string)($rw['nis'] ?? ''));
            $kNama = strtolower(trim((string)($rw['nama_siswa'] ?? '')));
            $dp = null;
            if ($kNisn !== '' && isset($dpByNisn[$kNisn])) $dp = $dpByNisn[$kNisn];
            elseif ($kNipd !== '' && isset($dpByNipd[$kNipd])) $dp = $dpByNipd[$kNipd];
            elseif ($kNama !== '' && isset($dpByNama[$kNama])) $dp = $dpByNama[$kNama];

            if ($dp) {
                if (trim((string)$rw['nisn']) === '' && !empty($dp['nisn'])) {
                    $rw['nisn'] = $dp['nisn'];
                }
                $ap = [];
                $jln = trim((string)($dp['alamat_jalan'] ?? ''));
                if ($jln !== '' && $jln !== '-') $ap[] = $jln;
                $rt = trim((string)($dp['rt'] ?? ''));
                $rwv = trim((string)($dp['rw'] ?? ''));
                $rtrw = [];
                if ($rt !== '' && $rt !== '0' && $rt !== '-') $rtrw[] = 'RT ' . $rt;
                if ($rwv !== '' && $rwv !== '0' && $rwv !== '-') $rtrw[] = 'RW ' . $rwv;
                if (!empty($rtrw)) $ap[] = implode('/', $rtrw);
                $dsn = trim((string)($dp['dusun'] ?? ''));
                if ($dsn !== '' && $dsn !== '-') $ap[] = preg_match('/^(dusun|dsn\.?)\b/i', $dsn) ? $dsn : ('Dusun ' . $dsn);
                $kel = trim((string)($dp['kelurahan'] ?? ''));
                if ($kel !== '' && $kel !== '-') $ap[] = preg_match('/^(desa|kel\.?|desa\/kel\.?)\b/i', $kel) ? $kel : ('Desa/Kel. ' . $kel);
                $kec = trim((string)($dp['kecamatan'] ?? ''));
                if ($kec !== '' && $kec !== '-') $ap[] = preg_match('/^kec\.?\b/i', $kec) ? $kec : ('Kec. ' . $kec);
                if (!empty($ap)) $rw['alamat'] = implode(', ', $ap);

                $lat = isset($dp['lintang']) && is_numeric($dp['lintang']) ? (float)$dp['lintang'] : 0.0;
                $lng = isset($dp['bujur']) && is_numeric($dp['bujur']) ? (float)$dp['bujur'] : 0.0;
                if ($lat != 0.0 && $lng != 0.0) {
                    $rw['maps_url'] = 'https://www.google.com/maps?q=' . urlencode($lat . ',' . $lng);
                }

                // Ambil No. HP dari Dapodik (prioritas hp -> telepon -> fallback tb_siswa)
                $dpHp = trim((string)($dp['hp'] ?? ''));
                if ($dpHp === '' || $dpHp === '-') {
                    $dpHp = trim((string)($dp['telepon'] ?? ''));
                }
                if ($dpHp !== '' && $dpHp !== '-') {
                    $rw['no_hp'] = $dpHp;
                }
            }
        }
        unset($rw);
    }

    // Format tautan WhatsApp (wa.me) untuk setiap siswa yang memiliki nomor HP valid
    foreach ($rows as &$rwWa) {
        $rawHp = trim((string)($rwWa['no_hp'] ?? ''));
        if ($rawHp === '-' || $rawHp === '') {
            $rwWa['no_hp'] = '';
            $rwWa['wa_url'] = '';
            continue;
        }
        $digits = preg_replace('/\D+/', '', $rawHp);
        if (strpos($digits, '0') === 0) {
            $digits = '62' . substr($digits, 1);
        } elseif (strpos($digits, '8') === 0) {
            $digits = '62' . $digits;
        }
        if (strlen($digits) >= 10) {
            $nmSiswa = trim((string)($rwWa['nama_siswa'] ?? ''));
            $nmKelas = trim((string)($rwWa['nama_kelas'] ?? ''));
            $pesanWa = "Assalamu'alaikum Wr. Wb., Yth. Orang Tua/Wali dari {$nmSiswa}"
                . ($nmKelas !== '' ? " ({$nmKelas})" : '')
                . ", kami dari Guru BK SMKN 1 Cikampek ingin berkoordinasi terkait kehadiran/perkembangan ananda.";
            $rwWa['wa_url'] = 'https://wa.me/' . $digits . '?text=' . rawurlencode($pesanWa);
        }
    }
    unset($rwWa);

    echo json_encode([
        'status'      => 'success',
        'data'        => $rows,
        'page'        => $page,
        'per_page'    => $per_page,
        'total'       => $total_rows,
        'total_pages' => $total_pages,
    ]);
    exit;
}

if ($action === 'get_saran_thread') {
    $id_saran = isset($_GET['id_saran']) ? (int)$_GET['id_saran'] : 0;
    if ($id_saran <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'ID saran tidak valid.']);
        exit;
    }
    $thread = bk_saran_get_thread($conn, $id_saran);
    echo json_encode(['status' => 'success', 'messages' => $thread], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'update_saran') {
    $id_saran = isset($_POST['id_saran']) ? (int)$_POST['id_saran'] : 0;
    $status_tl = $_POST['status_tindak_lanjut'] ?? 'ditindaklanjuti';
    $catatan_bk = trim((string)($_POST['catatan_bk'] ?? ''));
    if (!in_array($status_tl, ['baru', 'dibaca', 'ditindaklanjuti'], true)) {
        $status_tl = 'ditindaklanjuti';
    }
    if ($id_saran <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'ID kotak saran tidak valid.']);
        exit;
    }

    $respon_oleh = trim((string)($_SESSION['nama_user'] ?? 'Guru BK'));
    $now = date('Y-m-d H:i:s');

    if ($catatan_bk !== '') {
        // Jika BK mengisi respon, tandai belum dibaca siswa (is_read_siswa = 0) agar muncul notifikasi di akun siswa
        if ($status_tl === 'baru') {
            $status_tl = 'ditindaklanjuti';
        }
        $stmt = $conn->prepare("
            UPDATE bk_kotak_saran
            SET status_tindak_lanjut = ?, catatan_bk = ?, respon_oleh = ?, respon_at = ?, is_read_siswa = 0
            WHERE id_saran = ?
        ");
        if (!$stmt) {
            echo json_encode(['status' => 'error', 'message' => 'Gagal mempersiapkan pembaruan.']);
            exit;
        }
        $stmt->bind_param('ssssi', $status_tl, $catatan_bk, $respon_oleh, $now, $id_saran);
    } else {
        $stmt = $conn->prepare("UPDATE bk_kotak_saran SET status_tindak_lanjut = ?, catatan_bk = ? WHERE id_saran = ?");
        if (!$stmt) {
            echo json_encode(['status' => 'error', 'message' => 'Gagal mempersiapkan pembaruan.']);
            exit;
        }
        $stmt->bind_param('ssi', $status_tl, $catatan_bk, $id_saran);
    }

    if ($stmt->execute()) {
        if ($catatan_bk !== '') {
            bk_saran_save_message($conn, $id_saran, 'bk', $respon_oleh, $catatan_bk);
        }
        $msg = $catatan_bk !== ''
            ? 'Respon Guru BK berhasil dikirim ke percakapan siswa terkait.'
            : 'Status tindak lanjut kotak saran berhasil diperbarui.';
        echo json_encode(['status' => 'success', 'message' => $msg]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan: ' . $stmt->error]);
    }
    $stmt->close();
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Aksi tidak dikenali.']);
