<?php
/**
 * Dashboard Bimbingan & Konseling (BK/BP) — SPA Modular Shell
 * - Initial load hanya menjalankan query shell KPI + tab aktif (Ringkasan).
 * - Tab Kotak Saran dimuat secara lazy-load via ajax_bk_dashboard.php.
 * - Detail biodata, alamat, & presensi siswa tersedia di menu Detail Siswa (biodata_siswa.php).
 */
session_start();
include '../../config/koneksi.php';
include '../../includes/bk_kotak_saran_db.php';

$session_level = strtolower(trim((string)($_SESSION['level'] ?? '')));
$session_roles = isset($_SESSION['roles']) && is_array($_SESSION['roles'])
    ? array_map(function ($r) { return strtolower(trim((string)$r)); }, $_SESSION['roles'])
    : [];
$allowed_bk_roles = ['bk', 'bp', 'guru_bk', 'admin'];
$has_bk_access = in_array($session_level, $allowed_bk_roles, true) || !empty(array_intersect($session_roles, $allowed_bk_roles));
if (!$has_bk_access) {
    header("Location: ../../login.php");
    exit;
}
$has_multi_roles = count($session_roles) > 1;

bk_kotak_saran_ensure_tables($conn);

$nama_user   = $_SESSION['nama_user'] ?? 'Guru BK';
$currentPage = basename($_SERVER['SCRIPT_NAME']);

// Muat hanya data shell KPI + tab Ringkasan (tab Saran lazy-load via SPA)
$bk_load_tabs = ['shell', 'ringkasan'];
require __DIR__ . '/api/data_loader.php';

