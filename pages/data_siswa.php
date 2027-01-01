<?php
/**
 * Manajemen Data Siswa (Admin) — SPA Modular Shell
 * - Data tabel, filter live, pagination, & aksi akun dimuat asinkron via pages/api/data_siswa_api.php
 * - Optimasi foto 3 lapis: thumbnail ter-cache 96x96 (api/siswa_thumb.php), toggle Tampilkan Foto, & lightbox preview
 */
session_start();
date_default_timezone_set('Asia/Jakarta');

if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

require_once __DIR__ . '/../config/koneksi.php';

if (empty($_SESSION['csrf_data_siswa'])) {
    $_SESSION['csrf_data_siswa'] = bin2hex(random_bytes(16));
}
$csrf_token = $_SESSION['csrf_data_siswa'];

$initLimit   = isset($_GET['limit']) ? min(max(10, (int)$_GET['limit']), 200) : 25;
$initPage    = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$initKelas   = isset($_GET['filter_kelas']) ? (int)$_GET['filter_kelas'] : 0;
$initTingkat = trim((string)($_GET['filter_tingkat'] ?? ''));
$initJurusan = isset($_GET['filter_jurusan']) ? (int)$_GET['filter_jurusan'] : 0;
$initAkun    = trim((string)($_GET['filter_akun'] ?? ''));
$initQ       = trim((string)($_GET['q'] ?? ''));

$kelasList = [];
if ($rk = @$conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas ASC")) {
    while ($r = $rk->fetch_assoc()) $kelasList[] = $r;
}
$jurusanList = [];
if ($rj = @$conn->query("SELECT id_jurusan, nama_jurusan FROM jurusan ORDER BY nama_jurusan ASC")) {
    while ($r = $rj->fetch_assoc()) $jurusanList[] = $r;
}

$flash_msg  = $_SESSION['flash_message'] ?? '';
$flash_type = $_SESSION['flash_type'] ?? 'info';
unset($_SESSION['flash_message'], $_SESSION['flash_type']);

