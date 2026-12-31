<?php
session_start();
date_default_timezone_set('Asia/Jakarta');

if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/online_users.php';
require_once __DIR__ . '/../includes/pengumuman_kegiatan_db.php';
epoin_touch_online_user($conn, true);

// Endpoint AJAX untuk live refresh jumlah & daftar user online
if (isset($_GET['ajax_online']) && $_GET['ajax_online'] === '1') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(epoin_get_online_summary($conn, 5));
    exit;
}

$online_summary  = epoin_get_online_summary($conn, 5);
$has_multi_roles = isset($_SESSION['roles']) && is_array($_SESSION['roles']) && count($_SESSION['roles']) > 1;
$nama_admin      = trim((string)($_SESSION['nama_user'] ?? ($_SESSION['username'] ?? 'Administrator')));
$pk_active_items = pengumuman_kegiatan_get_active($conn, 'admin');
$pk_active_count = count($pk_active_items);

// Ringkasan KPI ringan untuk Hero/Statistik Admin
$kpi_siswa = 0; $kpi_guru = 0; $kpi_kelas = 0;
if ($r = @$conn->query("SELECT COUNT(*) AS c FROM tb_siswa")) $kpi_siswa = (int)($r->fetch_assoc()['c'] ?? 0);
if ($r = @$conn->query("SELECT COUNT(*) AS c FROM guru"))     $kpi_guru  = (int)($r->fetch_assoc()['c'] ?? 0);
if ($r = @$conn->query("SELECT COUNT(*) AS c FROM tb_kelas")) $kpi_kelas = (int)($r->fetch_assoc()['c'] ?? 0);

