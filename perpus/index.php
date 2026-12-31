<?php
/**
 * Perpustakaan Digital (ePerpus) — SPA Modular Shell (Gapura Pancawaluya Theme)
 */
require_once __DIR__ . '/api/bootstrap.php';

// Route JSON API
if (!empty($_GET['api'])) {
    require __DIR__ . '/api/actions.php';
    exit;
}

// Selective data load hanya untuk shell + tab aktif
$prp_load_tabs = ['shell', $active_tab];
require __DIR__ . '/api/data_loader.php';

$tab_titles = [
    'beranda'      => 'Beranda — Portal Perpustakaan Digital',
    'buku'         => 'Katalog Buku Perpustakaan',
    'flipbook'     => 'e-Book & Flipbook Digital',
    'peminjaman'   => 'Data Peminjaman Buku',
    'pengembalian' => 'Pengembalian Cepat (1-Klik)',
    'laporan'      => 'Laporan Sirkulasi Perpustakaan',
    'pustakawan'   => 'Manajemen Petugas Pustakawan',
];

$cssVer = @filemtime(__DIR__ . '/../assets/css/perpus-spa.css') ?: time();
$jsVer  = @filemtime(__DIR__ . '/../assets/js/perpus-spa.js') ?: time();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Perpustakaan Digital &bull; Gapura Pancawaluya &mdash; SMKN 1 Cikampek</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../assets/css/perpus-spa.css?v=<?= $cssVer ?>" rel="stylesheet">
</head>
<body class="prp-body">
<div class="pw-ribbon"></div>
<div id="prpBackdrop" class="prp-backdrop"></div>

