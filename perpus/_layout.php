<?php
// Shared modern desktop layout untuk seluruh modul Perpustakaan

if (!function_exists('perpus_render_layout_start')) {
    function perpus_render_layout_start($title, $activeMenu = 'dashboard', $basePath = '', $extraHead = '') {
        $nama = $_SESSION['nama_pustakawan'] ?? 'Pustakawan';
        $level = $_SESSION['level_perpus'] ?? 'pustakawan';
        $levelLabel = ($level === 'admin_perpus') ? 'Admin Perpus' : ucfirst((string)$level);
        $initials = strtoupper(substr(trim($nama), 0, 2));
        $cssVer = @filemtime(__DIR__ . '/assets/css/perpus-modern.css') ?: time();

        $menus = [
            ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'bi-grid-1x2-fill', 'href' => $basePath . 'dashboard.php'],
            ['key' => 'buku', 'label' => 'Kelola Buku', 'icon' => 'bi-book-half', 'href' => $basePath . 'buku/index.php'],
            ['key' => 'peminjaman', 'label' => 'Peminjaman', 'icon' => 'bi-journal-arrow-up', 'href' => $basePath . 'peminjaman/index.php'],
            ['key' => 'pengembalian', 'label' => 'Pengembalian', 'icon' => 'bi-journal-check', 'href' => $basePath . 'pengembalian/index.php'],
            ['key' => 'laporan', 'label' => 'Laporan', 'icon' => 'bi-bar-chart-line-fill', 'href' => $basePath . 'laporan/index.php'],
        ];
        if ($level === 'admin_perpus') {
            $menus[] = ['key' => 'users', 'label' => 'User Perpus', 'icon' => 'bi-people-fill', 'href' => $basePath . 'users/index.php'];
        }
        ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?> - E-Perpus SMKN 1 Cikampek</title>
    <meta name="theme-color" content="#0f172a">
    <link rel="manifest" href="<?= $basePath ?>manifest.webmanifest">
    <link rel="icon" type="image/png" href="<?= $basePath ?>assets/icons/icon-192.png">
    <link rel="apple-touch-icon" href="<?= $basePath ?>assets/icons/icon-192.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="<?= $basePath ?>assets/css/perpus-modern.css?v=<?= $cssVer ?>" rel="stylesheet">
    <?= $extraHead ?>
</head>
<body class="perpus-app">
<div class="perpus-overlay" id="perpusOverlay" onclick="perpusCloseSidebar()"></div>
<div class="perpus-shell">
    <aside class="perpus-sidebar" id="perpusSidebar">
        <div class="perpus-sidebar-brand">
            <a href="<?= $basePath ?>dashboard.php" class="perpus-brand-group">
                <div class="perpus-brand-logo"><img src="<?= $basePath ?>../assets/logo.png" alt="Logo SMKN 1 Cikampek"></div>
                <div>
                    <div class="perpus-brand-title">E-PERPUS <span>SMK</span></div>
                    <div class="perpus-brand-sub">SMKN 1 Cikampek</div>
                </div>
            </a>
            <button type="button" class="perpus-sidebar-close" onclick="perpusCloseSidebar()" aria-label="Tutup menu">&times;</button>
        </div>

        <nav class="perpus-nav">
            <div class="perpus-nav-label">Menu Utama</div>
            <?php foreach ($menus as $m): ?>
                <a href="<?= $m['href'] ?>" class="perpus-nav-link <?= ($activeMenu === $m['key']) ? 'active' : '' ?>">
                    <i class="bi <?= $m['icon'] ?>"></i>
                    <span><?= htmlspecialchars($m['label'], ENT_QUOTES, 'UTF-8') ?></span>
                </a>
            <?php endforeach; ?>

            <div class="perpus-nav-label mt-3">Aksi Cepat</div>
            <a href="<?= $basePath ?>buku/tambah.php" class="perpus-nav-link">
                <i class="bi bi-plus-circle-fill"></i>
                <span>Tambah Buku Baru</span>
            </a>
            <a href="<?= $basePath ?>peminjaman/tambah.php" class="perpus-nav-link">
                <i class="bi bi-bag-plus-fill"></i>
                <span>Catat Peminjaman</span>
            </a>
            <a href="<?= $basePath ?>index.php" class="perpus-nav-link">
                <i class="bi bi-house-door-fill"></i>
                <span>Halaman Depan</span>
            </a>
        </nav>

        <div class="perpus-sidebar-footer">
            <i class="bi bi-stars text-warning me-1"></i> Sistem Perpustakaan Digital
        </div>
    </aside>

    <div class="perpus-main">
        <header class="perpus-topbar">
            <div class="perpus-topbar-left">
                <button type="button" class="perpus-menu-toggle" onclick="perpusOpenSidebar()" aria-label="Buka menu">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <div>
                    <h1 class="perpus-page-title"><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></h1>
                    <p class="perpus-page-sub d-none d-sm-block">Perpustakaan Digital SMKN 1 Cikampek &bull; <?= date('d M Y') ?></p>
                </div>
            </div>

            <div class="perpus-topbar-right">
                <div class="perpus-user-chip">
                    <span class="perpus-user-avatar"><?= htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') ?></span>
                    <div class="perpus-user-meta">
                        <div class="perpus-user-name"><?= htmlspecialchars($nama, ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="perpus-user-role"><?= htmlspecialchars($levelLabel, ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                </div>
                <a href="<?= $basePath ?>logout.php" class="perpus-logout-btn" onclick="return confirm('Yakin ingin keluar dari sistem perpustakaan?')">
                    <i class="bi bi-box-arrow-right"></i>
                    <span class="d-none d-sm-inline">Keluar</span>
                </a>
            </div>
        </header>

        <main class="perpus-content">
        <?php
    }
}

if (!function_exists('perpus_render_layout_end')) {
    function perpus_render_layout_end($extraScripts = '') {
        ?>
        </main>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function perpusOpenSidebar() {
    document.getElementById('perpusSidebar')?.classList.add('open');
    document.getElementById('perpusOverlay')?.classList.add('show');
}
function perpusCloseSidebar() {
    document.getElementById('perpusSidebar')?.classList.remove('open');
    document.getElementById('perpusOverlay')?.classList.remove('show');
}
if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () {
        navigator.serviceWorker.register('<?= $basePath ?>sw.js', { scope: '<?= $basePath ?: './' ?>' }).catch(function () {});
    });
}
</script>
<?= $extraScripts ?>
</body>
</html>
        <?php
    }
}