// Daftar seluruh 37 modul Admin terkelompok rapi
$admin_groups = [
    'master' => [
        'title' => 'Data Master & Akun',
        'short' => 'Data Master',
        'icon'  => 'bi-database-fill-gear',
        'items' => [
            ['name' => 'Manajemen Siswa',      'desc' => 'Data induk & profil siswa',   'url' => '../pages/data_siswa.php',     'icon' => 'bi-people-fill',           'color' => 'ico-blue'],
            ['name' => 'Manajemen Kelas',      'desc' => 'Rombel & tingkat kelas',      'url' => '../pages/data_kelas.php',     'icon' => 'bi-house-fill',            'color' => 'ico-emerald'],
            ['name' => 'Manajemen Jurusan',    'desc' => 'Kompetensi keahlian',         'url' => '../pages/data_jurusan.php',   'icon' => 'bi-book-fill',             'color' => 'ico-slate'],
            ['name' => 'Manajemen Pelajaran',  'desc' => 'Mata pelajaran & pengampu',   'url' => '../pages/data_pelajaran.php', 'icon' => 'bi-journal-bookmark-fill', 'color' => 'ico-sky'],
            ['name' => 'Manajemen Guru',       'desc' => 'Data pendidik & pengajar',    'url' => '../pages/data_guru.php',      'icon' => 'bi-person-workspace',      'color' => 'ico-rose'],
            ['name' => 'Manajemen Wali Kelas', 'desc' => 'Penugasan walas per kelas',   'url' => '../pages/data_walas.php',     'icon' => 'bi-person-badge-fill',     'color' => 'ico-amber'],
            ['name' => 'Manajemen User',       'desc' => 'Akun login seluruh pengguna', 'url' => 'users/index.php',             'icon' => 'bi-person-lines-fill',     'color' => 'ico-indigo'],
            ['name' => 'Manajemen Role',       'desc' => 'Hak akses & multi-role',      'url' => 'role/index.php',              'icon' => 'bi-person-gear',           'color' => 'ico-purple'],
        ],
    ],
    'bidang' => [
        'title' => 'Portal Bidang & Unit',
        'short' => 'Portal Bidang',
        'icon'  => 'bi-grid-1x2-fill',
        'items' => [
            ['name' => 'Wakasek Kurikulum',    'desc' => 'SPA rapor, jadwal & mapel',   'url' => 'kurikulum/index.php',         'icon' => 'bi-mortarboard-fill',      'color' => 'ico-emerald'],
            ['name' => 'Wakasek Kesiswaan',    'desc' => 'SPA kesiswaan & pembinaan',   'url' => 'kesiswaan/index.php',         'icon' => 'bi-award-fill',            'color' => 'ico-blue'],
            ['name' => 'Wakasek Sarpras',      'desc' => 'SPA aset & laporan rusak',    'url' => 'sarpras/index.php',           'icon' => 'bi-building-gear',         'color' => 'ico-teal'],
            ['name' => 'Dashboard TU',         'desc' => 'Persuratan & administrasi',   'url' => 'tu/index.php',                'icon' => 'bi-envelope-paper-fill',   'color' => 'ico-sky'],
            ['name' => 'Dashboard SDM',        'desc' => 'Monitoring guru & kepegawaian','url' => 'sdm/index.php',               'icon' => 'bi-person-lines-fill',     'color' => 'ico-emerald'],
            ['name' => 'Dashboard BK',         'desc' => 'SPA bimbingan & konseling',   'url' => 'bp/index.php',                'icon' => 'bi-heart-pulse-fill',      'color' => 'ico-rose'],
            ['name' => 'Dashboard Kajur',      'desc' => 'Monitoring ketua jurusan',    'url' => 'kajur/index.php',             'icon' => 'bi-diagram-3-fill',        'color' => 'ico-slate'],
            ['name' => 'Hubungan Industri',    'desc' => 'PKL, DUDI & BKK Hubin',       'url' => '../hubin/index.php',          'icon' => 'bi-building-fill',         'color' => 'ico-indigo'],
            ['name' => 'ePerpus Digital',      'desc' => 'SPA perpustakaan & flipbook', 'url' => '../perpus/index.php',         'icon' => 'bi-book-half',             'color' => 'ico-emerald'],
            ['name' => 'Manajemen Media',      'desc' => 'SPA foto siswa & ML studio',  'url' => 'media/index.php',             'icon' => 'bi-camera-fill',           'color' => 'ico-amber'],
        ],
    ],
    'akademik' => [
        'title' => 'Akademik & Evaluasi',
        'short' => 'Akademik',
        'icon'  => 'bi-journal-check',
        'items' => [
            ['name' => 'e-Rapor',               'desc' => 'Pengolahan & cetak rapor',   'url' => '../dashboard/rapor/index.php','icon' => 'bi-file-earmark-bar-graph-fill','color' => 'ico-emerald'],
            ['name' => 'Leger Nilai',           'desc' => 'Rekap leger nilai kelas',    'url' => '../pages/leger/index.php',    'icon' => 'bi-file-earmark-text-fill','color' => 'ico-teal'],
            ['name' => 'Nilai Harian',          'desc' => 'Monitoring nilai harian',    'url' => 'nilaiharian/index.php',       'icon' => 'bi-calendar2-check-fill',  'color' => 'ico-sky'],
            ['name' => 'Manajemen Soal',        'desc' => 'Bank soal & ujian CBT',      'url' => 'banksoal/index.php',          'icon' => 'bi-journal-text',          'color' => 'ico-amber'],
            ['name' => 'Monitoring Evaluasi',   'desc' => 'Pantau ujian & quiz live',   'url' => 'monitoring_evaluasi.php',     'icon' => 'bi-broadcast',             'color' => 'ico-emerald'],
            ['name' => 'Manajemen Ujian Praktek','desc'=> 'Nilai & jadwal uprak',       'url' => 'uprak/index.php',             'icon' => 'bi-clipboard2-check',      'color' => 'ico-amber'],
            ['name' => 'Manajemen PJJ',         'desc' => 'KBM daring & tugas online',  'url' => 'pjj/manajemen.php',           'icon' => 'bi-journal-code',          'color' => 'ico-slate'],
            ['name' => 'Observasi Pembelajaran','desc' => 'Supervisi & observasi PBM',  'url' => 'observasipbm/index.php',      'icon' => 'bi-clipboard-check-fill',  'color' => 'ico-blue'],
            ['name' => 'Manajemen Kelulusan',   'desc' => 'SKL & pengumuman lulus',     'url' => '../pages/kelulusan/index.php','icon' => 'bi-mortarboard',           'color' => 'ico-rose'],
        ],
    ],
    'kesiswaan' => [
        'title' => 'Disiplin, Kegiatan & Keuangan',
        'short' => 'Disiplin & RKAS',
        'icon'  => 'bi-shield-check',
        'items' => [
            ['name' => 'Manajemen Poin',        'desc' => 'Poin pelanggaran & prestasi','url' => '../pages/data_poin.php',      'icon' => 'bi-award-fill',            'color' => 'ico-slate'],
            ['name' => 'Satgas Kedisiplinan',   'desc' => 'Tim satgas & tata tertib',   'url' => 'satgas/index.php',            'icon' => 'bi-shield-fill-check',     'color' => 'ico-emerald'],
            ['name' => 'Manajemen Piket',       'desc' => 'Absensi & guru piket',       'url' => 'manage_piket.php',            'icon' => 'bi-kanban-fill',           'color' => 'ico-rose'],
            ['name' => 'Ekstrakurikuler',       'desc' => 'Data & nilai ekskul',        'url' => 'ekstra/index.php',            'icon' => 'bi-dribbble',              'color' => 'ico-sky'],
            ['name' => 'Pra-ARKAS',             'desc' => 'Perencanaan RKAS & pagu',    'url' => 'pra_arkas/index.php',         'icon' => 'bi-calculator-fill',       'color' => 'ico-amber'],
            ['name' => 'Pengumuman Kegiatan',   'desc' => 'Broadcast & surat PDF',      'url' => 'pengumuman_kegiatan.php',     'icon' => 'bi-megaphone-fill',        'color' => 'ico-rose'],
        ],
    ],
    'sistem' => [
        'title' => 'Sistem, Laporan & Server',
        'short' => 'Sistem & Server',
        'icon'  => 'bi-cpu-fill',
        'items' => [
            ['name' => 'Laporan Guru',          'desc' => 'Rekap aktivitas guru',       'url' => '../pages/guru.php',           'icon' => 'bi-file-person-fill',      'color' => 'ico-slate'],
            ['name' => 'Pengaturan Sistem',     'desc' => 'Konfigurasi & tahun ajaran', 'url' => 'settings.php',                'icon' => 'bi-gear-fill',             'color' => 'ico-slate'],
            ['name' => 'Backup Database',       'desc' => 'Unduh cadangan SQL aman',    'url' => 'backup_db.php',               'icon' => 'bi-database-fill-down',    'color' => 'ico-indigo'],
            ['name' => 'Hybrid VPS Ujian',      'desc' => 'Panel node & load ujian',    'url' => '../exam_node/panel.php',      'icon' => 'bi-hdd-network-fill',      'color' => 'ico-teal'],
            ['name' => 'Update Aplikasi',       'desc' => 'Sinkronisasi aman GitHub',   'url' => 'update_aplikasi.php',         'icon' => 'bi-cloud-arrow-down-fill', 'color' => 'ico-blue'],
        ],
    ],
];

