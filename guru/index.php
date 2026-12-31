<?php
date_default_timezone_set('Asia/Jakarta');
session_start();
include '../config/koneksi.php';

if (file_exists('../config/app_config.php')) {
    include '../config/app_config.php';
}

if (!isset($_SESSION['level']) || ($_SESSION['level'] != 'guru' && $_SESSION['level'] != 'walas')) {
    header("Location: ../login.php");
    exit;
}

// Tracker user online (shared helper)
$guru_online_count   = 1;
$guru_online_checked = date('H:i:s');
if (file_exists(__DIR__ . '/../includes/online_users.php')) {
    require_once __DIR__ . '/../includes/online_users.php';
    if (function_exists('epoin_touch_online_user')) {
        epoin_touch_online_user($conn);
    }
    if (isset($_GET['ajax_online']) && $_GET['ajax_online'] === '1') {
        header('Content-Type: application/json; charset=utf-8');
        $summary = function_exists('epoin_get_online_summary')
            ? epoin_get_online_summary($conn, 5)
            : ['total' => 1, 'checked' => date('H:i:s')];
        echo json_encode([
            'total'   => (int)($summary['total'] ?? 0),
            'checked' => (string)($summary['checked'] ?? date('H:i:s')),
        ]);
        exit;
    }
    if (function_exists('epoin_get_online_summary')) {
        $online_summary      = epoin_get_online_summary($conn, 5);
        $guru_online_count   = (int)($online_summary['total'] ?? 0);
        $guru_online_checked = (string)($online_summary['checked'] ?? date('H:i:s'));
    }
}

// Endpoint AJAX: Ubah Password Akun Guru/Walas
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['ajax_ganti_password']) && $_GET['ajax_ganti_password'] === '1') {
    header('Content-Type: application/json; charset=utf-8');
    $cur_pass  = (string)($_POST['current_password'] ?? '');
    $new_pass  = (string)($_POST['new_password'] ?? '');
    $conf_pass = (string)($_POST['confirm_password'] ?? '');

    if ($cur_pass === '' || $new_pass === '' || $conf_pass === '') {
        echo json_encode(['status' => 'error', 'message' => 'Semua kolom password wajib diisi.']);
        exit;
    }
    if (strlen($new_pass) < 6) {
        echo json_encode(['status' => 'error', 'message' => 'Password baru minimal 6 karakter.']);
        exit;
    }
    if ($new_pass !== $conf_pass) {
        echo json_encode(['status' => 'error', 'message' => 'Konfirmasi password baru tidak cocok.']);
        exit;
    }
    if ($new_pass === $cur_pass) {
        echo json_encode(['status' => 'error', 'message' => 'Password baru tidak boleh sama dengan password lama.']);
        exit;
    }

    $uid_sess   = (int)($_SESSION['id_user'] ?? 0);
    $uname_sess = trim((string)($_SESSION['username'] ?? ''));
    $user_row   = null;

    if ($uid_sess > 0) {
        if ($stU = $conn->prepare("SELECT id_user, password FROM tb_user WHERE id_user = ? LIMIT 1")) {
            $stU->bind_param('i', $uid_sess);
            if ($stU->execute()) $user_row = $stU->get_result()->fetch_assoc();
            $stU->close();
        }
    } elseif ($uname_sess !== '') {
        if ($stU = $conn->prepare("SELECT id_user, password FROM tb_user WHERE username = ? LIMIT 1")) {
            $stU->bind_param('s', $uname_sess);
            if ($stU->execute()) $user_row = $stU->get_result()->fetch_assoc();
            $stU->close();
        }
    }

    if (!$user_row) {
        echo json_encode(['status' => 'error', 'message' => 'Akun pengguna tidak ditemukan.']);
        exit;
    }
    if (!password_verify($cur_pass, (string)$user_row['password'])) {
        echo json_encode(['status' => 'error', 'message' => 'Password lama yang Anda masukkan salah.']);
        exit;
    }

    $new_hash = password_hash($new_pass, PASSWORD_DEFAULT);
    $target_uid = (int)$user_row['id_user'];
    $stUpd = $conn->prepare("UPDATE tb_user SET password = ? WHERE id_user = ?");
    if (!$stUpd) {
        echo json_encode(['status' => 'error', 'message' => 'Gagal menyiapkan pembaruan password: ' . $conn->error]);
        exit;
    }
    $stUpd->bind_param('si', $new_hash, $target_uid);
    if ($stUpd->execute()) {
        $stUpd->close();
        echo json_encode(['status' => 'success', 'message' => 'Password berhasil diubah! Gunakan password baru pada login berikutnya.']);
    } else {
        $err = $stUpd->error;
        $stUpd->close();
        echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan password baru: ' . $err]);
    }
    exit;
}

