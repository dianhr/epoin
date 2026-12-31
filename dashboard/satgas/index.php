<?php
/**
 * Portal Satgas Kedisiplinan Sekolah — SPA Modular Shell (Gapura Pancawaluya Theme)
 */
require_once __DIR__ . '/api/bootstrap.php';
require_once __DIR__ . '/../../includes/pengumuman_kegiatan_db.php';

// Muat data selektif: hanya shell + 1 tab aktif
$sg_load_tabs = ['shell', $active_tab];
require __DIR__ . '/api/data_loader.php';

$tab_titles = [
    'catat'   => 'Catat Pelanggaran Siswa',
    'riwayat' => 'Riwayat Pencatatan Satgas',
    'anggota' => 'Kelola Anggota Satgas',
];

$cssVer = @filemtime(__DIR__ . '/../../assets/css/satgas-spa.css') ?: time();
$jsVer  = @filemtime(__DIR__ . '/../../assets/js/satgas-spa.js') ?: time();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Satgas Kedisiplinan &bull; Gapura Pancawaluya &mdash; SMKN 1 Cikampek</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../../assets/css/satgas-spa.css?v=<?= $cssVer ?>" rel="stylesheet">
</head>
<body class="sg-body">
<div class="pw-ribbon"></div>
<div id="sgBackdrop" class="sg-backdrop"></div>