$jsVer = @filemtime(__DIR__ . '/../assets/js/admin-data-siswa.js') ?: time();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Data Siswa &mdash; Admin E-Poin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body {
            font-family: 'Plus Jakarta Sans', system-ui, sans-serif;
            background: #f3f6f4;
            color: #0f172a;
        }
        .pw-ribbon { height: 4px; background: linear-gradient(90deg, #065f46, #10b981, #f59e0b, #0284c7); }
        .ds-hero {
            background: linear-gradient(125deg, #04332a 0%, #065f46 58%, #0f766e 100%);
            color: #fff;
            border-radius: 20px;
            padding: 1.35rem 1.65rem;
            box-shadow: 0 12px 28px rgba(4, 51, 42, 0.18);
        }
        .ds-kpi {
            background: #fff;
            border: 1px solid #e2e8e4;
            border-radius: 16px;
            padding: 0.95rem 1.15rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.04);
        }
        .ds-kpi-ico {
            width: 42px; height: 42px; border-radius: 12px;
            display: inline-flex; align-items: center; justify-content: center;
            font-size: 1.15rem; flex-shrink: 0;
        }
        .ds-card {
            background: #fff;
            border: 1px solid #e2e8e4;
            border-radius: 18px;
            box-shadow: 0 4px 16px rgba(15, 23, 42, 0.04);
            overflow: hidden;
        }
        .ds-thumb {
            width: 44px;
            height: 44px;
            border-radius: 11px;
            object-fit: cover;
            border: 2px solid #e2e8f0;
            cursor: zoom-in;
            transition: transform .15s ease, border-color .15s ease;
        }
        .ds-thumb:hover {
            transform: scale(1.1);
            border-color: #059669;
        }
        .ds-avatar, .ds-avatar-btn {
            width: 42px;
            height: 42px;
            border-radius: 11px;
            color: #fff;
            font-weight: 800;
            font-size: 0.8rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: 0;
        }
        .ds-avatar-btn { cursor: pointer; }
        .ds-skel {
            height: 22px;
            border-radius: 8px;
            background: linear-gradient(90deg, #eef2f0 25%, #e2e8e5 50%, #eef2f0 75%);
            background-size: 200% 100%;
            animation: dsSkel 1.2s infinite;
        }
        @keyframes dsSkel { 0% { background-position: 200% 0; } 100% { background-position: -200% 0; } }
    </style>
</head>
<body>
<div class="pw-ribbon"></div>

<div class="container-fluid py-4 px-3 px-md-4" style="max-width: 1520px;">
    <!-- HERO -->
    <div class="ds-hero d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <div class="small fw-bold text-warning text-uppercase mb-1" style="letter-spacing:0.06em;">
                <i class="bi bi-people-fill me-1"></i>Data Master Admin &bull; SPA Modular
            </div>
            <h3 class="fw-bold mb-1">Manajemen Data Siswa</h3>
            <div class="small opacity-75">Filter instan tanpa reload, thumbnail foto ter-cache super ringan, dan kelola akun login siswa secara cepat.</div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="tambah_siswa.php" class="btn btn-warning btn-sm fw-bold text-dark rounded-pill px-3">
                <i class="bi bi-person-plus-fill me-1"></i>Tambah Siswa
            </a>
            <a href="../dashboard/admin.php" class="btn btn-light btn-sm fw-bold text-success rounded-pill px-3">
                <i class="bi bi-arrow-left me-1"></i>Dashboard Admin
            </a>
        </div>
    </div>

    <!-- FLASH / TOAST HOST -->
    <div id="dsAlertHost">
        <?php if ($flash_msg !== ''): ?>
            <div class="alert alert-<?= htmlspecialchars($flash_type) ?> alert-dismissible fade show rounded-4 py-2 px-3 small mb-3" role="alert">
                <div><?= $flash_msg ?></div>
                <button type="button" class="btn-close btn-sm" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
    </div>

    <!-- 4 KARTU KPI -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <div class="ds-kpi">
                <div>
                    <div class="small text-muted fw-bold text-uppercase" style="font-size:0.7rem;">Total Siswa</div>
                    <div class="fs-3 fw-bold text-dark" id="kpiTotalSiswa">-</div>
                </div>
                <span class="ds-kpi-ico" style="background:#eff6ff;color:#2563eb;"><i class="bi bi-people-fill"></i></span>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="ds-kpi">
                <div>
                    <div class="small text-muted fw-bold text-uppercase" style="font-size:0.7rem;">Punya Akun Login</div>
                    <div class="fs-3 fw-bold text-success" id="kpiPunyaAkun">-</div>
                </div>
                <span class="ds-kpi-ico" style="background:#ecfdf5;color:#059669;"><i class="bi bi-person-check-fill"></i></span>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="ds-kpi">
                <div>
                    <div class="small text-muted fw-bold text-uppercase" style="font-size:0.7rem;">Sudah Upload Foto</div>
                    <div class="fs-3 fw-bold text-primary" id="kpiPunyaFoto">-</div>
                </div>
                <span class="ds-kpi-ico" style="background:#f0f9ff;color:#0284c7;"><i class="bi bi-camera-fill"></i></span>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="ds-kpi">
                <div>
                    <div class="small text-muted fw-bold text-uppercase" style="font-size:0.7rem;">Ketua Murid (KM)</div>
                    <div class="fs-3 fw-bold text-warning" id="kpiTotalKm">-</div>
                </div>
                <span class="ds-kpi-ico" style="background:#fffbeb;color:#d97706;"><i class="bi bi-award-fill"></i></span>
            </div>
        </div>
    </div>

    <!-- PANEL UTAMA SPA -->
    <div class="ds-card">
        <!-- Toolbar Filter Live -->
        <div class="p-3 border-bottom bg-light">
            <div class="row g-2 align-items-end">
                <div class="col-12 col-md-3">
                    <label class="form-label small fw-semibold mb-1" for="dsSearchQ">Cari Nama / NIS / NISN</label>
                    <input type="search" id="dsSearchQ" class="form-control form-control-sm" value="<?= htmlspecialchars($initQ) ?>" placeholder="Ketik untuk mencari instan...">
                </div>
                <div class="col-6 col-md-1">
                    <label class="form-label small fw-semibold mb-1" for="dsFilterTingkat">Tingkat</label>
                    <select id="dsFilterTingkat" class="form-select form-select-sm">
                        <option value="">Semua</option>
                        <option value="X" <?= $initTingkat === 'X' ? 'selected' : '' ?>>X</option>
                        <option value="XI" <?= $initTingkat === 'XI' ? 'selected' : '' ?>>XI</option>
                        <option value="XII" <?= $initTingkat === 'XII' ? 'selected' : '' ?>>XII</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold mb-1" for="dsFilterJurusan">Jurusan</label>
                    <select id="dsFilterJurusan" class="form-select form-select-sm">
                        <option value="0">Semua Jurusan</option>
                        <?php foreach ($jurusanList as $j): ?>
                            <option value="<?= (int)$j['id_jurusan'] ?>" <?= $initJurusan === (int)$j['id_jurusan'] ? 'selected' : '' ?>><?= htmlspecialchars($j['nama_jurusan']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold mb-1" for="dsFilterKelas">Kelas</label>
                    <select id="dsFilterKelas" class="form-select form-select-sm">
                        <option value="0">Semua Kelas</option>
                        <?php foreach ($kelasList as $k): ?>
                            <option value="<?= (int)$k['id_kelas'] ?>" <?= $initKelas === (int)$k['id_kelas'] ? 'selected' : '' ?>><?= htmlspecialchars($k['nama_kelas']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold mb-1" for="dsFilterAkun">Status Akun / Foto</label>
                    <select id="dsFilterAkun" class="form-select form-select-sm">
                        <option value="">Semua</option>
                        <option value="punya" <?= $initAkun === 'punya' ? 'selected' : '' ?>>Sudah Punya Akun</option>
                        <option value="belum" <?= $initAkun === 'belum' ? 'selected' : '' ?>>Belum Punya Akun</option>
                        <option value="foto" <?= $initAkun === 'foto' ? 'selected' : '' ?>>Sudah Ada Foto</option>
                        <option value="tanpa_foto" <?= $initAkun === 'tanpa_foto' ? 'selected' : '' ?>>Belum Ada Foto</option>
                    </select>
                </div>
                <div class="col-6 col-md-1">
                    <label class="form-label small fw-semibold mb-1" for="dsLimit">Baris</label>
                    <select id="dsLimit" class="form-select form-select-sm">
                        <?php foreach ([15, 25, 50, 100, 200] as $opt): ?>
                            <option value="<?= $opt ?>" <?= $initLimit === $opt ? 'selected' : '' ?>><?= $opt ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-1">
                    <button type="button" class="btn btn-outline-secondary btn-sm w-100" onclick="dsResetFilters()">Reset</button>
                </div>
            </div>
        </div>

        <!-- Bar Aksi Massal + Toggle Mode Foto -->
        <div class="px-3 py-2 border-bottom bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <button type="button" id="dsBtnBulkGen" class="btn btn-warning btn-sm text-dark rounded-pill px-3 fw-semibold" onclick="dsBulkGenerate()" disabled>
                    <i class="bi bi-people-fill me-1"></i>Bulk Generate Akun
                </button>
                <button type="button" id="dsBtnBulkDel" class="btn btn-outline-danger btn-sm rounded-pill px-3 fw-semibold" onclick="dsBulkDelete()" disabled>
                    <i class="bi bi-trash-fill me-1"></i>Hapus Terpilih
                </button>
                <span class="small fw-bold text-success" id="dsSelectedCount"></span>
            </div>
            <div class="d-flex align-items-center gap-3">
                <div class="form-check form-switch mb-0 small">
                    <input class="form-check-input" type="checkbox" id="dsTogglePhotos" checked>
                    <label class="form-check-label fw-semibold text-muted" for="dsTogglePhotos">
                        <i class="bi bi-image me-1"></i>Tampilkan Thumbnail Foto
                    </label>
                </div>
                <button type="button" class="btn btn-outline-success btn-sm rounded-pill px-3" onclick="dsLoadData(false)" title="Muat ulang data">
                    <i class="bi bi-arrow-clockwise"></i>
                </button>
            </div>
        </div>

        <!-- Tabel Responsif -->
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th style="width:40px;" class="text-center"><input type="checkbox" id="dsSelectAll" class="form-check-input"></th>
                        <th style="width:48px;" class="text-center">No</th>
                        <th style="width:66px;" class="text-center">Foto</th>
                        <th>Nama Siswa, NIS &amp; NISN</th>
                        <th>Kelas</th>
                        <th class="text-center">Agama</th>
                        <th class="text-center">KM</th>
                        <th>Status Akun</th>
                        <th class="text-center" style="width:230px;">Aksi</th>
                    </tr>
                </thead>
                <tbody id="dsTableBody">
                    <tr><td colspan="9" class="py-4"><div class="ds-skel"></div></td></tr>
                </tbody>
            </table>
        </div>

        <!-- Footer Pagination -->
        <div class="p-3 border-top bg-light d-flex flex-wrap justify-content-between align-items-center gap-2 small">
            <div class="text-muted" id="dsPageInfo">Memuat data siswa...</div>
            <ul class="pagination pagination-sm mb-0" id="dsPagination"></ul>
        </div>
    </div>
</div>

<!-- Modal Lightbox Preview Foto Resolusi Penuh -->
<div class="modal fade" id="dsPhotoModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 overflow-hidden">
            <div class="modal-header bg-dark text-white">
                <div>
                    <h6 class="modal-title fw-bold mb-0" id="dsPhotoModalTitle">Foto Siswa</h6>
                    <div class="small opacity-75" id="dsPhotoModalSub"></div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-center bg-light p-3">
                <img id="dsPhotoModalImg" src="" alt="Foto Siswa" class="img-fluid rounded-3 shadow-sm" style="max-height:65vh; object-fit:contain;">
            </div>
            <div class="modal-footer bg-white justify-content-between">
                <a id="dsPhotoModalUpload" href="#" class="btn btn-success btn-sm rounded-pill px-3">
                    <i class="bi bi-camera-fill me-1"></i>Ganti / Upload Foto
                </a>
                <button type="button" class="btn btn-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<script>
window.DS_SPA_CONFIG = <?= json_encode([
    'csrfToken'      => $csrf_token,
    'initialPage'    => $initPage,
    'initialLimit'   => $initLimit,
    'initialTingkat' => $initTingkat,
    'initialJurusan' => $initJurusan,
    'initialKelas'   => $initKelas,
    'initialAkun'    => $initAkun,
    'initialQ'       => $initQ,
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/admin-data-siswa.js?v=<?= $jsVer ?>"></script>
</body>
</html>
