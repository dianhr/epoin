<?php
session_start();
include '../config/koneksi.php';

// ============================
// CEK LOGIN ROLE
// ============================
// Check if user is logged in as guru or walas
if (!isset($_SESSION['level']) || ($_SESSION['level'] !== 'guru' && $_SESSION['level'] !== 'walas')) {
  header("Location: ../login.php");
  exit;
}

// Include app config if it exists
if (file_exists('../config/app_config.php')) { include '../config/app_config.php'; }
$currentPage = basename($_SERVER['SCRIPT_NAME']);

// ============================
// AMBIL DATA MASTER POIN UNTUK DROPDOWN
// ============================
$stmtPoin = $conn->prepare("SELECT DISTINCT keterangan, poin FROM poin WHERE id_siswa = 0 ORDER BY keterangan");
$stmtPoin->execute();
$resultPoin = $stmtPoin->get_result();
$stmtPoin->close();
if (!$resultPoin) {
    die("Query failed: " . $conn->error);
}

// ============================
// TAMBAH PELANGGARAN (DENGAN KOLOM TANGGAL)
// ============================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_pelanggaran'])) {
    $id_siswa = intval($_POST['id_siswa']);
    $keterangan = trim($_POST['keterangan']);
    $poin = intval($_POST['poin']);
$tanggal = $_POST['tanggal'] ?? date('Y-m-d');

    if (empty($id_siswa) || empty($keterangan)) {
        $message = "❌ Semua field harus diisi.";
    } elseif (!is_numeric($poin) || $poin < 0) {
        $message = "❌ Poin harus berupa angka positif.";
    } else {
        $queryInsert = "INSERT INTO poin (id_siswa, keterangan, poin, tanggal) VALUES (?, ?, ?, ?)";
        $stmtInsert = $conn->prepare($queryInsert);
        if ($stmtInsert === false) {
            $message = "Error preparing statement: " . $conn->error;
        } else {
            $stmtInsert->bind_param("isis", $id_siswa, $keterangan, $poin, $tanggal);
            if ($stmtInsert->execute()) {
                // ✅ Update total poin pelanggaran di tb_siswa
                $updateQuery = "UPDATE tb_siswa SET catatan_pelanggaran = catatan_pelanggaran + ? WHERE id_siswa = ?";
                $stmtUpdate = $conn->prepare($updateQuery);
                $stmtUpdate->bind_param("ii", $poin, $id_siswa);
                $stmtUpdate->execute();
                $stmtUpdate->close();

                $message = "✅ Pelanggaran berhasil ditambahkan & poin siswa diperbarui.";
            } else {
                $message = "❌ Gagal menambahkan pelanggaran: " . $stmtInsert->error;
            }
            $stmtInsert->close();
        }
    }
}

// Filters
$filter_tingkat = $_GET['filter_tingkat'] ?? '';
$filter_kelas = intval($_GET['filter_kelas'] ?? 0);

// Reset kelas_result pointer for loop
$kelas_result = $conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas");
if (!$kelas_result) {
    $kelas_result = new mysqli_result($conn);
}

// Build WHERE clause dynamically
$where = '1=1';
$params = [];
$types = '';

// Filter kelas only (no 'tingkat' column)
if ($filter_kelas > 0) {
    $where .= ' AND s.id_kelas = ?';
    $params[] = $filter_kelas;
    $types .= 'i';
}

// Pagination
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 25;
$offset = ($page - 1) * $limit;

// Count total
$countQuery = "SELECT COUNT(DISTINCT s.id_siswa) as total FROM tb_siswa s LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas LEFT JOIN poin p ON s.id_siswa = p.id_siswa WHERE " . $where;
$stmtCount = $conn->prepare($countQuery);
if (!empty($params)) {
    if (!$stmtCount) {
        die("Count prepare failed: " . $conn->error);
    }
    $stmtCount->bind_param($types, ...$params);
}
$stmtCount->execute();
$totalRecords = $stmtCount->get_result()->fetch_assoc()['total'];
$totalPages = ceil($totalRecords / $limit);
$stmtCount->close();

// Rekap query with pagination
$queryRekap = "SELECT s.id_siswa, s.nama_siswa, s.nis, k.nama_kelas, s.catatan_pelanggaran, MAX(p.tanggal) as tanggal_terakhir,
    (SELECT a.status FROM absensi a WHERE a.id_siswa = s.id_siswa ORDER BY a.tanggal DESC LIMIT 1) as status_absensi
    FROM tb_siswa s LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas LEFT JOIN poin p ON s.id_siswa = p.id_siswa
    WHERE " . $where . " GROUP BY s.id_siswa, s.nama_siswa, s.nis, k.nama_kelas, s.catatan_pelanggaran
    ORDER BY s.catatan_pelanggaran DESC, s.nama_siswa ASC LIMIT ? OFFSET ?";
