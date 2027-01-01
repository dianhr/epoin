<?php
/**
 * Shared bootstrap, otorisasi, dan helper dasar untuk SPA Modular Dashboard Kurikulum.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include_once __DIR__ . '/../../../config/koneksi.php';
include_once __DIR__ . '/../_init.php';

if (!kurikulum_is_authorized()) {
    if (!empty($GLOBALS['KR_IS_AJAX'])) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(401);
        echo json_encode(['status' => 'unauthorized', 'message' => 'Sesi login berakhir atau tidak memiliki akses Kurikulum.']);
        exit;
    }
    header('Location: ../../login.php');
    exit;
}

kurikulum_ensure_tables($conn);
require_once __DIR__ . '/../../../includes/kokurikuler_db.php';
kokurikuler_ensure_tables($conn);
require_once __DIR__ . '/../../../includes/kunci_nilai_walas_helper.php';
kunci_nilai_walas_ensure_table($conn);
require_once __DIR__ . '/../../../includes/kunci_nilai_guru_helper.php';
kunci_nilai_guru_ensure_table($conn);
require_once __DIR__ . '/../../../includes/pkl_monitoring_db.php';
require_once __DIR__ . '/../../../includes/bk_kotak_saran_db.php';
bk_kotak_saran_ensure_tables($conn);
require_once __DIR__ . '/../../../includes/online_users.php';
epoin_touch_online_user($conn);

// Muat helper kategori mapel (sama dengan pages/data_pelajaran.php)
$km_path = dirname(__DIR__, 3) . '/config/kategori_mapel.php';
if (file_exists($km_path)) {
    require_once $km_path;
} else {
    $GLOBALS['has_kategori_col'] = true;
    if (!function_exists('kategori_mapel')) {
        function kategori_mapel($nama_mapel) { return 'umum'; }
    }
    if (!function_exists('kategori_mapel_row')) {
        function kategori_mapel_row($mapel_row) {
            if (isset($mapel_row['kategori']) && in_array($mapel_row['kategori'], ['umum', 'jurusan', 'pilihan'], true)) {
                return $mapel_row['kategori'];
            }
            return kategori_mapel($mapel_row['nama_mapel']);
        }
    }
}

$has_kategori_col = false;
$res_kol_kat = @$conn->query("SHOW COLUMNS FROM mapel LIKE 'kategori'");
if ($res_kol_kat && $res_kol_kat->num_rows > 0) {
    $has_kategori_col = true;
}
$GLOBALS['has_kategori_col'] = $has_kategori_col;

$nama_user   = trim((string)($_SESSION['nama_user'] ?? 'Wakasek Kurikulum'));
$level_raw   = strtolower(trim((string)($_SESSION['level'] ?? '')));
$is_admin    = strpos($level_raw, 'admin') !== false;
$tahun_aktif = kurikulum_get_tahun_aktif($conn);

$allowed_tabs = [
    'beranda',
    'rapor', 'spmi', 'rkas',
    'mapel', 'mapel_tingkat', 'kategori_mapel', 'kelas', 'mapping_kelas', 'pengampu', 'jadwal',
    'eval_monitoring', 'eval_semester', 'eval_us', 'eval_praktek', 'eval_leger',
    'eval_kunci_walas', 'eval_kunci_guru', 'kokurikuler', 'data_siswa', 'guru_favorit', 'kotak_saran', 'pantun', 'ews', 'eval_rapor'
];

$active_tab = isset($_GET['tab']) ? trim((string)$_GET['tab']) : 'beranda';
if (!in_array($active_tab, $allowed_tabs, true)) {
    $active_tab = 'beranda';
}
$open_mtj_group = '';

$flash_msg  = '';
$flash_type = 'success';

$standar_snp_list = [
    'Standar Kompetensi Lulusan (SKL)',
    'Standar Isi',
    'Standar Proses',
    'Standar Penilaian Pendidikan',
    'Standar Pendidik & Tenaga Kependidikan',
    'Standar Sarana & Prasarana',
    'Standar Pengelolaan',
    'Standar Pembiayaan',
];
$siklus_ppepp_list = ['Penetapan', 'Pelaksanaan', 'Evaluasi', 'Pengendalian', 'Peningkatan'];

$kr_online_summary = epoin_get_online_summary($conn, 5);
$kr_online_total   = (int)($kr_online_summary['total'] ?? 0);