$bkCssVer = @filemtime(__DIR__ . '/../../assets/css/bk-dashboard.css') ?: time();
$bkJsVer  = @filemtime(__DIR__ . '/../../assets/js/bk-dashboard.js') ?: time();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard BK — Gapura Pancawaluya</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="../../assets/css/bk-dashboard.css?v=<?= $bkCssVer ?>" rel="stylesheet">
</head>
<body>
<?php
require_once __DIR__ . '/_layout.php';
bk_render_shell_start('index.php', 'Dashboard Bimbingan & Konseling', ['saran_baru' => (int)($rekap_saran['baru'] ?? 0)]);
require_once __DIR__ . '/../../includes/pengumuman_kegiatan_db.php';
echo pengumuman_kegiatan_render_banner($conn, 'bk', '../pengumuman_kegiatan.php');
?>
    <!-- HERO PANCAWALUYA -->
    <section class="bk-hero">
        <div class="bk-hero-inner">
            <div>
                <div class="pw-eyebrow"><i class="bi bi-stars"></i> Gapura Pancawaluya &bull; Dinas Pendidikan Jawa Barat</div>
                <h1>Dashboard Bimbingan &amp; Konseling</h1>
                <p>Layanan pendampingan karakter peserta didik, pemantauan alamat &amp; presensi siswa, serta rekapitulasi kotak saran kelas aman di SMKN 1 Cikampek.</p>
                <div class="pw-pillars">
                    <span class="pw-pillar-chip"><i class="bi bi-circle-fill"></i> Cageur</span>
                    <span class="pw-pillar-chip"><i class="bi bi-circle-fill"></i> Bageur</span>
                    <span class="pw-pillar-chip"><i class="bi bi-circle-fill"></i> Bener</span>
                    <span class="pw-pillar-chip"><i class="bi bi-circle-fill"></i> Pinter</span>
                    <span class="pw-pillar-chip"><i class="bi bi-circle-fill"></i> Singer</span>
                </div>
            </div>
            <div class="bk-quick-actions">
                <a href="input_catatan.php" class="btn btn-pw-gold"><i class="bi bi-plus-circle-fill me-1"></i> Catatan Konseling</a>
                <a href="home_visit.php" class="btn btn-light text-success"><i class="bi bi-house-heart me-1"></i> Home Visit</a>
                <a href="surat_panggilan.php" class="btn btn-outline-light"><i class="bi bi-envelope-paper me-1"></i> Surat Panggilan</a>
            </div>
        </div>
    </section>

    <!-- 5 KPI CARDS -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4 col-xl">
            <div class="bk-kpi d-flex align-items-center justify-content-between gap-2">
                <div>
                    <div class="bk-kpi-label">Total Siswa</div>
                    <div class="bk-kpi-val text-dark"><?= number_format($total_siswa) ?></div>
                    <div class="bk-kpi-sub">Terdata aktif</div>
                </div>
                <div class="bk-kpi-icon" style="background:#e6f6f0;color:#065f46;"><i class="bi bi-people-fill"></i></div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl">
            <div class="bk-kpi kpi-teal d-flex align-items-center justify-content-between gap-2">
                <div>
                    <div class="bk-kpi-label">Pemantauan</div>
                    <div class="bk-kpi-val text-info"><?= number_format($jumlah_pemantauan) ?></div>
                    <div class="bk-kpi-sub">Poin 10 &ndash; 29</div>
                </div>
                <div class="bk-kpi-icon" style="background:#e0f2fe;color:#0284c7;"><i class="bi bi-binoculars-fill"></i></div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl">
            <div class="bk-kpi kpi-danger d-flex align-items-center justify-content-between gap-2">
                <div>
                    <div class="bk-kpi-label">Perhatian Khusus</div>
                    <div class="bk-kpi-val text-danger"><?= number_format($jumlah_perhatian_khusus) ?></div>
                    <div class="bk-kpi-sub">Poin &ge; 30</div>
                </div>
                <div class="bk-kpi-icon" style="background:#fee2e2;color:#b91c1c;"><i class="bi bi-exclamation-octagon-fill"></i></div>
            </div>
        </div>
        <div class="col-6 col-md-6 col-xl">
            <div class="bk-kpi kpi-gold d-flex align-items-center justify-content-between gap-2">
                <div>
                    <div class="bk-kpi-label">Kasus Aktif</div>
                    <div class="bk-kpi-val text-warning"><?= number_format($jumlah_kasus_aktif) ?></div>
                    <div class="bk-kpi-sub">Dalam proses</div>
                </div>
                <div class="bk-kpi-icon" style="background:#fef3c7;color:#d97706;"><i class="bi bi-folder-symlink-fill"></i></div>
            </div>
        </div>
        <div class="col-12 col-md-6 col-xl">
            <div class="bk-kpi d-flex align-items-center justify-content-between gap-2" style="cursor:pointer;" onclick="activateBkTab('tab-saran-btn')">
                <div>
                    <div class="bk-kpi-label">Kotak Saran &amp; Survei</div>
                    <div class="bk-kpi-val text-success"><?= number_format($rekap_saran['total']) ?></div>
                    <div class="bk-kpi-sub"><?= $rekap_saran['baru'] > 0 ? $rekap_saran['baru'] . ' belum dibaca' : 'Semua sudah ditinjau' ?></div>
                </div>
                <div class="bk-kpi-icon" style="background:#d1fae5;color:#065f46;"><i class="bi bi-chat-heart-fill"></i></div>
            </div>
        </div>
    </div>

    <!-- MAIN TABS -->
    <ul class="nav nav-tabs bk-tabs" id="bkMainTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="tab-ringkasan-btn" data-bs-toggle="tab" data-bs-target="#tab-ringkasan" data-bk-tab="ringkasan" type="button" role="tab">
                <i class="bi bi-speedometer2"></i> Ringkasan &amp; Poin Siswa
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="tab-ews-btn" data-bs-toggle="tab" data-bs-target="#tab-ews" data-bk-tab="ews" type="button" role="tab">
                <i class="bi bi-cpu-fill"></i> Deteksi Dini (ML / EWS)
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="tab-saran-btn" data-bs-toggle="tab" data-bs-target="#tab-saran" data-bk-tab="saran" type="button" role="tab">
                <i class="bi bi-chat-heart-fill"></i> Rekap Kotak Saran &amp; Survei Kelas Aman
                <span class="badge rounded-pill <?= $rekap_saran['baru'] > 0 ? 'bg-danger' : 'bg-light text-dark' ?>"><?= $rekap_saran['total'] ?></span>
            </button>
        </li>
    </ul>

    <div class="tab-content">
        <div class="tab-pane fade show active" id="tab-ringkasan" role="tabpanel" data-loaded="1">
            <?php include __DIR__ . '/modules/tab_ringkasan.php'; ?>
        </div>

        <div class="tab-pane fade" id="tab-ews" role="tabpanel" data-loaded="0"></div>

        <div class="tab-pane fade" id="tab-saran" role="tabpanel" data-loaded="0"></div>
    </div>
<?php bk_render_shell_end(); ?>

<?php include __DIR__ . '/partials/modals.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="../../assets/js/bk-dashboard.js?v=<?= $bkJsVer ?>"></script>
<script src="../../assets/js/kotak-saran-unit.js?v=<?= @filemtime(__DIR__ . '/../../assets/js/kotak-saran-unit.js') ?: time() ?>"></script>
</body>
</html>