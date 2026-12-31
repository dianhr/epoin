<?php
session_start();
require_once __DIR__ . '/../config/koneksi.php';

$level = strtolower(trim((string)($_SESSION['level'] ?? '')));
$roles = isset($_SESSION['roles']) && is_array($_SESSION['roles'])
    ? array_map(function ($r) { return strtolower(trim((string)$r)); }, $_SESSION['roles'])
    : [];
$is_walas_access = ($level === 'walas') || in_array('walas', $roles, true);
if (!$is_walas_access) {
    header('Location: ../login.php');
    exit;
}

$id_guru = isset($_SESSION['id_guru']) ? (int)$_SESSION['id_guru'] : 0;
if ($id_guru <= 0) {
    header('Location: index.php');
    exit;
}

if (file_exists(__DIR__ . '/../config/app_config.php')) {
    include __DIR__ . '/../config/app_config.php';
}

$currentPage = 'input_ekstrakurikuler.php';
$guruBase = '';
$rootBase = '../';

// Identitas guru & kelas perwalian (prioritas tb_walas, fallback guru.id_kelas)
$guru = ['nama_guru' => $_SESSION['nama_user'] ?? 'Wali Kelas', 'id_kelas' => 0, 'nama_kelas' => ''];
$stG = $conn->prepare("
    SELECT g.nama_guru,
           COALESCE(w.id_kelas, g.id_kelas, 0) AS id_kelas,
           k.nama_kelas
    FROM guru g
    LEFT JOIN tb_walas w ON w.id_guru = g.id_guru
    LEFT JOIN tb_kelas k ON k.id_kelas = COALESCE(w.id_kelas, g.id_kelas)
    WHERE g.id_guru = ?
    LIMIT 1
");
if ($stG) {
    $stG->bind_param('i', $id_guru);
    if ($stG->execute() && ($rg = $stG->get_result()->fetch_assoc())) {
        $guru = $rg;
    }
    $stG->close();
}

$walas_kelas_id   = (int)($guru['id_kelas'] ?? 0);
$nama_kelas_walas = trim((string)($guru['nama_kelas'] ?? ''));

// Tahun pelajaran & semester aktif
$tahun_pelajaran_aktif = '';
if ($resTh = @$conn->query("SELECT tahun_ajaran FROM tb_tahun_ajaran WHERE is_active = 1 LIMIT 1")) {
    if ($rt = $resTh->fetch_assoc()) {
        $tahun_pelajaran_aktif = trim((string)$rt['tahun_ajaran']);
    }
}
if ($tahun_pelajaran_aktif === '') {
    $y = (int)date('Y');
    $tahun_pelajaran_aktif = ((int)date('n') >= 7) ? ($y . '/' . ($y + 1)) : (($y - 1) . '/' . $y);
}
$semester_aktif = ((int)date('n') >= 7) ? 1 : 2;

// Master ekstrakurikuler (utama: tb_ekstrakurikuler, fallback: tb_ekstra)
$ekstrakurikuler_list = [];
$ekskul_map = [];
$ekskulTbl = '';
try {
    foreach (['tb_ekstrakurikuler', 'tb_ekstra'] as $candTbl) {
        $chkE = @$conn->query("SHOW TABLES LIKE '{$candTbl}'");
        if ($chkE && $chkE->num_rows > 0) {
            $ekskulTbl = $candTbl;
            break;
        }
    }
    if ($ekskulTbl !== '') {
        $resEk = $conn->query("SELECT id, nama_ekstra AS nama_ekstrakurikuler, deskripsi FROM `{$ekskulTbl}` ORDER BY nama_ekstra ASC");
        if ($resEk) {
            while ($re = $resEk->fetch_assoc()) {
                $ekstrakurikuler_list[] = $re;
                $ekskul_map[(string)$re['id']] = (string)$re['nama_ekstrakurikuler'];
            }
        }
    }
} catch (Throwable $e) {
    // Abaikan jika tabel ekstrakurikuler belum tersedia
}

// Daftar siswa & ekstrakurikuler terdaftar
$siswa_list = [];
$jml_terdaftar = 0;
if ($walas_kelas_id > 0) {
    $stS = $conn->prepare("
        SELECT s.id_siswa, s.nis, s.nama_siswa,
               GROUP_CONCAT(DISTINCT se.id_ekstrakurikuler ORDER BY se.id_ekstrakurikuler SEPARATOR ',') AS ekskul_terdaftar
        FROM tb_siswa s
        LEFT JOIN siswa_ekstrakurikuler se ON s.id_siswa = se.id_siswa
        WHERE s.id_kelas = ?
        GROUP BY s.id_siswa, s.nis, s.nama_siswa
        ORDER BY s.nama_siswa ASC
    ");
    if ($stS) {
        $stS->bind_param('i', $walas_kelas_id);
        if ($stS->execute()) {
            $resS = $stS->get_result();
            while ($rs = $resS->fetch_assoc()) {
                $siswa_list[] = $rs;
                if (!empty($rs['ekskul_terdaftar'])) $jml_terdaftar++;
            }
        }
        $stS->close();
    }
}
$total_siswa = count($siswa_list);
$jml_belum   = max(0, $total_siswa - $jml_terdaftar);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Input Ekstrakurikuler Siswa — E-Poin SMKN 1 Cikampek</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style-guru.css?v=<?= filemtime(__DIR__ . '/../assets/css/style-guru.css') ?>" rel="stylesheet">
    <style>
        .ekskul-hero {
            border-radius: 18px;
            padding: 20px 24px;
            color: #fff;
            background: linear-gradient(125deg, #043326 0%, #065f46 55%, #0d7a6c 100%);
            box-shadow: 0 10px 24px rgba(4, 51, 38, 0.16);
            margin-bottom: 18px;
        }
        .ekskul-kpi {
            background: #fff;
            border: 1px solid #e6ecf5;
            border-radius: 14px;
            padding: 14px 18px;
            height: 100%;
        }
    </style>
</head>
<body class="guru-dashboard-page">
    <nav class="navbar-fb d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center flex-grow-1">
            <button class="mobile-menu-btn me-2" id="sidebarToggleButton" type="button" aria-label="Buka menu navigasi" aria-controls="sidebar" aria-expanded="false" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <div class="welcome-text">
                <i class="fas fa-award me-2"></i>
                <?= htmlspecialchars($guru['nama_guru'] ?? 'Wali Kelas') ?>
                <?php if ($nama_kelas_walas !== ''): ?>
                    <span class="badge bg-success ms-2"><?= htmlspecialchars($nama_kelas_walas) ?></span>
                <?php endif; ?>
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="../logout.php" class="nav-icon" title="Logout" aria-label="Keluar"><i class="fas fa-sign-out-alt"></i></a>
        </div>
    </nav>

    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

    <div class="container-fb">
        <div class="sidebar" id="sidebar">
            <?php include __DIR__ . '/_sidebar.php'; ?>
        </div>

        <div class="flex-grow-1" style="min-width: 0;">
            <!-- Hero -->
            <div class="ekskul-hero d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <div class="small text-white-50 fw-semibold mb-1">
                        <i class="fas fa-star text-warning me-1"></i>WALI KELAS &amp; E-RAPOR &bull; GAPURA PANCAWALUYA
                    </div>
                    <h3 class="fw-bold mb-1">Input Ekstrakurikuler Siswa</h3>
                    <p class="mb-0 small text-white-50">
                        Kelas Perwalian: <strong class="text-white"><?= htmlspecialchars($nama_kelas_walas ?: 'Belum Terpetakan') ?></strong> &bull;
                        TA <strong class="text-white"><?= htmlspecialchars($tahun_pelajaran_aktif) ?></strong> &bull;
                        Data yang diisi akan otomatis tampil pada e-Rapor siswa.
                    </p>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a href="../dashboard/rapor/index.php" class="btn btn-light btn-sm rounded-pill px-3 fw-semibold text-success">
                        <i class="fas fa-tachometer-alt me-1"></i>Dashboard E-Rapor
                    </a>
                </div>
            </div>

            <!-- KPI Cards -->
            <div class="row g-3 mb-3">
                <div class="col-6 col-lg-3">
                    <div class="ekskul-kpi">
                        <div class="small text-muted">Total Siswa Kelas</div>
                        <div class="fs-3 fw-bold text-dark"><?= $total_siswa ?></div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="ekskul-kpi">
                        <div class="small text-muted">Sudah Terdaftar Ekskul</div>
                        <div class="fs-3 fw-bold text-success"><?= $jml_terdaftar ?></div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="ekskul-kpi">
                        <div class="small text-muted">Belum Terdaftar</div>
                        <div class="fs-3 fw-bold text-warning"><?= $jml_belum ?></div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="ekskul-kpi">
                        <div class="small text-muted">Jenis Ekstrakurikuler</div>
                        <div class="fs-3 fw-bold text-primary"><?= count($ekstrakurikuler_list) ?></div>
                    </div>
                </div>
            </div>

            <?php if ($walas_kelas_id <= 0): ?>
                <div class="alert alert-warning rounded-4 shadow-sm">
                    <i class="fas fa-exclamation-triangle me-2"></i>Kelas perwalian Anda belum terhubung. Silakan hubungi Bidang Kurikulum / Admin.
                </div>
            <?php else: ?>
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h5 class="mb-0 fw-bold text-success"><i class="fas fa-running me-2"></i>Daftar Ekstrakurikuler Siswa &mdash; <?= htmlspecialchars($nama_kelas_walas) ?></h5>
                        <small class="text-muted">Klik tombol <strong>+</strong> untuk menambah nilai/deskripsi ekskul, atau gunakan tombol Detail, Edit Pilihan, dan Hapus.</small>
                    </div>
                    <div class="input-group input-group-sm" style="max-width:260px;">
                        <span class="input-group-text bg-white border-end-0 text-muted"><i class="fas fa-search"></i></span>
                        <input type="search" id="cariSiswaEkskul" class="form-control border-start-0" placeholder="Cari nama / NIS / ekskul...">
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" id="tabelEkskulWalas">
                        <thead class="table-light">
                            <tr>
                                <th class="text-center" style="width:55px;">No</th>
                                <th style="width:130px;">NIS</th>
                                <th>Nama Siswa</th>
                                <th>Ekstrakurikuler Terdaftar</th>
                                <th class="text-center" style="width:190px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($siswa_list)): ?>
                                <tr><td colspan="5" class="text-center text-muted py-4">Belum ada siswa terdaftar di kelas ini.</td></tr>
                            <?php else: foreach ($siswa_list as $idx => $siswa):
                                $ek_ids = !empty($siswa['ekskul_terdaftar']) ? explode(',', $siswa['ekskul_terdaftar']) : [];
                                $nama_ek_list = [];
                                foreach ($ekstrakurikuler_list as $ek) {
                                    if (in_array((string)$ek['id'], $ek_ids, true)) {
                                        $nama_ek_list[] = $ek['nama_ekstrakurikuler'];
                                    }
                                }
                            ?>
                            <tr class="row-ekskul-siswa">
                                <td class="text-center text-muted small"><?= $idx + 1 ?></td>
                                <td><code><?= htmlspecialchars($siswa['nis'] ?: '-') ?></code></td>
                                <td class="fw-semibold text-dark"><?= htmlspecialchars($siswa['nama_siswa']) ?></td>
                                <td>
                                    <?php if (!empty($nama_ek_list)): ?>
                                        <div class="d-flex flex-wrap gap-1">
                                            <?php foreach ($nama_ek_list as $nmEk): ?>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-1"><?= htmlspecialchars($nmEk) ?></span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-muted small fst-italic">Belum terdaftar</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center text-nowrap">
                                    <button type="button" class="btn btn-primary btn-sm" title="Input Nilai Ekskul"
                                            data-id="<?= (int)$siswa['id_siswa'] ?>"
                                            data-nama="<?= htmlspecialchars($siswa['nama_siswa'], ENT_QUOTES, 'UTF-8') ?>"
                                            onclick="openEkskulModal(this.dataset.id, this.dataset.nama)">
                                        <i class="fas fa-plus"></i>
                                    </button>
                                    <button type="button" class="btn btn-info btn-sm text-white" title="Detail"
                                            data-bs-toggle="modal" data-bs-target="#detailEskulModal"
                                            data-id="<?= (int)$siswa['id_siswa'] ?>"
                                            data-nama="<?= htmlspecialchars($siswa['nama_siswa'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-ekskul="<?= htmlspecialchars((string)($siswa['ekskul_terdaftar'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                    <button type="button" class="btn btn-warning btn-sm" title="Edit Pilihan"
                                            data-bs-toggle="modal" data-bs-target="#editEskulModal"
                                            data-id="<?= (int)$siswa['id_siswa'] ?>"
                                            data-nama="<?= htmlspecialchars($siswa['nama_siswa'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-ekskul="<?= htmlspecialchars((string)($siswa['ekskul_terdaftar'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <button type="button" class="btn btn-danger btn-sm" title="Hapus Pilihan"
                                            data-bs-toggle="modal" data-bs-target="#hapusEskulModal"
                                            data-id="<?= (int)$siswa['id_siswa'] ?>"
                                            data-nama="<?= htmlspecialchars($siswa['nama_siswa'], ENT_QUOTES, 'UTF-8') ?>">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Modal Input Ekstrakurikuler -->
    <div class="modal fade" id="ekskulModal" tabindex="-1" aria-labelledby="ekskulModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header text-white" style="background:linear-gradient(120deg,#064e3b,#0f766e);">
                    <h5 class="modal-title fw-bold" id="ekskulModalLabel"><i class="fas fa-running me-2"></i>Input Ekstrakurikuler</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="formEkskul">
                        <input type="hidden" id="id_siswa" name="id_siswa">
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Nama Siswa</label>
                            <input type="text" id="nama_siswa" class="form-control" readonly disabled>
                        </div>
                        <div class="mb-3">
                            <label for="id_ekstrakurikuler" class="form-label fw-semibold small">Pilih Ekstrakurikuler</label>
                            <select class="form-select" id="id_ekstrakurikuler" name="id_ekstrakurikuler" required>
                                <option value="">-- Pilih --</option>
                                <?php foreach ($ekstrakurikuler_list as $ekskul): ?>
                                    <option value="<?= (int)$ekskul['id'] ?>" data-description="<?= htmlspecialchars($ekskul['deskripsi'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                                        <?= htmlspecialchars($ekskul['nama_ekstrakurikuler'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="tahun_pelajaran" class="form-label fw-semibold small">Tahun Pelajaran</label>
                                <input type="text" class="form-control" id="tahun_pelajaran" name="tahun_pelajaran" value="<?= htmlspecialchars($tahun_pelajaran_aktif) ?>" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="semester" class="form-label fw-semibold small">Semester</label>
                                <select class="form-select" id="semester" name="semester" required>
                                    <option value="1" <?= $semester_aktif === 1 ? 'selected' : '' ?>>Ganjil</option>
                                    <option value="2" <?= $semester_aktif === 2 ? 'selected' : '' ?>>Genap</option>
                                </select>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="nilai" class="form-label fw-semibold small">Nilai / Predikat</label>
                            <select class="form-select" id="nilai" name="nilai" required>
                                <option value="">-- Pilih Nilai --</option>
                                <option value="Sangat Baik">Sangat Baik</option>
                                <option value="Baik">Baik</option>
                                <option value="Cukup">Cukup</option>
                                <option value="Kurang">Kurang</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="deskripsi" class="form-label fw-semibold small">Deskripsi (Opsional)</label>
                            <textarea class="form-control" id="deskripsi" name="deskripsi" rows="3"></textarea>
                        </div>
                    </form>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-success btn-sm rounded-pill px-4 fw-bold" onclick="simpanEkskul()">Simpan Data</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Detail Ekstrakurikuler -->
    <div class="modal fade" id="detailEskulModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title fw-bold">Detail Ekstrakurikuler Siswa</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2">Siswa: <strong id="detail_nama_siswa"></strong></p>
                    <label class="form-label small fw-semibold text-muted">Ekstrakurikuler yang Diikuti:</label>
                    <ul id="detail_ekskul_list" class="list-group list-group-flush"></ul>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Edit Pilihan Ekstrakurikuler -->
    <div class="modal fade" id="editEskulModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-warning text-dark">
                    <h5 class="modal-title fw-bold">Edit Pilihan Ekstrakurikuler</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="formEditEkskul">
                    <div class="modal-body">
                        <input type="hidden" name="id_siswa" id="edit_id_siswa">
                        <input type="hidden" name="tahun_pelajaran" value="<?= htmlspecialchars($tahun_pelajaran_aktif) ?>">
                        <input type="hidden" name="semester" value="<?= (int)$semester_aktif ?>">
                        <p class="mb-2">Siswa: <strong id="edit_nama_siswa"></strong></p>
                        <label class="form-label small fw-semibold text-muted">Pilih Ekstrakurikuler:</label>
                        <?php foreach ($ekstrakurikuler_list as $ekskul): ?>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="ekskul[]" value="<?= (int)$ekskul['id'] ?>" id="edit_ekskul_<?= (int)$ekskul['id'] ?>">
                                <label class="form-check-label" for="edit_ekskul_<?= (int)$ekskul['id'] ?>">
                                    <?= htmlspecialchars($ekskul['nama_ekstrakurikuler']) ?>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                        <button type="button" class="btn btn-primary btn-sm rounded-pill px-4 fw-bold" onclick="simpanEditEkskul()">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Hapus Ekstrakurikuler -->
    <div class="modal fade" id="hapusEskulModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title fw-bold">Hapus Ekstrakurikuler Siswa</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="formHapusEkskul">
                    <div class="modal-body">
                        <input type="hidden" name="id_siswa" id="hapus_id_siswa">
                        <p class="mb-0">Anda yakin ingin menghapus semua data ekstrakurikuler untuk siswa <strong id="hapus_nama_siswa"></strong>?</p>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                        <button type="button" class="btn btn-danger btn-sm rounded-pill px-4 fw-bold" onclick="simpanHapusEkskul()">Hapus</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function toggleSidebar() {
            const sb = document.getElementById('sidebar');
            const ov = document.getElementById('sidebarOverlay');
            const btn = document.getElementById('sidebarToggleButton');
            if (!sb || !ov) return;
            const opened = sb.classList.toggle('show');
            ov.classList.toggle('show', opened);
            if (btn) btn.setAttribute('aria-expanded', opened ? 'true' : 'false');
        }
        function closeSidebar() {
            const sb = document.getElementById('sidebar');
            const ov = document.getElementById('sidebarOverlay');
            const btn = document.getElementById('sidebarToggleButton');
            if (sb) sb.classList.remove('show');
            if (ov) ov.classList.remove('show');
            if (btn) btn.setAttribute('aria-expanded', 'false');
        }

        const ekskulMap = <?= json_encode($ekskul_map, JSON_UNESCAPED_UNICODE) ?>;
        const ekskulModalEl = document.getElementById('ekskulModal');
        const ekskulModal   = ekskulModalEl ? new bootstrap.Modal(ekskulModalEl) : null;
        const detailModalEl = document.getElementById('detailEskulModal');
        const editModalEl   = document.getElementById('editEskulModal');
        const hapusModalEl  = document.getElementById('hapusEskulModal');
        const ekskulSelect  = document.getElementById('id_ekstrakurikuler');
        const nilaiSelect   = document.getElementById('nilai');
        const deskripsiEl   = document.getElementById('deskripsi');

        const kalimatNilai = {
            'Sangat Baik': 'Murid sangat aktif.',
            'Baik': 'Murid aktif dengan baik.',
            'Cukup': 'Murid cukup aktif.',
            'Kurang': 'Murid kurang aktif.'
        };
        function perbaruiDeskripsiEkskul() {
            if (!ekskulSelect || !nilaiSelect || !deskripsiEl) return;
            const opt = ekskulSelect.options[ekskulSelect.selectedIndex];
            const baseDesc = opt ? (opt.getAttribute('data-description') || '').trim() : '';
            const pembuka = kalimatNilai[nilaiSelect.value] || '';
            deskripsiEl.value = [pembuka, baseDesc].filter(Boolean).join(' ');
        }
        if (ekskulSelect) ekskulSelect.addEventListener('change', perbaruiDeskripsiEkskul);
        if (nilaiSelect) nilaiSelect.addEventListener('change', perbaruiDeskripsiEkskul);

        function openEkskulModal(idSiswa, namaSiswa) {
            document.getElementById('formEkskul').reset();
            document.getElementById('id_siswa').value = idSiswa;
            document.getElementById('nama_siswa').value = namaSiswa;
            if (ekskulModal) ekskulModal.show();
        }

        function simpanEkskul() {
            const form = document.getElementById('formEkskul');
            const formData = new FormData(form);
            if (!formData.get('id_ekstrakurikuler') || !formData.get('nilai')) {
                alert('Harap pilih ekstrakurikuler dan nilai.');
                return;
            }
            fetch('ajax_simpan_ekskul.php', { method: 'POST', body: formData })
                .then(r => r.json())
                .then(data => {
                    if (data.status === 'success') {
                        alert('Sukses! ' + data.message);
                        if (ekskulModal) ekskulModal.hide();
                        location.reload();
                    } else {
                        alert('Error! ' + data.message);
                    }
                })
                .catch(() => alert('Terjadi kesalahan saat mengirim data. Silakan coba lagi.'));
        }

        if (detailModalEl) {
            detailModalEl.addEventListener('show.bs.modal', function (event) {
                const btn = event.relatedTarget;
                const namaSiswa = btn.getAttribute('data-nama') || '';
                const ids = (btn.getAttribute('data-ekskul') || '').split(',').filter(Boolean);
                detailModalEl.querySelector('#detail_nama_siswa').textContent = namaSiswa;
                const listEl = detailModalEl.querySelector('#detail_ekskul_list');
                listEl.innerHTML = '';
                if (ids.length > 0) {
                    ids.forEach(id => {
                        if (ekskulMap[id]) {
                            const li = document.createElement('li');
                            li.className = 'list-group-item px-0';
                            li.innerHTML = '<i class="fas fa-check-circle text-success me-2"></i>' + ekskulMap[id];
                            listEl.appendChild(li);
                        }
                    });
                } else {
                    const li = document.createElement('li');
                    li.className = 'list-group-item px-0 text-muted fst-italic';
                    li.textContent = 'Belum mengikuti ekstrakurikuler.';
                    listEl.appendChild(li);
                }
            });
        }

        if (editModalEl) {
            editModalEl.addEventListener('show.bs.modal', function (event) {
                const btn = event.relatedTarget;
                const idSiswa = btn.getAttribute('data-id') || '';
                const namaSiswa = btn.getAttribute('data-nama') || '';
                const ids = (btn.getAttribute('data-ekskul') || '').split(',').filter(Boolean);
                editModalEl.querySelector('#edit_id_siswa').value = idSiswa;
                editModalEl.querySelector('#edit_nama_siswa').textContent = namaSiswa;
                editModalEl.querySelectorAll('input[type="checkbox"]').forEach(cb => {
                    cb.checked = ids.includes(cb.value);
                });
            });
        }

        if (hapusModalEl) {
            hapusModalEl.addEventListener('show.bs.modal', function (event) {
                const btn = event.relatedTarget;
                hapusModalEl.querySelector('#hapus_id_siswa').value = btn.getAttribute('data-id') || '';
                hapusModalEl.querySelector('#hapus_nama_siswa').textContent = btn.getAttribute('data-nama') || '';
            });
        }

        function simpanEditEkskul() {
            const form = document.getElementById('formEditEkskul');
            fetch('ajax_update_ekskul_siswa.php', { method: 'POST', body: new FormData(form) })
                .then(r => r.json())
                .then(data => {
                    alert(data.message);
                    if (data.status === 'success') location.reload();
                })
                .catch(() => alert('Terjadi kesalahan.'));
        }

        function simpanHapusEkskul() {
            const form = document.getElementById('formHapusEkskul');
            fetch('ajax_hapus_ekskul_siswa.php', { method: 'POST', body: new FormData(form) })
                .then(r => r.json())
                .then(data => {
                    alert(data.message);
                    if (data.status === 'success') location.reload();
                })
                .catch(() => alert('Terjadi kesalahan.'));
        }

        const cariInp = document.getElementById('cariSiswaEkskul');
        if (cariInp) {
            cariInp.addEventListener('input', function () {
                const q = this.value.trim().toLowerCase();
                document.querySelectorAll('#tabelEkskulWalas tbody tr.row-ekskul-siswa').forEach(tr => {
                    tr.style.display = (!q || tr.textContent.toLowerCase().includes(q)) ? '' : 'none';
                });
            });
        }
    </script>
</body>
</html>