$rekap_params = array_merge($params, [$limit, $offset]);
$rekap_types = $types . 'ii';

$stmtRekap = $conn->prepare($queryRekap);
if (!$stmtRekap) {
    die("Rekap prepare failed: " . $conn->error);
}
$stmtRekap->bind_param($rekap_types, ...$rekap_params);
$stmtRekap->execute();
$resultRekap = $stmtRekap->get_result();
$stmtRekap->close();
?>
<!-- Hidden pagination info for JS -->
<input type="hidden" id="totalPages" value="<?= $totalPages ?>">
<input type="hidden" id="currentPage" value="<?= $page ?>"> 

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Catatan Sikap Siswa - E-Poin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style-guru.css?v=<?= filemtime(__DIR__ . '/../assets/css/style-guru.css') ?>" rel="stylesheet">
    <style>
        /* Additional styles for this page if needed */
    </style>
</head>
<body>
    <nav class="navbar-fb d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center">
            <button class="mobile-menu-btn me-2" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <div class="welcome-text">
                <i class="fas fa-sticky-note me-2"></i>
                Catatan Sikap Siswa
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="../logout.php" class="nav-icon" title="Logout"><i class="fas fa-sign-out-alt"></i></a>
        </div>
    </nav>

    <!-- Sidebar Overlay -->
    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

    <div class="container-fb">
        <div class="sidebar" id="sidebar">
            <?php include '_sidebar.php'; ?>
        </div>

        <div class="flex-grow-1 d-flex flex-column">
            <div class="group-card">
                <h2 class="mb-4">📋 Catatan Guru / Wali Kelas</h2>

    <?php if (isset($message)): ?>
        <div class="alert alert-info text-center"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <!-- Forms Side-by-Side: Search & Filter -->
    <div class="row mb-4 g-3">
        <!-- 🔍 Cari Nama Siswa -->
        <div class="col-lg-6 col-md-12">
            <div class="card shadow h-100">
                <div class="card-body">
                    <label for="search_nama_siswa" class="form-label fw-bold">🔍 Cari Nama Siswa</label>
                    <input type="text" id="search_nama_siswa" class="form-control form-control-lg" placeholder="Masukkan nama siswa..." onkeyup="searchSiswa()">
                </div>
            </div>
        </div>
        <!-- Filter Rekap -->
        <div class="col-lg-6 col-md-12">
            <form method="get" class="card shadow h-100">
                <div class="card-body">
                    <h6 class="card-title mb-3">Filter Rekap</h6>
                    <div class="row g-2">
                        <div class="col-6">
