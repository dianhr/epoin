<?php
/**
 * Inisialisasi & shared layout untuk Dashboard SDM (Sumber Daya Manusia).
 * Role diizinkan: 'sdm' (beserta aliasnya) dan 'admin'.
 */

function sdm_require_auth(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $lvl = strtolower(trim((string)($_SESSION['level'] ?? '')));
    $allowed = ['sdm', 'wakasek_sdm', 'wakasek sdm', 'waka_sdm', 'staf_sdm', 'staff_sdm', 'admin_sdm', 'admin'];
    if ($lvl === '' || !in_array($lvl, $allowed, true)) {
        header('Location: ../../login.php');
        exit;
    }
}

function sdm_ensure_role(mysqli $conn): void
{
    $chkRole = @$conn->query("SELECT 1 FROM tb_role WHERE nama_role = 'sdm' LIMIT 1");
    if ($chkRole instanceof mysqli_result && $chkRole->num_rows === 0) {
        @$conn->query("INSERT INTO tb_role (nama_role, label_role) VALUES ('sdm', 'SDM (Sumber Daya Manusia)')");
    }
}

function sdm_h($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function sdm_get_signatories(mysqli $conn): array
{
    $kepsek_nama = '';
    $kepsek_nip  = '';
    try {
        $chkSr = @$conn->query("SHOW TABLES LIKE 'tb_setting_rapor'");
        if ($chkSr && $chkSr->num_rows > 0) {
            $resSr = @$conn->query("SELECT kepala_sekolah, nip_kepala FROM tb_setting_rapor LIMIT 1");
            if ($resSr && ($rowSr = $resSr->fetch_assoc())) {
                $kepsek_nama = trim((string)($rowSr['kepala_sekolah'] ?? ''));
                $kepsek_nip  = trim((string)($rowSr['nip_kepala'] ?? ''));
            }
        }
    } catch (Throwable $e) {
    }

    $pelapor_nama = trim((string)($_SESSION['nama_user'] ?? ($_SESSION['username'] ?? '')));
    $pelapor_nip  = '';
    $id_guru_login = (int)($_SESSION['id_guru'] ?? 0);
    if ($id_guru_login > 0) {
        if ($stG = @$conn->prepare("SELECT nama_guru, nip FROM guru WHERE id_guru = ? LIMIT 1")) {
            $stG->bind_param('i', $id_guru_login);
            if ($stG->execute()) {
                $rg = $stG->get_result()->fetch_assoc();
                if ($rg) {
                    if (!empty(trim((string)($rg['nama_guru'] ?? '')))) {
                        $pelapor_nama = trim((string)$rg['nama_guru']);
                    }
                    $nipVal = trim((string)($rg['nip'] ?? ''));
                    if ($nipVal !== '' && strpos($nipVal, '@') === false) {
                        $pelapor_nip = $nipVal;
                    }
                }
            }
            $stG->close();
        }
    }

    return [
        'kepsek_nama'     => $kepsek_nama,
        'kepsek_nip'      => $kepsek_nip,
        'pelapor_jabatan' => 'Tim SDM',
        'pelapor_nama'    => $pelapor_nama,
        'pelapor_nip'     => $pelapor_nip,
    ];
}

function sdm_get_tahun_ajaran_options(mysqli $conn): array
{
    $list = [];
    $active = '';

    // 1. Baca dari tb_tahun_ajaran jika tersedia
    try {
        $chkTa = @$conn->query("SHOW TABLES LIKE 'tb_tahun_ajaran'");
        if ($chkTa && $chkTa->num_rows > 0) {
            $resTa = @$conn->query("SELECT tahun_ajaran, is_active FROM tb_tahun_ajaran ORDER BY tahun_ajaran DESC");
            if ($resTa) {
                while ($row = $resTa->fetch_assoc()) {
                    $ta = trim((string)($row['tahun_ajaran'] ?? ''));
                    if (preg_match('/^(\d{4})\s*\/\s*(\d{4})$/', $ta, $m)) {
                        $norm = $m[1] . '/' . $m[2];
                        $list[$norm] = $norm;
                        if (!empty($row['is_active']) && $active === '') {
                            $active = $norm;
                        }
                    }
                }
            }
        }
    } catch (Throwable $e) {
    }

    // 2. Tambahkan rentang tahun ajaran yang punya data di tugas_guru
    try {
        $resY = @$conn->query("
            SELECT DISTINCT
                CASE WHEN MONTH(tanggal) >= 7 THEN YEAR(tanggal) ELSE YEAR(tanggal) - 1 END AS start_yr
            FROM tugas_guru
            WHERE tanggal IS NOT NULL
            ORDER BY start_yr DESC
        ");
        if ($resY) {
            while ($ry = $resY->fetch_assoc()) {
                $sy = (int)($ry['start_yr'] ?? 0);
                if ($sy >= 2020 && $sy <= 2100) {
                    $norm = $sy . '/' . ($sy + 1);
                    $list[$norm] = $norm;
                }
            }
        }
    } catch (Throwable $e) {
    }

    // 3. Pastikan tahun ajaran berjalan selalu ada
    $nowM = (int)date('n');
    $nowY = (int)date('Y');
    $curStart = ($nowM >= 7) ? $nowY : ($nowY - 1);
    $curNorm = $curStart . '/' . ($curStart + 1);
    $list[$curNorm] = $curNorm;

    if ($active === '') {
        $active = $curNorm;
    }

    krsort($list);
    return [
        'active' => $active,
        'list'   => array_values($list),
    ];
}

function sdm_render_layout_start(string $title, string $activeMenu = 'harian', string $extraHead = ''): void
{
    $nama = $_SESSION['nama_user'] ?? ($_SESSION['username'] ?? 'Petugas SDM');
    $level = strtolower(trim((string)($_SESSION['level'] ?? 'sdm')));
    $roleLabel = ($level === 'admin') ? 'Administrator' : 'SDM & Kepegawaian';
    $initials = strtoupper(substr(trim($nama), 0, 2));
    $hasMultiRoles = isset($_SESSION['roles']) && is_array($_SESSION['roles']) && count($_SESSION['roles']) > 1;

    $menus = [
        ['key' => 'harian',      'label' => 'Mapping Guru Harian',        'icon' => 'bi-geo-alt-fill',        'href' => 'index.php'],
        ['key' => 'rekap',       'label' => 'Rekapitulasi Rentang Tanggal','icon' => 'bi-calendar2-week-fill', 'href' => 'rekap.php'],
        ['key' => 'grafik',      'label' => 'Grafik Resume Tahun Ajaran', 'icon' => 'bi-graph-up-arrow',      'href' => 'grafik_tahunan.php'],
        ['key' => 'kepegawaian', 'label' => 'Data Kepegawaian',           'icon' => 'bi-person-badge-fill',   'href' => 'kepegawaian.php'],
    ];
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= sdm_h($title) ?> - Dashboard SDM SMKN 1 Cikampek</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --sdm-navy: #04332a;
            --sdm-accent: #059669;
            --sdm-amber: #d97706;
            --sdm-bg: #f6f7f2;
            --sdm-border: #e5e7df;
        }
        * { box-sizing: border-box; }
        body.sdm-app {
            margin: 0;
            min-height: 100vh;
            background: var(--sdm-bg);
            color: #0f172a;
            font-family: 'Plus Jakarta Sans', 'Inter', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
            overflow-x: hidden;
        }
        .sdm-shell { display: flex; min-height: 100vh; }
        .sdm-sidebar {
            width: 264px;
            flex-shrink: 0;
            background: linear-gradient(180deg, #04332a 0%, #064e3b 60%, #053b2f 100%);
            color: #e2e8f0;
            display: flex;
            flex-direction: column;
            position: sticky;
            top: 0;
            height: 100vh;
            z-index: 1040;
            transition: transform .25s ease;
            border-right: 1px solid rgba(251, 191, 36, .16);
        }
        .sdm-brand-box {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 18px 16px;
            border-bottom: 1px solid rgba(148, 163, 184, .14);
        }
        .sdm-brand-link {
            display: flex;
            align-items: center;
            gap: 11px;
            text-decoration: none;
            color: #fff;
        }
        .sdm-logo {
            width: 42px;
            height: 42px;
            border-radius: 12px;
            background: rgba(255, 255, 255, .96);
            padding: 4px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .sdm-logo img { width: 100%; height: 100%; object-fit: contain; }
        .sdm-brand-title { font-size: 14.5px; font-weight: 800; line-height: 1.2; }
        .sdm-brand-title span { color: #fbbf24; }
        .sdm-brand-sub { font-size: 11px; color: #a7f3d0; }
        .sdm-close-btn {
            display: none;
            background: rgba(255, 255, 255, .1);
            border: 0;
            color: #fff;
            width: 34px;
            height: 34px;
            border-radius: 8px;
            font-size: 18px;
            cursor: pointer;
        }
        .sdm-nav { flex: 1; overflow-y: auto; padding: 14px 12px; }
        .sdm-nav-label {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #6ee7b7;
            opacity: .75;
            padding: 10px 12px 6px;
        }
        .sdm-nav-link {
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 10px 13px;
            margin-bottom: 4px;
            border-radius: 12px;
            color: #cbd5e1;
            text-decoration: none;
            font-size: 13.5px;
            font-weight: 500;
            border-left: 3px solid transparent;
            transition: all .18s ease;
        }
        .sdm-nav-link i {
            width: 28px;
            height: 28px;
            border-radius: 8px;
            background: rgba(148, 163, 184, .12);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            color: #94a3b8;
        }
        .sdm-nav-link:hover { background: rgba(255, 255, 255, .08); color: #fff; }
        .sdm-nav-link.active {
            background: linear-gradient(90deg, rgba(16, 185, 129, .92), rgba(15, 118, 110, .82));
            color: #fff;
            font-weight: 700;
            border-left-color: #fbbf24;
            box-shadow: 0 4px 12px rgba(5, 150, 105, .32);
        }
        .sdm-nav-link.active i { background: rgba(255, 255, 255, .2); color: #fff; }
        .sdm-sidebar-footer {
            padding: 12px 12px 14px;
            border-top: 1px solid rgba(251, 191, 36, .16);
            font-size: 12px;
            color: #a7f3d0;
        }
        .sdm-main {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
        }
        .sdm-topbar {
            position: sticky;
            top: 0;
            z-index: 1020;
            background: rgba(255, 255, 255, .92);
            backdrop-filter: blur(10px);
            border-bottom: 1px solid var(--sdm-border);
            padding: 12px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
        }
        .sdm-menu-btn {
            display: none;
            background: #ecfdf5;
            border: 1px solid #a7f3d0;
            color: #065f46;
            width: 38px;
            height: 38px;
            border-radius: 10px;
            align-items: center;
            justify-content: center;
            font-size: 19px;
            cursor: pointer;
        }
        .sdm-user-pill {
            display: flex;
            align-items: center;
            gap: 10px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            padding: 5px 12px 5px 6px;
            border-radius: 999px;
        }
        .sdm-avatar {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: linear-gradient(135deg, #065f46, #0d9488);
            color: #fff;
            font-weight: 800;
            font-size: 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .sdm-content {
            padding: 22px 24px 36px;
            flex: 1;
        }
        .sdm-hero {
            background: linear-gradient(125deg, #04332a 0%, #065f46 60%, #0f766e 100%);
            color: #fff;
            border-radius: 20px;
            padding: 22px 24px;
            margin-bottom: 20px;
            box-shadow: 0 12px 28px rgba(4, 51, 42, .16);
            position: relative;
            overflow: hidden;
        }
        .sdm-emblem-bar {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: rgba(255, 255, 255, .12);
            border: 1px solid rgba(251, 191, 36, .4);
            border-radius: 999px;
            padding: 4px 12px 4px 6px;
            font-size: 11px;
            font-weight: 700;
            color: #fef3c7;
            margin-bottom: 10px;
        }
        .sdm-emblem-bar img {
            width: 20px;
            height: 20px;
            object-fit: contain;
            background: #fff;
            border-radius: 50%;
            padding: 2px;
        }
        .sdm-card {
            background: #fff;
            border-radius: 16px;
            border: 1px solid var(--sdm-border);
            box-shadow: 0 4px 14px rgba(15, 23, 42, .04);
            overflow: hidden;
        }
        .sdm-card-header {
            padding: 16px 20px;
            border-bottom: 1px solid var(--sdm-border);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .sdm-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, .45);
            z-index: 1035;
        }
        .sdm-backdrop.show { display: block; }
        @media (max-width: 991.98px) {
            .sdm-sidebar {
                position: fixed;
                left: 0;
                top: 0;
                bottom: 0;
                transform: translateX(-100%);
            }
            .sdm-sidebar.open { transform: translateX(0); }
            .sdm-close-btn { display: inline-flex; align-items: center; justify-content: center; }
            .sdm-menu-btn { display: inline-flex; }
            .sdm-topbar { padding: 10px 14px; }
            .sdm-content { padding: 16px 14px 28px; }
        }
    </style>
    <?= $extraHead ?>
</head>
<body class="sdm-app">
<div class="sdm-backdrop" id="sdmBackdrop"></div>
<div class="sdm-shell">
    <aside class="sdm-sidebar" id="sdmSidebar">
        <div class="sdm-brand-box">
            <a href="index.php" class="sdm-brand-link">
                <span class="sdm-logo">
                    <?php if (file_exists(__DIR__ . '/../../assets/logo.png')): ?>
                        <img src="../../assets/logo.png" alt="Logo">
                    <?php else: ?>
                        <i class="bi bi-people-fill text-success fs-5"></i>
                    <?php endif; ?>
                </span>
                <div>
                    <div class="sdm-brand-title">Portal <span>SDM</span></div>
                    <div class="sdm-brand-sub">SMKN 1 Cikampek</div>
                </div>
            </a>
            <button type="button" class="sdm-close-btn" id="sdmCloseBtn" aria-label="Tutup menu">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>

        <nav class="sdm-nav">
            <div class="sdm-nav-label">Menu Utama SDM</div>
            <?php foreach ($menus as $m): ?>
                <a href="<?= sdm_h($m['href']) ?>" class="sdm-nav-link <?= $activeMenu === $m['key'] ? 'active' : '' ?>">
                    <i class="bi <?= sdm_h($m['icon']) ?>"></i>
                    <span><?= sdm_h($m['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="sdm-sidebar-footer">
            <?php if ($level === 'admin'): ?>
                <a href="../admin.php" class="sdm-nav-link mb-1" style="background:rgba(255,255,255,0.08); color:#fff;">
                    <i class="bi bi-shield-lock-fill"></i>
                    <span>Dashboard Admin</span>
                </a>
            <?php endif; ?>
            <?php if ($hasMultiRoles): ?>
                <a href="../../pilih_role.php" class="sdm-nav-link mb-1" style="background:rgba(255,255,255,0.08); color:#fff;">
                    <i class="bi bi-arrow-left-right"></i>
                    <span>Ganti Role</span>
                </a>
            <?php endif; ?>
            <a href="../../logout.php" class="sdm-nav-link mb-0" style="background:rgba(239,68,68,0.22); color:#fecaca;" onclick="return confirm('Yakin ingin keluar dari E-Poin?')">
                <i class="bi bi-box-arrow-right"></i>
                <span>Keluar</span>
            </a>
        </div>
    </aside>

    <div class="sdm-main">
        <header class="sdm-topbar">
            <div class="d-flex align-items-center gap-2 min-w-0">
                <button type="button" class="sdm-menu-btn" id="sdmMenuBtn" aria-label="Buka menu">
                    <i class="bi bi-list"></i>
                </button>
                <div class="min-w-0">
                    <div class="fw-bold text-truncate" style="color:#04332a; font-size:1rem;"><?= sdm_h($title) ?></div>
                    <div class="small text-muted text-truncate" style="font-size:0.75rem;">
                        Sistem Informasi Monitoring &amp; Pengembangan SDM &bull; SMKN 1 Cikampek
                    </div>
                </div>
            </div>
            <div class="sdm-user-pill">
                <span class="sdm-avatar"><?= sdm_h($initials) ?></span>
                <div class="d-none d-sm-block lh-sm">
                    <div class="fw-bold" style="font-size:0.8rem;"><?= sdm_h($nama) ?></div>
                    <div class="text-muted" style="font-size:0.7rem;"><?= sdm_h($roleLabel) ?></div>
                </div>
            </div>
        </header>

        <main class="sdm-content">
    <?php
}

function sdm_render_layout_end(string $extraScripts = ''): void
{
    ?>
        </main>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function() {
    const sb = document.getElementById('sdmSidebar');
    const bd = document.getElementById('sdmBackdrop');
    const openBtn = document.getElementById('sdmMenuBtn');
    const closeBtn = document.getElementById('sdmCloseBtn');
    function toggle(show) {
        if (!sb || !bd) return;
        sb.classList.toggle('open', show);
        bd.classList.toggle('show', show);
    }
    if (openBtn) openBtn.addEventListener('click', () => toggle(true));
    if (closeBtn) closeBtn.addEventListener('click', () => toggle(false));
    if (bd) bd.addEventListener('click', () => toggle(false));
})();
</script>
<?= $extraScripts ?>
</body>
</html>
    <?php
}
