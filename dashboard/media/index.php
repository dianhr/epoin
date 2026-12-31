<?php
/**
 * Dashboard Manajemen Media & Identitas Visual Siswa — SPA Modular Shell
 * - Hanya memuat query untuk shell + 1 tab aktif pada initial load.
 * - Tab lainnya (beranda, upload, daftar_foto, optimasi) dimuat lazy-load via ajax_media.php.
 * - Seluruh fitur upload webcam 4x6, Dapodik detail, reset foto, dan batch resize tetap 100% aktif.
 */
require_once __DIR__ . '/api/bootstrap.php';

// Endpoint AJAX scan & batch resize foto lama
if (isset($_GET['ajax_resize_foto'])) {
    require __DIR__ . '/api/ajax_resize_foto.php';
    exit;
}

// Proses aksi POST (reset foto & upload webcam)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require __DIR__ . '/api/actions.php';
}

// Muat data hanya untuk shell + tab aktif saat ini
$md_load_tabs = ['shell', $active_tab];
require __DIR__ . '/api/data_loader.php';

$cssVer  = @filemtime(__DIR__ . '/../../assets/css/media-dashboard.css') ?: time();
$mlJsVer = @filemtime(__DIR__ . '/../../assets/js/media-ml-enhancer.js') ?: time();
$jsVer   = @filemtime(__DIR__ . '/../../assets/js/media-dashboard.js') ?: time();