<label class="form-label fw-semibold small">Tingkat</label>
                            <select name="filter_tingkat" id="filter_tingkat" class="form-select form-select-sm" onchange="loadKelas(this.value); this.form.submit()">
                                <option value="">Semua</option>
                                <option value="X">X</option>
                                <option value="XI">XI</option>
                                <option value="XII">XII</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold small">Kelas</label>
                            <select name="filter_kelas" id="filter_kelas" class="form-select form-select-sm" onchange="this.form.submit()">
                                <option value="0">Semua Kelas</option>
                                <?php while ($kelas_row = $kelas_result->fetch_assoc()): ?>
                                    <option value="<?= $kelas_row['id_kelas'] ?>" <?= $filter_kelas == $kelas_row['id_kelas'] ? 'selected' : '' ?>><?= htmlspecialchars($kelas_row['nama_kelas']) ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Tambah Pelanggaran -->
    <div class="modal fade" id="addPelanggaranModal" tabindex="-1">

        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title">Tambah Pelanggaran</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="id_siswa" id="modal_id_siswa">
                        <p>Siswa: <b><span id="modal_nama_siswa"></span></b></p>
                        <div class="mb-3">
                            <label for="keterangan" class="form-label">Pelanggaran</label>
                            <select name="keterangan" id="keterangan" class="form-select" required>
                                <option value="">Pilih Pelanggaran</option>
                                <?php while ($row = $resultPoin->fetch_assoc()): ?>
                                    <option value="<?= htmlspecialchars($row['keterangan']) ?>" data-poin="<?= $row['poin'] ?>">
                                        <?= htmlspecialchars($row['keterangan']) ?> (<?= $row['poin'] ?> poin)
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="poin" class="form-label">Poin</label>
                            <input type="number" name="poin" id="poin" class="form-control" readonly required>
                        </div>
                        <div class="mb-3">
                            <label for="tanggal" class="form-label">Tanggal</label>
                            <input type="date" name="tanggal" id="tanggal" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" name="add_pelanggaran" class="btn btn-primary">Tambah</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div id="search-results"></div>

    <!-- History Modal -->
    <div class="modal fade" id="historyModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Riwayat Pelanggaran <span id="history_siswa_name"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="table-responsive">
                        <table class="table table-striped" id="historyTable">
                            <thead>
                                <tr>
                                    <th>Tanggal</th>
                                    <th>Keterangan</th>
                                    <th>Poin</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr><td colspan="3" class="text-center">Loading...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

       
    <!-- REKAP PELANGGARAN -->
    <div class="card shadow">
        <div class="card-header bg-danger text-white d-flex justify-content-between">
            <h5 class="mb-0">📊 Rekap Pelanggaran Siswa</h5>
            <span class="badge bg-light text-dark"><?= $resultRekap->num_rows ?> siswa</span>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover table-bordered">
                    <thead class="table-dark text-center">
                        <tr>
                            <th>No.</th>
                            <th>Nama Siswa</th>
                            <th>Total Poin</th>
                            <th>Status Absensi</th>
                            <th>Action</th>
                            <th>Tanggal Terakhir</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($resultRekap->num_rows > 0): $no = $offset + 1; while ($r = $resultRekap->fetch_assoc()): ?>
                        <tr>
                            <td class="text-center"><?php echo $no++; ?></td>
                            <td><strong><?= htmlspecialchars($r['nama_siswa']) ?></strong><br><small class="text-muted"><?= $r['nis'] ?> - <?= htmlspecialchars($r['nama_kelas']) ?></small></td>
                            <td class="text-center fw-bold text-danger"><?= $r['catatan_pelanggaran'] ?></td>
                            <td class="text-center">
                                <?php 
$status = $r['status_absensi'] ?? 'Tidak Ada';
                                $status_lower = strtolower($status);
                                switch($status_lower) {
                                    case 'hadir': $badge_class = 'bg-success'; break;
                                    case 'izin': $badge_class = 'bg-warning'; break;
                                    case 'sakit': $badge_class = 'bg-info'; break;
                                    case 'alfa': $badge_class = 'bg-danger'; break;
                                    case 'pkl': $badge_class = 'bg-secondary'; break;
                                    default: $badge_class = 'bg-light text-dark'; break;
                                }
                                ?>
                                <span class="badge <?= $badge_class ?>"><?= htmlspecialchars($status) ?></span>
                            </td>
                            <td>
                                <button class="btn btn-info btn-sm" onclick="viewHistory(<?= $r['id_siswa'] ?>, '<?= addslashes($r['nama_siswa']) ?>')">📋 History</button>
                            </td>
                            <td class="text-center"><?= $r['tanggal_terakhir'] ?: '-' ?></td>
                        </tr>
                        <?php endwhile; else: ?>
                        <tr><td colspan="6" class="text-center text-muted py-4">Belum ada pelanggaran yang tercatat.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
            <?php if ($totalPages > 1): ?>
            <nav aria-label="Rekap pagination">
                <ul class="pagination justify-content-center mt-4">
                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="?filter_tingkat=<?= urlencode($filter_tingkat) ?>&filter_kelas=<?= $filter_kelas ?>&page=<?= $page - 1 ?>">Previous</a>
                    </li>
                    <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                    <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                        <a class="page-link" href="?filter_tingkat=<?= urlencode($filter_tingkat) ?>&filter_kelas=<?= $filter_kelas ?>&page=<?= $i ?>"><?= $i ?></a>
                    </li>
                    <?php endfor; ?>
                    <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                        <a class="page-link" href="?filter_tingkat=<?= urlencode($filter_tingkat) ?>&filter_kelas=<?= $filter_kelas ?>&page=<?= $page + 1 ?>">Next</a>
                    </li>
                    <li class="page-item disabled">
                        <span class="page-link">Hal. <?= $page ?> dari <?= $totalPages ?> (<?= number_format($totalRecords) ?> total)</span>
                    </li>
                </ul>
            </nav>
            <?php endif; ?>
        </div>
    </div>

            </div> <!-- end of group-card -->

            <!-- Footer -->
            <footer class="text-center mt-3 py-3">
                <i class="fas fa-school me-2"></i>
                E-Poin - Sistem Informasi Akademik &copy; <?php echo date('Y'); ?>
            </footer>
        </div> <!-- end of flex-grow-1 -->
    </div> <!-- end of container-fb -->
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