<div class="sg-shell">
    <!-- SIDEBAR SATGAS (SERAGAM GAPURA PANCAWALUYA) -->
    <aside id="sgSidebar" class="sg-sidebar">
        <div class="sg-sb-brand">
            <div class="sg-sb-brand-left">
                <span class="sg-sb-logos">
                    <img src="../../assets/jabar.png" alt="Jabar" onerror="this.style.display='none'">
                    <img src="../../assets/logo.png" alt="SMK" onerror="this.style.display='none'">
                </span>
                <div class="lh-sm sg-sb-brand-text">
                    <div class="fw-bold text-white" style="font-size:0.95rem;">Satgas Sekolah</div>
                    <small style="font-size:0.65rem; color:#fde68a; letter-spacing:0.06em; font-weight:700;">GAPURA PANCAWALUYA</small>
                </div>
            </div>
            <button type="button" id="sgBtnCollapse" class="sg-sb-collapse-btn d-none d-lg-inline-flex" title="Kecilkan Sidebar">
                <i class="bi bi-layout-sidebar-inset"></i>
            </button>
        </div>

        <nav class="sg-nav">
            <div class="sg-nav-label">Menu Satgas</div>
            <button type="button" class="sg-nav-link <?= $active_tab === 'catat' ? 'active' : '' ?>" data-tab="catat" title="Catat Pelanggaran">
                <i class="bi bi-journal-plus"></i><span class="nav-txt">Catat Pelanggaran</span>
            </button>
            <button type="button" class="sg-nav-link <?= $active_tab === 'riwayat' ? 'active' : '' ?>" data-tab="riwayat" title="Riwayat Pencatatan">
                <i class="bi bi-clipboard2-check"></i><span class="nav-txt">Riwayat Laporan</span>
                <span id="sgBadgeMenunggu" class="sb-badge <?= $kpi_menunggu <= 0 ? 'd-none' : '' ?>" style="background:#ef4444;" title="Menunggu verifikasi">
                    <?= (int)$kpi_menunggu ?>
                </span>
            </button>
            <?php if ($is_manager): ?>
            <button type="button" class="sg-nav-link <?= $active_tab === 'anggota' ? 'active' : '' ?>" data-tab="anggota" title="Kelola Anggota Satgas">
                <i class="bi bi-people-fill"></i><span class="nav-txt">Kelola Anggota</span>
                <span id="sgBadgeAnggota" class="sb-badge"><?= (int)$kpi_anggota_aktif ?></span>
            </button>
            <?php endif; ?>
        </nav>

        <div class="sg-sidebar-footer">
            <a href="<?= sg_h($back_url) ?>" class="sg-nav-link" style="background:rgba(255,255,255,0.08);" title="Kembali ke Dashboard">
                <i class="bi bi-arrow-left-circle-fill"></i><span class="nav-txt">Kembali</span>
            </a>
            <?php if ($has_multi_roles): ?>
                <a href="../../pilih_role.php" class="sg-nav-link" style="background:rgba(255,255,255,0.08);" title="Ganti Role">
                    <i class="bi bi-arrow-left-right"></i><span class="nav-txt">Ganti Role</span>
                </a>
            <?php endif; ?>
            <a href="../../logout.php" class="sg-nav-link" style="background:rgba(239,68,68,0.22); color:#fecaca;" onclick="return confirm('Yakin ingin keluar?')" title="Keluar">
                <i class="bi bi-box-arrow-right"></i><span class="nav-txt">Keluar</span>
            </a>
        </div>
    </aside>

    <!-- KONTEN UTAMA -->
    <div class="sg-main">
        <header class="sg-topbar">
            <div class="d-flex align-items-center gap-2 min-w-0 flex-grow-1 flex-lg-grow-0">
                <button type="button" id="sgBtnMenu" class="btn btn-outline-success btn-sm d-lg-none rounded-3 flex-shrink-0" aria-label="Buka menu">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <div class="min-w-0">
                    <div id="sgTopTitle" class="fw-bold text-truncate" style="color:var(--pw-forest); font-size:0.96rem;">
                        <?= sg_h($tab_titles[$active_tab] ?? 'Satgas Kedisiplinan') ?>
                    </div>
                    <div class="small text-muted text-truncate" style="font-size:0.74rem;">
                        SMKN 1 Cikampek &bull; <?= sg_h($nama_aktor) ?>
                    </div>
                </div>
            </div>

            <?= pengumuman_kegiatan_render_topbar_widget($conn, $is_manager ? ($level ?: 'admin') : 'siswa', $is_manager ? '../pengumuman_kegiatan.php' : '') ?>

            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3 d-none d-md-inline-flex align-items-center gap-1" onclick="sgApp.refreshCurrent()" title="Muat ulang modul aktif">
                    <i class="bi bi-arrow-clockwise"></i> Refresh
                </button>
                <span class="badge rounded-pill text-bg-light border px-3 py-2 text-dark fw-semibold d-none d-sm-inline-flex align-items-center gap-1">
                    <i class="bi bi-shield-fill-check text-success"></i><?= sg_h($nama_singkat) ?>
                </span>
            </div>
        </header>

        <main class="sg-content">
            <div id="sgTabContainer">
                <?php
                $modFile = __DIR__ . '/modules/tab_' . $active_tab . '.php';
                if (is_file($modFile)) {
                    require $modFile;
                }
                ?>
            </div>

            <footer class="pw-footer mt-4 pt-3 text-center">
                &copy; <?= date('Y') ?> SMK Negeri 1 Cikampek &bull; Gapura Pancawaluya Jawa Barat &times; Era Industri 5.0
            </footer>
        </main>
    </div>
</div>

<!-- Modal Preview Foto Bukti -->
<div class="modal fade" id="buktiModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content bg-dark text-white border-0 rounded-4 overflow-hidden">
            <div class="modal-header border-0 pb-0">
                <h6 class="modal-title" id="buktiCaption">Foto Bukti</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center">
                <img id="buktiImg" src="" class="img-fluid rounded" style="max-height:75vh;" alt="Foto Bukti">
            </div>
        </div>
    </div>
</div>

<!-- Toast Container -->
<div id="sgToastWrap" class="sg-toast-wrap"></div>

<script>
    window.SG_INIT_TAB = <?= json_encode($active_tab) ?>;
    window.SG_IS_MANAGER = <?= $is_manager ? 'true' : 'false' ?>;
    window.SG_CSRF_TOKEN = <?= json_encode($sg_csrf_token) ?>;
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="../../assets/js/satgas-spa.js?v=<?= $jsVer ?>"></script>
</body>
</html>
