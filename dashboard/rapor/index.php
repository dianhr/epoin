<?php
/**
 * Dashboard e-Rapor — Modular Controller
 * Endpoint AJAX, aksi POST, data loader, partial panel, CSS, dan JS dipisah per modul.
 */
session_start();
error_reporting(0);
ini_set('display_errors', 0);

require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/capaian_helper.php';
require_once __DIR__ . '/../../includes/siswa_status_helper.php';

if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['walas', 'admin'], true)) {
    header('Location: ../../login.php');
    exit;
}

// Endpoint AJAX: Detail tanggal ketidakhadiran (Sakit / Izin / Alfa)
if (isset($_GET['ajax_detail_absen']) && $_GET['ajax_detail_absen'] === '1') {
    require __DIR__ . '/api/detail_absen.php';
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$is_admin_role   = (($_SESSION['level'] ?? '') === 'admin');
$walas_kelas_ids = [];
if (!$is_admin_role && !empty($_SESSION['id_guru'])) {
    $id_guru_login = (int)$_SESSION['id_guru'];
    if ($stWK = $conn->prepare("SELECT id_kelas FROM guru WHERE id_guru = ? AND id_kelas IS NOT NULL AND id_kelas > 0")) {
        $stWK->bind_param('i', $id_guru_login);
        if ($stWK->execute()) {
            $resWK = $stWK->get_result();
            while ($rwk = $resWK->fetch_assoc()) {
                $kid = (int)$rwk['id_kelas'];
                if ($kid > 0 && !in_array($kid, $walas_kelas_ids, true)) {
                    $walas_kelas_ids[] = $kid;
                }
            }
        }
        $stWK->close();
    }
}

$selected_tahun    = isset($_GET['tahun_pelajaran']) ? trim($_GET['tahun_pelajaran']) : '';
$selected_semester = isset($_GET['semester']) ? (int)$_GET['semester'] : 1;
$selected_kelas    = isset($_GET['kelas']) ? (int)$_GET['kelas'] : 0;
$selected_id_mapel = isset($_GET['id_mapel']) ? (int)$_GET['id_mapel'] : 0;
$msg               = isset($_GET['msg']) ? $_GET['msg'] : '';
$msg_type          = isset($_GET['msg_type']) && $_GET['msg_type'] === 'danger' ? 'danger' : 'success';

if (!$is_admin_role) {
    if (!empty($walas_kelas_ids)) {
        if ($selected_kelas <= 0 || !in_array($selected_kelas, $walas_kelas_ids, true)) {
            $selected_kelas = $walas_kelas_ids[0];
        }
    } else {
        $selected_kelas = 0;
    }
}

// Proses simpan absensi (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_absensi'])) {
    require __DIR__ . '/api/simpan_absensi.php';
    exit;
}

// Muat seluruh data e-Rapor (dropdown, KPI, leger peringkat, capaian mapel, siswa)
require __DIR__ . '/api/data_loader.php';

$raporCssVer = @filemtime(__DIR__ . '/../../assets/css/rapor-dashboard.css') ?: time();
$raporJsVer  = @filemtime(__DIR__ . '/../../assets/js/rapor-dashboard.js') ?: time();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>e-Rapor - Epoin 2025</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <?php if ($is_walas_view): ?>
    <link href="../../assets/css/style-guru.css?v=<?= filemtime(__DIR__ . '/../../assets/css/style-guru.css') ?>" rel="stylesheet">
    <?php endif; ?>
    <link href="../../assets/css/rapor-dashboard.css?v=<?= $raporCssVer ?>" rel="stylesheet">
</head>
<body class="<?= $is_walas_view ? 'guru-dashboard-page' : '' ?>">
<?php if ($is_walas_view): ?>
    <nav class="navbar-fb d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center flex-grow-1">
            <button class="mobile-menu-btn me-2" id="sidebarToggleButton" type="button" aria-label="Buka menu navigasi" aria-controls="sidebar" aria-expanded="false" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <div class="welcome-text">
                <i class="fas fa-award me-2"></i>
                <?= htmlspecialchars($nama_nav_user) ?>
                <span class="welcome-role ms-2 badge bg-primary">Dashboard E-Rapor</span>
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="../../logout.php" class="nav-icon" title="Logout" aria-label="Keluar"><i class="fas fa-sign-out-alt"></i></a>
        </div>
    </nav>

    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

    <div class="container-fb">
        <div class="sidebar" id="sidebar">
            <?php include __DIR__ . '/../../guru/_sidebar.php'; ?>
        </div>
        <div class="flex-grow-1" style="min-width: 0;">
            <div class="group-card">
