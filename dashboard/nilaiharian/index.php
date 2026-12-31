<?php
session_start();
include '../../config/koneksi.php';

// Cek apakah user sudah login dan levelnya admin/guru
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['admin', 'guru', 'walas'], true)) {
    header('Location: ../../login.php');
    exit;
}

// Handle generate nilai ke tb_leger_nilai
$message = '';
// Tampilkan pesan dari URL jika ada
if (isset($_GET['message'])) {
    $message = $_GET['message'];
}

$semester_default = (int) date('n') >= 7 ? 1 : 2;
$selected_generate_semester = isset($_GET['semester_generate'])
    && in_array((int) $_GET['semester_generate'], [1, 2], true)
    ? (int) $_GET['semester_generate']
    : $semester_default;

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['generate_nilai'])) {
    $active_tahun = '';
    $active_semester = isset($_POST['semester_generate']) ? (int) $_POST['semester_generate'] : 0;
    if (!in_array($active_semester, [1, 2], true)) {
        $message = "Pilih semester ganjil atau genap sebelum generate nilai.";
    }

    $tahun_query = $conn->query("SELECT tahun_ajaran FROM tb_tahun_ajaran WHERE is_active = 1 LIMIT 1");
    if (!$tahun_query) {
        $message = "Gagal mengambil tahun pelajaran aktif: " . $conn->error;
    } elseif ($tahun_row = $tahun_query->fetch_assoc()) {
        $active_tahun = $tahun_row['tahun_ajaran'];
    }

    if (empty($active_tahun) && empty($message)) {
        $tahun_awal_default = intval(date('Y')) - (intval(date('n')) < 7 ? 1 : 0);
        $active_tahun = $tahun_awal_default . '/' . ($tahun_awal_default + 1);
    }

    if (empty($message) && !preg_match('/^(\d{4})\/\d{4}$/', $active_tahun, $tahun_parts)) {
        $message = "Tahun pelajaran aktif tidak valid: " . $active_tahun;
    } elseif (empty($message)) {
        $tahun_awal = (int) $tahun_parts[1];
        $tanggal_mulai = $active_semester === 1
            ? sprintf('%04d-07-01', $tahun_awal)
            : sprintf('%04d-01-01', $tahun_awal + 1);
        $tanggal_selesai = $active_semester === 1
            ? sprintf('%04d-12-31', $tahun_awal)
            : sprintf('%04d-06-30', $tahun_awal + 1);
    }

    if (empty($message)) {
        $filter_conditions = ['nh.nilai IS NOT NULL', 'nh.tanggal BETWEEN ? AND ?'];
        $filter_types = 'ss';
        $filter_values = [$tanggal_mulai, $tanggal_selesai];
        $id_kelas_post = isset($_POST['id_kelas']) ? (int) $_POST['id_kelas'] : 0;
        $id_mapel_post = isset($_POST['id_mapel']) ? (int) $_POST['id_mapel'] : 0;

        if ($id_kelas_post > 0) {
            $filter_conditions[] = "s.id_kelas = ?";
            $filter_types .= 'i';
            $filter_values[] = $id_kelas_post;
        }
        if ($id_mapel_post > 0) {
            $filter_conditions[] = "nh.id_mapel = ?";
            $filter_types .= 'i';
            $filter_values[] = $id_mapel_post;
        }

        $avg_query = "SELECT nilai_per_tanggal.id_siswa, nilai_per_tanggal.id_mapel, k.nama_kelas,
                             ROUND(AVG(nilai_per_tanggal.rata_rata_harian), 2) AS rata_rata
                      FROM (
                          SELECT nh.id_siswa, nh.id_mapel, nh.tanggal, AVG(nh.nilai) AS rata_rata_harian
                          FROM nilai_harian nh
                          JOIN tb_siswa s ON nh.id_siswa = s.id_siswa
                          WHERE " . implode(" AND ", $filter_conditions) . "
                          GROUP BY nh.id_siswa, nh.id_mapel, nh.tanggal
                      ) AS nilai_per_tanggal
                      JOIN tb_siswa s ON nilai_per_tanggal.id_siswa = s.id_siswa
                      LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
                      GROUP BY nilai_per_tanggal.id_siswa, nilai_per_tanggal.id_mapel, k.nama_kelas";
        $avg_stmt = $conn->prepare($avg_query);

        if (!$avg_stmt) {
            $message = "Gagal menyiapkan data nilai harian: " . $conn->error;
        } else {
            $avg_stmt->bind_param($filter_types, ...$filter_values);

            if (!$avg_stmt->execute()) {
                $message = "Gagal mengambil data nilai harian: " . $avg_stmt->error;
            } else {
                $avg_result = $avg_stmt->get_result();
                $upsert = $conn->prepare(
                    "INSERT INTO tb_leger_nilai (id_siswa, id_pelajaran, semester, tahun_pelajaran, nilai)
                     VALUES (?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)"
                );

                if (!$upsert) {
                    $message = "Gagal menyiapkan penyimpanan nilai leger: " . $conn->error;
                } else {
                    $sukses = 0;
                    $gagal = 0;
                    $error_detail = '';

                    while ($avg_row = $avg_result->fetch_assoc()) {
                        $id_siswa = (int) $avg_row['id_siswa'];
                        $id_mapel = (int) $avg_row['id_mapel'];
                        $nama_kelas = strtoupper(trim((string) ($avg_row['nama_kelas'] ?? '')));
                        $semester_offset = 0;

                        if (preg_match('/^(XII|XI|X)(?:[-\s]|$)/', $nama_kelas, $matches)) {
                            if ($matches[1] === 'XI') {
                                $semester_offset = 2;
                            } elseif ($matches[1] === 'XII') {
                                $semester_offset = 4;
                            }
                        }

                        $semester_nilai = $active_semester + $semester_offset;
                        $rata_rata = (float) $avg_row['rata_rata'];
                        $upsert->bind_param(
                            "iiisd",
                            $id_siswa,
                            $id_mapel,
                            $semester_nilai,
                            $active_tahun,
                            $rata_rata
                        );

                        if ($upsert->execute()) {
                            $sukses++;
                        } else {
                            $gagal++;
                            $error_detail = $upsert->error;
                        }
                    }

                    if ($gagal > 0) {
                        $message = "Gagal menyimpan $gagal kombinasi siswa-mapel.";
                        if ($error_detail !== '') {
                            $message .= " Detail: " . $error_detail;
                        }
                    } elseif ($sukses > 0) {
                        $message = "Berhasil generate rata-rata semua jenis nilai harian per tanggal untuk $sukses kombinasi siswa-mapel pada semester $active_semester tahun pelajaran $active_tahun.";
                    } else {
                        $message = "Tidak ada data nilai harian yang dapat diproses dengan filter yang dipilih.";
                    }

                    $upsert->close();
                }
            }

            $avg_stmt->close();
        }
    }
    
    // Redirect kembali ke halaman dengan pesan
    $id_kelas_post = $_POST['id_kelas'] ?? '';
    $id_mapel_post = $_POST['id_mapel'] ?? '';
    $per_page_post = $_POST['per_page'] ?? '50';
    $semester_post = isset($_POST['semester_generate']) ? (int) $_POST['semester_generate'] : $selected_generate_semester;
    $redirect_url = "index.php?id_kelas=" . urlencode($id_kelas_post) . "&id_mapel=" . urlencode($id_mapel_post) . "&per_page=" . urlencode($per_page_post) . "&semester_generate=" . urlencode((string) $semester_post) . "&message=" . urlencode($message);
    header("Location: " . $redirect_url);
    exit;
}