$total_mod_count = 0;
foreach ($admin_groups as $g) $total_mod_count += count($g['items']);

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');

$cssVer = @filemtime(__DIR__ . '/../assets/css/admin-dashboard.css') ?: time();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin &bull; Gapura Pancawaluya &mdash; SMKN 1 Cikampek</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../assets/css/admin-dashboard.css?v=<?= $cssVer ?>" rel="stylesheet">
</head>
<body class="adm-body">
<div class="pw-ribbon"></div>
<div id="admBackdrop" class="adm-backdrop"></div>

<div class="adm-shell">
    <!-- SIDEBAR ADMIN (SERAGAM GAPURA PANCAWALUYA) -->
    <aside id="admSidebar" class="adm-sidebar">
        <div class="adm-sb-brand">
            <div class="adm-sb-brand-left">
                <span class="adm-sb-logos">
                    <img src="../assets/jabar.png" alt="Jabar" onerror="this.style.display='none'">
                    <img src="../assets/logo.png" alt="SMK" onerror="this.style.display='none'">
                </span>
                <div class="lh-sm adm-sb-brand-text">
                    <div class="fw-bold text-white" style="font-size:0.95rem;">Admin E-Poin</div>
                    <small style="font-size:0.65rem; color:#fde68a; letter-spacing:0.06em; font-weight:700;">GAPURA PANCAWALUYA</small>
                </div>
            </div>
            <button type="button" id="admBtnCollapse" class="adm-sb-collapse-btn d-none d-lg-inline-flex" title="Kecilkan Sidebar">
                <i class="bi bi-layout-sidebar-inset"></i>
            </button>
        </div>

        <nav class="adm-nav">
            <div class="adm-nav-label">Navigasi Modul</div>
            <button type="button" class="adm-nav-link active" data-adm-group="all" title="Semua Modul">
                <i class="bi bi-house-door-fill"></i><span class="nav-txt">Semua Modul</span>
                <span class="sb-badge"><?= $total_mod_count ?></span>
            </button>
            <?php foreach ($admin_groups as $gKey => $grp): ?>
            <button type="button" class="adm-nav-link" data-adm-group="<?= htmlspecialchars($gKey) ?>" title="<?= htmlspecialchars($grp['title']) ?>">
                <i class="bi <?= htmlspecialchars($grp['icon']) ?>"></i>
                <span class="nav-txt"><?= htmlspecialchars($grp['short'] ?? $grp['title']) ?></span>
                <span class="sb-badge"><?= count($grp['items']) ?></span>
            </button>
            <?php endforeach; ?>

            <div class="adm-nav-label">Pintasan Cepat</div>
            <a href="pengumuman_kegiatan.php" class="adm-nav-link" title="Kelola Pengumuman Kegiatan">
                <i class="bi bi-megaphone-fill"></i><span class="nav-txt">Kelola Pengumuman</span>
            </a>
            <a href="update_aplikasi.php" class="adm-nav-link" title="Update Aplikasi GitHub">
                <i class="bi bi-cloud-arrow-down-fill"></i><span class="nav-txt">Update Aplikasi</span>
            </a>
            <a href="backup_db.php" class="adm-nav-link" title="Backup Database">
                <i class="bi bi-database-fill-down"></i><span class="nav-txt">Backup Database</span>
            </a>
            <a href="settings.php" class="adm-nav-link" title="Pengaturan Sistem">
                <i class="bi bi-gear-fill"></i><span class="nav-txt">Pengaturan Sistem</span>
            </a>
        </nav>

        <div class="adm-sidebar-footer">
            <?php if ($has_multi_roles): ?>
                <a href="../pilih_role.php" class="adm-nav-link" style="background:rgba(255,255,255,0.08);" title="Ganti Role">
                    <i class="bi bi-arrow-left-right"></i><span class="nav-txt">Ganti Role</span>
                </a>
            <?php endif; ?>
            <a href="../logout.php" class="adm-nav-link" style="background:rgba(239,68,68,0.22); color:#fecaca;" onclick="return confirm('Yakin ingin keluar dari E-Poin?')" title="Keluar">
                <i class="bi bi-box-arrow-right"></i><span class="nav-txt">Keluar</span>
            </a>
        </div>
    </aside>

    <!-- KONTEN UTAMA -->
    <div class="adm-main">
        <header class="adm-topbar">
            <div class="d-flex align-items-center gap-2 min-w-0 flex-shrink-0">
                <button type="button" id="admBtnMenu" class="btn btn-outline-success btn-sm d-lg-none rounded-3" aria-label="Buka menu">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <div class="min-w-0">
                    <div id="admTopTitle" class="fw-bold text-truncate" style="color:var(--pw-forest); font-size:0.98rem;">
                        Selamat Datang, <?= htmlspecialchars($nama_admin) ?>
                    </div>
                    <div class="small text-muted text-truncate" style="font-size:0.74rem;">
                        <span id="admTopSub">Pusat Kontrol Administrator</span> &bull; SMKN 1 Cikampek &bull; <?= $total_mod_count ?> Modul
                    </div>
                </div>
            </div>

            <?php if ($pk_active_count > 0):
                $pkFirst = $pk_active_items[0];
                $pkMeta  = pengumuman_kegiatan_countdown_meta($pkFirst['tanggal_kegiatan'], $pkFirst['tanggal_selesai'] ?? null);
                $pkTgl   = date('d M Y', strtotime($pkFirst['tanggal_kegiatan']));
            ?>
            <button type="button"
                class="d-none d-lg-flex align-items-center gap-2 border rounded-pill px-3 py-1 text-start min-w-0 mx-auto"
                style="background:#fffbeb; border-color:#fcd34d !important; max-width:440px; cursor:pointer;"
                data-bs-toggle="modal" data-bs-target="#modalPengumumanAdmin"
                title="Klik untuk melihat detail pengumuman kegiatan">
                <span style="font-size:0.9rem; flex-shrink:0;">&#128226;</span>
                <span class="badge rounded-pill flex-shrink-0" style="background:<?= htmlspecialchars($pkMeta['bg']) ?>; color:<?= htmlspecialchars($pkMeta['fg']) ?>; font-size:0.66rem;">
                    <?= htmlspecialchars($pkMeta['label']) ?>
                </span>
                <span class="fw-bold text-dark text-truncate" style="font-size:0.8rem;">
                    <?= htmlspecialchars($pkFirst['judul']) ?>
                </span>
                <span class="text-muted flex-shrink-0" style="font-size:0.72rem;"><?= htmlspecialchars($pkTgl) ?></span>
                <?php if ($pk_active_count > 1): ?>
                    <span class="badge rounded-pill bg-warning text-dark flex-shrink-0" style="font-size:0.66rem;">+<?= $pk_active_count - 1 ?></span>
                <?php endif; ?>
            </button>
            <?php endif; ?>

            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                <?php if ($pk_active_count > 0): ?>
                <button type="button" class="btn btn-warning btn-sm rounded-pill px-2 d-lg-none d-inline-flex align-items-center gap-1 fw-bold" data-bs-toggle="modal" data-bs-target="#modalPengumumanAdmin" title="Pengumuman Kegiatan">
                    <i class="bi bi-megaphone-fill"></i><span><?= $pk_active_count ?></span>
                </button>
                <?php endif; ?>
                <a href="update_aplikasi.php" class="btn btn-warning btn-sm rounded-pill px-3 fw-bold d-none d-lg-inline-flex align-items-center gap-1">
                    <i class="bi bi-cloud-arrow-down-fill"></i>Update
                </a>
                <a href="backup_db.php" class="btn btn-light border btn-sm rounded-pill px-3 fw-semibold d-none d-xl-inline-flex align-items-center gap-1">
                    <i class="bi bi-database-fill-down text-primary"></i>Backup DB
                </a>
                <button type="button" class="btn btn-outline-success btn-sm rounded-pill px-3 d-inline-flex align-items-center gap-2 fw-semibold" data-bs-toggle="modal" data-bs-target="#modalOnlineUsers">
                    <span class="pulse-dot"></span>
                    <span id="onlineTopCount"><?= (int)$online_summary['total'] ?></span>
                    <span class="d-none d-sm-inline">Online</span>
                </button>
            </div>
        </header>

        <main class="adm-content">
            <!-- 4 KPI Ringkas -->
            <div class="row g-3 mb-4">
                <div class="col-6 col-xl-3">
                    <div class="adm-kpi-card d-flex align-items-center gap-3">
                        <span class="adm-kpi-ico ico-blue text-white"><i class="bi bi-people-fill"></i></span>
                        <div class="min-w-0">
                            <div class="adm-kpi-val"><?= number_format($kpi_siswa) ?></div>
                            <div class="adm-kpi-lbl text-truncate">Total Siswa</div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-xl-3">
                    <div class="adm-kpi-card d-flex align-items-center gap-3">
                        <span class="adm-kpi-ico ico-emerald text-white"><i class="bi bi-person-workspace"></i></span>
                        <div class="min-w-0">
                            <div class="adm-kpi-val"><?= number_format($kpi_guru) ?></div>
                            <div class="adm-kpi-lbl text-truncate">Total Guru</div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-xl-3">
                    <div class="adm-kpi-card d-flex align-items-center gap-3">
                        <span class="adm-kpi-ico ico-amber text-white"><i class="bi bi-house-door-fill"></i></span>
                        <div class="min-w-0">
                            <div class="adm-kpi-val"><?= number_format($kpi_kelas) ?></div>
                            <div class="adm-kpi-lbl text-truncate">Total Kelas</div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-xl-3">
                    <div class="adm-kpi-card d-flex align-items-center gap-3" role="button" data-bs-toggle="modal" data-bs-target="#modalOnlineUsers" title="Klik untuk melihat daftar user yang sedang online">
                        <span class="adm-kpi-ico ico-teal text-white"><i class="bi bi-broadcast"></i></span>
                        <div class="min-w-0">
                            <div class="adm-kpi-val text-success" id="onlineTotalCount"><?= (int)$online_summary['total'] ?></div>
                            <div class="adm-kpi-lbl text-truncate">User Online</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Grid Modul Terkelompok (SPA Filterable) -->
            <div id="admModulesWrap">
                <?php foreach ($admin_groups as $gKey => $grp): ?>
                <section class="adm-group-section mb-4" data-group="<?= htmlspecialchars($gKey) ?>">
                    <div class="adm-group-title">
                        <i class="bi <?= htmlspecialchars($grp['icon']) ?> text-success"></i>
                        <span><?= htmlspecialchars($grp['title']) ?></span>
                    </div>
                    <div class="row g-3">
                        <?php foreach ($grp['items'] as $it):
                            $searchStr = strtolower($it['name'] . ' ' . $it['desc'] . ' ' . $grp['title']);
                        ?>
                        <div class="col-6 col-md-4 col-xl-3 adm-mod-col" data-search="<?= htmlspecialchars($searchStr, ENT_QUOTES, 'UTF-8') ?>">
                            <a href="<?= htmlspecialchars($it['url'], ENT_QUOTES, 'UTF-8') ?>" class="adm-mod-card">
                                <span class="adm-mod-ico <?= htmlspecialchars($it['color']) ?>">
                                    <i class="bi <?= htmlspecialchars($it['icon']) ?>"></i>
                                </span>
                                <div class="min-w-0 flex-grow-1">
                                    <div class="adm-mod-name"><?= htmlspecialchars($it['name']) ?></div>
                                    <div class="adm-mod-desc"><?= htmlspecialchars($it['desc']) ?></div>
                                </div>
                            </a>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </section>
                <?php endforeach; ?>

                <div id="admSearchEmpty" class="text-center py-5 text-muted d-none">
                    <i class="bi bi-search display-6 opacity-50 d-block mb-2"></i>
                    Tidak ada modul yang cocok dengan kata kunci pencarian.
                </div>
            </div>

            <footer class="pw-footer mt-4 pt-3 text-center">
                &copy; <?= date('Y') ?> SMK Negeri 1 Cikampek &bull; Gapura Pancawaluya Jawa Barat &times; Era Industri 5.0
            </footer>
        </main>
    </div>