// Identitas ringan guru & sinkronisasi role untuk sidebar/hero
$currentPage = basename($_SERVER['SCRIPT_NAME']);
$id_guru = (int)($_SESSION['id_guru'] ?? 0);
if ($id_guru <= 0 && !empty($_SESSION['id_user'])) {
    if ($stUg = @$conn->prepare("SELECT id_guru FROM tb_user WHERE id_user = ? LIMIT 1")) {
        $uidTmp = (int)$_SESSION['id_user'];
        $stUg->bind_param('i', $uidTmp);
        if ($stUg->execute() && ($rug = $stUg->get_result()->fetch_assoc())) {
            $id_guru = (int)($rug['id_guru'] ?? 0);
            if ($id_guru > 0) $_SESSION['id_guru'] = $id_guru;
        }
        $stUg->close();
    }
}

$guru = null;
if ($stmt = $conn->prepare("
    SELECT g.nama_guru, g.nip,
           COALESCE(GROUP_CONCAT(DISTINCT m.nama_mapel ORDER BY m.nama_mapel SEPARATOR ', '), g.mapel) AS mapel,
           g.id_kelas, k.nama_kelas
    FROM guru g
    LEFT JOIN guru_mapel gm ON gm.id_guru = g.id_guru
    LEFT JOIN mapel m ON m.id_mapel = gm.id_mapel
    LEFT JOIN tb_kelas k ON k.id_kelas = g.id_kelas
    WHERE g.id_guru = ?
    GROUP BY g.id_guru, g.nama_guru, g.nip, g.mapel, g.id_kelas, k.nama_kelas
")) {
    $stmt->bind_param('i', $id_guru);
    $stmt->execute();
    $guru = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

// Fallback deteksi kelas perwalian dari tb_walas jika guru.id_kelas kosong
$id_kelas_walas = (int)($guru['id_kelas'] ?? 0);
$nama_kelas_walas = (string)($guru['nama_kelas'] ?? '');
if ($id_kelas_walas <= 0 && $id_guru > 0 && ($chkTw = @$conn->query("SHOW TABLES LIKE 'tb_walas'")) && $chkTw->num_rows > 0) {
    if ($stTw = @$conn->prepare("SELECT w.id_kelas, k.nama_kelas FROM tb_walas w LEFT JOIN tb_kelas k ON k.id_kelas = w.id_kelas WHERE w.id_guru = ? LIMIT 1")) {
        $stTw->bind_param('i', $id_guru);
        if ($stTw->execute() && ($rtw = $stTw->get_result()->fetch_assoc())) {
            $id_kelas_walas = (int)($rtw['id_kelas'] ?? 0);
            $nama_kelas_walas = (string)($rtw['nama_kelas'] ?? '');
        }
        $stTw->close();
    }
}

$roles = ['Guru'];
if ($id_kelas_walas > 0) {
    $_SESSION['level'] = 'walas';
    $roles[] = $nama_kelas_walas !== '' ? 'Walas (' . $nama_kelas_walas . ')' : 'Walas';
} else {
    $_SESSION['level'] = 'guru';
}
$is_walas = ($_SESSION['level'] === 'walas');

if ($stmtKajur = @$conn->prepare("SELECT 1 FROM tb_kajur WHERE id_guru = ? AND status = 'aktif' LIMIT 1")) {
    $stmtKajur->bind_param('i', $id_guru);
    if ($stmtKajur->execute()) {
        $stmtKajur->store_result();
        if ($stmtKajur->num_rows > 0) $roles[] = 'Kajur';
    }
    $stmtKajur->close();
}
$role_string = implode(', ', $roles);

$tahun_pelajaran_aktif = '';
if ($rTa = @$conn->query("SELECT tahun_ajaran FROM tb_tahun_ajaran WHERE is_active = 1 LIMIT 1")) {
    if ($rowTa = $rTa->fetch_assoc()) $tahun_pelajaran_aktif = (string)($rowTa['tahun_ajaran'] ?? '');
}

$bulanIndoHero = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
$tglHeroIndo = date('d') . ' ' . ($bulanIndoHero[(int)date('n')] ?? date('M')) . ' ' . date('Y');
$tanggal = date('d:m:Y');
$currentYear = date('Y');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Guru - E-Poin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/style-guru.css?v=<?= filemtime(__DIR__ . '/../assets/css/style-guru.css') ?>" rel="stylesheet">
    <link href="../assets/css/guru-beranda.css?v=<?= filemtime(__DIR__ . '/../assets/css/guru-beranda.css') ?>" rel="stylesheet">
</head>
<body class="guru-dashboard-page">
    <nav class="navbar-fb pw-navbar d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center flex-grow-1">
            <button class="mobile-menu-btn me-2" id="sidebarToggleButton" type="button" aria-label="Buka menu navigasi" aria-controls="sidebar" aria-expanded="false" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <div class="welcome-text d-flex align-items-center flex-wrap gap-2">
                <i class="fas fa-graduation-cap text-success"></i>
                <span class="fw-bold"><?= htmlspecialchars($guru['nama_guru'] ?? 'Pengguna') ?></span>
                <span class="welcome-role badge rounded-pill" style="background:#065f46; color:#fef3c7; font-size:11.5px;"><?= htmlspecialchars($role_string) ?></span>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span id="guruOnlineBadge" class="nav-online-badge" title="User aktif dalam 5 menit terakhir • Diperbarui <?= htmlspecialchars($guru_online_checked) ?>">
                <span class="nav-online-dot" aria-hidden="true"></span>
                <span id="guruOnlineCount"><?= (int)$guru_online_count ?></span>
                <span class="nav-online-label">Online</span>
            </span>
            <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-3 fw-semibold d-inline-flex align-items-center gap-1" data-bs-toggle="modal" data-bs-target="#modalGantiPasswordGuru" title="Ubah Password Akun">
                <i class="fas fa-key"></i><span class="d-none d-md-inline">Ganti Password</span>
            </button>
            <a href="../logout.php" class="nav-logout-btn" title="Keluar dari akun" aria-label="Keluar" onclick="return confirm('Yakin ingin keluar dari E-Poin?')">
                <span class="nav-logout-icon"><i class="fas fa-sign-out-alt"></i></span>
                <span class="nav-logout-text">Keluar</span>
            </a>
        </div>
    </nav>

    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

    <div class="container-fb">
        <div class="sidebar" id="sidebar">
            <?php include '_sidebar.php'; ?>
        </div>

        <div class="flex-grow-1 d-flex flex-column" style="min-width:0;">
            <?php
                require_once __DIR__ . '/../includes/pengumuman_kegiatan_db.php';
                echo pengumuman_kegiatan_render_banner($conn, (($_SESSION['level'] ?? '') === 'walas' ? 'walas' : 'guru'));
            ?>
            <!-- HERO GAPURA PANCAWALUYA -->
            <section class="pw-hero">
                <div class="pw-hero-inner d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div style="max-width: 680px;">
                        <div class="pw-emblem-bar">
                            <?php if (file_exists(__DIR__ . '/../assets/jabar.png')): ?><img src="../assets/jabar.png" alt="Jawa Barat"><?php endif; ?>
                            <?php if (file_exists(__DIR__ . '/../assets/logo.png')): ?><img src="../assets/logo.png" alt="SMKN 1 Cikampek"><?php endif; ?>
                            <span>Gapura Pancawaluya &bull; Disdik Jawa Barat</span>
                        </div>
                        <div class="pw-hero-title">
                            Wilujeng Sumping, <?= htmlspecialchars($guru['nama_guru'] ?? 'Bapak/Ibu Guru') ?>
                        </div>
                        <div class="pw-hero-meta">
                            <?php if (!empty($guru['mapel'])): ?>
                                <span><i class="fas fa-book-open text-warning me-1"></i><?= htmlspecialchars($guru['mapel']) ?></span>
                            <?php endif; ?>
                            <?php if (!empty($guru['nip'])): ?>
                                <span><i class="fas fa-id-badge text-warning me-1"></i>NIP. <?= htmlspecialchars($guru['nip']) ?></span>
                            <?php endif; ?>
                            <span><i class="fas fa-calendar-alt text-warning me-1"></i><?= htmlspecialchars($tglHeroIndo) ?></span>
                            <?php if ($tahun_pelajaran_aktif !== ''): ?>
                                <span class="badge bg-warning text-dark rounded-pill px-2">TP <?= htmlspecialchars($tahun_pelajaran_aktif) ?></span>
                            <?php endif; ?>
                            <span id="heroGuruFavWrap"></span>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap gap-2">
                        <a href="input_nilai_mapel.php" class="btn btn-warning text-dark pw-hero-btn"><i class="fas fa-calculator me-1"></i> Input Nilai Mapel</a>
                        <a href="evaluasi/index.php" class="btn btn-light text-success pw-hero-btn"><i class="fas fa-clipboard-check me-1"></i> Evaluasi (Quiz)</a>
                        <?php if ($is_walas): ?>
                            <a href="ews_walas.php" class="btn btn-outline-warning text-white pw-hero-btn"><i class="fas fa-microchip me-1"></i> Deteksi Presensi (EWS)</a>
                            <a href="input_nilai_walas.php" class="btn btn-outline-light pw-hero-btn"><i class="fas fa-award me-1"></i> Rapor Walas</a>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <!-- 5 PILAR PANCAWALUYA -->
            <div class="pw-pillars">
                <div class="pw-pillar"><span class="pw-pillar-ico" style="background:#ecfdf5;color:#059669;"><i class="fas fa-heartbeat"></i></span><div><div class="pw-pillar-name">Cageur</div><div class="pw-pillar-sub">Sehat Jasmani &amp; Rohani</div></div></div>
                <div class="pw-pillar"><span class="pw-pillar-ico" style="background:#eff6ff;color:#2563eb;"><i class="fas fa-hands-helping"></i></span><div><div class="pw-pillar-name">Bageur</div><div class="pw-pillar-sub">Berakhlak &amp; Santun</div></div></div>
                <div class="pw-pillar"><span class="pw-pillar-ico" style="background:#fffbeb;color:#d97706;"><i class="fas fa-balance-scale"></i></span><div><div class="pw-pillar-name">Bener</div><div class="pw-pillar-sub">Jujur &amp; Berintegritas</div></div></div>
                <div class="pw-pillar"><span class="pw-pillar-ico" style="background:#f0fdfa;color:#0d9488;"><i class="fas fa-lightbulb"></i></span><div><div class="pw-pillar-name">Pinter</div><div class="pw-pillar-sub">Cerdas &amp; Kompeten</div></div></div>
                <div class="pw-pillar"><span class="pw-pillar-ico" style="background:#fff7ed;color:#ea580c;"><i class="fas fa-bolt"></i></span><div><div class="pw-pillar-name">Singer</div><div class="pw-pillar-sub">Cekatan &amp; Kreatif</div></div></div>
            </div>

            <!-- 4 KPI CARDS (SPA Hydrated) -->
            <div class="row g-3 mb-4">
                <div class="col-6 col-xl-3">
                    <div class="pw-kpi" style="border-top: 3px solid #059669;">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div>
                                <div class="small text-muted fw-semibold">Kehadiran Hari Ini</div>
                                <div class="fs-3 fw-bold text-success" id="kpiHadirPct"><span class="pw-skel" style="width:68px;height:28px;"></span></div>
                                <div class="small text-muted" id="kpiHadirSub">Memuat...</div>
                            </div>
                            <span class="pw-kpi-ico" style="background:#ecfdf5;color:#059669;"><i class="fas fa-user-check"></i></span>
                        </div>
                        <div class="progress mt-2" style="height:5px;"><div class="progress-bar bg-success" id="kpiHadirBar" style="width:0%"></div></div>
                    </div>
                </div>
                <div class="col-6 col-xl-3">
                    <div class="pw-kpi" style="border-top: 3px solid #d97706;">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div>
                                <div class="small text-muted fw-semibold">Belum Absen</div>
                                <div class="fs-3 fw-bold text-warning" id="kpiPendingAttend"><span class="pw-skel" style="width:56px;height:28px;"></span></div>
                                <div class="small text-muted" id="kpiAlfaSub">Memuat...</div>
                            </div>
                            <span class="pw-kpi-ico" style="background:#fffbeb;color:#d97706;"><i class="fas fa-clock"></i></span>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-xl-3">
                    <div class="pw-kpi" style="border-top: 3px solid #0d9488;">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div>
                                <div class="small text-muted fw-semibold">Poin Sikap (7 Hari)</div>
                                <div class="fs-3 fw-bold" style="color:#0f766e;" id="kpiTotalPoin"><span class="pw-skel" style="width:56px;height:28px;"></span></div>
                                <div class="small text-muted" id="kpiAvgPoinSub">Memuat...</div>
                            </div>
                            <span class="pw-kpi-ico" style="background:#f0fdfa;color:#0d9488;"><i class="fas fa-shield-alt"></i></span>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-xl-3">
                    <div class="pw-kpi" style="border-top: 3px solid #2563eb;">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div>
                                <div class="small text-muted fw-semibold">Self-Assessment PBM</div>
                                <div class="fs-3 fw-bold text-primary" id="kpiSelfObs"><span class="pw-skel" style="width:42px;height:28px;"></span></div>
                                <div class="small text-muted" id="kpiSelfObsSub">Memuat...</div>
                            </div>
                            <span class="pw-kpi-ico" style="background:#eff6ff;color:#2563eb;"><i class="fas fa-clipboard-list"></i></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- FOTO KONDISI KELAS + PINTASAN & WARTA SEKOLAH -->
            <div class="row g-3">
                <div class="col-lg-8">
                    <div class="pw-card h-100">
                        <div class="pw-card-head">
                            <div>
                                <h5 class="pw-card-title"><i class="fas fa-camera-retro text-success me-2"></i>Foto Kondisi Kelas</h5>
                                <div class="small text-muted">Dokumentasi kebersihan &amp; kesiapan belajar (Cageur &bull; <?= htmlspecialchars($tanggal) ?>)</div>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge bg-success-subtle text-success rounded-pill px-3" id="fotoKelasCountBadge">...</span>
                                <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-2 py-0" id="btnRefreshBeranda" onclick="loadBerandaData()" title="Muat ulang data beranda"><i class="fas fa-sync-alt"></i></button>
                            </div>
                        </div>
                        <div class="p-3" id="fotoKelasBody">
                            <div class="pw-skel w-100 rounded-4" style="height:310px;"></div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-4 d-flex flex-column gap-3">
                    <div class="pw-card">
                        <div class="pw-card-head"><h5 class="pw-card-title"><i class="fas fa-compass text-warning me-2"></i>Akses Cepat Guru</h5></div>
                        <div class="p-3">
                            <div class="pw-quick-grid">
                                <a href="absen_harian_guru.php" class="pw-quick-item"><i class="fas fa-user-check" style="background:#ecfdf5;color:#059669;"></i><span>Absen Harian</span></a>
                                <a href="banksoal/index.php" class="pw-quick-item"><i class="fas fa-layer-group" style="background:#eff6ff;color:#2563eb;"></i><span>Bank Soal</span></a>
                                <a href="catatan_guru.php" class="pw-quick-item"><i class="fas fa-sticky-note" style="background:#fffbeb;color:#d97706;"></i><span>Catatan Sikap</span></a>
                                <a href="mapel_kelas_diampu.php" class="pw-quick-item"><i class="fas fa-chalkboard-teacher" style="background:#f0fdfa;color:#0d9488;"></i><span>Kelas Diampu</span></a>
                            </div>
                        </div>
                    </div>

                    <div class="pw-card flex-grow-1">
                        <div class="pw-card-head">
                            <h5 class="pw-card-title"><i class="fas fa-bullhorn text-success me-2"></i>Warta Sekolah</h5>
                            <span class="badge bg-light text-muted border rounded-pill" id="wartaCountBadge">0</span>
                        </div>
                        <div class="p-3" id="wartaSekolahBody">
                            <div class="pw-skel w-100 mb-2" style="height:44px;"></div>
                            <div class="pw-skel w-100" style="height:44px;"></div>
                        </div>
                    </div>
                </div>
            </div>

            <?php if ($is_walas): ?>
            <!-- DETEKSI PRESENSI & POIN SISWA (EWS / ML) KHUSUS WALI KELAS -->
            <div class="row mt-4" id="walasEwsSection">
                <div class="col-12">
                    <div class="pw-card" style="border-top: 3px solid #dc2626;">
                        <div class="pw-card-head" style="background: linear-gradient(135deg, #f0fdf9 0%, #ffffff 60%, #fffbeb 100%);">
                            <div>
                                <h5 class="pw-card-title mb-0">
                                    <i class="fas fa-microchip text-danger me-2"></i>Deteksi Presensi &amp; Poin Siswa (EWS / ML) &mdash; Kelas <?= htmlspecialchars($nama_kelas_walas) ?>
                                </h5>
                                <div class="small text-muted">
                                    Metode: <strong>Hybrid Logistic Risk Scoring + Statistical Anomaly Detection (Z-Score &amp; Time-Series Trend)</strong>
                                </div>
                            </div>
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <span class="badge bg-white text-dark border rounded-pill px-2 py-1 small" id="walasEwsUpdated">Memuat...</span>
                                <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-3" onclick="loadWalasEws()">
                                    <i class="fas fa-sync-alt me-1"></i>Analisis Ulang
                                </button>
                                <a href="ews_walas.php" class="btn btn-sm btn-success rounded-pill px-3 fw-semibold">
                                    <i class="fas fa-expand-alt me-1"></i>Halaman Penuh
                                </a>
                            </div>
                        </div>
                        <div class="p-3">
                            <div class="row g-2 mb-3">
                                <div class="col-6 col-md-3">
                                    <div class="border rounded-3 p-2 bg-danger-subtle text-danger text-center">
                                        <div class="small fw-semibold">Risiko Tinggi (&ge;70%)</div>
                                        <div class="fs-4 fw-bold" id="wEwsTinggi">-</div>
                                    </div>
                                </div>
                                <div class="col-6 col-md-3">
                                    <div class="border rounded-3 p-2 bg-warning-subtle text-warning-emphasis text-center">
                                        <div class="small fw-semibold">Waspada (40&ndash;69%)</div>
                                        <div class="fs-4 fw-bold" id="wEwsSedang">-</div>
                                    </div>
                                </div>
                                <div class="col-6 col-md-3">
                                    <div class="border rounded-3 p-2 bg-info-subtle text-info-emphasis text-center">
                                        <div class="small fw-semibold">Anomali (Z &ge; +1.5&sigma;)</div>
                                        <div class="fs-4 fw-bold" id="wEwsAnomali">-</div>
                                    </div>
                                </div>
                                <div class="col-6 col-md-3">
                                    <div class="border rounded-3 p-2 bg-success-subtle text-success text-center">
                                        <div class="small fw-semibold">Total Siswa Kelas</div>
                                        <div class="fs-4 fw-bold" id="wEwsTotal">-</div>
                                        <div style="font-size:0.7rem;" id="wEwsRadarSub">Memuat...</div>
                                    </div>
                                </div>
                            </div>

                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2 p-2 bg-light border rounded-3">
                                <div class="d-flex flex-wrap gap-2 flex-grow-1">
                                    <select id="wEwsFilterLevel" class="form-select form-select-sm" style="width:auto;">
                                        <option value="">Semua Risiko</option>
                                        <option value="tinggi">Risiko Tinggi (&ge;70%)</option>
                                        <option value="sedang">Waspada (40&ndash;69%)</option>
                                        <option value="rendah">Pantau Ringan (20&ndash;39%)</option>
                                    </select>
                                    <select id="wEwsFilterFokus" class="form-select form-select-sm" style="width:auto;">
                                        <option value="">Semua Fokus</option>
                                        <option value="kehadiran">Kehadiran</option>
                                        <option value="poin">Poin Pelanggaran</option>
                                        <option value="kombinasi">Kombinasi</option>
                                    </select>
                                    <input type="search" id="wEwsSearch" class="form-control form-control-sm" style="max-width:220px;" placeholder="Cari siswa / alasan...">
                                </div>
                                <div class="d-flex align-items-center gap-2">
                                    <select id="wEwsPerPage" class="form-select form-select-sm rounded-pill" style="width:auto;">
                                        <option value="10" selected>10 / hal</option>
                                        <option value="20">20 / hal</option>
                                        <option value="0">Semua</option>
                                    </select>
                                    <span class="badge bg-white text-dark border rounded-pill px-2 py-1" id="wEwsVisibleCount">0 siswa</span>
                                </div>
                            </div>

                            <div class="table-responsive border rounded-3">
                                <table class="table table-sm table-hover align-middle mb-0">
                                    <thead class="table-light small text-uppercase">
                                        <tr>
                                            <th style="width:130px;">Skor Risiko ML</th>
                                            <th>Siswa</th>
                                            <th>Indikator Poin &amp; Hadir</th>
                                            <th>Faktor Penyebab (Explainable ML) &amp; Rekomendasi</th>
                                            <th class="text-center">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody id="wEwsTbody">
                                        <tr><td colspan="5" class="text-center text-muted py-4"><div class="spinner-border spinner-border-sm text-success me-2"></div>Menjalankan analisis EWS kelas <?= htmlspecialchars($nama_kelas_walas) ?>...</td></tr>
                                    </tbody>
                                </table>
                            </div>
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2 d-none" id="wEwsPaginationBar">
                                <div class="small text-muted" id="wEwsPageInfo"></div>
                                <div class="d-flex align-items-center gap-1 flex-wrap" id="wEwsPageBtns"></div>
                            </div>
                            <div class="small text-muted mt-2" id="walasEwsBaseline"></div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- DAFTAR GURU ASESI (MUNCUL OTOMATIS JIKA GURU ADALAH ASESOR PBM) -->
            <div class="row mt-4 d-none" id="asesiObsSection">
                <div class="col-12">
                    <div class="pw-card" style="border-top: 3px solid #d97706;">
                        <div class="pw-card-head">
                            <div>
                                <h5 class="pw-card-title"><i class="fas fa-user-tie text-warning me-2"></i>Daftar Guru Asesi (Tugas Asesor Observasi PBM)</h5>
                                <div class="small text-muted">Anda ditugaskan sebagai <strong>Asesor (Supervisor)</strong> untuk melakukan observasi pembelajaran kepada <span id="asesiCountText">0</span> guru berikut.</div>
                            </div>
                            <span class="badge bg-warning text-dark rounded-pill px-3 py-2 fw-bold" id="asesiCountBadge">0 Guru Asesi</span>
                        </div>
                        <div class="p-3">
                            <div class="table-responsive">
                                <table class="table table-sm table-hover align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th style="width:45px;">No</th>
                                            <th>Nama Guru Asesi &amp; NIP</th>
                                            <th>Mata Pelajaran</th>
                                            <th class="text-center">Self-Assessment Asesi</th>
                                            <th class="text-center">Observasi Asesor</th>
                                            <th class="text-end">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody id="asesiTableBody"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SELF-ASSESSMENT OBSERVASI PBM -->
            <div class="row mt-4">
                <div class="col-12">
                    <div class="pw-card" style="border-top: 3px solid #065f46;">
                        <div class="pw-card-head">
                            <div>
                                <h5 class="pw-card-title"><i class="fas fa-clipboard-check text-success me-2"></i>Self-Assessment Observasi Pembelajaran (PBM &amp; Pancawaluya)</h5>
                                <div class="small text-muted">Penilaian diri Perencanaan, Proses, Penilaian, Pembelajaran Mendalam &amp; nilai-nilai Pancawaluya sebelum observasi supervisor.</div>
                            </div>
                            <a href="self_observasi.php" class="btn btn-success btn-sm rounded-pill px-3 fw-semibold"><i class="fas fa-plus-circle me-1"></i>Isi Form Self-Assessment</a>
                        </div>
                        <div class="p-3" id="selfObsBody">
                            <div class="pw-skel w-100" style="height:48px;"></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Modal Fullscreen Foto -->
            <div id="modalFotoFull" class="modal" tabindex="-1" style="display:none; position:fixed; z-index:1050; inset:0; background:rgba(0,0,0,0.8); justify-content:center; align-items:center;">
                <span id="modalClose" style="position:absolute; top:10px; right:15px; font-size:28px; color:#fff; cursor:pointer;">&times;</span>
                <div style="position:relative; max-width:90%; max-height:90%;">
                    <img id="modalImg" src="" style="width:100%; height:auto; border-radius:6px; display:block; margin:0 auto;" alt="Preview Foto">
                    <div id="modalCaption" style="color:#fff; text-align:center; margin-top:6px; font-size:14px;"></div>
                </div>
            </div>

            <footer class="text-center pw-footer">
                <i class="fas fa-landmark text-success me-1"></i>
                <strong>SMK Negeri 1 Cikampek</strong> &bull; Gapura Pancawaluya Jawa Barat (<em>Cageur &bull; Bageur &bull; Bener &bull; Pinter &bull; Singer</em>) &copy; <?= $currentYear ?>
            </footer>
        </div>
    </div>

    <!-- Modal Ubah Password Akun Guru -->
    <div class="modal fade" id="modalGantiPasswordGuru" tabindex="-1" aria-labelledby="modalGantiPasswordGuruLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
                <div class="modal-header text-white" style="background: linear-gradient(125deg, #043326, #065f46);">
                    <h5 class="modal-title fw-bold" id="modalGantiPasswordGuruLabel"><i class="fas fa-key me-2 text-warning"></i>Ubah Password Akun</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <form id="formGantiPasswordGuru">
                    <div class="modal-body p-4">
                        <div id="gantiPassAlert" class="alert d-none rounded-3 small mb-3"></div>
                        <div class="mb-3">
                            <label for="gp_current_password" class="form-label small fw-bold">Password Lama <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="password" class="form-control" id="gp_current_password" name="current_password" autocomplete="current-password" required>
                                <button class="btn btn-outline-secondary" type="button" onclick="togglePassField('gp_current_password', this)" aria-label="Tampilkan password"><i class="fas fa-eye"></i></button>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="gp_new_password" class="form-label small fw-bold">Password Baru <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="password" class="form-control" id="gp_new_password" name="new_password" minlength="6" autocomplete="new-password" placeholder="Minimal 6 karakter" required>
                                <button class="btn btn-outline-secondary" type="button" onclick="togglePassField('gp_new_password', this)" aria-label="Tampilkan password"><i class="fas fa-eye"></i></button>
                            </div>
                        </div>
                        <div class="mb-2">
                            <label for="gp_confirm_password" class="form-label small fw-bold">Konfirmasi Password Baru <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="password" class="form-control" id="gp_confirm_password" name="confirm_password" minlength="6" autocomplete="new-password" placeholder="Ketik ulang password baru" required>
                                <button class="btn btn-outline-secondary" type="button" onclick="togglePassField('gp_confirm_password', this)" aria-label="Tampilkan password"><i class="fas fa-eye"></i></button>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-outline-secondary rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-success rounded-pill px-4 fw-semibold" id="btnSimpanGantiPass"><i class="fas fa-save me-1"></i>Simpan Password</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/guru-beranda.js?v=<?= filemtime(__DIR__ . '/../assets/js/guru-beranda.js') ?>"></script>
    <?php if ($is_walas): ?>
    <script src="../assets/js/walas-ews.js?v=<?= @filemtime(__DIR__ . '/../assets/js/walas-ews.js') ?: time() ?>"></script>
    <?php endif; ?>
</body>
</html>