<div class="prp-shell">
    <!-- SIDEBAR PERPUSTAKAAN (SERAGAM GAPURA PANCAWALUYA) -->
    <aside id="prpSidebar" class="prp-sidebar">
        <div class="prp-sb-brand">
            <div class="prp-sb-brand-left">
                <span class="prp-sb-logos">
                    <img src="../assets/jabar.png" alt="Jabar" onerror="this.style.display='none'">
                    <img src="../assets/logo.png" alt="SMK" onerror="this.style.display='none'">
                </span>
                <div class="lh-sm prp-sb-brand-text">
                    <div class="fw-bold text-white" style="font-size:0.95rem;">ePerpus Digital</div>
                    <small style="font-size:0.65rem; color:#fde68a; letter-spacing:0.06em; font-weight:700;">GAPURA PANCAWALUYA</small>
                </div>
            </div>
            <button type="button" id="prpBtnCollapse" class="prp-sb-collapse-btn d-none d-lg-inline-flex" title="Kecilkan Sidebar">
                <i class="bi bi-layout-sidebar-inset"></i>
            </button>
        </div>

        <nav class="prp-nav">
            <div class="prp-nav-label">Menu Utama</div>
            <button type="button" class="prp-nav-link <?= $active_tab === 'beranda' ? 'active' : '' ?>" data-tab="beranda" title="Beranda">
                <i class="bi bi-house-door-fill"></i><span>Beranda</span>
            </button>
            <button type="button" class="prp-nav-link <?= $active_tab === 'buku' ? 'active' : '' ?>" data-tab="buku" title="Katalog Buku">
                <i class="bi bi-journal-bookmark-fill"></i><span>Katalog Buku</span>
                <span class="sb-badge"><?= (int)$prp_stat['total_judul'] ?></span>
            </button>
            <button type="button" class="prp-nav-link <?= $active_tab === 'flipbook' ? 'active' : '' ?>" data-tab="flipbook" title="e-Book & Flipbook">
                <i class="bi bi-journal-richtext"></i><span>Flipbook Digital</span>
                <span id="prpBadgeFlipPending" class="sb-badge <?= (int)$prp_stat['flipbook_pending'] <= 0 ? 'd-none' : '' ?>" style="background:#ef4444;" title="Menunggu persetujuan pustakawan">
                    <?= (int)$prp_stat['flipbook_pending'] ?>
                </span>
            </button>

            <div class="prp-nav-label">Sirkulasi</div>
            <button type="button" class="prp-nav-link <?= $active_tab === 'peminjaman' ? 'active' : '' ?>" data-tab="peminjaman" title="Peminjaman">
                <i class="bi bi-arrow-left-right"></i><span>Peminjaman</span>
            </button>
            <button type="button" class="prp-nav-link <?= $active_tab === 'pengembalian' ? 'active' : '' ?>" data-tab="pengembalian" title="Pengembalian">
                <i class="bi bi-arrow-return-left"></i>
                <span>Pengembalian</span>
                <span id="prpBadgeAktif" class="sb-badge <?= (int)$prp_stat['sedang_dipinjam'] <= 0 ? 'd-none' : '' ?>">
                    <?= (int)$prp_stat['sedang_dipinjam'] ?>
                </span>
            </button>
            <button type="button" class="prp-nav-link <?= $active_tab === 'laporan' ? 'active' : '' ?>" data-tab="laporan" title="Laporan Sirkulasi">
                <i class="bi bi-file-earmark-bar-graph-fill"></i><span>Laporan Sirkulasi</span>
            </button>

            <?php if ($prp_is_admin): ?>
            <div class="prp-nav-label">Administrasi</div>
            <button type="button" class="prp-nav-link <?= $active_tab === 'pustakawan' ? 'active' : '' ?>" data-tab="pustakawan" title="Petugas">
                <i class="bi bi-people-fill"></i><span>Kelola Petugas</span>
            </button>
            <?php endif; ?>
        </nav>

        <div class="prp-sidebar-footer">
            <?php if (!empty($is_epoin_admin)): ?>
                <a href="../dashboard/admin.php" class="prp-nav-link" style="background:rgba(255,255,255,0.08);" title="Dashboard Admin">
                    <i class="bi bi-arrow-left-circle-fill"></i><span>Dashboard Admin</span>
                </a>
            <?php elseif (!empty($prp_has_multi_role)): ?>
                <a href="../pilih_role.php" class="prp-nav-link" style="background:rgba(255,255,255,0.08);" title="Ganti Role">
                    <i class="bi bi-arrow-left-right"></i><span>Ganti Role</span>
                </a>
            <?php endif; ?>
            <a href="logout.php" class="prp-nav-link" style="background:rgba(239,68,68,0.22); color:#fecaca;" onclick="return confirm('Yakin ingin keluar?')" title="Keluar">
                <i class="bi bi-box-arrow-right"></i><span>Keluar</span>
            </a>
        </div>
    </aside>

    <!-- KONTEN UTAMA -->
    <div class="prp-main">
        <header class="prp-topbar">
            <div class="d-flex align-items-center gap-2 min-w-0">
                <button type="button" id="prpBtnMenu" class="btn btn-outline-success btn-sm d-lg-none rounded-3" aria-label="Buka menu">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <div class="min-w-0">
                    <div id="prpTopbarTitle" class="fw-bold text-truncate" style="color:var(--pw-forest); font-size:0.95rem;">
                        <?= prp_h($tab_titles[$active_tab] ?? 'Portal Perpustakaan Digital') ?>
                    </div>
                    <div class="small text-muted d-none d-sm-block" style="font-size:0.74rem;">
                        SMKN 1 Cikampek &bull; Koleksi: <strong><?= number_format((int)$prp_stat['total_judul']) ?> judul</strong> (<?= number_format((int)$prp_stat['buku_tersedia']) ?> tersedia)
                    </div>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                <button type="button" class="btn btn-emerald btn-sm rounded-pill px-3 fw-semibold" onclick="prpApp.openModalPinjam()">
                    <i class="bi bi-plus-lg me-1"></i><span class="d-none d-sm-inline">Pinjam</span>
                </button>
                <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3 d-none d-md-inline-flex align-items-center gap-1" onclick="prpApp.refreshCurrent()" title="Muat ulang modul aktif">
                    <i class="bi bi-arrow-clockwise"></i> Refresh
                </button>
                <span class="badge rounded-pill text-bg-light border px-3 py-2 text-dark fw-semibold d-none d-sm-inline-flex align-items-center gap-1">
                    <i class="bi bi-person-circle text-success"></i><?= prp_h($prp_nama_user) ?>
                </span>
            </div>
        </header>

        <main class="prp-content">
            <div id="prpTabContainer">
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

<!-- Shared Modals -->
<?php require __DIR__ . '/partials/modals.php'; ?>

<!-- Toast Notification -->
<div id="prpToastWrap" class="prp-toast-wrap"></div>

<script>window.PRP_INIT_TAB = <?= json_encode($active_tab) ?>;</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
<script src="../assets/js/perpus-spa.js?v=<?= $jsVer ?>"></script>
</body>
</html>
