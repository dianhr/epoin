<?php
date_default_timezone_set('Asia/Jakarta');
session_start();
include '../config/koneksi.php';
require_once __DIR__ . '/../includes/siswa_status_helper.php';
require_once __DIR__ . '/../includes/kunci_nilai_walas_helper.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;

// Proteksi: hanya walas
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'walas' || empty($_SESSION['id_guru'])) {
    header('Location: ../login.php');
    exit;
}

$currentPage = 'input_nilai_walas.php';
$id_guru = (int)$_SESSION['id_guru'];

function inw_h($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

// Tahun pelajaran aktif
$tahun_aktif = @$conn->query("SELECT tahun_ajaran AS tahun_pelajaran FROM tb_tahun_ajaran WHERE is_active = 1 LIMIT 1");
$tahun_aktif_data = ($tahun_aktif instanceof mysqli_result) ? $tahun_aktif->fetch_assoc() : null;
$active_tahun_pelajaran = !empty($tahun_aktif_data['tahun_pelajaran'])
    ? (string)$tahun_aktif_data['tahun_pelajaran']
    : (date('Y') . '/' . (date('Y') + 1));

// Data guru & kelas walas
$stG = $conn->prepare("
    SELECT g.nama_guru, g.id_kelas, k.nama_kelas
    FROM guru g
    LEFT JOIN tb_kelas k ON k.id_kelas = g.id_kelas
    WHERE g.id_guru = ?
    LIMIT 1
");
$stG->bind_param('i', $id_guru);
$stG->execute();
$guru = $stG->get_result()->fetch_assoc();
$stG->close();

$id_kelas = (int)($guru['id_kelas'] ?? 0);
$nama_kelas = (string)($guru['nama_kelas'] ?? '');
$nama_guru_nav = (string)($guru['nama_guru'] ?? ($_SESSION['nama_user'] ?? 'Wali Kelas'));

if ($id_kelas <= 0) {
    die("<div style='padding:24px;font-family:sans-serif;'>Data kelas tidak ditemukan untuk akun wali kelas ini.</div>");
}

// Cek status kunci pengiriman nilai wali kelas dari Bidang Kurikulum
$walas_nilai_lock = kunci_nilai_walas_status($conn, $id_kelas);
$inw_is_locked    = !empty($walas_nilai_lock['is_locked']);
$inw_lock_alasan  = trim((string)($walas_nilai_lock['alasan'] ?? ''));
$inw_lock_msg     = 'Pengiriman dan perubahan nilai wali kelas untuk kelas ' . $nama_kelas . ' sedang DIKUNCI oleh Bidang Kurikulum.'
                  . ($inw_lock_alasan !== '' ? ' Catatan: ' . $inw_lock_alasan : ' Hubungi Bidang Kurikulum jika perlu membuka kunci.');

// Ambil daftar mapel kelas:
// 1. Prioritas dari mapel_tingkat_jurusan (sesuai leger & rapor)
// 2. Fallback dari guru_mapel_kelas untuk id_kelas ini
// 3. Fallback semua mapel
$mapel_list = [];
$group_key = '';
if (preg_match('/^(XII|XI|X)[^A-Za-z]*([A-Za-z]+)/i', trim($nama_kelas), $m)) {
    $group_key = strtoupper($m[1]) . '-' . strtoupper($m[2]);
}
if ($group_key !== '') {
    $stM = @$conn->prepare("
        SELECT m.id_mapel, m.nama_mapel
        FROM mapel_tingkat_jurusan mtj
        INNER JOIN mapel m ON m.id_mapel = mtj.id_mapel
        WHERE mtj.group_key = ?
        ORDER BY mtj.urutan ASC, m.nama_mapel ASC
    ");
    if ($stM) {
        $stM->bind_param('s', $group_key);
        if ($stM->execute()) {
            $resM = $stM->get_result();
            while ($row = $resM->fetch_assoc()) $mapel_list[] = $row;
        }
        $stM->close();
    }
}
if (empty($mapel_list)) {
    $stM2 = @$conn->prepare("
        SELECT DISTINCT m.id_mapel, m.nama_mapel
        FROM guru_mapel_kelas gmk
        INNER JOIN mapel m ON m.id_mapel = gmk.id_mapel
        WHERE gmk.id_kelas = ?
        ORDER BY m.nama_mapel ASC
    ");
    if ($stM2) {
        $stM2->bind_param('i', $id_kelas);
        if ($stM2->execute()) {
            $resM2 = $stM2->get_result();
            while ($row = $resM2->fetch_assoc()) $mapel_list[] = $row;
        }
        $stM2->close();
    }
}
if (empty($mapel_list)) {
    if ($resM3 = @$conn->query("SELECT id_mapel, nama_mapel FROM mapel ORDER BY nama_mapel ASC")) {
        while ($row = $resM3->fetch_assoc()) $mapel_list[] = $row;
    }
}

$valid_mapel_ids = [];
foreach ($mapel_list as $mp) {
    $valid_mapel_ids[(int)$mp['id_mapel']] = $mp['nama_mapel'];
}

// Ambil daftar siswa di kelas walas
$siswa_list = [];
$valid_siswa_ids = [];
$stS = $conn->prepare("SELECT id_siswa, nis, nama_siswa FROM tb_siswa WHERE id_kelas = ? ORDER BY nama_siswa ASC");
$stS->bind_param('i', $id_kelas);
$stS->execute();
$resS = $stS->get_result();
while ($row = $resS->fetch_assoc()) {
    $siswa_list[] = $row;
    $valid_siswa_ids[(int)$row['id_siswa']] = $row['nama_siswa'];
}
$stS->close();

// Opsi Semester & Tahun Pelajaran
$semester_list = ['1', '2', '3', '4', '5', '6'];
$tahun_sekarang = (int)date('Y');
$tahun_options = [];
for ($i = $tahun_sekarang - 2; $i <= $tahun_sekarang + 1; $i++) {
    $tahun_options[] = $i . '/' . ($i + 1);
}
if (!in_array($active_tahun_pelajaran, $tahun_options, true)) {
    $tahun_options[] = $active_tahun_pelajaran;
}

// Parameter aktif
$mode = $_POST['mode'] ?? $_GET['mode'] ?? 'per_mapel';
if (!in_array($mode, ['per_mapel', 'per_siswa', 'matriks'], true)) {
    $mode = 'per_mapel';
}

$selected_semester = (string)($_POST['semester'] ?? $_GET['semester'] ?? '1');
if (!in_array($selected_semester, $semester_list, true)) {
    $selected_semester = '1';
}

$selected_tahun = (string)($_POST['tahun_pelajaran'] ?? $_GET['tahun_pelajaran'] ?? $active_tahun_pelajaran);
if (!in_array($selected_tahun, $tahun_options, true)) {
    $selected_tahun = $active_tahun_pelajaran;
}

$selected_mapel = (int)($_POST['id_mapel'] ?? $_GET['mapel'] ?? 0);
if ($selected_mapel <= 0 || !isset($valid_mapel_ids[$selected_mapel])) {
    $selected_mapel = !empty($mapel_list) ? (int)$mapel_list[0]['id_mapel'] : 0;
}

$selected_siswa = (int)($_POST['id_siswa'] ?? $_GET['siswa'] ?? 0);
if ($selected_siswa <= 0 || !isset($valid_siswa_ids[$selected_siswa])) {
    $selected_siswa = !empty($siswa_list) ? (int)$siswa_list[0]['id_siswa'] : 0;
}

// Helper simpan batch ke tb_leger_nilai
function inw_upsert_nilai(mysqli $conn, int $id_siswa, int $id_mapel, int $semester, string $tahun, int $nilai): void
{
    $cek = $conn->prepare("SELECT id_leger FROM tb_leger_nilai WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ? LIMIT 1");
    $cek->bind_param('iiis', $id_siswa, $id_mapel, $semester, $tahun);
    $cek->execute();
    $cek->store_result();
    $exists = $cek->num_rows > 0;
    $cek->close();

    if ($exists) {
        $upd = $conn->prepare("UPDATE tb_leger_nilai SET nilai = ? WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ?");
        $upd->bind_param('iiiis', $nilai, $id_siswa, $id_mapel, $semester, $tahun);
        if (!$upd->execute()) {
            $err = $upd->error;
            $upd->close();
            throw new RuntimeException($err);
        }
        $upd->close();
    } else {
        $ins = $conn->prepare("INSERT INTO tb_leger_nilai (id_siswa, id_pelajaran, semester, tahun_pelajaran, nilai) VALUES (?, ?, ?, ?, ?)");
        $ins->bind_param('iiisi', $id_siswa, $id_mapel, $semester, $tahun, $nilai);
        if (!$ins->execute()) {
            $err = $ins->error;
            $ins->close();
            throw new RuntimeException($err);
        }
        $ins->close();
    }
}

$flash_ok = '';
$flash_err = '';

// Helper load nilai eksisting kelas ini untuk tahun pelajaran terpilih
function inw_load_existing(mysqli $conn, int $id_kelas, string $tahun): array
{
    $data = [];
    $stEx = $conn->prepare("
        SELECT ln.id_siswa, ln.id_pelajaran, ln.semester, ln.nilai
        FROM tb_leger_nilai ln
        INNER JOIN tb_siswa s ON s.id_siswa = ln.id_siswa
        WHERE s.id_kelas = ? AND ln.tahun_pelajaran = ?
    ");
    if ($stEx) {
        $stEx->bind_param('is', $id_kelas, $tahun);
        $stEx->execute();
        $resEx = $stEx->get_result();
        while ($r = $resEx->fetch_assoc()) {
            $data[(int)$r['id_siswa']][(int)$r['id_pelajaran']][(string)$r['semester']] = $r['nilai'];
        }
        $stEx->close();
    }
    return $data;
}


// =====================
// 1. UNDUH TEMPLATE EXCEL
// =====================
if (isset($_GET['download_template']) && $_GET['download_template'] === '1') {
    require __DIR__ . '/walas/download_template.php';
    exit;
}

// =====================
// 2. IMPORT EXCEL (POST)
// =====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_excel'])) {
    require __DIR__ . '/walas/import_excel.php';
}

// =====================
// 3. SIMPAN / RESET NILAI (POST)
// =====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['simpan_nilai']) || isset($_POST['reset_nilai_semester']))) {
    require __DIR__ . '/walas/simpan_nilai.php';
}
// Ambil seluruh nilai eksisting kelas ini untuk tahun pelajaran terpilih
$existing_nilai = [];
if (!empty($siswa_list)) {
    $stEx = $conn->prepare("
        SELECT ln.id_siswa, ln.id_pelajaran, ln.semester, ln.nilai
        FROM tb_leger_nilai ln
        INNER JOIN tb_siswa s ON s.id_siswa = ln.id_siswa
        WHERE s.id_kelas = ? AND ln.tahun_pelajaran = ?
    ");
    if ($stEx) {
        $stEx->bind_param('is', $id_kelas, $selected_tahun);
        $stEx->execute();
        $resEx = $stEx->get_result();
        while ($r = $resEx->fetch_assoc()) {
            $existing_nilai[(int)$r['id_siswa']][(int)$r['id_pelajaran']][(string)$r['semester']] = $r['nilai'];
        }
        $stEx->close();
    }
}

// Navigasi prev/next siswa untuk mode per_siswa
$prev_siswa_id = 0;
$next_siswa_id = 0;
foreach ($siswa_list as $idx => $sw) {
    if ((int)$sw['id_siswa'] === $selected_siswa) {
        if ($idx > 0) $prev_siswa_id = (int)$siswa_list[$idx - 1]['id_siswa'];
        if (isset($siswa_list[$idx + 1])) $next_siswa_id = (int)$siswa_list[$idx + 1]['id_siswa'];
        break;
    }
}

// Hitung statistik singkat untuk mode aktif
$stat_terisi = 0;
$stat_total = 0;
$stat_sum = 0;
if ($mode === 'per_mapel') {
    $stat_total = count($siswa_list);
    foreach ($siswa_list as $sw) {
        $v = $existing_nilai[(int)$sw['id_siswa']][$selected_mapel][$selected_semester] ?? null;
        if ($v !== null && $v !== '') {
            $stat_terisi++;
            $stat_sum += (float)$v;
        }
    }
} elseif ($mode === 'per_siswa') {
    $stat_total = count($mapel_list);
    foreach ($mapel_list as $mp) {
        $v = $existing_nilai[$selected_siswa][(int)$mp['id_mapel']][$selected_semester] ?? null;
        if ($v !== null && $v !== '') {
            $stat_terisi++;
            $stat_sum += (float)$v;
        }
    }
} else {
    $stat_total = count($siswa_list) * count($mapel_list) * count($semester_list);
    foreach ($siswa_list as $sw) {
        $sid = (int)$sw['id_siswa'];
        foreach ($mapel_list as $mp) {
            $mid = (int)$mp['id_mapel'];
            foreach ($semester_list as $sm) {
                $v = $existing_nilai[$sid][$mid][$sm] ?? null;
                if ($v !== null && $v !== '') {
                    $stat_terisi++;
                    $stat_sum += (float)$v;
                }
            }
        }
    }
}
$stat_avg = $stat_terisi > 0 ? round($stat_sum / $stat_terisi, 1) : 0;

$styleVer    = @filemtime(__DIR__ . '/../assets/css/style-guru.css') ?: time();
$walasCssVer = @filemtime(__DIR__ . '/../assets/css/walas-input-nilai.css') ?: time();
$walasJsVer  = @filemtime(__DIR__ . '/../assets/js/walas-input-nilai.js') ?: time();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Input Nilai Wali Kelas - <?= htmlspecialchars($nama_kelas) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style-guru.css?v=<?= $styleVer ?>" rel="stylesheet">
    <link href="../assets/css/walas-input-nilai.css?v=<?= $walasCssVer ?>" rel="stylesheet">
</head>
<body class="guru-dashboard-page">
    <nav class="navbar-fb d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center flex-grow-1">
            <button class="mobile-menu-btn me-2" id="sidebarToggleButton" type="button" aria-label="Buka menu navigasi" aria-controls="sidebar" aria-expanded="false" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <div class="welcome-text">
                <i class="fas fa-award me-2 text-primary"></i>
                <?= inw_h($nama_guru_nav) ?> &bull; Walas <?= inw_h($nama_kelas) ?>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a href="../logout.php" class="nav-logout-btn" title="Keluar" onclick="return confirm('Yakin ingin keluar dari E-Poin?')">
                <span class="nav-logout-icon"><i class="fas fa-sign-out-alt"></i></span>
                <span class="nav-logout-text">Keluar</span>
            </a>
        </div>
    </nav>

    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

    <div class="container-fb">
        <div class="sidebar" id="sidebar">
            <?php include __DIR__ . '/_sidebar.php'; ?>
        </div>

        <div class="flex-grow-1" style="min-width: 0;">
            <!-- Hero -->
            <div class="inw-hero d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <div class="small text-uppercase fw-semibold opacity-75 mb-1">
                        <i class="fas fa-graduation-cap text-warning me-1"></i> Wali Kelas &amp; Manajemen Rapor
                    </div>
                    <h4 class="mb-1 fw-bold">Input Nilai Rapor &mdash; Kelas <?= inw_h($nama_kelas) ?></h4>
                    <p class="mb-0 small opacity-75">
                        Pilih mode <strong>Per Mapel</strong> (semua siswa 1 kelas) atau <strong>Per Siswa</strong> (banyak mapel) sesuai semester 1&ndash;6.
                    </p>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a href="leger_nilai_walas.php" class="btn btn-outline-light btn-sm rounded-pill px-3 fw-semibold">
                        <i class="fas fa-table me-1"></i> Leger Kelas
                    </a>
                    <a href="../dashboard/rapor/index.php" class="btn btn-light btn-sm rounded-pill px-3 fw-semibold">
                        <i class="fas fa-tachometer-alt me-1 text-primary"></i> Dashboard E-Rapor
                    </a>
                </div>
            </div>

            <?php if ($inw_is_locked): ?>
                <div class="alert alert-danger border-danger rounded-3 shadow-sm d-flex align-items-start gap-2">
                    <i class="fas fa-lock fs-5 mt-1 flex-shrink-0"></i>
                    <div>
                        <div class="fw-bold">Pengiriman &amp; Edit Nilai Wali Kelas Sedang Dikunci</div>
                        <div class="small">
                            Input/import nilai untuk kelas <strong><?= inw_h($nama_kelas) ?></strong> saat ini dikunci oleh Bidang Kurikulum. Anda tetap dapat melihat nilai yang sudah tersimpan.
                            <?php if ($inw_lock_alasan !== ''): ?>
                                <div class="mt-1"><strong>Catatan Kurikulum:</strong> <?= inw_h($inw_lock_alasan) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($flash_ok !== ''): ?>
                <div class="alert alert-success alert-dismissible fade show rounded-3 shadow-sm">
                    <i class="fas fa-check-circle me-2"></i><?= inw_h($flash_ok) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            <?php if ($flash_err !== ''): ?>
                <div class="alert alert-danger alert-dismissible fade show rounded-3 shadow-sm">
                    <i class="fas fa-exclamation-triangle me-2"></i><?= inw_h($flash_err) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- Switcher 3 Mode Input -->
            <ul class="nav nav-pills gap-2 mb-3">
                <li class="nav-item">
                    <a class="nav-link rounded-pill px-4 fw-semibold <?= $mode === 'per_mapel' ? 'active' : 'bg-white border text-dark' ?>"
                       href="input_nilai_walas.php?mode=per_mapel&semester=<?= urlencode($selected_semester) ?>&tahun_pelajaran=<?= urlencode($selected_tahun) ?>&mapel=<?= $selected_mapel ?>">
                        <i class="fas fa-book me-1"></i> 1. Per Mapel (Semua Siswa)
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link rounded-pill px-4 fw-semibold <?= $mode === 'per_siswa' ? 'active' : 'bg-white border text-dark' ?>"
                       href="input_nilai_walas.php?mode=per_siswa&semester=<?= urlencode($selected_semester) ?>&tahun_pelajaran=<?= urlencode($selected_tahun) ?>&siswa=<?= $selected_siswa ?>">
                        <i class="fas fa-user-graduate me-1"></i> 2. Per Siswa (Banyak Mapel)
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link rounded-pill px-4 fw-semibold <?= $mode === 'matriks' ? 'active' : 'bg-white border text-dark' ?>"
                       href="input_nilai_walas.php?mode=matriks&tahun_pelajaran=<?= urlencode($selected_tahun) ?>">
                        <i class="fas fa-th me-1"></i> 3. Matriks Semua Siswa &amp; Mapel (Sem 1&ndash;6)
                    </a>
                </li>
            </ul>

            <!-- Filter Bar -->
            <div class="inw-card mb-3 p-3">
                <?php if ($mode === 'matriks'): ?>
                <div class="row g-2 align-items-end">
                    <div class="col-6 col-md-3">
                        <form method="get" action="input_nilai_walas.php">
                            <input type="hidden" name="mode" value="matriks">
                            <label class="form-label small fw-semibold mb-1">Tahun Pelajaran</label>
                            <select name="tahun_pelajaran" class="form-select form-select-sm" onchange="this.form.submit()">
                                <?php foreach ($tahun_options as $tp): ?>
                                    <option value="<?= inw_h($tp) ?>" <?= $selected_tahun === $tp ? 'selected' : '' ?>><?= inw_h($tp) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </form>
                    </div>
                    <div class="col-12 col-md-5">
                        <label class="form-label small fw-semibold mb-1">Tampilkan Kolom Semester</label>
                        <div class="d-flex flex-wrap gap-2">
                            <?php foreach ($semester_list as $sem): ?>
                            <div class="form-check form-check-inline mb-0">
                                <input class="form-check-input sem-toggle" type="checkbox" id="semChk<?= $sem ?>" value="<?= $sem ?>" checked onchange="toggleMatrixSemesters()">
                                <label class="form-check-label small fw-semibold" for="semChk<?= $sem ?>">S<?= $sem ?></label>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label small fw-semibold mb-1">Cari Siswa</label>
                        <input type="text" id="mxSearchSiswa" class="form-control form-control-sm" placeholder="Ketik nama / NIS siswa..." oninput="filterMatrixSiswa()">
                    </div>
                </div>
                <?php else: ?>
                <form method="get" action="input_nilai_walas.php" class="row g-2 align-items-end">
                    <input type="hidden" name="mode" value="<?= inw_h($mode) ?>">
                    <div class="col-6 col-md-2">
                        <label class="form-label small fw-semibold mb-1">Semester</label>
                        <select name="semester" class="form-select form-select-sm" onchange="this.form.submit()">
                            <?php foreach ($semester_list as $sem): ?>
                                <option value="<?= $sem ?>" <?= $selected_semester === $sem ? 'selected' : '' ?>>Semester <?= $sem ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small fw-semibold mb-1">Tahun Pelajaran</label>
                        <select name="tahun_pelajaran" class="form-select form-select-sm" onchange="this.form.submit()">
                            <?php foreach ($tahun_options as $tp): ?>
                                <option value="<?= inw_h($tp) ?>" <?= $selected_tahun === $tp ? 'selected' : '' ?>><?= inw_h($tp) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if ($mode === 'per_mapel'): ?>
                    <div class="col-12 col-md-5">
                        <label class="form-label small fw-semibold mb-1">Mata Pelajaran</label>
                        <select name="mapel" class="form-select form-select-sm" onchange="this.form.submit()">
                            <?php foreach ($mapel_list as $mp): ?>
                                <option value="<?= (int)$mp['id_mapel'] ?>" <?= $selected_mapel === (int)$mp['id_mapel'] ? 'selected' : '' ?>>
                                    <?= inw_h($mp['nama_mapel']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php else: ?>
                    <div class="col-12 col-md-5">
                        <label class="form-label small fw-semibold mb-1">Pilih Siswa</label>
                        <div class="input-group input-group-sm">
                            <a href="<?= $prev_siswa_id > 0 ? 'input_nilai_walas.php?mode=per_siswa&semester=' . urlencode($selected_semester) . '&tahun_pelajaran=' . urlencode($selected_tahun) . '&siswa=' . $prev_siswa_id : '#' ?>"
                               class="btn btn-outline-secondary <?= $prev_siswa_id <= 0 ? 'disabled' : '' ?>" title="Siswa Sebelumnya">
                                <i class="fas fa-chevron-left"></i>
                            </a>
                            <?php $inw_inactive_map = siswa_status_inactive_by_kelas($conn, $id_kelas); ?>
                            <select name="siswa" class="form-select form-select-sm" onchange="this.form.submit()">
                                <?php foreach ($siswa_list as $sw):
                                    $inw_inact = $inw_inactive_map[(int)$sw['id_siswa']] ?? null;
                                ?>
                                    <option value="<?= (int)$sw['id_siswa'] ?>" <?= $selected_siswa === (int)$sw['id_siswa'] ? 'selected' : '' ?>>
                                        <?= inw_h($sw['nama_siswa']) ?> <?= !empty($sw['nis']) ? '(' . inw_h($sw['nis']) . ')' : '' ?><?= $inw_inact ? ' [TIDAK AKTIF]' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <a href="<?= $next_siswa_id > 0 ? 'input_nilai_walas.php?mode=per_siswa&semester=' . urlencode($selected_semester) . '&tahun_pelajaran=' . urlencode($selected_tahun) . '&siswa=' . $next_siswa_id : '#' ?>"
                               class="btn btn-outline-secondary <?= $next_siswa_id <= 0 ? 'disabled' : '' ?>" title="Siswa Berikutnya">
                                <i class="fas fa-chevron-right"></i>
                            </a>
                        </div>
                    </div>
                    <?php endif; ?>
                    <div class="col-12 col-md-2">
                        <button type="submit" class="btn btn-primary btn-sm w-100 fw-semibold">
                            <i class="fas fa-sync-alt me-1"></i> Tampilkan
                        </button>
                    </div>
                </form>
                <?php endif; ?>
            </div>

            <?php include __DIR__ . '/walas/panel_import_excel.php'; ?>
            <!-- Ringkasan Progres Live -->
            <div class="row g-2 mb-3">
                <div class="col-4">
                    <div class="bg-white border rounded-3 p-2 px-3 d-flex justify-content-between align-items-center">
                        <span class="small text-muted">Terisi</span>
                        <strong class="text-success" id="liveFilled"><?= $stat_terisi ?> / <?= $stat_total ?></strong>
                    </div>
                </div>
                <div class="col-4">
                    <div class="bg-white border rounded-3 p-2 px-3 d-flex justify-content-between align-items-center">
                        <span class="small text-muted">Rata-rata</span>
                        <strong class="text-primary" id="liveAvg"><?= number_format($stat_avg, 1) ?></strong>
                    </div>
                </div>
                <div class="col-4">
                    <div class="bg-white border rounded-3 p-2 px-3 d-flex justify-content-between align-items-center">
                        <span class="small text-muted">Semester</span>
                        <strong class="text-dark"><?= $mode === 'matriks' ? 'Sem 1&ndash;6' : 'Sem ' . inw_h($selected_semester) ?></strong>
                    </div>
                </div>
            </div>

            <?php include __DIR__ . '/walas/form_input_nilai.php'; ?>
        </div>
    </div>

<script>
window.WALAS_NILAI_CONFIG = {
    isLocked: <?= $inw_is_locked ? 'true' : 'false' ?>
};
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/walas-input-nilai.js?v=<?= $walasJsVer ?>"></script>
</body>
</html>