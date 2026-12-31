<?php
// Shared guru navbar + sidebar layout untuk seluruh halaman Bank Soal

if (!function_exists('banksoal_render_layout_start')) {
    function banksoal_render_layout_start($conn, $title = 'Bank Soal', $extraHead = '') {
        $currentPage = 'banksoal';
        $guruBase = '../';
        $rootBase = '../../';

        $nama_guru_nav = $_SESSION['nama_user'] ?? 'Guru';
        if (!empty($_SESSION['id_guru']) && isset($conn)) {
            $stmtNav = @$conn->prepare("SELECT nama_guru FROM guru WHERE id_guru = ? LIMIT 1");
            if ($stmtNav) {
                $id_g = (int)$_SESSION['id_guru'];
                $stmtNav->bind_param('i', $id_g);
                if ($stmtNav->execute()) {
                    $rNav = $stmtNav->get_result()->fetch_assoc();
                    if (!empty($rNav['nama_guru'])) {
                        $nama_guru_nav = $rNav['nama_guru'];
                    }
                }
                $stmtNav->close();
            }
        }

        $styleVer = @filemtime(__DIR__ . '/../../assets/css/style-guru.css') ?: time();
        ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($title) ?> - E-Poin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/style-guru.css?v=<?= $styleVer ?>" rel="stylesheet">
    <style>
        @media print {
            .navbar-fb,
            .sidebar,
            .sidebar-overlay {
                display: none !important;
            }
            .container-fb {
                display: block !important;
                margin: 0 !important;
                padding: 0 !important;
            }
            body.guru-dashboard-page {
                padding-top: 0 !important;
                background: #fff !important;
            }
        }
    </style>
    <?= $extraHead ?>
</head>
<body class="guru-dashboard-page">
    <nav class="navbar-fb d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center flex-grow-1">
            <button class="mobile-menu-btn me-2" id="sidebarToggleButton" type="button" aria-label="Buka menu navigasi" aria-controls="sidebar" aria-expanded="false" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <div class="welcome-text">
                <i class="fas fa-layer-group me-2"></i>
                <?= htmlspecialchars($nama_guru_nav) ?>
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="../../logout.php" class="nav-icon" title="Logout" aria-label="Keluar"><i class="fas fa-sign-out-alt"></i></a>
        </div>
    </nav>

    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

    <div class="container-fb">
        <div class="sidebar" id="sidebar">
            <?php include __DIR__ . '/../_sidebar.php'; ?>
        </div>

        <div class="flex-grow-1" style="min-width: 0;">
        <?php
    }
}

if (!function_exists('banksoal_render_layout_end')) {
    function banksoal_render_layout_end($extraScripts = '') {
        ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <?= $extraScripts ?>
</body>
</html>
        <?php
    }
}
