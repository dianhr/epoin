<?php
ob_start();
session_start();

if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['admin', 'guru', 'walas'])) {
    header('Location: ../../login.php');
    exit;
}

$nis = $_GET['nis'] ?? '';
$tahun = $_GET['tahun'] ?? '2024/2025';

if (empty($nis)) {
    die('NIS tidak valid.');
}

include '../../config/koneksi.php';

$km_path = __DIR__ . '/../../config/kategori_mapel.php';
$has_kat_col = false;
if ($rKatCol = @$conn->query("SHOW COLUMNS FROM mapel LIKE 'kategori'")) {
    $has_kat_col = ($rKatCol->num_rows > 0);
}
$GLOBALS['has_kategori_col'] = $has_kat_col;
if (file_exists($km_path)) {
    require_once $km_path;
}

$siswa_stmt = $conn->prepare("
    SELECT s.*, k.nama_kelas, k.id_jurusan, j.nama_jurusan,
           d.nipd AS d_nipd, d.nisn AS d_nisn, d.jenis_kelamin AS d_jk,
           d.tempat_lahir AS d_tempat_lahir, d.tanggal_lahir AS d_tanggal_lahir,
           d.alamat_jalan AS d_alamat_jalan, d.rt AS d_rt, d.rw AS d_rw,
           d.dusun AS d_dusun, d.kelurahan AS d_kelurahan, d.kecamatan AS d_kecamatan, d.kode_pos AS d_kode_pos,
           d.nama_ayah AS d_nama_ayah, d.nama_ibu AS d_nama_ibu
    FROM tb_siswa s
    JOIN tb_kelas k ON s.id_kelas = k.id_kelas
    LEFT JOIN jurusan j ON j.id_jurusan = k.id_jurusan
    LEFT JOIN dapodik_siswa d ON (
        (s.nisn IS NOT NULL AND s.nisn != '' AND d.nisn = s.nisn)
        OR LOWER(TRIM(d.nama)) = LOWER(TRIM(s.nama_siswa))
    )
    WHERE s.nis = ?
    LIMIT 1
");
$siswa_stmt->bind_param('s', $nis);
$siswa_stmt->execute();
$siswa_result = $siswa_stmt->get_result();
$siswa = $siswa_result->fetch_assoc();

if (!$siswa) {
    die('Siswa tidak ditemukan.');
}

// Susun biodata, alamat lengkap, dan foto siswa
$root_dir = dirname(__DIR__, 2);
$foto_rel = '';
$foto_abs = '';
$raw_foto = trim((string)($siswa['foto_siswa'] ?? ''));
if ($raw_foto !== '') {
    $clean_f = ltrim(str_replace('\\', '/', $raw_foto), '/');
    $cands = [
        $clean_f,
        'uploads/siswa/' . basename($clean_f),
        'uploads/foto_siswa/' . basename($clean_f),
        'assets/foto_siswa/' . basename($clean_f),
    ];
    foreach ($cands as $c) {
        if (is_file($root_dir . '/' . $c)) {
            $foto_rel = '../../' . $c;
            $foto_abs = $root_dir . '/' . $c;
            break;
        }
    }
}

$alamat_parts = [];
if (!empty($siswa['d_alamat_jalan'])) $alamat_parts[] = trim((string)$siswa['d_alamat_jalan']);
$rt_s = trim((string)($siswa['d_rt'] ?? ''));
$rw_s = trim((string)($siswa['d_rw'] ?? ''));
if ($rt_s !== '' || $rw_s !== '') {
    $alamat_parts[] = 'RT ' . ($rt_s !== '' ? $rt_s : '-') . ' / RW ' . ($rw_s !== '' ? $rw_s : '-');
}
if (!empty($siswa['d_dusun'])) $alamat_parts[] = 'Dusun ' . trim((string)$siswa['d_dusun']);
if (!empty($siswa['d_kelurahan'])) $alamat_parts[] = 'Desa/Kel. ' . trim((string)$siswa['d_kelurahan']);
if (!empty($siswa['d_kecamatan'])) $alamat_parts[] = 'Kec. ' . trim((string)$siswa['d_kecamatan']);
if (!empty($siswa['d_kode_pos'])) $alamat_parts[] = trim((string)$siswa['d_kode_pos']);
$alamat_lengkap = !empty($alamat_parts)
    ? implode(', ', $alamat_parts)
    : trim((string)($siswa['alamat'] ?? ''));
if ($alamat_lengkap === '') $alamat_lengkap = '-';

$nisn_tampil = trim((string)($siswa['d_nisn'] ?? '')) !== '' ? trim((string)$siswa['d_nisn']) : trim((string)($siswa['nisn'] ?? '-'));
$jk_raw = strtoupper(trim((string)($siswa['d_jk'] ?? ($siswa['jenis_kelamin'] ?? ''))));
$jk_tampil = $jk_raw === 'L' ? 'Laki-laki' : ($jk_raw === 'P' ? 'Perempuan' : ($jk_raw !== '' ? $jk_raw : '-'));
$agama_raw = trim((string)($siswa['agama'] ?? ''));
$agama_tampil = $agama_raw !== '' ? ucwords(strtolower($agama_raw)) : '-';
$ttl_tempat = trim((string)($siswa['d_tempat_lahir'] ?? ($siswa['tempat_lahir'] ?? '')));
$ttl_tgl = trim((string)($siswa['d_tanggal_lahir'] ?? ($siswa['tanggal_lahir'] ?? '')));
if ($ttl_tgl === '0000-00-00') $ttl_tgl = '';
$ttl_tampil = '-';
if ($ttl_tempat !== '' && $ttl_tgl !== '') {
    $ts_l = strtotime($ttl_tgl);
    $ttl_tampil = $ttl_tempat . ', ' . ($ts_l ? date('d-m-Y', $ts_l) : $ttl_tgl);
} elseif ($ttl_tempat !== '') {
    $ttl_tampil = $ttl_tempat;
} elseif ($ttl_tgl !== '') {
    $ts_l = strtotime($ttl_tgl);
    $ttl_tampil = $ts_l ? date('d-m-Y', $ts_l) : $ttl_tgl;
}

// Inisial nama untuk fallback avatar jika belum ada foto
$nama_words = preg_split('/\s+/', trim((string)$siswa['nama_siswa']));
$nama_inisial = count($nama_words) >= 2
    ? strtoupper(substr($nama_words[0], 0, 1) . substr($nama_words[1], 0, 1))
    : strtoupper(substr((string)$siswa['nama_siswa'], 0, 2));

$bobot_stmt = $conn->prepare("SELECT bobot_reguler, bobot_us FROM tb_bobot_nilai WHERE tahun_pelajaran = ?");
$bobot_stmt->bind_param('s', $tahun);
$bobot_stmt->execute();
$bobot_result = $bobot_stmt->get_result();
$bobot = $bobot_result->fetch_assoc() ?: ['bobot_reguler' => 0.70, 'bobot_us' => 0.30];

$id_jurusan = (int)($siswa['id_jurusan'] ?? 0);

$nama_perusahaan   = '';
$alamat_perusahaan = '';
$pkl_mulai_raw     = '';
$pkl_akhir_raw     = '';
$pkl_periode_tampil = '-';
$pkl_lokasi_tampil  = '-';

$pkl_stmt = $conn->prepare("
    SELECT dp.mulai, dp.akhir, p.*
    FROM data_pkl dp
    JOIN perusahaan p ON dp.id_perusahaan = p.id_perusahaan
    WHERE dp.id_siswa = ?
    ORDER BY dp.id_pkl DESC
    LIMIT 1
");
if ($pkl_stmt) {
    $pkl_stmt->bind_param('i', $siswa['id_siswa']);
    $pkl_stmt->execute();
    $pkl_result = $pkl_stmt->get_result();
    $pkl_data = $pkl_result->fetch_assoc();
    $pkl_stmt->close();

    if ($pkl_data) {
        $nama_perusahaan   = trim((string)($pkl_data['nama_perusahaan'] ?? ''));
        $alamat_perusahaan = trim((string)($pkl_data['alamat_perusahaan'] ?? ($pkl_data['alamat'] ?? '')));
        $pkl_mulai_raw     = trim((string)($pkl_data['mulai'] ?? ''));
        $pkl_akhir_raw     = trim((string)($pkl_data['akhir'] ?? ''));

        if ($nama_perusahaan !== '') {
            $pkl_lokasi_tampil = $nama_perusahaan . ($alamat_perusahaan !== '' ? ' — ' . $alamat_perusahaan : '');
        } elseif ($alamat_perusahaan !== '') {
            $pkl_lokasi_tampil = $alamat_perusahaan;
        }

        $bulan_pkl_id = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
        $fmt_pkl_tgl = static function (string $d) use ($bulan_pkl_id): string {
            if ($d === '' || $d === '0000-00-00') return '';
            $ts = strtotime($d);
            if (!$ts) return $d;
            return date('d', $ts) . ' ' . ($bulan_pkl_id[(int)date('n', $ts)] ?? date('M', $ts)) . ' ' . date('Y', $ts);
        };
        $m_str = $fmt_pkl_tgl($pkl_mulai_raw);
        $a_str = $fmt_pkl_tgl($pkl_akhir_raw);
        if ($m_str !== '' && $a_str !== '') {
            $pkl_periode_tampil = $m_str . ' s.d. ' . $a_str;
        } elseif ($m_str !== '') {
            $pkl_periode_tampil = $m_str;
        } elseif ($a_str !== '') {
            $pkl_periode_tampil = $a_str;
        }
    }
}

$mapel_filter = $id_jurusan ? "(id_jurusan IS NULL OR id_jurusan = $id_jurusan)" : '1=1';
$mapel_query = "SELECT * FROM mapel WHERE $mapel_filter ORDER BY urutan, nama_mapel";
$mapel_result = $conn->query($mapel_query);
$mapel_array = [];

$transkrip_group_labels = [
    'umum'    => 'A. Pelajaran Umum',
    'jurusan' => 'B. Pelajaran Jurusan',
    'pilihan' => 'C. Mata Pelajaran Pilihan',
    'mulok'   => 'D. Muatan Lokal',
];
$transkrip_group_rank = [
    'umum'    => 1,
    'jurusan' => 2,
    'pilihan' => 3,
    'mulok'   => 4,
];

$detect_transkrip_group = static function (array $m): string {
    $nama = trim((string)($m['nama_mapel'] ?? ''));
    $katDb = strtolower(trim((string)($m['kategori'] ?? '')));

    // Muatan Lokal (Bahasa Sunda / Muatan Lokal / Mulok)
    if (
        in_array($katDb, ['mulok', 'muatan_lokal', 'muatan lokal'], true)
        || preg_match('/\b(bahasa\s+sunda|basa\s+sunda|muatan\s+lokal|mulok|bahasa\s+daerah)\b/i', $nama)
    ) {
        return 'mulok';
    }

    $kat = function_exists('kategori_mapel_row')
        ? strtolower((string)kategori_mapel_row($m))
        : ($katDb !== '' ? $katDb : 'umum');

    if ($kat === 'jurusan') return 'jurusan';
    if ($kat === 'pilihan') return 'pilihan';
    return 'umum';
};

// Ambil urutan mapel resmi dari mapel_tingkat_jurusan (sama persis dengan dashboard/rapor/cetak.php)
$mtj_urutan_map = [];
$group_key_cur = '';
$kode_jurusan_tr = '';
if (preg_match('/^(X|XI|XII)-([A-Z]+)/i', (string)($siswa['nama_kelas'] ?? ''), $mKls)) {
    $tingkat_tr      = strtoupper($mKls[1]);
    $kode_jurusan_tr = strtoupper($mKls[2]);
    $group_key_cur   = $tingkat_tr . '-' . $kode_jurusan_tr;
}

if ($kode_jurusan_tr !== '') {
    $gk_all = ['X-' . $kode_jurusan_tr, 'XI-' . $kode_jurusan_tr, 'XII-' . $kode_jurusan_tr];
    // 1. Ambil urutan dari semua tingkat di jurusan ini terlebih dahulu (X, XI, XII)
    $stMtjAll = @$conn->prepare("
        SELECT id_mapel, MIN(urutan) AS min_urutan
        FROM mapel_tingkat_jurusan
        WHERE group_key IN (?, ?, ?) AND urutan > 0
        GROUP BY id_mapel
    ");
    if ($stMtjAll) {
        $stMtjAll->bind_param('sss', $gk_all[0], $gk_all[1], $gk_all[2]);
        if ($stMtjAll->execute()) {
            $rMtjAll = $stMtjAll->get_result();
            while ($rm = $rMtjAll->fetch_assoc()) {
                $mtj_urutan_map[(int)$rm['id_mapel']] = (int)$rm['min_urutan'];
            }
        }
        $stMtjAll->close();
    }
    // 2. Prioritaskan urutan dari tingkat kelas siswa saat ini (persis seperti cetak rapor)
    if ($group_key_cur !== '') {
        $stMtjCur = @$conn->prepare("
            SELECT id_mapel, urutan
            FROM mapel_tingkat_jurusan
            WHERE group_key = ? AND urutan > 0
        ");
        if ($stMtjCur) {
            $stMtjCur->bind_param('s', $group_key_cur);
            if ($stMtjCur->execute()) {
                $rMtjCur = $stMtjCur->get_result();
                while ($rm = $rMtjCur->fetch_assoc()) {
                    $mtj_urutan_map[(int)$rm['id_mapel']] = (int)$rm['urutan'];
                }
            }
            $stMtjCur->close();
        }
    }
}

while ($m = $mapel_result->fetch_assoc()) {
    $mid = (int)$m['id_mapel'];
    $m['_grp'] = $detect_transkrip_group($m);
    if (isset($mtj_urutan_map[$mid])) {
        $m['_urut_rapor'] = $mtj_urutan_map[$mid];
    } elseif ((int)($m['urutan'] ?? 0) > 0) {
        $m['_urut_rapor'] = 1000 + (int)$m['urutan'];
    } else {
        $m['_urut_rapor'] = 900000 + $mid;
    }
    $mapel_array[] = $m;
}

// Urutkan: 1. Pelajaran Umum -> 2. Pelajaran Jurusan -> 3. Mata Pelajaran Pilihan -> 4. Muatan Lokal
// Di dalam setiap kelompok, ikuti urutan resmi cetak rapor (mapel_tingkat_jurusan.urutan -> mapel.urutan -> id_mapel)
usort($mapel_array, static function (array $a, array $b) use ($transkrip_group_rank): int {
    $ra = $transkrip_group_rank[$a['_grp']] ?? 99;
    $rb = $transkrip_group_rank[$b['_grp']] ?? 99;
    if ($ra !== $rb) return $ra <=> $rb;

    $ua = (int)($a['_urut_rapor'] ?? 999999);
    $ub = (int)($b['_urut_rapor'] ?? 999999);
    if ($ua !== $ub) return $ua <=> $ub;

    return ((int)$a['id_mapel']) <=> ((int)$b['id_mapel']);
});

$timeline_data = [];
$sem_query = "
    SELECT ln.id_pelajaran, ln.semester, ln.nilai
    FROM tb_leger_nilai ln
    WHERE ln.id_siswa = ? AND ln.tahun_pelajaran = ? AND ln.semester BETWEEN 1 AND 6
    ORDER BY ln.id_pelajaran ASC, ln.semester ASC
";
$sem_stmt = $conn->prepare($sem_query);
$sem_stmt->bind_param('is', $siswa['id_siswa'], $tahun);
$sem_stmt->execute();
$sem_rows = $sem_stmt->get_result();
while ($row = $sem_rows->fetch_assoc()) {
    $id_p = (int)$row['id_pelajaran'];
    $sem_num = (int)$row['semester'];
    $val = floatval($row['nilai']);
    if (!isset($timeline_data[$id_p])) {
        $timeline_data[$id_p] = ['sem' => array_fill(0, 6, 0), 'rata_reg' => 0, 'us' => 0];
    }
    if ($sem_num >= 1 && $sem_num <= 6 && $val > 0) {
        $timeline_data[$id_p]['sem'][$sem_num - 1] = $val;
    }
}
$sem_stmt->close();

// Hitung rata-rata reguler dari nilai semester 1-6 yang terisi (> 0)
foreach ($timeline_data as $id_p => &$td) {
    $valid_vals = array_values(array_filter($td['sem'], function ($v) { return $v > 0; }));
    $td['rata_reg'] = !empty($valid_vals) ? (array_sum($valid_vals) / count($valid_vals)) : 0;
}
unset($td);

$us_query = "SELECT id_mapel, nilai_us FROM tb_nilai_us WHERE id_siswa = ? AND tahun_pelajaran = ?";
$us_stmt = $conn->prepare($us_query);
$us_stmt->bind_param('is', $siswa['id_siswa'], $tahun);
$us_stmt->execute();
$us_rows = $us_stmt->get_result();
while ($row = $us_rows->fetch_assoc()) {
    $id_m = $row['id_mapel'];
    $timeline_data[$id_m]['us'] = floatval($row['nilai_us']);
}

foreach ($mapel_array as $m) {
    $id_m = $m['id_mapel'];
    if (!isset($timeline_data[$id_m])) $timeline_data[$id_m] = ['sem' => array_fill(0,6,0), 'rata_reg' => 0, 'us' => 0];
}

// Hitung ringkasan rata-rata nilai akhir seluruh mapel yang bernilai
$sum_akhir_all = 0.0;
$cnt_akhir_all = 0;
foreach ($mapel_array as $m) {
    $d_m = $timeline_data[$m['id_mapel']];
    if ($d_m['rata_reg'] > 0) {
        $n_ak = (isset($d_m['us']) && $d_m['us'] > 0)
            ? ($d_m['rata_reg'] * $bobot['bobot_reguler'] + $d_m['us'] * $bobot['bobot_us'])
            : $d_m['rata_reg'];
        $sum_akhir_all += $n_ak;
        $cnt_akhir_all++;
    }
}
$rata_akhir_total = $cnt_akhir_all > 0 ? number_format($sum_akhir_all / $cnt_akhir_all, 1) : '-';

// Data Kepala Sekolah & Tanggal Rapor untuk blok tanda tangan (sinkron dengan tb_setting_rapor di dashboard/settings.php)
$nama_kepala      = 'Jaka Slamet Riyadi, S.Pd, M.Pd';
$nip_kepala       = '196701191990031005';
$jabatan_kepala   = 'Kepala SMKN 1 Cikampek';
$tanggal_rapor_db = '';

if ($resSr = @$conn->query("SELECT tanggal_rapor, kepala_sekolah, nip_kepala FROM tb_setting_rapor LIMIT 1")) {
    if ($rowSr = $resSr->fetch_assoc()) {
        if (!empty($rowSr['tanggal_rapor']) && $rowSr['tanggal_rapor'] !== '0000-00-00') {
            $tanggal_rapor_db = trim((string)$rowSr['tanggal_rapor']);
        }
        if (!empty($rowSr['kepala_sekolah'])) {
            $nama_kepala = trim((string)$rowSr['kepala_sekolah']);
        }
        if (!empty($rowSr['nip_kepala'])) {
            $nip_kepala = trim((string)$rowSr['nip_kepala']);
        }
    }
}
$bulan_indo_tr = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
$ts_ttd = ($tanggal_rapor_db !== '') ? strtotime($tanggal_rapor_db) : time();
if (!$ts_ttd) $ts_ttd = time();
$tanggal_ttd_tr = date('d', $ts_ttd) . ' ' . ($bulan_indo_tr[(int)date('n', $ts_ttd)] ?? date('F', $ts_ttd)) . ' ' . date('Y', $ts_ttd);

if (isset($_GET['pdf'])) {
    require '../../vendor/autoload.php';
    $dompdf = new Dompdf\Dompdf();
    $foto_data_uri = '';
    if ($foto_abs !== '' && is_file($foto_abs)) {
        $mime_f = function_exists('mime_content_type') ? @mime_content_type($foto_abs) : 'image/jpeg';
        $raw_b64 = @file_get_contents($foto_abs);
        if ($raw_b64 !== false) {
            $foto_data_uri = 'data:' . ($mime_f ?: 'image/jpeg') . ';base64,' . base64_encode($raw_b64);
        }
    }
    $wm_data_uri = '';
    $wm_abs = $root_dir . '/assets/logosmknrapor.jpg';
    if (is_file($wm_abs)) {
        $wm_b64 = @file_get_contents($wm_abs);
        if ($wm_b64 !== false) {
            $wm_data_uri = 'data:image/jpeg;base64,' . base64_encode($wm_b64);
        }
    }
    $logo_data_uri = '';
    $logo_abs = $root_dir . '/assets/logo.png';
    if (is_file($logo_abs)) {
        $logo_b64 = @file_get_contents($logo_abs);
        if ($logo_b64 !== false) {
            $logo_data_uri = 'data:image/png;base64,' . base64_encode($logo_b64);
        }
    }
    $html = '<!DOCTYPE html><html><head><style>
        @page { margin: 8mm 10mm; }
        body { font-family: DejaVu Sans, Arial, sans-serif; margin: 0; padding: 0; color: #0f172a; font-size: 9.5px; position: relative; }
        .wm-pdf { position: fixed; top: 52%; left: 50%; width: 115mm; height: auto; transform: translate(-50%, -50%); opacity: 0.14; z-index: -1; }
        .sheet-pdf { border: 1px solid #cbd5e1; border-radius: 12px; overflow: hidden; background: #ffffff; }
        .header-pdf { width: 100%; border-collapse: collapse; background: #065f46; color: #ffffff; }
        .header-pdf td { border: none; padding: 11px 14px; vertical-align: middle; }
        .logo-box-pdf { width: 34px; height: 34px; background: #ffffff; border-radius: 8px; padding: 3px; text-align: center; }
        .logo-box-pdf img { width: 28px; height: 28px; }
        .ta-pill-pdf { display: inline-block; background: #043326; border: 1px solid #6ee7b7; color: #fef08a; padding: 3px 10px; border-radius: 99px; font-size: 8.5px; font-weight: bold; }
        .body-pdf { padding: 12px 14px 14px; }
        .profile-box-pdf { background: #f0fdf9; border: 1px solid #d5ebe2; border-radius: 10px; padding: 10px 12px; margin-bottom: 10px; }
        .profile-tbl { width: 100%; border-collapse: collapse; }
        .profile-tbl td { border: none; padding: 2px 6px; vertical-align: middle; text-align: left; }
        .foto-pdf { width: 74px; height: 74px; object-fit: cover; border-radius: 50%; border: 2px solid #ffffff; }
        .avatar-pdf { width: 74px; height: 74px; line-height: 74px; text-align: center; border-radius: 50%; background: #065f46; color: #ffffff; font-size: 20px; font-weight: bold; border: 2px solid #ffffff; }
        .name-row-pdf { width: 100%; border-collapse: collapse; border-bottom: 1px dashed #cbd5e1; margin-bottom: 6px; padding-bottom: 4px; }
        .name-row-pdf td { border: none; padding: 0 0 5px 0; vertical-align: middle; }
        .avg-badge-pdf { display: inline-block; background: #065f46; color: #ffffff; padding: 3px 9px; border-radius: 99px; font-size: 8.5px; font-weight: bold; }
        .meta-tbl-pdf { width: 100%; border-collapse: collapse; }
        .meta-tbl-pdf td { border: none; padding: 2px 6px 2px 0; vertical-align: top; width: 33.33%; }
        .lbl { color: #64748b; font-size: 7.5px; text-transform: uppercase; font-weight: bold; }
        .val { font-weight: bold; color: #1e293b; font-size: 9px; }
        .addr-pdf { margin-top: 6px; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 4px 8px; font-size: 8.5px; color: #334155; }
        table.nilai { width: 100%; border-collapse: collapse; margin-top: 2px; }
        table.nilai th { background: #065f46; color: #ffffff; padding: 6px 3px; text-align: center; font-size: 8.2px; border: 1px solid #047857; text-transform: uppercase; }
        table.nilai th:first-child { text-align: left; padding-left: 7px; }
        table.nilai td { border: 1px solid #e2e8f0; padding: 4px 3px; text-align: center; font-size: 8.4px; }
        table.nilai td:first-child { text-align: left; padding-left: 7px; padding-right: 6px; font-weight: bold; color: #1e293b; white-space: nowrap; }
        table.nilai tr:nth-child(even) td { background: #f8fafc; }
        table.nilai tr.grp-pdf td { background: #e6f4ef !important; color: #053d2e; font-weight: bold; text-align: left; padding: 5px 7px; font-size: 8.6px; text-transform: uppercase; letter-spacing: 0.03em; }
        table.nilai td.akhir-pdf { font-weight: bold; color: #065f46; background: #ecfdf5; }
        table.nilai tr.foot-pdf td { background: #f0fdf9; font-weight: bold; color: #053d2e; border-top: 2px solid #065f46; padding: 6px 4px; font-size: 9.2px; }
    </style></head><body>';
    if ($wm_data_uri !== '') {
        $html .= '<img class="wm-pdf" src="' . $wm_data_uri . '" alt="">';
    }
    $html .= '<div class="sheet-pdf">';
    $html .= '<table class="header-pdf"><tr>';
    if ($logo_data_uri !== '') {
        $html .= '<td style="width:42px; padding-right:4px;"><div class="logo-box-pdf"><img src="' . $logo_data_uri . '"></div></td>';
    }
    $html .= '<td><div style="font-size:13px; font-weight:bold;">Transkrip Nilai Leger</div><div style="font-size:8.5px; color:#d1fae5;">SMK Negeri 1 Cikampek &bull; Rekap Nilai Semester 1–6 &amp; Ujian Sekolah</div></td>';
    $html .= '<td style="text-align:right; width:110px;"><span class="ta-pill-pdf">TA ' . htmlspecialchars($tahun) . '</span></td>';
    $html .= '</tr></table>';

    $html .= '<div class="body-pdf"><div class="profile-box-pdf"><table class="profile-tbl"><tr>';
    $html .= '<td style="width:84px; text-align:center;">';
    if ($foto_data_uri !== '') {
        $html .= '<img src="' . $foto_data_uri . '" class="foto-pdf">';
    } else {
        $html .= '<div class="avatar-pdf">' . htmlspecialchars($nama_inisial) . '</div>';
    }
    $html .= '</td><td>';
    $html .= '<table class="name-row-pdf"><tr><td><div style="font-size:12px; font-weight:bold; color:#053d2e;">' . htmlspecialchars($siswa['nama_siswa']) . '</div><div style="font-size:8.5px; color:#64748b;">' . htmlspecialchars($siswa['nama_kelas']) . (!empty($siswa['nama_jurusan']) ? ' &bull; ' . htmlspecialchars($siswa['nama_jurusan']) : '') . '</div></td><td style="text-align:right;"><span class="avg-badge-pdf">Rata-Rata Akhir: ' . $rata_akhir_total . '</span></td></tr></table>';
    $html .= '<table class="meta-tbl-pdf"><tr>'
        . '<td><div class="lbl">NIS / NISN</div><div class="val">' . htmlspecialchars($siswa['nis']) . ' / ' . htmlspecialchars($nisn_tampil) . '</div></td>'
        . '<td><div class="lbl">Tempat, Tanggal Lahir</div><div class="val">' . htmlspecialchars($ttl_tampil) . '</div></td>'
        . '<td><div class="lbl">Jenis Kelamin / Agama</div><div class="val">' . htmlspecialchars($jk_tampil) . ' &bull; ' . htmlspecialchars($agama_tampil) . '</div></td>'
        . '</tr>';
    if (!empty($nama_perusahaan) || !empty($siswa['d_nama_ayah']) || !empty($siswa['d_nama_ibu'])) {
        $html .= '<tr>';
        if (!empty($nama_perusahaan)) {
            $html .= '<td><div class="lbl">Tempat PKL</div><div class="val">' . htmlspecialchars($nama_perusahaan) . '</div></td>';
        }
        if (!empty($siswa['d_nama_ayah']) || !empty($siswa['d_nama_ibu'])) {
            $html .= '<td colspan="2"><div class="lbl">Orang Tua (Ayah / Ibu)</div><div class="val">' . htmlspecialchars($siswa['d_nama_ayah'] ?: '-') . ' / ' . htmlspecialchars($siswa['d_nama_ibu'] ?: '-') . '</div></td>';
        }
        $html .= '</tr>';
    }
    $html .= '</table>';
    $html .= '<div class="addr-pdf"><strong>Alamat:</strong> ' . htmlspecialchars($alamat_lengkap) . '</div>';
    $html .= '</td></tr></table></div>';

    $html .= '<table class="nilai"><thead><tr>';
    $html .= '<th>Mata Pelajaran</th><th style="width:22px;">S1</th><th style="width:22px;">S2</th><th style="width:22px;">S3</th><th style="width:22px;">S4</th><th style="width:22px;">S5</th><th style="width:22px;">S6</th><th style="width:28px;">Rata</th><th style="width:26px;">US</th><th style="width:32px;">Akhir</th>';
    $html .= '</tr></thead><tbody>';
    $last_grp_pdf = '';
    foreach ($mapel_array as $m) {
        $cur_grp = $m['_grp'] ?? 'umum';
        if ($cur_grp !== $last_grp_pdf) {
            $last_grp_pdf = $cur_grp;
            $grp_lbl = $transkrip_group_labels[$cur_grp] ?? strtoupper($cur_grp);
            $html .= '<tr class="grp-pdf"><td colspan="10">' . htmlspecialchars($grp_lbl) . '</td></tr>';
        }
        $id_m = $m['id_mapel'];
        $data = $timeline_data[$id_m];
        $sem = $data['sem'];
        $rata_reg = $data['rata_reg'] > 0 ? number_format($data['rata_reg'], 1) : '-';
        $us = isset($data['us']) && $data['us'] > 0 ? number_format($data['us'], 1) : '-';
        $akhir_val = '-';
        if ($data['rata_reg'] > 0) {
            if (isset($data['us']) && $data['us'] > 0) {
                $akhir_val = number_format($data['rata_reg'] * $bobot['bobot_reguler'] + $data['us'] * $bobot['bobot_us'], 1);
            } else {
                $akhir_val = number_format($data['rata_reg'], 1);
            }
        }
        $html .= '<tr>';
        $mapel_nama = htmlspecialchars($m['nama_mapel']);
        if (stripos($m['nama_mapel'], 'Praktek Kerja Lapangan') !== false && !empty($nama_perusahaan)) {
            $mapel_nama = 'Praktek Kerja Lapangan : ' . htmlspecialchars($nama_perusahaan);
        }
        $html .= '<td>' . $mapel_nama . '</td>';
        for ($s = 0; $s < 6; $s++) {
            $html .= '<td>' . ($sem[$s] > 0 ? $sem[$s] : '-') . '</td>';
        }
        $html .= '<td>' . $rata_reg . '</td>';
        $html .= '<td>' . $us . '</td>';
        $html .= '<td class="akhir-pdf">' . $akhir_val . '</td>';
        $html .= '</tr>';
    }
    $html .= '<tr class="foot-pdf"><td colspan="9" style="text-align:right;">Rata-Rata Nilai Akhir (' . $cnt_akhir_all . ' Mata Pelajaran)</td><td>' . $rata_akhir_total . '</td></tr>';
    $html .= '</tbody></table>';
    $html .= '<table style="width:100%; border-collapse:collapse; margin-top:8px; border:1px solid #cbd5e1; border-radius:6px; background:#f8fafc; page-break-inside:avoid;">'
        . '<tr>'
        . '<td style="border:1px solid #e2e8f0; padding:5px 8px; width:18%; font-weight:bold; color:#053d2e; font-size:8.4px; background:#f0fdf9; text-align:left;">Lokasi PKL</td>'
        . '<td style="border:1px solid #e2e8f0; padding:5px 8px; font-size:8.4px; color:#1e293b; text-align:left;">' . htmlspecialchars($pkl_lokasi_tampil) . '</td>'
        . '</tr>'
        . '<tr>'
        . '<td style="border:1px solid #e2e8f0; padding:5px 8px; width:18%; font-weight:bold; color:#053d2e; font-size:8.4px; background:#f0fdf9; text-align:left;">Periode PKL</td>'
        . '<td style="border:1px solid #e2e8f0; padding:5px 8px; font-size:8.4px; color:#1e293b; text-align:left;">' . htmlspecialchars($pkl_periode_tampil) . '</td>'
        . '</tr>'
        . '</table>';
    $html .= '<table style="width:100%; border:none; margin-top:22px; page-break-inside:avoid;"><tr>';
    $html .= '<td style="width:55%; border:none;"></td>';
    $html .= '<td style="width:45%; border:none; text-align:center; font-size:10px; line-height:1.4;">';
    $html .= '<div>Karawang, ' . htmlspecialchars($tanggal_ttd_tr) . '</div>';
    $html .= '<div style="font-weight:bold; margin-top:2px;">' . htmlspecialchars($jabatan_kepala) . '</div>';
    $html .= '<div style="margin-top:52px; font-weight:bold; text-decoration:underline; white-space:nowrap;">' . htmlspecialchars($nama_kepala) . '</div>';
    $html .= '<div style="margin-top:2px; white-space:nowrap;">NIP. ' . htmlspecialchars($nip_kepala) . '</div>';
    $html .= '</td></tr></table>';
    $html .= '</div></div></body></html>';
    $dompdf->loadHtml($html);
    // Ukuran kertas F4 Portrait (215mm x 330mm = 609.45pt x 935.43pt)
    $dompdf->setPaper([0, 0, 609.45, 935.43], 'portrait');
    $dompdf->render();
    ob_end_clean();
    $dompdf->stream("transkrip_leger_{$nis}_{$tahun}.pdf", ["Attachment" => false]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Transkrip Nilai Leger - <?= htmlspecialchars($siswa['nama_siswa']) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        @page {
            size: 215mm 330mm;
            margin: 8mm 10mm;
        }
        * { box-sizing: border-box; }
        body {
            background: #e2e8f0;
            min-height: 100vh;
            padding: 18px 10px 32px;
            font-family: 'Plus Jakarta Sans', 'Segoe UI', system-ui, sans-serif;
            color: #0f172a;
            margin: 0;
        }
        .tr-sheet {
            position: relative;
            width: 215mm;
            max-width: 100%;
            margin: 0 auto;
            background: #ffffff;
            border-radius: 14px;
            border: 1px solid #cbd5e1;
            box-shadow: 0 12px 34px rgba(15, 23, 42, 0.1);
            overflow: hidden;
        }
        .watermark-rapor {
            position: absolute;
            top: 52%;
            left: 50%;
            width: 115mm;
            height: auto;
            transform: translate(-50%, -50%);
            opacity: 0.14;
            mix-blend-mode: multiply;
            pointer-events: none;
            z-index: 3;
        }
        .tr-header {
            background: linear-gradient(125deg, #043326 0%, #065f46 58%, #0f766e 100%);
            color: #fff;
            padding: 13px 18px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }
        .tr-header-left {
            display: flex;
            align-items: center;
            gap: 11px;
        }
        .tr-logo-box {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            background: rgba(255, 255, 255, 0.96);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 4px;
            flex-shrink: 0;
        }
        .tr-logo-box img {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
        }
        .tr-header h1 {
            margin: 0;
            font-size: 1.08rem;
            font-weight: 800;
            letter-spacing: -0.01em;
        }
        .tr-header .tr-sub {
            font-size: 0.74rem;
            color: rgba(255, 255, 255, 0.85);
        }
        .tr-ta-pill {
            background: rgba(255, 255, 255, 0.16);
            border: 1px solid rgba(255, 255, 255, 0.3);
            color: #fef08a;
            padding: 4px 11px;
            border-radius: 999px;
            font-size: 0.75rem;
            font-weight: 700;
        }
        .tr-body {
            padding: 14px 18px 16px;
        }
        /* Modern Compact Student Profile Card */
        .tr-profile {
            display: flex;
            gap: 14px;
            align-items: stretch;
            background: linear-gradient(135deg, #f8fafc 0%, #f0fdf9 100%);
            border: 1px solid #d5ebe2;
            border-radius: 12px;
            padding: 11px 13px;
            margin-bottom: 12px;
        }
        .tr-photo-wrap {
            width: 92px;
            height: 92px;
            flex: 0 0 92px;
            border-radius: 50%;
            overflow: hidden;
            border: 3px solid #ffffff;
            box-shadow: 0 4px 12px rgba(6, 95, 70, 0.16);
            background: linear-gradient(135deg, #065f46, #14b8a6);
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            font-weight: 800;
            letter-spacing: 0.04em;
            align-self: center;
        }
        .tr-photo-wrap img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            object-position: center top;
        }
        .tr-profile-info {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }
        .tr-name-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
            padding-bottom: 6px;
            margin-bottom: 7px;
            border-bottom: 1px dashed #cbd5e1;
        }
        .tr-student-name {
            margin: 0;
            font-size: 1rem;
            font-weight: 800;
            color: #053d2e;
            line-height: 1.2;
        }
        .tr-avg-badge {
            background: #065f46;
            color: #fff;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 0.74rem;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        .tr-meta-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 6px 12px;
        }
        .tr-meta-item .lbl {
            font-size: 0.64rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #64748b;
            font-weight: 700;
            line-height: 1.1;
        }
        .tr-meta-item .val {
            font-size: 0.78rem;
            font-weight: 600;
            color: #1e293b;
            line-height: 1.25;
        }
        .tr-address-bar {
            margin-top: 7px;
            padding: 5px 9px;
            border-radius: 8px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            font-size: 0.75rem;
            color: #334155;
            display: flex;
            align-items: flex-start;
            gap: 6px;
            line-height: 1.3;
        }
        .tr-address-bar i {
            color: #0f766e;
            margin-top: 1px;
            flex-shrink: 0;
        }
        /* Compact Modern Table */
        .tr-table-wrap {
            border-radius: 10px;
            border: 1px solid #cbd5e1;
            overflow: hidden;
        }
        .tr-table {
            margin: 0;
            font-size: 0.77rem;
            line-height: 1.25;
        }
        .tr-table thead th {
            background: #065f46;
            color: #ffffff;
            border-color: rgba(255,255,255,0.18);
            padding: 7px 4px;
            font-size: 0.7rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            text-align: center;
            vertical-align: middle;
        }
        .tr-table thead th:first-child { text-align: left; padding-left: 8px; }
        .tr-table tbody td {
            padding: 5px 4px;
            vertical-align: middle;
            text-align: center;
            border-color: #e2e8f0;
        }
        .tr-table tbody tr:nth-child(even) { background: #f8fafc; }
        .tr-table tbody tr:hover { background: #ecfdf5; }
        .tr-table tbody tr.tr-grp-row td {
            background: #e6f4ef !important;
            color: #053d2e;
            font-weight: 800;
            font-size: 0.72rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            text-align: left;
            padding: 6px 8px;
        }
        .tr-table tbody td:first-child {
            text-align: left;
            padding-left: 8px;
            padding-right: 8px;
            font-weight: 600;
            color: #1e293b;
            white-space: nowrap;
        }
        .akhir-cell {
            font-weight: 800;
            color: #065f46;
            background: rgba(16, 185, 129, 0.09) !important;
        }
        .tr-table tfoot td {
            background: #f0fdf9;
            font-weight: 800;
            color: #053d2e;
            padding: 7px 6px;
            font-size: 0.8rem;
            border-top: 2px solid #065f46;
        }
        .tr-actions {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 14px;
        }
        @media screen and (max-width: 767.98px) {
            .tr-body { padding: 14px 12px; }
            .tr-profile { flex-direction: column; align-items: center; text-align: left; }
            .tr-meta-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media screen and (max-width: 575.98px) {
            .tr-meta-grid { grid-template-columns: 1fr; }
        }
        @media print {
            * {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
                color-adjust: exact !important;
            }
            html, body {
                width: 215mm;
                height: 330mm;
                background: #fff !important;
                padding: 0 !important;
                margin: 0 !important;
            }
            .tr-sheet {
                width: 100% !important;
                max-width: 100% !important;
                box-shadow: none !important;
                border: 1px solid #cbd5e1 !important;
                border-radius: 14px !important;
                margin: 0 !important;
            }
            .tr-profile {
                flex-direction: row !important;
                align-items: stretch !important;
                text-align: left !important;
            }
            .tr-meta-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
            }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
    <div class="tr-sheet" id="trSheetF4">
        <img class="watermark-rapor" src="../../assets/logosmknrapor.jpg" alt="" aria-hidden="true">
        <div class="tr-header">
            <div class="tr-header-left">
                <div class="tr-logo-box">
                    <img src="../../assets/logo.png" alt="Logo SMK" onerror="this.style.display='none'">
                </div>
                <div>
                    <h1>Transkrip Nilai Leger</h1>
                    <div class="tr-sub">SMK Negeri 1 Cikampek &bull; Rekap Nilai Semester 1–6 &amp; Ujian Sekolah</div>
                </div>
            </div>
            <span class="tr-ta-pill"><i class="bi bi-calendar-event me-1"></i>TA <?= htmlspecialchars($tahun) ?></span>
        </div>

        <div class="tr-body">
            <!-- Kartu Profil Siswa, Foto & Alamat Lengkap -->
            <div class="tr-profile">
                <div class="tr-photo-wrap">
                    <?php if ($foto_rel !== ''): ?>
                        <img src="<?= htmlspecialchars($foto_rel) ?>" alt="<?= htmlspecialchars($siswa['nama_siswa']) ?>">
                    <?php else: ?>
                        <?= htmlspecialchars($nama_inisial) ?>
                    <?php endif; ?>
                </div>
                <div class="tr-profile-info">
                    <div class="tr-name-bar">
                        <div>
                            <h2 class="tr-student-name"><?= htmlspecialchars($siswa['nama_siswa']) ?></h2>
                            <div class="small text-muted">
                                <?= htmlspecialchars($siswa['nama_kelas']) ?>
                                <?php if (!empty($siswa['nama_jurusan'])): ?>
                                    &bull; <?= htmlspecialchars($siswa['nama_jurusan']) ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <span class="tr-avg-badge">
                            <i class="bi bi-award-fill text-warning"></i> Rata-Rata Akhir: <?= $rata_akhir_total ?>
                        </span>
                    </div>

                    <div class="tr-meta-grid">
                        <div class="tr-meta-item">
                            <div class="lbl">NIS / NISN</div>
                            <div class="val"><?= htmlspecialchars($siswa['nis']) ?> / <?= htmlspecialchars($nisn_tampil) ?></div>
                        </div>
                        <div class="tr-meta-item">
                            <div class="lbl">Tempat, Tanggal Lahir</div>
                            <div class="val"><?= htmlspecialchars($ttl_tampil) ?></div>
                        </div>
                        <div class="tr-meta-item">
                            <div class="lbl">Jenis Kelamin / Agama</div>
                            <div class="val"><?= htmlspecialchars($jk_tampil) ?> &bull; <?= htmlspecialchars($agama_tampil) ?></div>
                        </div>
                        <?php if (!empty($nama_perusahaan)): ?>
                        <div class="tr-meta-item">
                            <div class="lbl">Tempat PKL</div>
                            <div class="val"><?= htmlspecialchars($nama_perusahaan) ?></div>
                        </div>
                        <?php endif; ?>
                        <?php if (!empty($siswa['d_nama_ayah']) || !empty($siswa['d_nama_ibu'])): ?>
                        <div class="tr-meta-item">
                            <div class="lbl">Orang Tua (Ayah / Ibu)</div>
                            <div class="val"><?= htmlspecialchars($siswa['d_nama_ayah'] ?: '-') ?> / <?= htmlspecialchars($siswa['d_nama_ibu'] ?: '-') ?></div>
                        </div>
                        <?php endif; ?>
                    </div>

                    <div class="tr-address-bar">
                        <i class="bi bi-geo-alt-fill"></i>
                        <div>
                            <strong class="text-dark">Alamat:</strong>
                            <span><?= htmlspecialchars($alamat_lengkap) ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tabel Nilai -->
            <div class="tr-table-wrap table-responsive">
                <table class="table table-bordered tr-table">
                    <thead>
                        <tr>
                            <th>Mata Pelajaran</th>
                            <th style="width:34px;">S1</th>
                            <th style="width:34px;">S2</th>
                            <th style="width:34px;">S3</th>
                            <th style="width:34px;">S4</th>
                            <th style="width:34px;">S5</th>
                            <th style="width:34px;">S6</th>
                            <th style="width:44px;">Rata</th>
                            <th style="width:40px;">US</th>
                            <th style="width:48px;">Akhir</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $last_grp_html = ''; foreach ($mapel_array as $m):
                            $cur_grp = $m['_grp'] ?? 'umum';
                            if ($cur_grp !== $last_grp_html):
                                $last_grp_html = $cur_grp;
                        ?>
                        <tr class="tr-grp-row">
                            <td colspan="10"><?= htmlspecialchars($transkrip_group_labels[$cur_grp] ?? strtoupper($cur_grp)) ?></td>
                        </tr>
                        <?php endif; ?>
                        <?php
                            $id_m = $m['id_mapel'];
                            $data = $timeline_data[$id_m];
                            $sem = $data['sem'];
                            $mapel_nama = htmlspecialchars($m['nama_mapel']);
                            if (stripos($m['nama_mapel'], 'Praktek Kerja Lapangan') !== false && !empty($nama_perusahaan)) {
                                $mapel_nama = 'Praktek Kerja Lapangan : ' . htmlspecialchars($nama_perusahaan);
                            }
                            $rata_reg = $data['rata_reg'] > 0 ? number_format($data['rata_reg'], 1) : '-';
                            $us = isset($data['us']) && $data['us'] > 0 ? number_format($data['us'], 1) : '-';
                            $akhir_val = '-';
                            if ($data['rata_reg'] > 0) {
                                if (isset($data['us']) && $data['us'] > 0) {
                                    $akhir_val = number_format($data['rata_reg'] * $bobot['bobot_reguler'] + $data['us'] * $bobot['bobot_us'], 1);
                                } else {
                                    $akhir_val = number_format($data['rata_reg'], 1);
                                }
                            }
                        ?>
                        <tr>
                            <td><?= $mapel_nama ?></td>
                            <?php for ($s = 0; $s < 6; $s++): ?>
                            <td><?= $sem[$s] > 0 ? $sem[$s] : '<span class="text-muted">-</span>' ?></td>
                            <?php endfor; ?>
                            <td><?= $rata_reg ?></td>
                            <td><?= $us ?></td>
                            <td class="akhir-cell"><?= $akhir_val ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="9" class="text-end">Rata-Rata Nilai Akhir (<?= $cnt_akhir_all ?> Mata Pelajaran)</td>
                            <td class="text-center fs-6"><?= $rata_akhir_total ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <!-- Informasi Lokasi & Periode PKL -->
            <div class="mt-2 p-2 px-3 rounded-3 border text-start" style="background:#f8fafc; border-color:#cbd5e1 !important; font-size:0.78rem; page-break-inside:avoid; break-inside:avoid;">
                <div class="mb-1">
                    <span class="fw-bold d-inline-block" style="color:#065f46; min-width:110px;"><i class="bi bi-building me-1"></i>Lokasi PKL</span>
                    <span class="text-dark fw-semibold">: <?= htmlspecialchars($pkl_lokasi_tampil) ?></span>
                </div>
                <div>
                    <span class="fw-bold d-inline-block" style="color:#065f46; min-width:110px;"><i class="bi bi-calendar-range me-1"></i>Periode PKL</span>
                    <span class="text-dark fw-semibold">: <?= htmlspecialchars($pkl_periode_tampil) ?></span>
                </div>
            </div>

            <div class="d-flex justify-content-end mt-4 mb-2" style="page-break-inside:avoid; break-inside:avoid;">
                <div class="text-center" style="min-width: 260px; font-size: 0.88rem; color: #0f172a;">
                    <div>Karawang, <?= htmlspecialchars($tanggal_ttd_tr) ?></div>
                    <div class="fw-bold mt-1"><?= htmlspecialchars($jabatan_kepala) ?></div>
                    <div class="fw-bold text-decoration-underline text-nowrap" style="margin-top: 66px;"><?= htmlspecialchars($nama_kepala) ?></div>
                    <div class="text-nowrap" style="margin-top: 2px;">NIP. <?= htmlspecialchars($nip_kepala) ?></div>
                </div>
            </div>

            <?php
            $back_url_tr = (($_SESSION['level'] ?? '') === 'walas')
                ? '../../dashboard/rapor/index.php'
                : ((($_SESSION['level'] ?? '') === 'guru') ? '../../guru/index.php' : 'index.php');
            $ref_tr = trim((string)($_SERVER['HTTP_REFERER'] ?? ''));
            if ($ref_tr !== '' && stripos($ref_tr, 'cetak_transkrip.php') === false) {
                $ref_host = parse_url($ref_tr, PHP_URL_HOST);
                $cur_host = $_SERVER['HTTP_HOST'] ?? '';
                if (!$ref_host || strcasecmp($ref_host, explode(':', $cur_host)[0]) === 0) {
                    $back_url_tr = $ref_tr;
                }
            }
            ?>
            <div class="tr-actions no-print">
                <a href="<?= htmlspecialchars($back_url_tr) ?>" onclick="return kembaliDariTranskrip(event, this.href)" class="btn btn-sm btn-outline-secondary rounded-pill px-3 fw-semibold">
                    <i class="bi bi-arrow-left me-1"></i>Kembali
                </a>
                <div class="d-flex flex-wrap gap-2">
                    <button onclick="cetakTranskripF4()" class="btn btn-sm btn-success rounded-pill px-3 fw-bold">
                        <i class="bi bi-printer me-1"></i>Cetak (1 Halaman F4)
                    </button>
                    <a href="?<?= htmlspecialchars(http_build_query(['nis' => $nis, 'tahun' => $tahun, 'pdf' => '1'])) ?>" class="btn btn-sm btn-primary rounded-pill px-3 fw-bold">
                        <i class="bi bi-file-earmark-pdf me-1"></i>Download PDF (F4)
                    </a>
                </div>
            </div>
        </div>
    </div>
    <script>
        function kembaliDariTranskrip(e, fallbackUrl) {
            if (window.history.length > 1 && document.referrer && document.referrer.indexOf('cetak_transkrip.php') === -1) {
                e.preventDefault();
                window.history.back();
                return false;
            }
            if (window.opener && !window.opener.closed) {
                e.preventDefault();
                window.close();
                setTimeout(function () {
                    window.location.href = fallbackUrl;
                }, 150);
                return false;
            }
            return true;
        }
        function fitTranskripToF4() {
            const sheet = document.getElementById('trSheetF4');
            if (!sheet) return;
            sheet.style.zoom = '1';
            // Tinggi area cetak F4 (330mm - 16mm margin atas/bawah = 314mm ≈ 1186px pada 96dpi)
            const maxPrintPx = 1160;
            const contentHeight = sheet.scrollHeight;
            if (contentHeight > maxPrintPx) {
                const scale = Math.max(0.68, Math.min(1, maxPrintPx / contentHeight));
                sheet.style.zoom = scale.toFixed(3);
            }
        }
        function cetakTranskripF4() {
            fitTranskripToF4();
            window.print();
        }
        window.addEventListener('beforeprint', fitTranskripToF4);
        window.addEventListener('afterprint', () => {
            const sheet = document.getElementById('trSheetF4');
            if (sheet) sheet.style.zoom = '1';
        });
    </script>
</body>
</html>