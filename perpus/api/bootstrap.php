<?php
/**
 * Bootstrap Perpustakaan SPA Modular — Unified 1-Login Multi-Role Auth, DB & Schema Guard
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/flipbook_db.php';

// Kumpulkan semua role aktif user dari sistem 1-login E-Poin
$sess_level = strtolower(trim((string)($_SESSION['level'] ?? '')));
$sess_roles = [];
if ($sess_level !== '') {
    $sess_roles[] = $sess_level;
}
if (!empty($_SESSION['roles']) && is_array($_SESSION['roles'])) {
    foreach ($_SESSION['roles'] as $rItem) {
        $rn = strtolower(trim((string)$rItem));
        if ($rn !== '' && !in_array($rn, $sess_roles, true)) {
            $sess_roles[] = $rn;
        }
    }
}

$is_epoin_admin = in_array('admin', $sess_roles, true);
$has_perpus_role = !empty(array_intersect($sess_roles, ['admin', 'admin_perpus', 'pustakawan', 'perpus']));
$is_perpus_auth = $has_perpus_role || !empty($_SESSION['perpus_login']);

if (!$is_perpus_auth) {
    $isAjax = (!empty($_GET['api']) || basename($_SERVER['SCRIPT_NAME'] ?? '') === 'ajax_perpus.php');
    if ($isAjax) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Sesi login berakhir. Silakan login kembali.']);
        exit;
    }
    // Jika siswa yang sedang login membuka /perpus/, arahkan ke menu ePerpus di dashboard siswa
    if (!empty($_SESSION['login_siswa']) || in_array('siswa', $sess_roles, true) || in_array('km', $sess_roles, true)) {
        header('Location: ../pages/osis/dashboard.php?menu=eperpus');
        exit;
    }
    header('Location: ../login.php');
    exit;
}

$prp_id_pustakawan  = (int)($_SESSION['id_pustakawan'] ?? ($_SESSION['id_user'] ?? 0));
$prp_nama_user      = trim((string)($_SESSION['nama_user'] ?? ($_SESSION['nama_pustakawan'] ?? ($_SESSION['username'] ?? 'Pustakawan'))));
$prp_is_admin       = $is_epoin_admin
    || in_array('admin_perpus', $sess_roles, true)
    || strtolower(trim((string)($_SESSION['level_perpus'] ?? ''))) === 'admin_perpus';
$prp_level          = $prp_is_admin ? 'admin_perpus' : 'pustakawan';
$prp_has_multi_role = (!empty($_SESSION['id_user']) && (count($sess_roles) > 1 || $is_epoin_admin));

if (!function_exists('prp_h')) {
    function prp_h($v): string
    {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('prp_ensure_tables')) {
    function prp_ensure_tables(mysqli $conn): void
    {
        static $done = false;
        if ($done) return;
        $done = true;

        // Auto-daftarkan role pustakawan & admin_perpus ke tb_role (untuk multi-role guru/tendik)
        if ($chkRole = @$conn->query("SHOW TABLES LIKE 'tb_role'")) {
            if ($chkRole->num_rows > 0) {
                foreach ([
                    'pustakawan'   => 'Petugas Perpustakaan',
                    'admin_perpus' => 'Admin Perpustakaan',
                ] as $rName => $rLabel) {
                    if ($stR = @$conn->prepare("SELECT id_role FROM tb_role WHERE LOWER(nama_role) = ? LIMIT 1")) {
                        $stR->bind_param('s', $rName);
                        $stR->execute();
                        $exists = ($stR->get_result()->num_rows > 0);
                        $stR->close();
                        if (!$exists && ($stIns = @$conn->prepare("INSERT INTO tb_role (nama_role, label_role) VALUES (?, ?)"))) {
                            $stIns->bind_param('ss', $rName, $rLabel);
                            $stIns->execute();
                            $stIns->close();
                        }
                    }
                }
            }
        }

        @$conn->query("
            CREATE TABLE IF NOT EXISTS pustakawan (
                id_pustakawan INT AUTO_INCREMENT PRIMARY KEY,
                nama VARCHAR(100) NOT NULL,
                username VARCHAR(100) NOT NULL UNIQUE,
                password VARCHAR(255) NOT NULL,
                foto VARCHAR(255) DEFAULT NULL,
                level ENUM('admin_perpus','pustakawan') NOT NULL DEFAULT 'pustakawan',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        @$conn->query("
            CREATE TABLE IF NOT EXISTS buku (
                id_buku INT AUTO_INCREMENT PRIMARY KEY,
                kode_buku VARCHAR(50) NOT NULL,
                judul VARCHAR(255) NOT NULL,
                pengarang VARCHAR(255) DEFAULT NULL,
                penerbit VARCHAR(255) DEFAULT NULL,
                tahun_terbit YEAR DEFAULT NULL,
                stok INT NOT NULL DEFAULT 1,
                tersedia INT NOT NULL DEFAULT 1,
                lokasi_rak VARCHAR(50) DEFAULT NULL,
                cover VARCHAR(255) DEFAULT NULL,
                status ENUM('tersedia','dipinjam','rusak','hilang') NOT NULL DEFAULT 'tersedia',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        @$conn->query("
            CREATE TABLE IF NOT EXISTS peminjaman (
                id_pinjam INT AUTO_INCREMENT PRIMARY KEY,
                id_siswa INT NOT NULL,
                id_pustakawan INT DEFAULT NULL,
                id_buku INT NOT NULL,
                tanggal_pinjam DATE NOT NULL,
                tanggal_kembali DATE DEFAULT NULL,
                status ENUM('dipinjam','dikembalikan') NOT NULL DEFAULT 'dipinjam',
                INDEX idx_pinjam_status (status),
                INDEX idx_pinjam_buku (id_buku),
                INDEX idx_pinjam_siswa (id_siswa)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
}

prp_ensure_tables($conn);
flipbook_ensure_table($conn);

$allowed_prp_tabs = ['beranda', 'buku', 'flipbook', 'peminjaman', 'pengembalian', 'laporan'];
if ($prp_is_admin) {
    $allowed_prp_tabs[] = 'pustakawan';
}

$req_tab = strtolower(trim((string)($_GET['tab'] ?? 'beranda')));
$active_tab = in_array($req_tab, $allowed_prp_tabs, true) ? $req_tab : 'beranda';
