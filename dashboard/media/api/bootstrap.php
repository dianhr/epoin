<?php
/**
 * Bootstrap Dashboard Media — Auth, Koneksi, Deteksi Skema & Helper
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$session_level = strtolower(trim((string)($_SESSION['level'] ?? '')));
$session_roles = isset($_SESSION['roles']) && is_array($_SESSION['roles'])
    ? array_map(function ($r) { return strtolower(trim((string)$r)); }, $_SESSION['roles'])
    : [];
$has_media_access = in_array($session_level, ['media', 'admin'], true) || !empty(array_intersect($session_roles, ['media', 'admin']));
if (!$has_media_access) {
    if (!empty($_GET['ajax_resize_foto']) || (basename($_SERVER['SCRIPT_NAME'] ?? '') === 'ajax_media.php')) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Sesi login berakhir. Silakan login kembali.']);
        exit;
    }
    header('Location: ../../login.php');
    exit;
}

$is_admin_media        = ($session_level === 'admin') || in_array('admin', $session_roles, true);
$has_multi_roles_media = count($session_roles) > 1;
$nama_petugas_media    = $_SESSION['nama'] ?? ($_SESSION['username'] ?? 'Petugas Media');

require_once __DIR__ . '/../../../config/koneksi.php';

// Deteksi kolom aktual tb_siswa, tb_kelas & dapodik_siswa agar aman di semua skema server
$has_tb_siswa_nisn = false;
if ($chkNisn = @$conn->query("SHOW COLUMNS FROM tb_siswa LIKE 'nisn'")) {
    $has_tb_siswa_nisn = ($chkNisn->num_rows > 0);
}
$dp_cols = [];
if ($chkDp = @$conn->query("SHOW COLUMNS FROM dapodik_siswa")) {
    while ($cDp = $chkDp->fetch_assoc()) {
        $dp_cols[$cDp['Field']] = true;
    }
}
$dp_order_sql = isset($dp_cols['updated_at']) ? 'ORDER BY updated_at DESC, id_dapodik DESC' : 'ORDER BY id_dapodik DESC';

$has_kelas_jurusan_col = false;
if ($chk_kj = @$conn->query("SHOW COLUMNS FROM tb_kelas LIKE 'jurusan'")) {
    $has_kelas_jurusan_col = ($chk_kj->num_rows > 0);
}

// Helper deteksi kode jurusan dari kolom tb_kelas atau nama_kelas
if (!function_exists('media_extract_jurusan')) {
    function media_extract_jurusan($nama_kelas, $jurusan_col = '')
    {
        $j = strtoupper(trim((string)$jurusan_col));
        if ($j !== '') return $j;
        $k = strtoupper(trim((string)$nama_kelas));
        if ($k === '') return 'LAINNYA';
        $clean = preg_replace('/^(XII|XI|X|12|11|10)[\s\-_\/]*/', '', $k);
        if (preg_match('/^([A-Z]{2,6})/', $clean, $m)) {
            return $m[1];
        }
        return 'LAINNYA';
    }
}