$tab_titles = [
    'beranda'     => 'Beranda — Portal Media & Foto Siswa',
    'upload'      => 'Upload / Edit Foto Siswa (Webcam)',
    'daftar_foto' => 'Daftar Foto Siswa Tersimpan',
    'optimasi'    => 'Optimasi & Resize Foto Lama',
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Media &bull; Gapura Pancawaluya &mdash; SMKN 1 Cikampek</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../../assets/css/media-dashboard.css?v=<?= $cssVer ?>">
</head>
<body>
<div class="pw-ribbon"></div>
<div class="md-sb-overlay" id="mdSbOverlay" onclick="toggleMediaSidebar(false)"></div>

<div class="md-layout">
    <!-- SIDEBAR MEDIA (SPA MODULAR) -->
    <aside class="md-sidebar" id="mdSidebar">
        <div class="md-sb-brand">
            <div class="md-sb-brand-left">
                <span class="md-sb-logos">
                    <img src="../../assets/jabar.png" alt="Jabar" onerror="this.style.display='none'">
                    <img src="../../assets/logo.png" alt="SMK" onerror="this.style.display='none'">
                </span>
                <div class="lh-sm md-sb-brand-text">
                    <div class="fw-bold text-white" style="font-size:0.95rem;">Portal Media</div>
                    <small style="font-size:0.65rem; color:#fde68a; letter-spacing:0.06em; font-weight:700;">GAPURA PANCAWALUYA</small>
                </div>
            </div>
            <button type="button" class="md-sb-collapse-btn d-none d-lg-inline-flex" onclick="toggleMediaDesktopSidebar()" title="Kecilkan Sidebar">
                <i class="bi bi-layout-sidebar-inset"></i>
            </button>
        </div>

        <div class="md-sb-body">
            <div class="md-sb-section">Menu Utama</div>
            <button type="button" class="md-sb-link <?= $active_tab === 'beranda' ? 'active' : '' ?>" data-tab="beranda" onclick="window.loadMediaTab('beranda')">
                <i class="bi bi-house-door-fill"></i> <span>Beranda</span>
            </button>
            <button type="button" class="md-sb-link <?= $active_tab === 'upload' ? 'active' : '' ?>" data-tab="upload" onclick="window.loadMediaTab('upload')">
                <i class="bi bi-camera-fill"></i> <span>Upload / Webcam</span>
                <?php if ($total_belum_foto > 0): ?>
                    <span class="sb-badge" title="Siswa belum upload foto"><?= number_format($total_belum_foto) ?></span>
                <?php endif; ?>
            </button>
            <button type="button" class="md-sb-link <?= $active_tab === 'daftar_foto' ? 'active' : '' ?>" data-tab="daftar_foto" onclick="window.loadMediaTab('daftar_foto')">
                <i class="bi bi-images"></i> <span>Daftar Foto Siswa</span>
                <span class="sb-badge" title="Foto tersimpan"><?= number_format($total_sudah_foto) ?></span>
            </button>
            <button type="button" class="md-sb-link <?= $active_tab === 'optimasi' ? 'active' : '' ?>" data-tab="optimasi" onclick="window.loadMediaTab('optimasi')">
                <i class="bi bi-aspect-ratio-fill"></i> <span>Optimasi Foto Lama</span>
            </button>
        </div>

        <div class="md-sb-footer">
            <?php if ($is_admin_media): ?>
                <a href="../admin.php" class="md-sb-link" style="background:rgba(255,255,255,0.08);">
                    <i class="bi bi-arrow-left-circle-fill"></i> <span>Dashboard Admin</span>
                </a>
            <?php elseif ($has_multi_roles_media): ?>
                <a href="../../pilih_role.php" class="md-sb-link" style="background:rgba(255,255,255,0.08);">
                    <i class="bi bi-arrow-left-right"></i> <span>Ganti Role</span>
                </a>
            <?php endif; ?>
            <a href="../../logout.php" class="md-sb-link" style="background:rgba(239,68,68,0.22); color:#fecaca;" onclick="return confirm('Yakin ingin keluar?')">
                <i class="bi bi-box-arrow-right"></i> <span>Keluar</span>
            </a>
        </div>
    </aside>

    <!-- KONTEN UTAMA -->
    <div class="md-main">
        <header class="md-topbar">
            <div class="d-flex align-items-center gap-2 min-w-0">
                <button type="button" class="btn btn-outline-success btn-sm d-lg-none rounded-3" onclick="toggleMediaSidebar()" aria-label="Buka menu">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <div class="min-w-0">
                    <div class="fw-bold text-truncate" id="mdTopbarTitle" style="color:var(--pw-forest); font-size:0.95rem;">
                        <?= htmlspecialchars($tab_titles[$active_tab] ?? 'Portal Media') ?>
                    </div>
                    <div class="small text-muted d-none d-sm-block" style="font-size:0.74rem;">
                        SMKN 1 Cikampek &bull; Kelengkapan Foto: <strong><?= $persen_foto ?>%</strong>
                    </div>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3 d-none d-md-inline-flex align-items-center gap-1" onclick="window.loadMediaTab(document.getElementById('mdTabContainer').dataset.activeTab || 'beranda', true)" title="Muat ulang modul aktif">
                    <i class="bi bi-arrow-clockwise"></i> Refresh
                </button>
                <span class="badge rounded-pill text-bg-light border px-3 py-2 text-dark fw-semibold d-none d-sm-inline-flex align-items-center gap-1">
                    <i class="bi bi-person-circle text-success"></i><?= htmlspecialchars($nama_petugas_media) ?>
                </span>
            </div>
        </header>

        <main class="md-wrap">
            <?php if ($message): ?>
                <div class="alert alert-<?= htmlspecialchars($message_type) ?> border-0 shadow-sm rounded-4 mb-4 d-flex align-items-center gap-2" id="mdFlashAlert">
                    <i class="bi bi-info-circle-fill fs-5"></i>
                    <div><?= htmlspecialchars($message) ?></div>
                </div>
            <?php endif; ?>

            <div id="mdTabContainer" data-active-tab="<?= htmlspecialchars($active_tab) ?>">
                <?php
                $modFile = __DIR__ . '/modules/tab_' . $active_tab . '.php';
                if (is_file($modFile)) {
                    include $modFile;
                } else {
                    include __DIR__ . '/modules/tab_beranda.php';
                }
                ?>
            </div>

            <footer class="pw-footer mt-4 pt-3 text-center">
                &copy; <?= date('Y') ?> SMK Negeri 1 Cikampek &bull; Gapura Pancawaluya Jawa Barat &times; Era Industri 5.0
            </footer>
        </main>
    </div>
</div>

<?php require __DIR__ . '/partials/modals.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../../assets/js/media-ml-enhancer.js?v=<?= $mlJsVer ?>"></script>
<script src="../../assets/js/media-dashboard.js?v=<?= $jsVer ?>"></script>
</body>
</html>