// Inisialisasi array kosong
$nilai_harian = [];
$kelas_list = [];
$mapel_list = [];
$debug = '';

// Cek total data di tabel terlebih dahulu
$total_nilai_harian = 0;
$check_total = mysqli_query($conn, "SELECT COUNT(*) as total FROM nilai_harian");
if ($check_total) {
    $total_nilai_harian = (int) mysqli_fetch_assoc($check_total)['total'];
}


// Terima parameter filter
$id_kelas = $_GET['id_kelas'] ?? '';
$id_mapel = $_GET['id_mapel'] ?? '';

// Buat kondisi filter untuk query
$conditions = [];
if ($id_kelas != '') {
    // Tambahkan filter id_kelas melalui join ke tb_siswa (karena nilai_harian tidak simpan id_kelas)
    $conditions[] = "s.id_kelas = '" . mysqli_real_escape_string($conn, $id_kelas) . "'";
}
if ($id_mapel != '') {
    $conditions[] = "nh.id_mapel = '" . mysqli_real_escape_string($conn, $id_mapel) . "'";
}

// Gabungkan kondisi jika ada
$where_clause = '';
if (!empty($conditions)) {
    $where_clause = "WHERE " . implode(" AND ", $conditions);
}

// Logika Pagination dengan opsi jumlah baris per halaman
        $per_page_options = [50, 100, 'semua'];
        $per_page = isset($_GET['per_page']) && in_array($_GET['per_page'], $per_page_options) ? $_GET['per_page'] : 50;
        $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $start = ($page - 1) * $per_page;
        
        // Jika per_page = 'semua', set limit ke 999999 (tampilkan semua data)
        $limit_clause = $per_page == 'semua' ? "LIMIT 999999" : "LIMIT $start, $per_page";

