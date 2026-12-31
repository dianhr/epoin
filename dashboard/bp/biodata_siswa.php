<?php
/**
 * Detail Biodata Siswa (Read-Only) — Role BK/BP (SPA Modular)
 * Menampilkan biodata lengkap siswa (Dapodik, orang tua, alamat, presensi) tanpa fitur edit/hapus.
 */
session_start();
include '../../config/koneksi.php';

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

$daftar_kelas = [];
if ($rk = @$conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas ASC")) {
    while ($r = $rk->fetch_assoc()) $daftar_kelas[] = $r;
}

$bkCssVer = @filemtime(__DIR__ . '/../../assets/css/bk-dashboard.css') ?: time();
$bioJsVer = @filemtime(__DIR__ . '/../../assets/js/bk-biodata-siswa.js') ?: time();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Biodata Siswa — Bimbingan Konseling</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../../assets/css/bk-dashboard.css?v=<?= $bkCssVer ?>" rel="stylesheet">
    <style>
        .bk-bio-grid {
            display: grid;
            grid-template-columns: 320px minmax(0, 1fr);
            gap: 18px;
            align-items: start;
        }
        @media (max-width: 991.98px) {
            .bk-bio-grid { grid-template-columns: 1fr; }
        }
        .bk-bio-sidebar-card {
            position: sticky;
            top: 72px;
            max-height: calc(100vh - 96px);
            display: flex;
            flex-direction: column;
            background: #fff;
            border: 1px solid #e5e7df;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(4, 51, 42, .045);
        }
        @media (max-width: 991.98px) {
            .bk-bio-sidebar-card { position: static; max-height: 430px; }
        }
        .bk-bio-list {
            flex: 1;
            overflow-y: auto;
            padding: 8px;
        }
        .bk-bio-item {
            width: 100%;
            text-align: left;
            background: #fff;
            border: 1px solid #edf2ee;
            border-radius: 11px;
            padding: 9px 12px;
            margin-bottom: 5px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            cursor: pointer;
            transition: all .15s ease;
        }
        .bk-bio-item:hover {
            background: #f0fdf4;
            border-color: #86efac;
        }
        .bk-bio-item.active {
            background: linear-gradient(135deg, #065f46, #0f766e);
            border-color: #065f46;
            color: #fff;
        }
        .bk-bio-item.active .text-muted {
            color: rgba(255, 255, 255, .78) !important;
        }
        @media print {
            .bk-bio-grid { display: block !important; }
            .bk-bio-sidebar-card { display: none !important; }
        }
    </style>
</head>
<body>
<?php
require_once __DIR__ . '/_layout.php';
bk_render_shell_start('biodata_siswa.php', 'Detail Biodata Siswa (Read-Only)');
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
    <div>
        <h4 class="fw-bold mb-0"><i class="bi bi-person-vcard-fill text-success me-2"></i>Detail Biodata Siswa</h4>
        <div class="small text-muted">Lihat biodata lengkap siswa (identitas, orang tua, alamat, &amp; presensi) secara <strong>read-only</strong> tanpa ubah/hapus.</div>
    </div>
    <div class="d-flex align-items-center gap-2">
        <select id="bkBioPeriode" class="form-select form-select-sm rounded-pill px-3" style="width:auto;" title="Periode ringkasan presensi">
            <option value="semua" selected>Presensi: Semua</option>
            <option value="30_hari">30 Hari Terakhir</option>
            <option value="bulan_ini">Bulan Ini</option>
            <option value="hari_ini">Hari Ini</option>
        </select>
    </div>
</div>

<div class="bk-bio-grid">
    <!-- PANEL KIRI: CARI & PILIH SISWA -->
    <div class="bk-bio-sidebar-card no-print">
        <div class="px-3 py-2 border-bottom bg-light d-flex justify-content-between align-items-center">
            <span class="fw-bold small text-dark"><i class="bi bi-people-fill text-success me-1"></i>Daftar Siswa</span>
            <span class="badge bg-success-subtle text-success rounded-pill" id="bkBioCountBadge">...</span>
        </div>
        <div class="p-2 border-bottom bg-white d-flex flex-column gap-2">
            <select id="bkBioFilterKelas" class="form-select form-select-sm rounded-3">
                <option value="0">Semua Kelas</option>
                <?php foreach ($daftar_kelas as $kl): ?>
                    <option value="<?= (int)$kl['id_kelas'] ?>"><?= htmlspecialchars($kl['nama_kelas']) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="search" id="bkBioSearch" class="form-control form-control-sm rounded-pill px-3" placeholder="Cari nama / NIS / NISN...">
        </div>
        <div class="bk-bio-list" id="bkBioList"></div>
        <div id="bkBioPagination"></div>
    </div>

    <!-- PANEL KANAN: DETAIL BIODATA READ-ONLY -->
    <div class="bg-white border rounded-4 shadow-sm overflow-hidden">
        <div id="bkBioEmpty" class="text-center text-muted py-5 px-3">
            <div class="d-inline-flex align-items-center justify-content-center rounded-4 mb-3" style="width:64px;height:64px;background:#ecfdf5;color:#059669;font-size:1.8rem;">
                <i class="bi bi-person-vcard"></i>
            </div>
            <h5 class="fw-bold text-dark mb-1">Pilih Siswa di Sebelah Kiri</h5>
            <p class="small mb-0 mx-auto" style="max-width:420px;">
                Klik nama siswa untuk melihat detail biodata lengkap (identitas, orang tua/wali, alamat lengkap, dan ringkasan presensi).
            </p>
        </div>
        <div id="bkBioDetailBody" class="d-none"></div>
    </div>
</div>

<?php bk_render_shell_end(); ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="../../assets/js/bk-biodata-siswa.js?v=<?= $bioJsVer ?>"></script>
</body>
</html>
