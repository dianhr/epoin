<?php
/**
 * Bootstrap Satgas Kedisiplinan SPA Modular — Auth, DB & Helpers
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../../../config/koneksi.php';
require_once __DIR__ . '/../_init.php';

satgas_ensure_tables($conn);

$level = strtolower(trim((string)($_SESSION['level'] ?? '')));
$sess_roles = [];
if ($level !== '') $sess_roles[] = $level;
if (!empty($_SESSION['roles']) && is_array($_SESSION['roles'])) {
    foreach ($_SESSION['roles'] as $r) {
        $rn = strtolower(trim((string)$r));
        if ($rn !== '' && !in_array($rn, $sess_roles, true)) $sess_roles[] = $rn;
    }
}

$mgr_roles = ['admin', 'bk', 'kesiswaan', 'wakasek_kesiswaan', 'wakasek kesiswaan', 'waka_kesiswaan'];
$is_manager = !empty(array_intersect($sess_roles, $mgr_roles));
$id_siswa_login = (int)($_SESSION['siswa_id'] ?? $_SESSION['id_siswa'] ?? 0);
$satgas_member = $id_siswa_login > 0 ? satgas_is_student_member($conn, $id_siswa_login) : null;

if (!$is_manager && !$satgas_member) {
    $isAjax = (basename($_SERVER['SCRIPT_NAME'] ?? '') === 'ajax_satgas.php');
    if ($isAjax) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => 'error', 'message' => 'Sesi login berakhir atau akses ditolak.']);
        exit;
    }
    header('Location: ../../login.php');
    exit;
}

$nama_aktor = $is_manager
    ? (trim((string)($_SESSION['nama_user'] ?? ucfirst($level))) . ' (' . strtoupper($level ?: 'STAFF') . ')')
    : (trim((string)($_SESSION['nama_siswa'] ?? 'Anggota Satgas')) . ' (' . ($satgas_member['jabatan'] ?? 'Satgas') . ')');

$nama_singkat = $is_manager
    ? trim((string)($_SESSION['nama_user'] ?? ucfirst($level)))
    : trim((string)($_SESSION['nama_siswa'] ?? 'Anggota Satgas'));

$back_url = in_array('admin', $sess_roles, true) && $level === 'admin'
    ? '../admin.php'
    : ($level === 'bk'
        ? '../bp/index.php'
        : (in_array($level, ['kesiswaan', 'wakasek_kesiswaan', 'wakasek kesiswaan', 'waka_kesiswaan'], true)
            ? '../kesiswaan/index.php'
            : '../../pages/osis/dashboard.php'));

$has_multi_roles = (!empty($_SESSION['id_user']) && count($sess_roles) > 1);
$today = date('Y-m-d');

if (!function_exists('sg_h')) {
    function sg_h($v): string
    {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }
}

if (empty($_SESSION['sg_csrf_token']) || !is_string($_SESSION['sg_csrf_token'])) {
    try {
        $_SESSION['sg_csrf_token'] = bin2hex(random_bytes(32));
    } catch (Exception $e) {
        $_SESSION['sg_csrf_token'] = hash('sha256', uniqid('sg_', true) . mt_rand());
    }
}
$sg_csrf_token = $_SESSION['sg_csrf_token'];

$allowed_sg_tabs = ['catat', 'riwayat'];
if ($is_manager) {
    $allowed_sg_tabs[] = 'anggota';
}

$req_tab = strtolower(trim((string)($_GET['tab'] ?? 'catat')));
$active_tab = in_array($req_tab, $allowed_sg_tabs, true) ? $req_tab : 'catat';
