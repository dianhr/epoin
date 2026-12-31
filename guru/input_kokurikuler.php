<?php
session_start();
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/kokurikuler_db.php';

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

kokurikuler_ensure_tables($conn);

$currentPage = 'input_kokurikuler.php';
$guruBase = '';
$rootBase = '../';

// Identitas guru & kelas perwalian
$guru = ['nama_guru' => $_SESSION['nama_user'] ?? 'Wali Kelas', 'id_kelas' => 0, 'nama_kelas' => ''];
$stG = $conn->prepare("
    SELECT g.nama_guru, w.id_kelas, k.nama_kelas
    FROM guru g
    LEFT JOIN tb_walas w ON w.id_guru = g.id_guru
    LEFT JOIN tb_kelas k ON k.id_kelas = w.id_kelas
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

$walas_kelas_id = (int)($guru['id_kelas'] ?? 0);
$nama_kelas_walas = trim((string)($guru['nama_kelas'] ?? ''));

// Tahun pelajaran aktif & daftar tahun ajaran
$tahun_options = [];
$tahun_aktif = '';
if ($resTh = @$conn->query("SELECT tahun_ajaran, is_active FROM tb_tahun_ajaran ORDER BY tahun_ajaran DESC")) {
    while ($rt = $resTh->fetch_assoc()) {
        $tahun_options[] = $rt['tahun_ajaran'];
        if ((int)$rt['is_active'] === 1 && $tahun_aktif === '') {
            $tahun_aktif = $rt['tahun_ajaran'];
        }
    }
}
if ($tahun_aktif === '') {
    $y = (int)date('Y');
    $tahun_aktif = ((int)date('n') >= 7) ? ($y . '/' . ($y + 1)) : (($y - 1) . '/' . $y);
    if (!in_array($tahun_aktif, $tahun_options, true)) {
        array_unshift($tahun_options, $tahun_aktif);
    }
}

$selected_tahun = isset($_GET['tahun']) && trim($_GET['tahun']) !== '' ? trim($_GET['tahun']) : $tahun_aktif;
$default_sem = ((int)date('n') >= 7) ? 1 : 2;
$selected_sem = isset($_GET['semester']) && in_array((int)$_GET['semester'], [0, 1, 2], true) ? (int)$_GET['semester'] : 0; // 0 = Semua Semester

// Master kokurikuler aktif (setting Kurikulum)
$kokurikuler_master_list = kokurikuler_get_list($conn, true);

// Daftar siswa di kelas perwalian
$siswa_list = [];
if ($walas_kelas_id > 0) {
    $stS = $conn->prepare("SELECT id_siswa, nis, nama_siswa FROM tb_siswa WHERE id_kelas = ? ORDER BY nama_siswa ASC");
    if ($stS) {
        $stS->bind_param('i', $walas_kelas_id);
        if ($stS->execute()) {
            $resS = $stS->get_result();
            while ($rs = $resS->fetch_assoc()) $siswa_list[] = $rs;
        }
        $stS->close();
    }
}

// Isian kokurikuler siswa kelas ini
$siswa_kokurikuler_map = [];
if ($walas_kelas_id > 0) {
    $sqlSk = "
        SELECT sk.id, sk.id_siswa, sk.id_kokurikuler, sk.tahun_pelajaran, sk.semester, sk.keterangan,
               tk.nama_kegiatan
        FROM siswa_kokurikuler sk
        INNER JOIN tb_kokurikuler tk ON tk.id = sk.id_kokurikuler
        INNER JOIN tb_siswa s ON s.id_siswa = sk.id_siswa
        WHERE s.id_kelas = ? AND sk.tahun_pelajaran = ?
    ";
    if ($selected_sem > 0) {
        $sqlSk .= " AND sk.semester = ?";
    }
    $sqlSk .= " ORDER BY sk.semester ASC, tk.nama_kegiatan ASC";

    $stSk = $conn->prepare($sqlSk);
    if ($stSk) {
        if ($selected_sem > 0) {
            $stSk->bind_param('isi', $walas_kelas_id, $selected_tahun, $selected_sem);
        } else {
            $stSk->bind_param('is', $walas_kelas_id, $selected_tahun);
        }
        if ($stSk->execute()) {
            $resSk = $stSk->get_result();
            while ($rsk = $resSk->fetch_assoc()) {
                $siswa_kokurikuler_map[(int)$rsk['id_siswa']][] = $rsk;
            }
        }
        $stSk->close();
    }
}

$total_siswa = count($siswa_list);
$sudah_diisi = 0;
foreach ($siswa_list as $sw) {
    if (!empty($siswa_kokurikuler_map[(int)$sw['id_siswa']])) {
        $sudah_diisi++;
    }
}
$belum_diisi = max(0, $total_siswa - $sudah_diisi);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Input Kokurikuler Siswa — E-Poin SMKN 1 Cikampek</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style-guru.css?v=<?= filemtime(__DIR__ . '/../assets/css/style-guru.css') ?>" rel="stylesheet">
    <style>
        .koku-hero {
            border-radius: 18px;
            padding: 20px 24px;
            color: #fff;
            background: linear-gradient(125deg, #043326 0%, #065f46 55%, #0d7a6c 100%);
            box-shadow: 0 10px 24px rgba(4, 51, 38, 0.16);
            margin-bottom: 18px;
        }
        .koku-kpi {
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
            <div class="koku-hero d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <div class="small text-white-50 fw-semibold mb-1">
                        <i class="fas fa-star text-warning me-1"></i>WALI KELAS &amp; E-RAPOR &bull; GAPURA PANCAWALUYA
                    </div>
                    <h3 class="fw-bold mb-1">Input Kokurikuler Siswa</h3>
                    <p class="mb-0 small text-white-50">
                        Kelas Perwalian: <strong class="text-white"><?= htmlspecialchars($nama_kelas_walas ?: 'Belum Terpetakan') ?></strong> &bull;
                        Data yang diisi akan otomatis dicetak pada tabel <strong>Kokurikuler</strong> di e-Rapor.
                    </p>
                </div>
                <?php if ($walas_kelas_id > 0 && !empty($kokurikuler_master_list)): ?>
                    <button type="button" class="btn btn-warning text-dark fw-bold rounded-pill px-4" onclick="openKokurikulerKelasModal()">
                        <i class="fas fa-users me-1"></i>Terapkan ke Semua Siswa Kelas Ini
                    </button>
                <?php endif; ?>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-6 col-lg-3">
                    <div class="koku-kpi">
                        <div class="small text-muted">Total Siswa Kelas</div>
                        <div class="fs-3 fw-bold text-dark"><?= $total_siswa ?></div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="koku-kpi">
                        <div class="small text-muted">Sudah Diisi Kokurikuler</div>
                        <div class="fs-3 fw-bold text-success"><?= $sudah_diisi ?></div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="koku-kpi">
                        <div class="small text-muted">Belum Diisi</div>
                        <div class="fs-3 fw-bold text-warning"><?= $belum_diisi ?></div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="koku-kpi">
                        <div class="small text-muted">Jenis Kokurikuler Aktif</div>
                        <div class="fs-3 fw-bold text-primary"><?= count($kokurikuler_master_list) ?></div>
                    </div>
                </div>
            </div>

            <?php if ($walas_kelas_id <= 0): ?>
                <div class="alert alert-warning rounded-4">
                    <i class="fas fa-exclamation-triangle me-2"></i>Akun Anda belum terhubung dengan kelas perwalian di <code>tb_walas</code>. Silakan hubungi Admin/Kurikulum.
                </div>
            <?php elseif (empty($kokurikuler_master_list)): ?>
                <div class="alert alert-warning rounded-4">
                    <i class="fas fa-exclamation-triangle me-2"></i>Belum ada jenis kegiatan kokurikuler yang aktif. Silakan hubungi <strong>Wakasek Kurikulum</strong> untuk mengatur jenis kokurikuler di menu <em>Manajemen Kokurikuler</em>.
                </div>
            <?php else: ?>
                <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                    <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <h5 class="mb-0 fw-bold text-success">
                            <i class="fas fa-list-check me-2"></i>Daftar Kokurikuler Siswa — <?= htmlspecialchars($nama_kelas_walas) ?>
                        </h5>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <form method="GET" class="d-flex flex-wrap gap-2">
                                <select name="tahun" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                                    <?php foreach ($tahun_options as $th): ?>
                                        <option value="<?= htmlspecialchars($th) ?>" <?= $selected_tahun === $th ? 'selected' : '' ?>>TP <?= htmlspecialchars($th) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <select name="semester" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                                    <option value="0" <?= $selected_sem === 0 ? 'selected' : '' ?>>Semua Semester</option>
                                    <option value="1" <?= $selected_sem === 1 ? 'selected' : '' ?>>Semester 1 (Ganjil)</option>
                                    <option value="2" <?= $selected_sem === 2 ? 'selected' : '' ?>>Semester 2 (Genap)</option>
                                </select>
                            </form>
                            <input type="text" id="cariSiswaKoku" class="form-control form-control-sm" style="width:200px;" placeholder="Cari nama siswa...">
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0" id="tabelKokuSiswa">
                            <thead class="table-light">
                                <tr>
                                    <th style="width:50px;" class="text-center">No</th>
                                    <th style="width:110px;">NIS</th>
                                    <th>Nama Siswa</th>
                                    <th>Kegiatan Kokurikuler Terdaftar</th>
                                    <th style="min-width:210px;" class="text-center text-nowrap">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($siswa_list as $idx => $sw):
                                    $items = $siswa_kokurikuler_map[(int)$sw['id_siswa']] ?? [];
                                ?>
                                <tr>
                                    <td class="text-center text-muted"><?= $idx + 1 ?></td>
                                    <td class="text-muted small"><?= htmlspecialchars($sw['nis']) ?></td>
                                    <td class="fw-semibold"><?= htmlspecialchars($sw['nama_siswa']) ?></td>
                                    <td>
                                        <?php if (!empty($items)): ?>
                                            <div class="d-flex flex-column gap-1 py-1">
                                                <?php foreach ($items as $ki): ?>
                                                    <div class="d-flex align-items-start justify-content-between gap-2 bg-light border rounded-3 px-2 py-1">
                                                        <div class="small">
                                                            <span class="badge bg-success-subtle text-success border border-success-subtle me-1">Sem <?= (int)$ki['semester'] ?></span>
                                                            <strong><?= htmlspecialchars($ki['nama_kegiatan']) ?></strong>
                                                            <?php if (!empty($ki['keterangan'])): ?>
                                                                <div class="text-muted" style="font-size:0.78rem;"><?= htmlspecialchars($ki['keterangan']) ?></div>
                                                            <?php endif; ?>
                                                        </div>
                                                        <div class="d-inline-flex gap-1 flex-shrink-0">
                                                            <button type="button" class="btn btn-sm btn-outline-warning text-dark py-0 px-1" title="Edit kokurikuler ini"
                                                                data-row-id="<?= (int)$ki['id'] ?>"
                                                                data-id-siswa="<?= (int)$sw['id_siswa'] ?>"
                                                                data-nama="<?= htmlspecialchars($sw['nama_siswa'], ENT_QUOTES, 'UTF-8') ?>"
                                                                data-id-koku="<?= (int)$ki['id_kokurikuler'] ?>"
                                                                data-tahun="<?= htmlspecialchars($ki['tahun_pelajaran'], ENT_QUOTES, 'UTF-8') ?>"
                                                                data-sem="<?= (int)$ki['semester'] ?>"
                                                                data-ket="<?= htmlspecialchars($ki['keterangan'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                                onclick="openEditKokurikulerModal(this)">
                                                                <i class="fas fa-pen"></i>
                                                            </button>
                                                            <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" title="Hapus kokurikuler ini" onclick="hapusKokurikuler(<?= (int)$ki['id'] ?>)">
                                                                <i class="fas fa-times"></i>
                                                            </button>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Belum diisi</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center text-nowrap">
                                        <div class="d-inline-flex align-items-center gap-1">
                                            <button type="button" class="btn btn-sm btn-success rounded-pill px-3 text-nowrap d-inline-flex align-items-center gap-1"
                                                data-id="<?= (int)$sw['id_siswa'] ?>"
                                                data-nama="<?= htmlspecialchars($sw['nama_siswa'], ENT_QUOTES, 'UTF-8') ?>"
                                                onclick="openKokurikulerModal(this.dataset.id, this.dataset.nama)">
                                                <i class="fas fa-plus"></i><span>Isi Kokurikuler</span>
                                            </button>
                                            <?php if (!empty($items)): $firstK = $items[0]; ?>
                                            <button type="button" class="btn btn-sm btn-warning text-dark rounded-pill px-3 text-nowrap d-inline-flex align-items-center gap-1"
                                                data-row-id="<?= (int)$firstK['id'] ?>"
                                                data-id-siswa="<?= (int)$sw['id_siswa'] ?>"
                                                data-nama="<?= htmlspecialchars($sw['nama_siswa'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-id-koku="<?= (int)$firstK['id_kokurikuler'] ?>"
                                                data-tahun="<?= htmlspecialchars($firstK['tahun_pelajaran'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-sem="<?= (int)$firstK['semester'] ?>"
                                                data-ket="<?= htmlspecialchars($firstK['keterangan'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                onclick="openEditKokurikulerModal(this)">
                                                <i class="fas fa-edit"></i><span>Edit</span>
                                            </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Modal Input Kokurikuler -->
    <div class="modal fade" id="kokurikulerModal" tabindex="-1" aria-labelledby="kokurikulerModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
                <div class="modal-header text-white" style="background: linear-gradient(125deg, #043326, #065f46);">
                    <h5 class="modal-title fw-bold" id="kokurikulerModalLabel"><i class="fas fa-award me-2"></i>Input Kokurikuler Siswa</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body p-4">
                    <form id="formKokurikulerWalas">
                        <input type="hidden" id="koku_action" name="action" value="simpan">
                        <input type="hidden" id="koku_edit_id" name="edit_id" value="0">
                        <input type="hidden" id="koku_id_siswa" name="id_siswa" value="">
                        <input type="hidden" id="koku_id_kelas" name="id_kelas" value="<?= $walas_kelas_id ?>">
                        <div class="mb-3">
                            <label class="form-label small fw-bold">Target Siswa</label>
                            <input type="text" id="koku_nama_siswa" class="form-control bg-light" readonly disabled>
                        </div>
                        <div class="mb-3">
                            <label for="koku_id_kokurikuler" class="form-label small fw-bold">Jenis Kegiatan Kokurikuler <span class="text-danger">*</span></label>
                            <select class="form-select" id="koku_id_kokurikuler" name="id_kokurikuler" required onchange="onPilihMasterKokurikuler(this)">
                                <option value="">-- Pilih Kegiatan Kokurikuler --</option>
                                <?php foreach ($kokurikuler_master_list as $km): ?>
                                    <option value="<?= (int)$km['id'] ?>" data-deskripsi="<?= htmlspecialchars($km['deskripsi_default'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                        <?= htmlspecialchars($km['nama_kegiatan']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="row g-2">
                            <div class="col-md-6 mb-3">
                                <label for="koku_tahun_pelajaran" class="form-label small fw-bold">Tahun Pelajaran</label>
                                <input type="text" class="form-control" id="koku_tahun_pelajaran" name="tahun_pelajaran" value="<?= htmlspecialchars($selected_tahun) ?>" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="koku_semester" class="form-label small fw-bold">Semester</label>
                                <select class="form-select" id="koku_semester" name="semester" required>
                                    <option value="1" <?= ($selected_sem === 1 || ($selected_sem === 0 && $default_sem === 1)) ? 'selected' : '' ?>>1 (Ganjil)</option>
                                    <option value="2" <?= ($selected_sem === 2 || ($selected_sem === 0 && $default_sem === 2)) ? 'selected' : '' ?>>2 (Genap)</option>
                                </select>
                            </div>
                        </div>
                        <div class="mb-2">
                            <label for="koku_keterangan" class="form-label small fw-bold">Keterangan / Deskripsi Capaian</label>
                            <textarea class="form-control" id="koku_keterangan" name="keterangan" rows="4" placeholder="Otomatis terisi dari deskripsi default Kurikulum, dapat disesuaikan untuk siswa ini."></textarea>
                        </div>
                    </form>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-success rounded-pill px-4 fw-semibold" id="btnSimpanKokurikuler" onclick="simpanKokurikuler()">
                        <i class="fas fa-save me-1"></i>Simpan Kokurikuler
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const cariKoku = document.getElementById('cariSiswaKoku');
        if (cariKoku) {
            cariKoku.addEventListener('input', function () {
                const q = this.value.toLowerCase().trim();
                document.querySelectorAll('#tabelKokuSiswa tbody tr').forEach(tr => {
                    tr.style.display = (!q || tr.textContent.toLowerCase().includes(q)) ? '' : 'none';
                });
            });
        }

        function openKokurikulerModal(idSiswa, namaSiswa) {
            document.getElementById('koku_action').value = 'simpan';
            document.getElementById('koku_edit_id').value = '0';
            document.getElementById('koku_id_siswa').value = idSiswa;
            document.getElementById('koku_nama_siswa').value = namaSiswa;
            document.getElementById('koku_id_kokurikuler').value = '';
            document.getElementById('koku_keterangan').value = '';
            document.getElementById('kokurikulerModalLabel').innerHTML = '<i class="fas fa-award me-2"></i>Input Kokurikuler Siswa';
            bootstrap.Modal.getOrCreateInstance(document.getElementById('kokurikulerModal')).show();
        }

        function openEditKokurikulerModal(btn) {
            document.getElementById('koku_action').value = 'edit';
            document.getElementById('koku_edit_id').value = btn.dataset.rowId || '0';
            document.getElementById('koku_id_siswa').value = btn.dataset.idSiswa || '';
            document.getElementById('koku_nama_siswa').value = btn.dataset.nama || '';
            document.getElementById('koku_id_kokurikuler').value = btn.dataset.idKoku || '';
            document.getElementById('koku_tahun_pelajaran').value = btn.dataset.tahun || '<?= addslashes($selected_tahun) ?>';
            document.getElementById('koku_semester').value = btn.dataset.sem || '1';
            document.getElementById('koku_keterangan').value = btn.dataset.ket || '';
            document.getElementById('kokurikulerModalLabel').innerHTML = '<i class="fas fa-edit me-2"></i>Edit Kokurikuler Siswa';
            bootstrap.Modal.getOrCreateInstance(document.getElementById('kokurikulerModal')).show();
        }

        function openKokurikulerKelasModal() {
            document.getElementById('koku_action').value = 'terapkan_kelas';
            document.getElementById('koku_edit_id').value = '0';
            document.getElementById('koku_id_siswa').value = '';
            document.getElementById('koku_nama_siswa').value = 'Seluruh Siswa di Kelas <?= addslashes($nama_kelas_walas) ?>';
            document.getElementById('koku_id_kokurikuler').value = '';
            document.getElementById('koku_keterangan').value = '';
            document.getElementById('kokurikulerModalLabel').innerHTML = '<i class="fas fa-users me-2"></i>Terapkan Kokurikuler ke Semua Siswa';
            bootstrap.Modal.getOrCreateInstance(document.getElementById('kokurikulerModal')).show();
        }

        function onPilihMasterKokurikuler(sel) {
            const opt = sel.options[sel.selectedIndex];
            const defDesk = opt ? (opt.getAttribute('data-deskripsi') || '') : '';
            document.getElementById('koku_keterangan').value = defDesk;
        }

        function simpanKokurikuler() {
            const form = document.getElementById('formKokurikulerWalas');
            if (!form.reportValidity()) return;
            const btn = document.getElementById('btnSimpanKokurikuler');
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Menyimpan...';
            }
            fetch('ajax_kokurikuler_siswa.php', {
                method: 'POST',
                body: new FormData(form)
            })
            .then(res => res.json())
            .then(data => {
                alert(data.message || 'Selesai.');
                if (data.status === 'success') {
                    location.reload();
                }
            })
            .catch(() => alert('Terjadi kesalahan jaringan saat menyimpan kokurikuler.'))
            .finally(() => {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fas fa-save me-1"></i>Simpan Kokurikuler';
                }
            });
        }

        function hapusKokurikuler(idRow) {
            if (!confirm('Hapus kegiatan kokurikuler ini dari siswa tersebut?')) return;
            const fd = new FormData();
            fd.append('action', 'hapus');
            fd.append('id', idRow);
            fetch('ajax_kokurikuler_siswa.php', { method: 'POST', body: fd })
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') {
                        location.reload();
                    } else {
                        alert(data.message || 'Gagal menghapus data.');
                    }
                })
                .catch(() => alert('Terjadi kesalahan jaringan.'));
        }
    </script>
</body>
</html>