<?php else: ?>
    <!-- Navbar Seragam untuk Semua Halaman Rapor (Admin) -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary mb-4">
        <div class="container">
            <a class="navbar-brand" href="index.php">e-Rapor</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link active" href="../admin.php">
                            <i class="bi bi-arrow-left"></i> Kembali ke Dashboard Admin
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container-fluid mt-4">
<?php endif; ?>
        <?php if ($msg !== ''): ?>
        <div class="alert alert-<?= $msg_type ?> alert-dismissible fade show rounded-3 shadow-sm border-0 mb-3" role="alert">
            <i class="bi <?= $msg_type === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?> me-2"></i>
            <?= htmlspecialchars($msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php endif; ?>

        <!-- Hero Header -->
        <div class="rapor-hero mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <div class="small text-white-50 fw-semibold text-uppercase mb-1" style="letter-spacing:0.06em;">
                    <i class="bi bi-mortarboard-fill me-1"></i>Portal Akademik &bull; SMKN 1 Cikampek
                </div>
                <h3 class="fw-bold mb-1">Manajemen e-Rapor Siswa</h3>
                <div class="small text-white-50">Kelola rekap absensi, capaian kompetensi, serta cetak rapor, biodata, cover, PKL, dan leger siswa.</div>
            </div>
        </div>

        <!-- Filter Section -->
        <div class="rapor-card mb-4">
            <div class="p-3 p-md-4">
                <form method="GET" class="row g-3 align-items-end">
                    <div class="col-md-3">
                        <label class="rapor-label d-block">Tahun Pelajaran</label>
                        <select name="tahun_pelajaran" class="form-select rounded-3">
                            <?php if ($list_tahun && $list_tahun->num_rows > 0):
                                $list_tahun->data_seek(0);
                                while ($t = $list_tahun->fetch_assoc()): ?>
                            <option value="<?= htmlspecialchars($t['tahun_ajaran']) ?>" <?= $selected_tahun == $t['tahun_ajaran'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($t['tahun_ajaran']) ?>
                            </option>
                            <?php endwhile; endif; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="rapor-label d-block">Semester</label>
                        <select name="semester" class="form-select rounded-3">
                            <option value="1" <?= $selected_semester == 1 ? 'selected' : '' ?>>Semester 1 (Ganjil)</option>
                            <option value="2" <?= $selected_semester == 2 ? 'selected' : '' ?>>Semester 2 (Genap)</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="rapor-label d-block">Kelas / Rombel</label>
                        <select name="kelas" class="form-select rounded-3">
                            <?php if ($is_admin_role): ?>
                                <option value="0">-- Pilih Kelas --</option>
                            <?php elseif (empty($walas_kelas_ids)): ?>
                                <option value="0">-- Belum Ada Kelas Perwalian --</option>
                            <?php endif; ?>
                            <?php if ($list_kelas && $list_kelas->num_rows > 0):
                                $list_kelas->data_seek(0);
                                while ($k = $list_kelas->fetch_assoc()): ?>
                            <option value="<?= (int) $k['id_kelas'] ?>" <?= $selected_kelas == $k['id_kelas'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($k['nama_kelas']) ?>
                            </option>
                            <?php endwhile; endif; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" name="tampil" value="1" class="btn btn-primary w-100 fw-semibold rounded-3">
                            <i class="bi bi-funnel-fill me-1"></i>Tampilkan
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Hasil: hanya tampil bila tombol Tampil ditekan & kelas dipilih -->
        <?php if ($tampilkan): ?>
        <!-- Ringkasan KPI Kelas -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-lg-3">
                <div class="rapor-kpi">
                    <div class="rapor-kpi-icon" style="background:#eff6ff; color:#1d4ed8;"><i class="bi bi-people-fill"></i></div>
                    <div>
                        <div class="small text-muted">Jumlah Siswa</div>
                        <div class="fw-bold fs-5 lh-sm"><?= count($siswa_list) ?></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="rapor-kpi">
                    <div class="rapor-kpi-icon" style="background:#ecfdf5; color:#059669;"><i class="bi bi-door-open-fill"></i></div>
                    <div>
                        <div class="small text-muted">Kelas Terpilih</div>
                        <div class="fw-bold fs-6 lh-sm"><?= htmlspecialchars($nama_kelas_terpilih) ?></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="rapor-kpi">
                    <div class="rapor-kpi-icon" style="background:#fffbeb; color:#d97706;"><i class="bi bi-book-half"></i></div>
                    <div>
                        <div class="small text-muted">Mapel Terpetakan</div>
                        <div class="fw-bold fs-5 lh-sm"><?= count($mapel_list) ?></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="rapor-kpi">
                    <div class="rapor-kpi-icon" style="background:#f0fdfa; color:#0d9488;"><i class="bi bi-calendar3"></i></div>
                    <div>
                        <div class="small text-muted">Periode Rapor</div>
                        <div class="fw-bold small lh-sm"><?= htmlspecialchars($selected_tahun) ?> &bull; Sem <?= (int)$selected_semester ?></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 no-print">
            <ul class="nav nav-pills gap-2">
                <li class="nav-item">
                    <a class="nav-link rounded-pill px-4 fw-semibold <?= $active_view === 'rapor' ? 'active' : 'bg-white border text-dark' ?>"
                       href="index.php?<?= htmlspecialchars(http_build_query([
                           'tahun_pelajaran' => $selected_tahun,
                           'semester'        => $selected_semester,
                           'kelas'           => $selected_kelas,
                           'tampil'          => 1,
                           'view'            => 'rapor',
                       ])) ?>">
                        <i class="bi bi-list-ul me-1"></i>Daftar Siswa &amp; Cetak Rapor
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link rounded-pill px-4 fw-semibold <?= $active_view === 'peringkat' ? 'active bg-success' : 'bg-white border text-dark' ?>"
                       href="index.php?<?= htmlspecialchars(http_build_query([
                           'tahun_pelajaran' => $selected_tahun,
                           'semester'        => $selected_semester,
                           'kelas'           => $selected_kelas,
                           'tampil'          => 1,
                           'view'            => 'peringkat',
                           'leger_sem'       => $leger_sem_pilihan,
                       ])) ?>">
                        <i class="bi bi-trophy-fill text-warning me-1"></i>Leger &amp; Peringkat Kelas
                        <span class="badge rounded-pill <?= $active_view === 'peringkat' ? 'bg-light text-success' : 'bg-success-subtle text-success' ?> ms-1">Sem <?= (int)$leger_sem_pilihan ?></span>
                    </a>
                </li>
            </ul>
        </div>

        <?php if ($active_view === 'peringkat'): ?>
            <?php include __DIR__ . '/partials/panel_peringkat.php'; ?>
        <?php else: ?>
            <?php include __DIR__ . '/partials/panel_daftar_siswa.php'; ?>
        <?php endif; ?>
        <?php else: ?>
        <div class="rapor-card">
            <div class="rapor-empty">
                <div class="rapor-empty-ico"><i class="bi bi-clipboard2-data"></i></div>
                <h5 class="fw-bold text-dark mb-1">Pilih Kelas untuk Menampilkan Data e-Rapor</h5>
                <p class="small mb-0">Silakan pilih <strong>Tahun Pelajaran</strong>, <strong>Semester</strong>, dan <strong>Kelas</strong> di atas lalu klik <strong>Tampilkan</strong>.</p>
            </div>
        </div>
        <?php endif; ?>

    <?php if ($is_walas_view): ?>
            </div>
        </div>
    </div>
    <?php else: ?>
    </div>
    <?php endif; ?>

    <?php include __DIR__ . '/partials/modal_detail_absen.php'; ?>

    <script>
        window.RAPOR_CONFIG = <?= json_encode([
            'selectedTahun'  => (string)($selected_tahun ?? ''),
            'semesterAktual' => (int)($semester_aktual ?? $selected_semester ?? 1),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/js/rapor-dashboard.js?v=<?= $raporJsVer ?>"></script>
</body>
</html>