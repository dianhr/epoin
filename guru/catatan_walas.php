<?php
session_start();
include '../config/koneksi.php';

if (file_exists('../config/app_config.php')) {
    include '../config/app_config.php';
}

if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['guru', 'walas'], true)) {
    header('Location: ../login.php');
    exit;
}

$currentPage = basename($_SERVER['SCRIPT_NAME']);

// Pastikan kolom catatan_walas tersedia di tb_siswa
$cekCol = @$conn->query("SHOW COLUMNS FROM tb_siswa LIKE 'catatan_walas'");
if ($cekCol && $cekCol->num_rows === 0) {
    @$conn->query("ALTER TABLE tb_siswa ADD COLUMN catatan_walas VARCHAR(255) NULL DEFAULT NULL");
}

$search = trim((string)($_GET['search'] ?? ($_POST['keep_search'] ?? '')));
$filterKelas = (int)($_GET['kelas'] ?? ($_POST['keep_kelas'] ?? 0));

// Helper redirect dengan tetap menjaga filter search & kelas (Post-Redirect-Get)
$buildRedirectUrl = function ($s, $k) {
    $q = [];
    if ($s !== '') $q['search'] = $s;
    if ($k > 0) $q['kelas'] = $k;
    return 'catatan_walas.php' . (!empty($q) ? ('?' . http_build_query($q)) : '');
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = trim((string)($_POST['aksi'] ?? 'simpan'));
    $idSiswa = (int)($_POST['id_siswa'] ?? 0);
    $keepSearch = trim((string)($_POST['keep_search'] ?? ''));
    $keepKelas = (int)($_POST['keep_kelas'] ?? 0);

    if ($idSiswa <= 0) {
        $_SESSION['catatan_walas_flash'] = ['type' => 'danger', 'msg' => 'Data siswa tidak valid.'];
    } elseif ($aksi === 'hapus') {
        $stmtDel = $conn->prepare('UPDATE tb_siswa SET catatan_walas = NULL WHERE id_siswa = ?');
        if ($stmtDel) {
            $stmtDel->bind_param('i', $idSiswa);
            if ($stmtDel->execute()) {
                $_SESSION['catatan_walas_flash'] = ['type' => 'success', 'msg' => 'Catatan wali kelas berhasil dihapus.'];
            } else {
                $_SESSION['catatan_walas_flash'] = ['type' => 'danger', 'msg' => 'Catatan gagal dihapus: ' . $stmtDel->error];
            }
            $stmtDel->close();
        } else {
            $_SESSION['catatan_walas_flash'] = ['type' => 'danger', 'msg' => 'Query penghapusan tidak dapat diproses: ' . $conn->error];
        }
    } else {
        $catatanWalas = trim((string)($_POST['catatan_walas'] ?? ''));
        $len = function_exists('mb_strlen') ? mb_strlen($catatanWalas, 'UTF-8') : strlen($catatanWalas);

        if ($catatanWalas === '') {
            $_SESSION['catatan_walas_flash'] = ['type' => 'warning', 'msg' => 'Catatan tidak boleh kosong. Gunakan tombol Hapus jika ingin mengosongkan catatan.'];
        } elseif ($len > 255) {
            $_SESSION['catatan_walas_flash'] = ['type' => 'danger', 'msg' => 'Catatan maksimal 255 karakter.'];
        } else {
            $stmtUpdate = $conn->prepare('UPDATE tb_siswa SET catatan_walas = ? WHERE id_siswa = ?');
            if ($stmtUpdate) {
                $stmtUpdate->bind_param('si', $catatanWalas, $idSiswa);
                if ($stmtUpdate->execute()) {
                    $labelAksi = ($aksi === 'edit') ? 'diperbarui' : 'disimpan';
                    $_SESSION['catatan_walas_flash'] = ['type' => 'success', 'msg' => 'Catatan wali kelas berhasil ' . $labelAksi . '.'];
                } else {
                    $_SESSION['catatan_walas_flash'] = ['type' => 'danger', 'msg' => 'Catatan gagal disimpan: ' . $stmtUpdate->error];
                }
                $stmtUpdate->close();
            } else {
                $_SESSION['catatan_walas_flash'] = ['type' => 'danger', 'msg' => 'Query penyimpanan tidak dapat diproses: ' . $conn->error];
            }
        }
    }

    header('Location: ' . $buildRedirectUrl($keepSearch, $keepKelas));
    exit;
}