</div>

<!-- Modal Detail Pengumuman Kegiatan -->
<?php if ($pk_active_count > 0): ?>
<div class="modal fade" id="modalPengumumanAdmin" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius:16px; overflow:hidden;">
            <div class="modal-header" style="background:linear-gradient(125deg,#043326,#065f46); color:#fff;">
                <div>
                    <h5 class="modal-title fw-bold mb-0"><i class="bi bi-megaphone-fill text-warning me-2"></i>Pengumuman Kegiatan (<?= $pk_active_count ?>)</h5>
                    <small class="text-white-50">Pengumuman aktif H-2 s.d. Hari H</small>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body bg-light">
                <?= pengumuman_kegiatan_render_banner($conn, 'admin', '') ?>
            </div>
            <div class="modal-footer bg-white">
                <a href="pengumuman_kegiatan.php" class="btn btn-warning btn-sm rounded-pill px-3 fw-bold">
                    <i class="bi bi-pencil-square me-1"></i>Kelola Pengumuman
                </a>
                <button type="button" class="btn btn-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Modal Daftar User Sedang Online -->
<div class="modal fade" id="modalOnlineUsers" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius:16px; overflow:hidden;">
            <div class="modal-header bg-success text-white">
                <div>
                    <h5 class="modal-title fw-bold mb-0"><i class="bi bi-broadcast me-2"></i>Daftar User Sedang Online</h5>
                    <small class="text-white-50">Aktif dalam 5 menit terakhir (auto-refresh setiap 30 detik)</small>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th class="text-center" style="width:45px;">No</th>
                                <th>Nama &amp; Username</th>
                                <th class="text-center">Role</th>
                                <th>Halaman Terakhir</th>
                                <th class="text-center">Aktif</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyOnlineUsers">
                            <?php if (empty($online_summary['users'])): ?>
                                <tr><td colspan="5" class="text-center text-muted py-4">Belum ada user online tercatat.</td></tr>
                            <?php else: $noOn = 1; foreach ($online_summary['users'] as $ou): ?>
                                <tr>
                                    <td class="text-center text-muted"><?= $noOn++ ?></td>
                                    <td>
                                        <div class="fw-semibold text-dark"><?= htmlspecialchars($ou['nama_user']) ?></div>
                                        <div class="text-muted" style="font-size:0.75rem;"><code><?= htmlspecialchars($ou['username']) ?></code></div>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge bg-primary-subtle text-primary rounded-pill px-2">
                                            <?= htmlspecialchars(ucwords(str_replace('_', ' ', $ou['level']))) ?>
                                        </span>
                                    </td>
                                    <td class="text-muted text-truncate" style="max-width:220px;" title="<?= htmlspecialchars($ou['last_page']) ?>">
                                        <?= htmlspecialchars($ou['last_page'] ?: '-') ?>
                                    </td>
                                    <td class="text-center text-nowrap text-success fw-semibold"><?= htmlspecialchars($ou['last_activity']) ?></td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-outline-success btn-sm rounded-pill px-3" onclick="refreshOnlineUsers(true)">
                    <i class="bi bi-arrow-clockwise me-1"></i>Refresh
                </button>
                <button type="button" class="btn btn-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function(){
    const sidebar  = document.getElementById('admSidebar');
    const backdrop = document.getElementById('admBackdrop');
    const btnMenu  = document.getElementById('admBtnMenu');
    const btnCol   = document.getElementById('admBtnCollapse');
    const inpSearch= document.getElementById('admSearchMod');
    const topSub   = document.getElementById('admTopSub');
    const emptyBox = document.getElementById('admSearchEmpty');

    let activeGroup = 'all';

    function toggleDrawer(open) {
        const isOpen = typeof open === 'boolean' ? open : !sidebar.classList.contains('open');
        sidebar.classList.toggle('open', isOpen);
        backdrop.classList.toggle('show', isOpen);
    }
    if (btnMenu) btnMenu.addEventListener('click', () => toggleDrawer());
    if (backdrop) backdrop.addEventListener('click', () => toggleDrawer(false));

    function syncCollapseTitle() {
        if (!btnCol) return;
        const c = document.body.classList.contains('adm-sb-collapsed');
        btnCol.title = c ? 'Perlebar Sidebar' : 'Kecilkan Sidebar';
    }
    if (localStorage.getItem('adm_sb_collapsed') === '1') {
        document.body.classList.add('adm-sb-collapsed');
    }
    syncCollapseTitle();
    if (btnCol) {
        btnCol.addEventListener('click', () => {
            const c = document.body.classList.toggle('adm-sb-collapsed');
            localStorage.setItem('adm_sb_collapsed', c ? '1' : '0');
            syncCollapseTitle();
        });
    }

    function applyFilter() {
        const q = (inpSearch ? inpSearch.value : '').trim().toLowerCase();
        let totalShown = 0;
        document.querySelectorAll('.adm-group-section').forEach(sec => {
            const matchGrp = (activeGroup === 'all') || (sec.dataset.group === activeGroup);
            let secShown = 0;
            sec.querySelectorAll('.adm-mod-col').forEach(col => {
                const matchQ = !q || (col.dataset.search || '').includes(q);
                const show = matchGrp && matchQ;
                col.style.display = show ? '' : 'none';
                if (show) { secShown++; totalShown++; }
            });
            sec.style.display = (matchGrp && secShown > 0) ? '' : 'none';
        });
        if (emptyBox) emptyBox.classList.toggle('d-none', totalShown > 0);
        const cntEl = document.getElementById('admShownCount');
        if (cntEl) cntEl.textContent = totalShown;
    }

    document.querySelectorAll('.adm-nav-link[data-adm-group]').forEach(btn => {
        btn.addEventListener('click', () => {
            activeGroup = btn.dataset.admGroup || 'all';
            document.querySelectorAll('.adm-nav-link[data-adm-group]').forEach(b => b.classList.toggle('active', b === btn));
            if (topSub) topSub.textContent = activeGroup === 'all' ? 'Pusat Kontrol Administrator' : btn.title;
            toggleDrawer(false);
            applyFilter();
        });
    });

    if (inpSearch) {
        inpSearch.addEventListener('input', applyFilter);
    }
})();