function loadKelas(tingkat) {
    const kelasSelect = document.getElementById('filter_kelas');
    kelasSelect.innerHTML = '<option value=\"0\">Loading...</option>';
    
fetch(`./get_filter_kelas.php?tingkat=${encodeURIComponent(tingkat)}`)
        .then(response => response.json())
        .then(data => {
            kelasSelect.innerHTML = '<option value=\"0\">Semua Kelas</option>';
            data.forEach(k => {
                const option = document.createElement('option');
                option.value = k.id_kelas;
                option.textContent = k.nama_kelas;
                kelasSelect.appendChild(option);
            });
        })
        .catch(error => {
            console.error('Error:', error);
            kelasSelect.innerHTML = '<option value=\"0\">Error loading kelas</option>';
        });
    
    // On page load, load all kelas if tingkat selected
    const currentTingkat = document.getElementById('filter_tingkat').value;
    if (currentTingkat) loadKelas(currentTingkat);
}

function openAddModal(id_siswa, nama_siswa) {
    document.getElementById('modal_id_siswa').value = id_siswa;
    document.getElementById('modal_nama_siswa').textContent = nama_siswa;
    new bootstrap.Modal(document.getElementById('addPelanggaranModal')).show();
}

document.getElementById('keterangan').addEventListener('change', function() {
    const selectedOption = this.options[this.selectedIndex];
    const poin = selectedOption.getAttribute('data-poin');
    document.getElementById('poin').value = poin;
});

function searchSiswa() {
    const search_nama_siswa = document.getElementById('search_nama_siswa').value;
    if (search_nama_siswa.length >= 1) {
        fetch('../autocomplete/siswa_search.php?q=' + encodeURIComponent(search_nama_siswa))
        .then(response => response.json())
        .then(data => {
            displayResults(data);
        })
        .catch(error => console.error('Error:', error));
    } else {
        document.getElementById('search-results').innerHTML = '';
    }
}

function displayResults(siswa) {
    let html = '';
    if (siswa.length > 0) {
        html += '<div class="card mb-4 shadow"><div class="card-header bg-primary text-white"><h5 class="mb-0">📊 Hasil Pencarian</h5></div><div class="card-body"><div class="table-responsive"><table class="table table-hover"><thead class="table-dark"><tr><th>Nama Siswa</th><th>Total Poin</th><th>Aksi</th></tr></thead><tbody>';
        siswa.forEach(s => {
            const poinBadge = s.catatan_pelanggaran > 0 ? `<span class="badge bg-warning"> ${s.catatan_pelanggaran} poin</span>` : '<span class="badge bg-success">0 poin</span>';
            html += `<tr>
                <td><strong>${s.nama_siswa}</strong><br><small class="text-muted">(${s.nis}) - ${s.nama_kelas}</small></td>
                <td>${poinBadge}</td>
                <td>
                    <button class="btn btn-warning btn-sm me-1" onclick="openAddModal(${s.id_siswa}, '${s.nama_siswa}')">⚠️ Tambah</button>
                    <button class="btn btn-info btn-sm" onclick="viewHistory(${s.id_siswa})">📋 History</button>
                </td>
            </tr>`;
        });
        html += '</tbody></table></div></div></div>';
    } else {
        html = '<div class="alert alert-info text-center">Tidak ada siswa ditemukan.</div>';
    }
    document.getElementById('search-results').innerHTML = html;
}

function viewHistory(id_siswa, nama_siswa) {
    document.getElementById('history_siswa_name').textContent = nama_siswa;
    document.querySelector('#historyTable tbody').innerHTML = '<tr><td colspan="3" class="text-center">Loading...</td></tr>';
    new bootstrap.Modal(document.getElementById('historyModal')).show();
    
    fetch(`get_violations.php?id=${id_siswa}`)
        .then(response => response.json())
        .then(data => {
            const tbody = document.querySelector('#historyTable tbody');
            if (data.length === 0) {
                tbody.innerHTML = '<tr><td colspan="3" class="text-center text-muted">Tidak ada pelanggaran</td></tr>';
            } else {
                tbody.innerHTML = data.map(v => `
                    <tr>
                        <td>${v.tanggal}</td>
                        <td>${v.keterangan}</td>
                        <td><span class="badge bg-danger">${v.poin}</span></td>
                    </tr>
                `).join('');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            document.querySelector('#historyTable tbody').innerHTML = '<tr><td colspan="3" class="text-center text-danger">Error loading data</td></tr>';
        });
}
</script>
<script src="../assets/js/guru-sidebar.js?v=<?= filemtime(__DIR__ . '/../assets/js/guru-sidebar.js') ?>"></script>
</body>
</html>