$message = '';
$messageType = 'success';
if (!empty($_SESSION['catatan_walas_flash']) && is_array($_SESSION['catatan_walas_flash'])) {
    $message = (string)($_SESSION['catatan_walas_flash']['msg'] ?? '');
    $messageType = (string)($_SESSION['catatan_walas_flash']['type'] ?? 'success');
    unset($_SESSION['catatan_walas_flash']);
}

$kelasList = [];
$resultKelas = $conn->query('SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas ASC');
if ($resultKelas) {
    while ($row = $resultKelas->fetch_assoc()) {
        $kelasList[] = $row;
    }
}

$sql = 'SELECT s.id_siswa, s.nama_siswa, s.nis, s.catatan_walas, k.nama_kelas
        FROM tb_siswa s
        LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
        WHERE 1=1';
$params = [];
$types = '';

if ($search !== '') {
    $sql .= ' AND (s.nama_siswa LIKE ? OR s.nis LIKE ?)';
    $searchLike = '%' . $search . '%';
    $params[] = $searchLike;
    $params[] = $searchLike;
    $types .= 'ss';
}

if ($filterKelas > 0) {
    $sql .= ' AND s.id_kelas = ?';
    $params[] = $filterKelas;
    $types .= 'i';
}

$sql .= ' ORDER BY k.nama_kelas ASC, s.nama_siswa ASC';
$stmtSiswa = $conn->prepare($sql);
if (!$stmtSiswa) {
    die('Query siswa gagal diproses: ' . htmlspecialchars($conn->error));
}
if ($params) {
    $stmtSiswa->bind_param($types, ...$params);
}
$stmtSiswa->execute();
$resultSiswa = $stmtSiswa->get_result();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Catatan Wali Kelas - E-Poin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style-guru.css?v=<?= filemtime(__DIR__ . '/../assets/css/style-guru.css') ?>" rel="stylesheet">
    <style>
        textarea.form-control { min-width: 240px; resize: vertical; }
        .student-name { min-width: 190px; }
        .catatan-preview {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 8px 12px;
            font-size: 0.92rem;
            color: #1e293b;
            white-space: pre-wrap;
            word-break: break-word;
        }
        .aksi-col { width: 1%; white-space: nowrap; }
        .aksi-group {
            display: inline-flex;
            flex-wrap: nowrap;
            align-items: center;
            justify-content: center;
            gap: 6px;
            white-space: nowrap;
        }
        .aksi-group .btn {
            white-space: nowrap;
            padding: 0.25rem 0.6rem;
            font-size: 0.82rem;
        }
    </style>
