<?php
require '../vendor/autoload.php';
include '../config/koneksi.php';
session_start();

// Cek autentikasi admin atau kurikulum
require_once __DIR__ . '/../dashboard/kurikulum/_init.php';
if (!kurikulum_is_authorized()) {
    header("Location: ../login.php");
    exit;
}
$is_admin_leger = (strtolower(trim((string)($_SESSION['level'] ?? ''))) === 'admin');
$back_leger_url = $is_admin_leger ? '../dashboard/admin.php' : '../dashboard/kurikulum/index.php?tab=eval_leger';

// Deteksi nama kolom mapel di tb_leger_nilai (id_pelajaran vs id_mapel)
$leger_mapel_col = 'id_pelajaran';
if ($resColsLn = @$conn->query("SHOW COLUMNS FROM tb_leger_nilai")) {
    $lnCols = [];
    while ($cLn = $resColsLn->fetch_assoc()) {
        $lnCols[$cLn['Field']] = true;
    }
    if (isset($lnCols['id_pelajaran'])) {
        $leger_mapel_col = 'id_pelajaran';
    } elseif (isset($lnCols['id_mapel'])) {
        $leger_mapel_col = 'id_mapel';
    }
}

// Handle import Excel
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['excel_file'])) {
    $file = $_FILES['excel_file'];

    // Validasi file
    if ($file['error'] == 0) {
        $allowed_types = ['application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];
        if (in_array($file['type'], $allowed_types)) {
            try {
                $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file['tmp_name']);
                $worksheet = $spreadsheet->getActiveSheet();
                $rows = $worksheet->toArray();

                $success_count = 0;
                $error_count = 0;
                $errors = [];

                // Skip header row (assuming first row is header)
                for ($i = 1; $i < count($rows); $i++) {
                    $row = $rows[$i];

                    // Assuming columns: NIS, Nama Siswa, Kelas, Pelajaran, Nilai
                    $nis = trim($row[0] ?? '');
                    $nama_siswa = trim($row[1] ?? '');
                    $nama_kelas = trim($row[2] ?? '');
                    $nama_pelajaran = trim($row[3] ?? '');
                    $nilai = trim($row[4] ?? '');

                    if (empty($nis) || empty($nama_siswa) || empty($nama_kelas) || empty($nama_pelajaran) || empty($nilai)) {
                        $error_count++;
                        $errors[] = "Baris " . ($i + 1) . ": Data tidak lengkap";
                        continue;
                    }

                    // Cari id_siswa berdasarkan NIS
                    $stmt_siswa = $conn->prepare("SELECT id_siswa FROM tb_siswa WHERE nis = ?");
                    if (!$stmt_siswa) {
                        $errors[] = "Baris " . ($i + 1) . ": Gagal menyiapkan query siswa. " . $conn->error;
                        $error_count++;
                        continue;
                    }
                    $stmt_siswa->bind_param("s", $nis);
                    $stmt_siswa->execute();
                    $siswa_result = $stmt_siswa->get_result();

                    if ($siswa_result->num_rows == 0) {
                        $error_count++;
                        $errors[] = "Baris " . ($i + 1) . ": NIS $nis tidak ditemukan";
                        continue;
                    }
                    $id_siswa = $siswa_result->fetch_assoc()['id_siswa'];
                    $stmt_siswa->close();

                    // Cari id_mapel berdasarkan nama mapel (pelajaran)
                    $stmt_mapel = $conn->prepare("SELECT id_mapel FROM mapel WHERE nama_mapel = ?");
                    if (!$stmt_mapel) {
                        $errors[] = "Baris " . ($i + 1) . ": Gagal menyiapkan query pelajaran. " . $conn->error;
                        $error_count++;
                        continue;
                    }
                    $stmt_mapel->bind_param("s", $nama_pelajaran);
                    $stmt_mapel->execute();
                    $mapel_result = $stmt_mapel->get_result();

                    if ($mapel_result->num_rows == 0) {
                        $error_count++;
                        $errors[] = "Baris " . ($i + 1) . ": Pelajaran $nama_pelajaran tidak ditemukan";
                        continue;
                    }
                    $id_mapel = $mapel_result->fetch_assoc()['id_mapel'];
                    $stmt_mapel->close();

                    // Tentukan semester & tahun pelajaran aktif agar tidak menimpa default 2024/2025
                    $import_semester = isset($_POST['semester']) ? intval($_POST['semester']) : 1;
                    if ($import_semester < 1 || $import_semester > 6) {
                        $import_semester = 1;
                    }
                    $import_tahun = trim((string)($_POST['tahun_pelajaran'] ?? ''));
                    if ($import_tahun === '') {
                        $tp_res = @$conn->query("SELECT tahun_ajaran FROM tb_tahun_ajaran WHERE is_active = 1 LIMIT 1");
                        $tp_row = ($tp_res instanceof mysqli_result) ? $tp_res->fetch_assoc() : null;
                        $import_tahun = !empty($tp_row['tahun_ajaran']) ? (string)$tp_row['tahun_ajaran'] : (date('Y') . '/' . (date('Y') + 1));
                    }

                    // Insert atau update data leger nilai
                    $nilai_num = floatval($nilai);
                    $insert_query = $conn->prepare("INSERT INTO tb_leger_nilai (id_siswa, {$leger_mapel_col}, semester, tahun_pelajaran, nilai) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)");
                    $insert_query->bind_param("iiisd", $id_siswa, $id_mapel, $import_semester, $import_tahun, $nilai_num);

                    if ($insert_query->execute()) {
                        $success_count++;
                    } else {
                        $error_count++;
                        $errors[] = "Baris " . ($i + 1) . ": Gagal menyimpan data - " . $conn->error;
                    }
                    $insert_query->close();
                }

                if ($success_count > 0) {
                    $message = "Import berhasil! $success_count data berhasil diproses.";
                    $message_type = 'success';
                }

                if ($error_count > 0) {
                    $message .= " $error_count data gagal diproses.";
                    $message_type = $success_count > 0 ? 'warning' : 'danger';
                    if (!empty($errors)) {
                        $message .= "<br><small>" . implode("<br>", array_slice($errors, 0, 5)) . (count($errors) > 5 ? "<br>..." : "") . "</small>";
                    }
                }

            } catch (Exception $e) {
                $message = "Error memproses file: " . $e->getMessage();
                $message_type = 'danger';
            }
        } else {
            $message = "Format file tidak didukung. Harap upload file Excel (.xls atau .xlsx)";
            $message_type = 'danger';
        }
    } else {
        $message = "Error upload file: " . $file['error'];
        $message_type = 'danger';
    }
}

