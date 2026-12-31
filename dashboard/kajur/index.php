<?php
/**
 * Dashboard Kepala Program Keahlian (Kajur) — SPA Modular Shell
 * Seluruh modul data dimuat secara dinamis via ajax_kajur.php tanpa reload halaman.
 */
require_once __DIR__ . '/api/_init.php';

$ctx = kajur_bootstrap_context($conn, false);

$nama_user      = $ctx['nama_user'];
$is_admin_kajur = $ctx['is_admin_kajur'];
$jurusan_list   = $ctx['jurusan_list'];
$id_jurusan     = (int)$ctx['id_jurusan'];
$nama_jurusan   = $ctx['nama_jurusan'];
$tgl_mulai      = $ctx['tgl_mulai'];
$tgl_selesai    = $ctx['tgl_selesai'];
$abs_range      = $ctx['abs_range'];
$back_url       = $ctx['back_url'];
$back_label     = $ctx['back_label'];

$cssVer = @filemtime(__DIR__ . '/../../assets/css/kajur-dashboard.css') ?: time();
$jsVer  = @filemtime(__DIR__ . '/../../assets/js/kajur-dashboard.js') ?: time();

if (isset($conn)) {
    $conn->close();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Kajur - <?= htmlspecialchars($nama_jurusan ?: 'Portal Kajur') ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../../assets/css/kajur-dashboard.css?v=<?= $cssVer ?>">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
</head>
<body>
<div class="pw-ribbon"></div>
<div class="kj-sb-overlay" id="kjSbOverlay" onclick="toggleKjSidebar(false)"></div>

<div class="kj-layout">
    <!-- SIDEBAR DINAMIS KAJUR -->
    <aside class="kj-sidebar" id="kjSidebar">
        <div class="kj-sb-brand">
            <div class="kj-sb-brand-left">
                <span class="kj-sb-logos">
                    <img src="../../assets/jabar.png" alt="Jabar" onerror="this.style.display='none'">
                    <img src="../../assets/logo.png" alt="SMK" onerror="this.style.display='none'">
                </span>
                <div class="lh-sm text-truncate">
                    <div class="fw-bold text-white" style="font-size:0.95rem;">Portal Kajur</div>
                    <small style="font-size:0.65rem; color:#fde68a; letter-spacing:0.06em; font-weight:700;">GAPURA PANCAWALUYA</small>
                </div>
            </div>
            <button type="button" class="kj-sb-collapse-btn d-none d-lg-inline-flex" onclick="toggleKjDesktopSidebar()" title="Kecilkan / Perbesar Sidebar">
                <i class="bi bi-layout-sidebar-inset"></i>
            </button>
        </div>

        <nav class="kj-sb-body" aria-label="Navigasi Portal Kajur">
            <div class="kj-sb-section-label">Ringkasan</div>
            <a class="kj-sb-link active" href="#beranda-top" data-modul="beranda" data-title="Ringkasan Program Keahlian" title="Beranda / Ringkasan">
                <i class="bi bi-house-door-fill"></i><span>Beranda</span>
            </a>
            <a class="kj-sb-link" href="#nilai-terbaik" data-modul="nilai-terbaik" data-title="Nilai Rata-Rata &amp; Siswa Terbaik" title="Nilai Terbaik">
                <i class="bi bi-trophy-fill"></i><span>Nilai Terbaik</span>
            </a>

            <div class="kj-sb-section-label">Monitoring &amp; Akademik</div>
            <a class="kj-sb-link" href="#kiriman-absen" data-modul="kiriman-absen" data-title="Ketertiban Kiriman Absensi Kelas" title="Kiriman Absen Kelas">
                <i class="bi bi-calendar2-check-fill"></i><span>Kiriman Absen</span>
            </a>
            <a class="kj-sb-link" href="#rekap" data-modul="rekap" data-title="Rekap Kehadiran Siswa" title="Kehadiran Siswa">
                <i class="bi bi-bar-chart-line-fill"></i><span>Kehadiran Siswa</span>
            </a>
            <a class="kj-sb-link" href="#kehadiran-guru" data-modul="kehadiran-guru" data-title="Rekap Kehadiran Guru" title="Kehadiran Guru">
                <i class="bi bi-person-workspace"></i><span>Kehadiran Guru</span>
            </a>
            <a class="kj-sb-link" href="#peringatan-dini" data-modul="peringatan-dini" data-title="Peringatan Dini Siswa" title="Peringatan Dini">
                <i class="bi bi-exclamation-triangle-fill"></i><span>Peringatan Dini</span>
                <span class="kj-sb-badge d-none" id="kjBadgeAlert" style="background:rgba(239,68,68,0.85);">0</span>
            </a>
            <a class="kj-sb-link" href="#progres-nilai" data-modul="progres-nilai" data-title="Progres Keterisian Nilai" title="Progres Nilai">
                <i class="bi bi-speedometer2"></i><span>Progres Nilai</span>
                <span class="kj-sb-badge d-none" id="kjBadgeProgres" style="background:rgba(245,158,11,0.9); color:#04332a;">0</span>
            </a>

            <div class="kj-sb-section-label">PKL &amp; Evaluasi</div>
            <a class="kj-sb-link" href="#sebaran-dudi" data-modul="sebaran-dudi" data-title="Sebaran DUDI &amp; Pembimbing PKL" title="DUDI &amp; PKL">
                <i class="bi bi-building-fill"></i><span>Sebaran DUDI</span>
                <span class="kj-sb-badge" id="kjBadgeDudi">-</span>
            </a>
            <a class="kj-sb-link" href="#nilai-pkl" data-modul="nilai-pkl" data-title="Input &amp; Cetak Nilai PKL" title="Input Nilai PKL">
                <i class="bi bi-briefcase-fill"></i><span>Input Nilai PKL</span>
                <span class="kj-sb-badge" id="kjBadgePkl">-</span>
            </a>
            <a class="kj-sb-link" id="kjLinkUkk" href="uji_kompetensi.php?pilih_jurusan=<?= $id_jurusan ?>" title="Uji Kompetensi (Format LSP)" style="color:#a7f3d0;">
                <i class="bi bi-patch-check-fill"></i><span>Uji Kompetensi (LSP)</span>
            </a>
            <a class="kj-sb-link" id="kjLinkEvaluasi" href="monitoring_evaluasi.php?id_jurusan=<?= $id_jurusan ?>" title="Monitoring Evaluasi" style="color:#fde68a;">
                <i class="bi bi-broadcast"></i><span>Monitoring Evaluasi</span>
            </a>
        </nav>

        <div class="kj-sb-footer">
            <a href="<?= htmlspecialchars($back_url) ?>" class="kj-sb-link" style="background:rgba(255,255,255,0.08);" title="<?= htmlspecialchars($back_label) ?>">
                <i class="bi bi-arrow-left-circle"></i><span><?= htmlspecialchars($back_label) ?></span>
            </a>
            <a href="../../logout.php" class="kj-sb-link" style="background:rgba(220,38,38,0.28); color:#fecaca;" onclick="return confirm('Yakin ingin keluar?')" title="Keluar">
                <i class="bi bi-box-arrow-right"></i><span>Keluar</span>
            </a>
        </div>
    </aside>

    <!-- MAIN CONTENT -->
    <div class="kj-main">
        <header class="kj-topbar">
            <div class="d-flex align-items-center gap-2 min-w-0">
                <button type="button" class="btn btn-sm btn-outline-success" id="btnToggleKjSidebar" onclick="handleKjSidebarToggle()" title="Buka / Tutup Sidebar">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <div class="min-w-0">
                    <div class="fw-bold text-dark text-truncate" id="kjActiveTitle" style="font-size:0.96rem;">Ringkasan Program Keahlian</div>
                    <div class="small text-muted text-truncate" style="font-size:0.75rem;">
                        <span id="kjTopbarJurusan"><?= htmlspecialchars($nama_jurusan ?: 'Semua Jurusan') ?></span> &bull; <?= date('d M Y') ?>
                    </div>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2">
                <button type="button" id="btnKjRefresh" class="btn btn-sm btn-outline-secondary rounded-pill px-3" title="Muat ulang data modul aktif">
                    <i class="bi bi-arrow-clockwise me-1"></i><span class="d-none d-md-inline">Refresh</span>
                </button>
                <span class="badge bg-success-subtle text-success rounded-pill px-3 py-2 d-none d-sm-inline-block">
                    <i class="bi bi-person-circle me-1"></i><?= htmlspecialchars($nama_user) ?>
                </span>
            </div>
        </header>

        <div class="kj-wide-wrap" id="beranda-top">
            <!-- Hero Banner + Pilih Jurusan -->
            <div class="kj-hero">
                <div class="row g-3 align-items-center">
                    <div class="col-lg-7">
                        <div class="pw-emblem-bar">
                            <?php if (file_exists(__DIR__ . '/../../assets/jabar.png')): ?>
                                <img src="../../assets/jabar.png" alt="Jawa Barat">
                            <?php endif; ?>
                            <?php if (file_exists(__DIR__ . '/../../assets/logo.png')): ?>
                                <img src="../../assets/logo.png" alt="SMKN 1 Cikampek">
                            <?php endif; ?>
                            <span>Gapura Pancawaluya &bull; Kepala Program Keahlian</span>
                        </div>
                        <h3 class="fw-bold mb-1">Wilujeng Sumping, <?= htmlspecialchars($nama_user) ?></h3>
                        <p class="mb-0 small opacity-75">
                            Program Keahlian: <strong class="text-warning" id="kjHeroJurusan"><?= htmlspecialchars($nama_jurusan ?: '-') ?></strong> &bull; <?= date('d M Y') ?>
                        </p>
                    </div>
                    <?php if (count($jurusan_list) > 1): ?>
                    <div class="col-lg-5">
                        <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-lg-end gap-2">
                            <label for="pilih_jurusan" class="small fw-semibold text-white-50 text-nowrap mb-0">Pilih Jurusan:</label>
                            <select name="pilih_jurusan" id="pilih_jurusan" class="form-select form-select-sm bg-white text-dark fw-semibold rounded-3" style="max-width: 280px;">
                                <?php foreach ($jurusan_list as $j): ?>
                                <option value="<?= (int)$j['id_jurusan'] ?>" <?= (int)$j['id_jurusan'] === $id_jurusan ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($j['nama_jurusan']) ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <?php elseif ($id_jurusan > 0): ?>
                    <div class="col-lg-5 text-lg-end">
                        <span class="badge bg-warning text-dark fs-6 px-3 py-2 rounded-pill">
                            <i class="bi bi-shield-check me-1"></i><span id="kjSingleJurusanBadge"><?= htmlspecialchars($nama_jurusan) ?></span>
                        </span>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($id_jurusan === 0 && !$is_admin_kajur): ?>
            <div class="alert alert-warning rounded-4 border-0 shadow-sm mb-4">
                <i class="bi bi-exclamation-triangle-fill me-2"></i>
                Jurusan untuk akun Kajur Anda belum terhubung. Hubungi Admin untuk memastikan mata pelajaran jurusan atau data jurusan Kajur Anda sudah diatur.
            </div>
            <?php endif; ?>

            <!-- Kontainer Dinamis SPA Modular -->
            <div id="kjSpaStage" aria-live="polite">
                <div class="kj-spa-loading">
                    <div class="spinner-border text-success mb-3" role="status"></div>
                    <div class="fw-semibold text-dark">Menyiapkan Portal Kajur...</div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
window.KAJUR_SPA_CONFIG = <?= json_encode([
    'idJurusan'   => $id_jurusan,
    'namaJurusan' => $nama_jurusan,
    'tglMulai'    => $tgl_mulai,
    'tglSelesai'  => $tgl_selesai,
    'absRange'    => $abs_range,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="../../assets/js/kajur-dashboard.js?v=<?= $jsVer ?>"></script>
</body>
</html>