// Hitung total data untuk pagination
$count_query = "SELECT COUNT(*) as total FROM nilai_harian nh
                LEFT JOIN tb_siswa s ON nh.id_siswa = s.id_siswa
                LEFT JOIN mapel p ON nh.id_mapel = p.id_mapel
                LEFT JOIN guru g ON nh.id_guru = g.id_guru
                $where_clause";
$count_result = mysqli_query($conn, $count_query);
$count_row = mysqli_fetch_assoc($count_result);
$total_data = $count_row['total'];
$total_pages = ceil($total_data / $per_page);

// Buat query dengan filter dan pagination
$query = "SELECT nh.*, s.nama_siswa, p.nama_mapel, g.nama_guru 
          FROM nilai_harian nh
          LEFT JOIN tb_siswa s ON nh.id_siswa = s.id_siswa
          LEFT JOIN mapel p ON nh.id_mapel = p.id_mapel
          LEFT JOIN guru g ON nh.id_guru = g.id_guru
          $where_clause
          ORDER BY nh.tanggal DESC, s.nama_siswa ASC
                  $limit_clause";

// Juga update CREATE TABLE untuk menambahkan kolom jenis_nilai jika tabel dibuat
$create_table = "CREATE TABLE nilai_harian (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_siswa INT NOT NULL,
    id_mapel INT NOT NULL,
    id_guru INT NOT NULL,
    tanggal DATE NOT NULL,
    jenis_nilai VARCHAR(50) NOT NULL,
    nilai DECIMAL(5,2) NOT NULL,
    keterangan TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_siswa) REFERENCES tb_siswa(id_siswa),
    FOREIGN KEY (id_mapel) REFERENCES mapel(id_mapel),
    FOREIGN KEY (id_guru) REFERENCES guru(id_guru)
)";

// Cek apakah tabel nilai_harian ada
$check_table = mysqli_query($conn, "SHOW TABLES LIKE 'nilai_harian'");
if (mysqli_num_rows($check_table) > 0) {
    // Cek apakah kolom jenis_nilai sudah ada, jika belum tambahkan
    $check_column = mysqli_query($conn, "SHOW COLUMNS FROM nilai_harian LIKE 'jenis_nilai'");
    if (mysqli_num_rows($check_column) == 0) {
        // Tambahkan kolom jenis_nilai jika belum ada
        $add_column = "ALTER TABLE nilai_harian ADD COLUMN jenis_nilai VARCHAR(50) NOT NULL DEFAULT 'Ulangan' AFTER tanggal";
        mysqli_query($conn, $add_column);
    }
    
    $result = mysqli_query($conn, $query);
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $nilai_harian[] = $row;
        }
    } else {
        // Tambahkan debug jika query gagal
        $debug = mysqli_error($conn);
        // Coba query sederhana tanpa JOIN terlebih dahulu
        $result_sederhana = mysqli_query($conn, "SELECT * FROM nilai_harian ORDER BY tanggal DESC");
        if ($result_sederhana) {
            while ($row = mysqli_fetch_assoc($result_sederhana)) {
                $nilai_harian[] = $row;
            }
        }
    }
} else {
    // Jika tabel belum ada, buat tabel nilai_harian yang sesuai dengan struktur yang benar
    mysqli_query($conn, $create_table);
}

// Ambil data kelas, mapel, dan guru untuk filter (gunakan tabel yang benar: tb_kelas, mapel, guru)
$result_kelas = mysqli_query($conn, "SELECT * FROM tb_kelas ORDER BY nama_kelas");
if ($result_kelas) {
    $kelas_list = mysqli_fetch_all($result_kelas, MYSQLI_ASSOC);
}