// Ambil parameter dengan validasi
$limit = isset($_GET['limit']) ? min(max(1, (int)$_GET['limit']), 100) : 10;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$filter_kelas = isset($_GET['filter_kelas']) ? (int)$_GET['filter_kelas'] : null;
$filter_pelajaran = isset($_GET['filter_pelajaran']) ? (int)$_GET['filter_pelajaran'] : null;
$offset = ($page - 1) * $limit;

// Query dasar
$base_query = "FROM tb_leger_nilai ln
               LEFT JOIN tb_siswa s ON ln.id_siswa = s.id_siswa
               LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
               LEFT JOIN mapel p ON ln.{$leger_mapel_col} = p.id_mapel";
$where_clause = "";
$conditions = [];
if ($filter_kelas) $conditions[] = "s.id_kelas = $filter_kelas";
if ($filter_pelajaran) $conditions[] = "ln.{$leger_mapel_col} = $filter_pelajaran";
if (!empty($conditions)) $where_clause = " WHERE " . implode(" AND ", $conditions);

// Hitung total data leger nilai
$totalQuery = $conn->query("SELECT COUNT(*) AS total $base_query $where_clause");
if (!$totalQuery) {
    die("Query error: " . $conn->error);
}
$totalData = $totalQuery->fetch_assoc()['total'];
$totalPages = ceil($totalData / $limit);