if (!function_exists('media_label_jurusan')) {
    function media_label_jurusan($kode)
    {
        static $map = [
            'APL'     => 'APL — Analisis Pengujian Laboratorium',
            'KI'      => 'KI — Kimia Industri',
            'TEI'     => 'TEI — Teknik Elektronika Industri',
            'TKL'     => 'TKL — Teknik Ketenagalistrikan',
            'TITL'    => 'TITL — Teknik Instalasi Tenaga Listrik',
            'TOI'     => 'TOI — Teknik Otomasi Industri',
            'TPM'     => 'TPM — Teknik Pemesinan',
            'TP'      => 'TP — Teknik Pemesinan',
            'TKR'     => 'TKR — Teknik Kendaraan Ringan',
            'TKRO'    => 'TKRO — Teknik Kendaraan Ringan Otomotif',
            'TSM'     => 'TSM — Teknik Sepeda Motor',
            'TBSM'    => 'TBSM — Teknik & Bisnis Sepeda Motor',
            'TKJ'     => 'TKJ — Teknik Komputer & Jaringan',
            'TJKT'    => 'TJKT — Teknik Jaringan Komputer & Telekomunikasi',
            'RPL'     => 'RPL — Rekayasa Perangkat Lunak',
            'PPLG'    => 'PPLG — Pengembangan Perangkat Lunak & Gim',
            'TL'      => 'TL — Teknik Pengelasan',
            'TAV'     => 'TAV — Teknik Audio Video',
            'DKV'     => 'DKV — Desain Komunikasi Visual',
            'AKL'     => 'AKL — Akuntansi & Keuangan Lembaga',
            'OTKP'    => 'OTKP — Otomatisasi & Tata Kelola Perkantoran',
            'MPLB'    => 'MPLB — Manajemen Perkantoran & Layanan Bisnis',
            'LAINNYA' => 'Lainnya',
        ];
        return $map[$kode] ?? $kode;
    }
}

if (!function_exists('media_resolve_foto_url')) {
    /**
     * Resolusi path foto siswa dari nilai kolom tb_siswa.foto_siswa.
     * Mendukung path lengkap (assets/img/foto_siswa/..., uploads/siswa/..., dll.)
     * maupun nama file saja (mis. siswa_1798_xxx.jpg) dengan pengecekan file fisik di disk.
     * Mengembalikan '' jika file fisik tidak ditemukan agar tidak memunculkan gambar rusak / ceklis palsu.
     */
    function media_resolve_foto_url($fotoDbVal)
    {
        $raw = ltrim(str_replace('\\', '/', trim((string)$fotoDbVal)), '/');
        if ($raw === '') return '';

        static $projectRoot = null;
        if ($projectRoot === null) {
            $projectRoot = rtrim(str_replace('\\', '/', dirname(__DIR__, 3)), '/');
        }

        $candidates = [$raw];
        $base = basename($raw);
        if ($base !== '' && $base !== '.' && $base !== '..') {
            foreach (['assets/img/foto_siswa', 'uploads/siswa', 'uploads/foto_siswa', 'assets/foto_siswa'] as $dir) {
                $candidates[] = $dir . '/' . $base;
            }
        }

        foreach (array_unique($candidates) as $rel) {
            $abs = $projectRoot . '/' . $rel;
            if (is_file($abs)) {
                $mtime = @filemtime($abs);
                return '../../' . $rel . ($mtime ? ('?v=' . $mtime) : '');
            }
        }
        return '';
    }
}

// Resolusi tab aktif SPA
$allowed_media_tabs = ['beranda', 'upload', 'daftar_foto', 'optimasi'];
$req_tab = strtolower(trim((string)($_GET['tab'] ?? '')));
if ($req_tab === '' && (isset($_GET['upload_success']) || isset($_GET['reset_success']) || isset($_GET['filter_kelas']) || isset($_GET['student_id']))) {
    $req_tab = 'daftar_foto';
}
$active_tab = in_array($req_tab, $allowed_media_tabs, true) ? $req_tab : 'beranda';

// Pesan & parameter filter
$message = '';
$message_type = 'success';
$focus_student_id = filter_input(INPUT_GET, 'student_id', FILTER_VALIDATE_INT) ?: 0;
$filter_kelas_value = $_GET['filter_kelas'] ?? $_POST['return_filter_kelas'] ?? '';
$selected_filter_kelas = is_string($filter_kelas_value) ? trim($filter_kelas_value) : '';

if (isset($_GET['upload_success']) && (string)$_GET['upload_success'] === '1') {
    $message = 'Foto dari webcam berhasil disimpan!';
    $message_type = 'success';
} elseif (isset($_GET['reset_success']) && (string)$_GET['reset_success'] === '1') {
    $message = 'Foto siswa berhasil direset/dihapus. Foto tidak akan lagi tampil pada daftar maupun e-Rapor.';
    $message_type = 'warning';
}