function escOnlineHtml(s) {
    return String(s || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}
function fmtRoleName(r) {
    return String(r || 'user').replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase());
}
function refreshOnlineUsers(manual) {
    const ico = document.getElementById('icoRefreshOnline');
    if (manual && ico) ico.classList.add('opacity-50');
    fetch('admin.php?ajax_online=1', { cache: 'no-store' })
        .then(r => r.json())
        .then(data => {
            if (!data) return;
            const n = Number(data.total || 0);
            const totalEl = document.getElementById('onlineTotalCount');
            const topEl   = document.getElementById('onlineTopCount');
            const chkEl   = document.getElementById('onlineLastCheck');
            const badgesEl= document.getElementById('onlineRoleBadges');
            const tbodyEl = document.getElementById('tbodyOnlineUsers');

            if (totalEl) totalEl.textContent = n;
            if (topEl)   topEl.textContent   = n;
            if (chkEl)   chkEl.textContent   = data.checked || '';

            if (badgesEl) {
                const byRole = data.by_role || {};
                badgesEl.innerHTML = Object.keys(byRole).map(k =>
                    `<span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-1">${escOnlineHtml(fmtRoleName(k))}: <strong>${Number(byRole[k])}</strong></span>`
                ).join('');
            }
            if (tbodyEl) {
                const users = Array.isArray(data.users) ? data.users : [];
                if (users.length === 0) {
                    tbodyEl.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-4">Belum ada user online tercatat.</td></tr>';
                } else {
                    tbodyEl.innerHTML = users.map((u, idx) => `
                        <tr>
                            <td class="text-center text-muted">${idx + 1}</td>
                            <td>
                                <div class="fw-semibold text-dark">${escOnlineHtml(u.nama_user)}</div>
                                <div class="text-muted" style="font-size:0.75rem;"><code>${escOnlineHtml(u.username)}</code></div>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-primary-subtle text-primary rounded-pill px-2">${escOnlineHtml(fmtRoleName(u.level))}</span>
                            </td>
                            <td class="text-muted text-truncate" style="max-width:220px;" title="${escOnlineHtml(u.last_page)}">${escOnlineHtml(u.last_page || '-')}</td>
                            <td class="text-center text-nowrap text-success fw-semibold">${escOnlineHtml(u.last_activity)}</td>
                        </tr>
                    `).join('');
                }
            }
        })
        .catch(() => {})
        .finally(() => { if (ico) ico.classList.remove('opacity-50'); });
}
setInterval(() => refreshOnlineUsers(false), 30000);
</script>
</body>
</html>