</head>
<body>
    <nav class="navbar-fb d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center">
            <button class="mobile-menu-btn me-2" onclick="toggleSidebar()"><i class="fas fa-bars"></i></button>
            <div class="welcome-text"><i class="fas fa-clipboard me-2"></i>Catatan Wali Kelas</div>
        </div>
        <a href="../logout.php" class="nav-icon" title="Logout"><i class="fas fa-sign-out-alt"></i></a>
    </nav>

    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>
    <div class="container-fb">
        <div class="sidebar" id="sidebar">
            <?php include '_sidebar.php'; ?>
        </div>

        <div class="flex-grow-1 d-flex flex-column">
            <div class="group-card">
                <h2 class="mb-2">Catatan Wali Kelas / Guru</h2>
                <p class="text-muted">Catatan ini akan tampil pada tabel Top Siswa di Dashboard Piket.</p>

                <?php if ($message !== ''): ?>
                    <div class="alert alert-<?= htmlspecialchars($messageType) ?> alert-dismissible fade show" role="alert">
                        <?= htmlspecialchars($message) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
                    </div>
                <?php endif; ?>

                <form method="get" class="row g-2 align-items-end mb-4">
                    <div class="col-md-6">
                        <label for="search" class="form-label">Cari siswa atau NIS</label>
                        <input type="search" id="search" name="search" class="form-control" value="<?= htmlspecialchars($search) ?>" placeholder="Nama siswa atau NIS">
                    </div>
                    <div class="col-md-4">
                        <label for="kelas" class="form-label">Kelas</label>
                        <select id="kelas" name="kelas" class="form-select">
                            <option value="0">Semua Kelas</option>
                            <?php foreach ($kelasList as $kelas): ?>
                                <option value="<?= (int)$kelas['id_kelas'] ?>" <?= $filterKelas === (int)$kelas['id_kelas'] ? 'selected' : '' ?>><?= htmlspecialchars($kelas['nama_kelas']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2 d-grid">
                        <button type="submit" class="btn btn-primary"><i class="fas fa-search me-1"></i> Cari</button>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle">
                        <thead class="table-dark">
                            <tr>
                                <th style="width: 55px" class="text-center">No</th>
                                <th>Nama Siswa</th>
                                <th>Kelas</th>
                                <th>Catatan Walas</th>
                                <th class="text-center aksi-col">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($resultSiswa->num_rows === 0): ?>
                                <tr><td colspan="5" class="text-center text-muted">Tidak ada siswa yang ditemukan.</td></tr>
                            <?php else: ?>
                                <?php $no = 1; while ($siswa = $resultSiswa->fetch_assoc()):
                                    $sid = (int)$siswa['id_siswa'];
                                    $catatanTeks = trim((string)($siswa['catatan_walas'] ?? ''));
                                    $adaCatatan = ($catatanTeks !== '');
                                    $charCount = function_exists('mb_strlen') ? mb_strlen($catatanTeks, 'UTF-8') : strlen($catatanTeks);
                                ?>
                                    <tr id="rowCatatan_<?= $sid ?>">
                                        <td class="text-center"><?= $no++ ?></td>
                                        <td class="student-name">
                                            <strong><?= htmlspecialchars($siswa['nama_siswa']) ?></strong><br>
                                            <small class="text-muted">NIS: <?= htmlspecialchars($siswa['nis'] ?? '-') ?></small>
                                        </td>
                                        <td><?= htmlspecialchars($siswa['nama_kelas'] ?? '-') ?></td>
                                        <td>
                                            <?php if ($adaCatatan): ?>
                                                <div id="viewCatatan_<?= $sid ?>" class="catatan-preview">
                                                    <?= htmlspecialchars($catatanTeks) ?>
                                                </div>
                                            <?php endif; ?>

                                            <form method="post" id="formCatatan_<?= $sid ?>" class="<?= $adaCatatan ? 'd-none' : '' ?>">
                                                <input type="hidden" name="aksi" value="<?= $adaCatatan ? 'edit' : 'simpan' ?>">
                                                <input type="hidden" name="id_siswa" value="<?= $sid ?>">
                                                <input type="hidden" name="keep_search" value="<?= htmlspecialchars($search) ?>">
                                                <input type="hidden" name="keep_kelas" value="<?= $filterKelas ?>">
                                                <textarea name="catatan_walas" id="inputCatatan_<?= $sid ?>" class="form-control" rows="2" maxlength="255" placeholder="Tulis catatan wali kelas / guru..." required oninput="updateCharCount(<?= $sid ?>)"><?= htmlspecialchars($catatanTeks) ?></textarea>
                                                <div class="d-flex justify-content-between align-items-center mt-1">
                                                    <small class="text-muted">Maks. 255 karakter</small>
                                                    <small class="text-muted"><span id="charCount_<?= $sid ?>"><?= $charCount ?></span>/255</small>
                                                </div>
                                            </form>
                                        </td>
                                        <td class="text-center aksi-col">
                                            <?php if ($adaCatatan): ?>
                                                <div id="aksiView_<?= $sid ?>" class="aksi-group">
                                                    <button type="button" class="btn btn-sm btn-warning text-dark" onclick="mulaiEditCatatan(<?= $sid ?>)" title="Edit catatan">
                                                        <i class="fas fa-edit me-1"></i>Edit
                                                    </button>
                                                    <form method="post" class="d-inline m-0" onsubmit="return confirm('Yakin ingin menghapus catatan untuk <?= htmlspecialchars($siswa['nama_siswa'], ENT_QUOTES) ?>?')">
                                                        <input type="hidden" name="aksi" value="hapus">
                                                        <input type="hidden" name="id_siswa" value="<?= $sid ?>">
                                                        <input type="hidden" name="keep_search" value="<?= htmlspecialchars($search) ?>">
                                                        <input type="hidden" name="keep_kelas" value="<?= $filterKelas ?>">
                                                        <button type="submit" class="btn btn-sm btn-danger" title="Hapus catatan">
                                                            <i class="fas fa-trash me-1"></i>Hapus
                                                        </button>
                                                    </form>
                                                </div>
                                                <div id="aksiEdit_<?= $sid ?>" class="d-none aksi-group">
                                                    <button type="submit" form="formCatatan_<?= $sid ?>" class="btn btn-sm btn-success" title="Simpan perubahan">
                                                        <i class="fas fa-save me-1"></i>Simpan
                                                    </button>
                                                    <button type="button" class="btn btn-sm btn-secondary" onclick="batalEditCatatan(<?= $sid ?>)" title="Batal edit">
                                                        <i class="fas fa-times me-1"></i>Batal
                                                    </button>
                                                </div>
                                            <?php else: ?>
                                                <div class="aksi-group">
                                                    <button type="submit" form="formCatatan_<?= $sid ?>" class="btn btn-sm btn-success" title="Simpan catatan">
                                                        <i class="fas fa-save me-1"></i>Simpan
                                                    </button>
                                                    <button type="button" class="btn btn-sm btn-warning text-dark" onclick="fokusInputCatatan(<?= $sid ?>)" title="Edit / tulis catatan">
                                                        <i class="fas fa-edit me-1"></i>Edit
                                                    </button>
                                                    <button type="button" class="btn btn-sm btn-outline-danger" disabled title="Belum ada catatan untuk dihapus">
                                                        <i class="fas fa-trash me-1"></i>Hapus
                                                    </button>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <footer class="text-center mt-3 py-3"><i class="fas fa-school me-2"></i>E-Poin - Sistem Informasi Akademik &copy; <?= date('Y') ?></footer>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function toggleSidebar() {
            document.getElementById('sidebar').classList.toggle('active');
            document.getElementById('sidebarOverlay').classList.toggle('active');
        }
        function closeSidebar() {
            document.getElementById('sidebar').classList.remove('active');
            document.getElementById('sidebarOverlay').classList.remove('active');
        }
        function updateCharCount(id) {
            const ta = document.getElementById('inputCatatan_' + id);
            const cc = document.getElementById('charCount_' + id);
            if (ta && cc) cc.textContent = ta.value.length;
        }
        function fokusInputCatatan(id) {
            const inputEl = document.getElementById('inputCatatan_' + id);
            if (inputEl) {
                inputEl.focus();
                inputEl.setSelectionRange(inputEl.value.length, inputEl.value.length);
            }
        }
        function mulaiEditCatatan(id) {
            const viewEl = document.getElementById('viewCatatan_' + id);
            const formEl = document.getElementById('formCatatan_' + id);
            const aksiView = document.getElementById('aksiView_' + id);
            const aksiEdit = document.getElementById('aksiEdit_' + id);
            const inputEl = document.getElementById('inputCatatan_' + id);
            if (viewEl) viewEl.classList.add('d-none');
            if (formEl) formEl.classList.remove('d-none');
            if (aksiView) aksiView.classList.add('d-none');
            if (aksiEdit) aksiEdit.classList.remove('d-none');
            if (inputEl) {
                inputEl.focus();
                inputEl.setSelectionRange(inputEl.value.length, inputEl.value.length);
            }
        }
        function batalEditCatatan(id) {
            const viewEl = document.getElementById('viewCatatan_' + id);
            const formEl = document.getElementById('formCatatan_' + id);
            const aksiView = document.getElementById('aksiView_' + id);
            const aksiEdit = document.getElementById('aksiEdit_' + id);
            const inputEl = document.getElementById('inputCatatan_' + id);
            if (viewEl && inputEl) {
                inputEl.value = viewEl.textContent.trim();
                updateCharCount(id);
            }
            if (viewEl) viewEl.classList.remove('d-none');
            if (formEl) formEl.classList.add('d-none');
            if (aksiView) aksiView.classList.remove('d-none');
            if (aksiEdit) aksiEdit.classList.add('d-none');
        }
    </script>
</body>
</html>
<?php $stmtSiswa->close(); ?>