$result_mapel = mysqli_query($conn, "SELECT * FROM mapel ORDER BY nama_mapel");
if ($result_mapel) {
    $mapel_list = mysqli_fetch_all($result_mapel, MYSQLI_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Manajemen Nilai Harian</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
<style>
    body {
        background-color: #f0f2f5;
    }
    .dashboard-card {
        border-radius: 10px;
        padding: 20px;
        transition: transform 0.3s;
    }
    .dashboard-card:hover {
        transform: translateY(-3px);
    }
</style>
</head>
<body>
<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Manajemen Nilai Harian</h2>
        <a href="../admin.php" class="btn btn-secondary">Kembali ke Dashboard</a>
    </div>

    <!-- Tambahkan pesan jika ada -->
    <?php if (!empty($message)): ?>
        <div class="alert <?= strpos($message, 'Gagal') !== false ? 'alert-danger' : 'alert-success' ?>">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <!-- Tambahkan debug info jika perlu -->
    <?php if (!empty($debug)): ?>
        <div class="alert alert-warning">Debug: <?= htmlspecialchars($debug) ?></div>
    <?php endif; ?>

    <div class="row mb-4">
        <div class="col-md-4">
            <div class="card dashboard-card">
                <div class="card-body">
                    <h5 class="card-title">Total Nilai di Database</h5>
                    <h3 class="text-primary"><?= $total_nilai_harian ?> data</h3>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card dashboard-card">
                <div class="card-body">
                    <h5 class="card-title">Data Ditampilkan</h5>
                    <h3 class="text-success"><?= count($nilai_harian) ?> data</h3>
                </div>
            </div>
        </div>
    </div>

    <!-- Filter dan Generate Nilai ke Leger -->
    <div class="card mb-4">
        <div class="card-header">
            <h5>Filter & Generate Nilai ke Leger</h5>
        </div>
        <div class="card-body">
            <!-- Form Filter (GET) -->
            <form method="GET" class="row g-3 mb-3">
                <input type="hidden" name="semester_generate" value="<?= $selected_generate_semester ?>">
                <div class="col-md-4">
                    <label class="form-label">Kelas</label>
                    <select name="id_kelas" class="form-select">
                        <option value="">Semua Kelas</option>
                        <?php foreach ($kelas_list as $kelas): ?>
                            <option value="<?= $kelas['id_kelas'] ?>" <?= $id_kelas == $kelas['id_kelas'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($kelas['nama_kelas']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Mata Pelajaran</label>
                    <select name="id_mapel" class="form-select">
                        <option value="">Semua Mapel</option>
                        <?php foreach ($mapel_list as $mapel): ?>
                            <option value="<?= $mapel['id_mapel'] ?>" <?= $id_mapel == $mapel['id_mapel'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($mapel['nama_mapel']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4 d-flex align-items-end">
                    <input type="hidden" name="per_page" value="<?= $per_page ?>">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-funnel"></i> Filter Data
                    </button>
                </div>
            </form>
            
            <!-- Form Generate Nilai (POST) -->
            <form method="POST" class="row g-3 border-top pt-3">
                <input type="hidden" name="per_page" value="<?= $per_page ?>">
                <input type="hidden" name="id_kelas" value="<?= $id_kelas ?>">
                <input type="hidden" name="id_mapel" value="<?= $id_mapel ?>">
                <div class="col-md-3">
                    <label for="semester_generate" class="form-label">Semester untuk digenerate</label>
                    <select name="semester_generate" id="semester_generate" class="form-select" required>
                        <option value="1" <?= $selected_generate_semester === 1 ? 'selected' : '' ?>>Ganjil</option>
                        <option value="2" <?= $selected_generate_semester === 2 ? 'selected' : '' ?>>Genap</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <div class="alert alert-info mb-0">
                        <i class="bi bi-info-circle"></i> 
                        Generate rata-rata semua jenis nilai harian dalam rentang semester terpilih ke <code>tb_leger_nilai</code>. Rata-rata dihitung per tanggal dan semester leger disesuaikan dengan tingkat kelas.
                    </div>
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <button type="submit" name="generate_nilai" class="btn btn-success w-100" onclick="return confirm('Yakin ingin generate nilai rata-rata ke tb_leger_nilai? Semua nilai yang sudah ada akan diperbarui.')">
                        <i class="bi bi-calculator"></i> Generate Nilai ke Leger
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Tabel Nilai Harian -->
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5>Daftar Nilai Harian</h5>
            <a href="tambah.php" class="btn btn-success btn-sm">
                <i class="bi bi-plus-lg"></i> Tambah Nilai
            </a>
        </div>
        <div class="card-body">
            <!-- Dropdown Pilih Jumlah Baris Per Halaman -->
            <div class="mb-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <label>Tampilkan: </label>
                        <select id="perPageSelect" class="form-control d-inline-block w-auto">
                            <option value="50" <?= $per_page == 50 ? 'selected' : '' ?>>50 baris</option>
                            <option value="100" <?= $per_page == 100 ? 'selected' : '' ?>>100 baris</option>
                            <option value="semua" <?= $per_page == 'semua' ? 'selected' : '' ?>>Semua</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="table-responsive">
            <script>
                document.getElementById('perPageSelect').addEventListener('change', function() {
                    const currentUrl = new URL(window.location.href);
                    currentUrl.searchParams.set('per_page', this.value);
                    currentUrl.searchParams.set('page', 1);
                    window.location.href = currentUrl.href;
                });
            </script>
                <table class="table table-bordered table-striped">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Tanggal</th>
                            <th>Siswa</th>
                            <th>Mata Pelajaran</th>
                            <th>Guru</th>
                            <th>Jenis Nilai</th>
                            <th>Nilai</th>
                            <th>Keterangan</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($nilai_harian)): ?>
                            <?php $no = 1; foreach ($nilai_harian as $nilai): ?>
                                <tr>
                                    <td><?= $no++ ?></td>
                                    <td><?= htmlspecialchars($nilai['tanggal']) ?></td>
                                    <td><?= htmlspecialchars($nilai['nama_siswa'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($nilai['nama_mapel'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($nilai['nama_guru'] ?? '-') ?></td>
                                    <td>
                                        <?php
                                        $jenis_nilai = $nilai['jenis_nilai'] ?? '-';
                                        $warna_jenis = $jenis_nilai == 'Ulangan' ? 'bg-warning' : ($jenis_nilai == 'Tugas' ? 'bg-info' : ($jenis_nilai == 'Praktik' ? 'bg-success' : 'bg-secondary'));
                                        ?>
                                        <span class="badge <?= $warna_jenis ?>"><?= htmlspecialchars($jenis_nilai) ?></span>
                                    </td>
                                    <td><span class="badge bg-primary"><?= htmlspecialchars($nilai['nilai']) ?></span></td>
                                    <td><?= htmlspecialchars($nilai['keterangan'] ?? '-') ?></td>
                                    <td>
                                        <a href="edit.php?id=<?= $nilai['id'] ?>" class="btn btn-warning btn-sm">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                        <a href="hapus.php?id=<?= $nilai['id'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Yakin hapus?')">
                                            <i class="bi bi-trash"></i>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="9" class="text-center">Belum ada data nilai harian</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
                
                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                <nav aria-label="Page navigation" class="mt-4">
                    <ul class="pagination justify-content-center">
                        <!-- Tombol Previous -->
                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=<?= $page-1 ?><?= $id_kelas ? '&id_kelas='.$id_kelas : '' ?><?= $id_mapel ? '&id_mapel='.$id_mapel : '' ?><?= $per_page ? '&per_page='.$per_page : '' ?>">Previous</a>
                        </li>
                        
                        <!-- Tampilkan halaman pertama, 3 halaman aktif, dan halaman akhir -->
                        <?php
                        // Selalu tampilkan halaman 1
                        if ($page > 3): ?>
                            <li class="page-item">
                                <a class="page-link" href="?page=1<?= $id_kelas ? '&id_kelas='.$id_kelas : '' ?><?= $id_mapel ? '&id_mapel='.$id_mapel : '' ?><?= $per_page ? '&per_page='.$per_page : '' ?>">1</a>
                            </li>
                            <li class="page-item disabled"><span class="page-link">...</span></li>
                        <?php endif;

                        // Tampilkan 3 halaman di sekitar halaman saat ini
                        $start_page = max(1, $page - 1);
                        $end_page = min($total_pages, $page + 1);
                        for ($i = $start_page; $i <= $end_page; $i++): ?>
                            <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                                <a class="page-link" href="?page=<?= $i ?><?= $id_kelas ? '&id_kelas='.$id_kelas : '' ?><?= $id_mapel ? '&id_mapel='.$id_mapel : '' ?><?= $per_page ? '&per_page='.$per_page : '' ?>"><?= $i ?></a>
                            </li>
                        <?php endfor;

                        // Selalu tampilkan halaman terakhir jika belum tercover
                        if ($page < $total_pages - 2): ?>
                            <li class="page-item disabled"><span class="page-link">...</span></li>
                            <li class="page-item">
                                <a class="page-link" href="?page=<?= $total_pages ?><?= $id_kelas ? '&id_kelas='.$id_kelas : '' ?><?= $id_mapel ? '&id_mapel='.$id_mapel : '' ?><?= $per_page ? '&per_page='.$per_page : '' ?>"><?= $total_pages ?></a>
                            </li>
                        <?php endif; ?>
                        
                        <!-- Tombol Next -->
                        <li class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=<?= $page+1 ?><?= $id_kelas ? '&id_kelas='.$id_kelas : '' ?><?= $id_mapel ? '&id_mapel='.$id_mapel : '' ?><?= $per_page ? '&per_page='.$per_page : '' ?>">Next</a>
                        </li>
                    </ul>
                </nav>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>