// Ambil data leger nilai
$query = "SELECT ln.*, s.nama_siswa, s.nis, k.nama_kelas, p.nama_mapel
          $base_query
          $where_clause
          ORDER BY k.nama_kelas ASC, s.nama_siswa ASC, p.nama_mapel ASC
          LIMIT $limit OFFSET $offset";
$result = $conn->query($query);

// Ambil data kelas untuk dropdown filter
$kelasList = $conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas");

// Ambil data pelajaran untuk dropdown filter
$pelajaranList = $conn->query("SELECT id_mapel, nama_mapel FROM mapel ORDER BY nama_mapel");
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <title>Data Leger Nilai</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <style>
        .filter-section {
            background-color: #f8f9fa;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
<div class="container mt-4">
    <h3 class="mb-4">Data Leger Nilai</h3>

    <!-- Filter -->
    <div class="filter-section">
        <form method="GET" class="row g-3 align-items-center">
            <input type="hidden" name="limit" value="<?= $limit ?>">
            <input type="hidden" name="page" value="1">
            <div class="col-auto">
                <label for="filter_kelas" class="form-label">Filter Kelas:</label>
            </div>
            <div class="col-auto">
                <select name="filter_kelas" id="filter_kelas" class="form-select" onchange="this.form.submit()">
                    <option value="">-- Semua Kelas --</option>
                    <?php while ($k = $kelasList->fetch_assoc()): ?>
                        <option value="<?= $k['id_kelas'] ?>"
                            <?= ($filter_kelas == $k['id_kelas']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($k['nama_kelas']) ?>
                        </option>
                    <?php endwhile; ?>
                </select>
            </div>
            <div class="col-auto">
                <label for="filter_pelajaran" class="form-label">Filter Pelajaran:</label>
            </div>
            <div class="col-auto">
                <select name="filter_pelajaran" id="filter_pelajaran" class="form-select" onchange="this.form.submit()">
                    <option value="">-- Semua Pelajaran --</option>
                    <?php if ($pelajaranList) while ($p = $pelajaranList->fetch_assoc()): ?>
                        <option value="<?= $p['id_mapel'] ?>"
                            <?= ($filter_pelajaran == $p['id_mapel']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($p['nama_mapel']) ?>
                        </option>
                    <?php endwhile; ?>
                </select>
            </div>
            <div class="col-auto">
                <a href="data_leger_nilai.php?limit=<?= $limit ?>" class="btn btn-outline-secondary">Reset Filter</a>
            </div>
        </form>
    </div>

    <!-- Pilih limit per halaman -->
    <form method="GET" class="row g-2 align-items-center mb-3">
        <?php if ($filter_kelas): ?>
            <input type="hidden" name="filter_kelas" value="<?= $filter_kelas ?>">
        <?php endif; ?>
        <?php if ($filter_pelajaran): ?>
            <input type="hidden" name="filter_pelajaran" value="<?= $filter_pelajaran ?>">
        <?php endif; ?>
        <div class="col-auto">
            <label for="limit" class="form-label">Tampilkan:</label>
        </div>
        <div class="col-auto">
            <select name="limit" id="limit" class="form-select" onchange="this.form.submit()">
                <?php foreach ([10, 25, 50, 100] as $opt): ?>
                    <option value="<?= $opt ?>" <?= $limit == $opt ? 'selected' : '' ?>><?= $opt ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-auto">
            <span class="form-text">data per halaman</span>
        </div>
    </form>

    <!-- Aksi -->
    <div class="mb-3 d-flex gap-2 align-items-center flex-wrap">
        <a href="<?= htmlspecialchars($back_leger_url) ?>" class="btn btn-secondary">Kembali</a>
        <a href="tambah_leger_nilai.php" class="btn btn-success">Tambah Leger Nilai</a>
        <a href="download_format_leger.php" class="btn btn-info">Download Format Excel</a>
    </div>

    <!-- Import Excel -->
    <div class="card mb-4">
        <div class="card-header">
            <h5 class="mb-0">Import Data Leger Nilai dari Excel</h5>
        </div>
        <div class="card-body">
            <?php if (!empty($message)): ?>
                <div class="alert alert-<?= $message_type ?> alert-dismissible fade show" role="alert">
                    <?= $message ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <form method="POST" enctype="multipart/form-data">
                <div class="row g-3 align-items-end">
                    <div class="col-md-8">
                        <label for="excel_file" class="form-label">Pilih File Excel (.xls atau .xlsx)</label>
                        <input type="file" class="form-control" id="excel_file" name="excel_file"
                               accept=".xls,.xlsx" required>
                        <div class="form-text">
                            Format kolom: NIS | Nama Siswa | Kelas | Pelajaran | Nilai
                        </div>
                    </div>
                    <div class="col-md-4">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="bi bi-upload"></i> Import Data
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <table class="table table-bordered table-striped">
        <thead class="table-light">
            <tr>
                <th>No</th>
                <th>NIS</th>
                <th>Nama Siswa</th>
                <th>Kelas</th>
                <th>Pelajaran</th>
                <th>Nilai</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($result->num_rows > 0):
                $no = $offset + 1;
                while ($row = $result->fetch_assoc()): ?>
                <tr>
                    <td><?= $no++ ?></td>
                    <td><?= htmlspecialchars($row['nis'] ?? '-') ?></td>
                    <td><?= htmlspecialchars($row['nama_siswa']) ?></td>
                    <td><?= htmlspecialchars($row['nama_kelas'] ?? '-') ?></td>
                    <td><?= htmlspecialchars($row['nama_mapel'] ?? '-') ?></td>
                    <td><?= htmlspecialchars($row['nilai'] ?? '-') ?></td>
                    <td>
                        <a href="edit_leger_nilai.php?id=<?= $row['id_leger'] ?><?= $filter_kelas ? '&filter_kelas='.$filter_kelas : '' ?><?= $filter_pelajaran ? '&filter_pelajaran='.$filter_pelajaran : '' ?>" class="btn btn-sm btn-primary">Edit</a>
                        <a href="hapus_leger_nilai.php?id=<?= $row['id_leger'] ?>" class="btn btn-sm btn-danger"
                           onclick="return confirm('Yakin ingin menghapus leger nilai ini?')">Hapus</a>
                    </td>
                </tr>
            <?php endwhile; else: ?>
                <tr><td colspan="7" class="text-center">Belum ada data leger nilai<?= $filter_kelas || $filter_pelajaran ? ' dengan filter ini' : '' ?>.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>

    <!-- Pagination -->
    <nav aria-label="Page navigation">
        <ul class="pagination justify-content-center">
            <?php if ($page > 1): ?>
                <li class="page-item">
                    <a class="page-link" href="?page=<?= $page-1 ?>&limit=<?= $limit ?><?= $filter_kelas ? '&filter_kelas='.$filter_kelas : '' ?><?= $filter_pelajaran ? '&filter_pelajaran='.$filter_pelajaran : '' ?>">Previous</a>
                </li>
            <?php endif; ?>

            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                    <a class="page-link" href="?page=<?= $i ?>&limit=<?= $limit ?><?= $filter_kelas ? '&filter_kelas='.$filter_kelas : '' ?><?= $filter_pelajaran ? '&filter_pelajaran='.$filter_pelajaran : '' ?>"><?= $i ?></a>
                </li>
            <?php endfor; ?>

            <?php if ($page < $totalPages): ?>
                <li class="page-item">
                    <a class="page-link" href="?page=<?= $page+1 ?>&limit=<?= $limit ?><?= $filter_kelas ? '&filter_kelas='.$filter_kelas : '' ?><?= $filter_pelajaran ? '&filter_pelajaran='.$filter_pelajaran : '' ?>">Next</a>
                </li>
            <?php endif; ?>
        </ul>
    </nav>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
