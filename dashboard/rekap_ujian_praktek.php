<?php
session_start();
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header('Location: ../login.php');
    exit;
}
include '../config/koneksi.php';

// Parameters
$limit = isset($_GET['limit']) ? max(1, (int)$_GET['limit']) : 10;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$mapel_filter = isset($_GET['mapel']) ? (int)$_GET['mapel'] : 0;
$semester_filter = isset($_GET['semester']) ? (int)$_GET['semester'] : 0;
$tahun_filter = isset($_GET['tahun']) ? trim($_GET['tahun']) : '';
$kelas_filter = isset($_GET['kelas']) ? (int)$_GET['kelas'] : 0;
$jurusan_filter = isset($_GET['jurusan']) ? (int)$_GET['jurusan'] : 0;
$offset = ($page - 1) * $limit;

// Build WHERE clause
$where_conditions = ['1=1'];
$params = [];
$types = '';

// Search
if ($search) {
    $where_conditions[] = "(s.nama_lengkap LIKE ? OR m.nama_mapel LIKE ? OR u.nama_user LIKE ?)";
    $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%";
    $types .= 'sss';
}

// Filters
if ($mapel_filter) {
    $where_conditions[] = "up.id_mapel = ?";
    $params[] = $mapel_filter;
    $types .= 'i';
}
if ($semester_filter) {
    $where_conditions[] = "up.semester = ?";
    $params[] = $semester_filter;
    $types .= 'i';
}
if ($tahun_filter) {
    $where_conditions[] = "up.tahun_pelajaran = ?";
    $params[] = $tahun_filter;
    $types .= 's';
}
if ($kelas_filter) {
    $where_conditions[] = "s.id_kelas = ?";
    $params[] = $kelas_filter;
    $types .= 'i';
}
if ($jurusan_filter) {
    $where_conditions[] = "k.id_jurusan = ?";
    $params[] = $jurusan_filter;
    $types .= 'i';
}
$where = implode(' AND ', $where_conditions);

// Count total
$count_sql = "SELECT COUNT(*) as total FROM tb_ujian_praktek up 
              JOIN tb_siswa s ON up.id_siswa = s.id_siswa 
              JOIN mapel m ON up.id_mapel = m.id_mapel 
              LEFT JOIN tb_user u ON up.input_by = u.id_user 
              WHERE $where";
$stmt_count = $conn->prepare($count_sql);
if (!empty($params)) {
    if (!$stmt_count || !$stmt_count->bind_param($types, ...$params)) {
        error_log("Count bind failed: " . $conn->error);
        $total = 0;
    } else {
        $stmt_count->execute();
    }
} else {
    $stmt_count->execute();
}
$stmt_count->execute();
if ($stmt_count) {
    $total_result = $stmt_count->get_result();
    $total_row = $total_result->fetch_assoc();
    $total = $total_row['total'] ?? 0;
} else {
    $total = 0;
}
$total_pages = ceil($total / $limit);

// Fetch data
$order_sql = "SELECT up.*, s.nama_lengkap, s.kelas, m.nama_mapel, u.nama_user as guru_nama, 
              up.total_nilai, up.catatan, up.input_date 
              FROM tb_ujian_praktek up 
              JOIN tb_siswa s ON up.id_siswa = s.id_siswa 
              JOIN mapel m ON up.id_mapel = m.id_mapel 
              LEFT JOIN tb_user u ON up.input_by = u.id_user 
              WHERE $where 
              ORDER BY up.input_date DESC LIMIT ? OFFSET ?";
$stmt_data = $conn->prepare($order_sql);
if ($stmt_data) {
    $new_params = array_merge($params, [$limit, $offset]);
    $new_types = $types . 'ii';
    $stmt_data->bind_param($new_types, ...$new_params);
    $stmt_data->execute();
} else {
    error_log("Data query prepare failed: " . $conn->error);
}
if ($stmt_data) {
    $result = $stmt_data->get_result();
} else {
    $result = false;
}

// Stats
$stats_sql = "SELECT 
    COUNT(*) as total_ujian,
    AVG(up.total_nilai) as rata_rata,
    COUNT(CASE WHEN up.total_nilai >= 75 THEN 1 END) as lulus_count
    FROM tb_ujian_praktek up 
    JOIN tb_siswa s ON up.id_siswa = s.id_siswa 
    LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
    LEFT JOIN jurusan j ON k.id_jurusan = j.id_jurusan
    WHERE $where";
$stmt_stats = $conn->prepare($stats_sql);
if (!empty($params)) {
    if (!$stmt_stats || !$stmt_stats->bind_param($types, ...$params)) {
        error_log("Stats bind failed: " . $conn->error);
    } else {
        $stmt_stats->execute();
    }
} else {
    $stmt_stats->execute();
}
$stmt_stats->execute();
if ($stmt_stats) {
    $stats_result = $stmt_stats->get_result();
    $stats = $stats_result->fetch_assoc() ?: [];
} else {
    $stats = [];
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Rekap Ujian Praktek - Admin</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
<style>
.table th { white-space: nowrap; }
.stats-card { border-radius: 12px; }
</style>
</head>
<body class="bg-light">
<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="bi bi-clipboard-data"></i> Rekap Ujian Praktek</h2>
        <a href="admin.php" class="btn btn-secondary"><i class="bi bi-arrow-left"></i> Kembali</a>
    </div>

    <!-- Stats Cards -->
    <div class="row mb-4 g-3">
        <div class="col-md-4">
            <div class="card stats-card bg-info text-white shadow">
                <div class="card-body text-center">
                    <i class="bi bi-check-circle fs-1"></i>
    <h3><?= number_format($stats['total_ujian'] ?? 0) ?></h3>
                    <p>Total Ujian</p>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card stats-card bg-success text-white shadow">
                <div class="card-body text-center">
                    <i class="bi bi-graph-up"></i>
                    <h3><?= round($stats['rata_rata'], 1) ?: 0 ?>%</h3>
                    <p>Rata-rata Nilai</p>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card stats-card bg-warning text-white shadow">
                <div class="card-body text-center">
                    <i class="bi bi-award"></i>
                    <h3><?= $stats['lulus_count'] ?? 0 ?></h3>
                    <p>Siswa Lulus (≥75)</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <form method="GET" class="row g-3 mb-3">
        <div class="col-md-3">
            <label class="form-label">Tampilkan:</label>
            <select name="limit" class="form-select" onchange="this.form.submit()">
                <option value="10" <?= $limit==10?'selected':'' ?>>10</option>
                <option value="25" <?= $limit==25?'selected':'' ?>>25</option>
                <option value="50" <?= $limit==50?'selected':'' ?>>50</option>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label">Mapel:</label>
            <select name="mapel" class="form-select" onchange="this.form.submit()">
                <option value="0">Semua Mapel</option>
                <?php
                $mapels = $conn->query("SELECT id_mapel, nama_mapel FROM mapel ORDER BY nama_mapel");
                while ($m = $mapels->fetch_assoc()): ?>
                <option value="<?= $m['id_mapel'] ?>" <?= $mapel_filter==$m['id_mapel']?'selected':'' ?>>
                    <?= htmlspecialchars($m['nama_mapel']) ?>
                </option>
                <?php endwhile; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label">Semester:</label>
            <select name="semester" class="form-select" onchange="this.form.submit()">
                <option value="0">Semua</option>
                <option value="1" <?= $semester_filter==1?'selected':'' ?>>1</option>
                <option value="2" <?= $semester_filter==2?'selected':'' ?>>2</option>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label">Tahun:</label>
            <input type="text" name="tahun" class="form-control" value="<?= htmlspecialchars($tahun_filter) ?>" 
                   placeholder="2024/2025" onchange="this.form.submit()">
        </div>
        <div class="col-md-1">
            <label class="form-label">Kelas:</label>
            <select name="kelas" class="form-select" onchange="this.form.submit()">
                <option value="0">Semua</option>
                <?php
                $kelas_list = $conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas");
                while ($k = $kelas_list->fetch_assoc()): ?>
                <option value="<?= $k['id_kelas'] ?>" <?= $kelas_filter == $k['id_kelas'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($k['nama_kelas']) ?>
                </option>
                <?php endwhile; ?>
            </select>
        </div>
        <div class="col-md-1">
            <label class="form-label">Jurusan:</label>
            <select name="jurusan" class="form-select" onchange="this.form.submit()">
                <option value="0">Semua</option>
                <?php
                $jurusan_list = $conn->query("SELECT id_jurusan, nama_jurusan FROM jurusan ORDER BY nama_jurusan");
                while ($j = $jurusan_list->fetch_assoc()): ?>
                <option value="<?= $j['id_jurusan'] ?>" <?= $jurusan_filter == $j['id_jurusan'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($j['nama_jurusan']) ?>
                </option>
                <?php endwhile; ?>
            </select>
        </div>
        <div class="col-md-2">
            <input type="text" name="search" class="form-control" placeholder="Cari siswa/mapel/guru..."
                   value="<?= htmlspecialchars($search) ?>">
            <button type="submit" class="btn btn-primary w-100 mt-1">Cari</button>
        </div>
    </form>

    <!-- Table -->
    <div class="table-responsive">
        <table class="table table-hover table-striped">
            <thead class="table-dark">
                <tr>
                    <th>Siswa</th>
<th class="d-none d-md-table-cell">Kelas</th>
<th class="d-none d-lg-table-cell">Jurusan</th>
                    <th>Mapel</th>
                    <th>Semester</th>
                    <th>Tahun</th>
                    <th>Total Nilai</th>
                    <th>Guru Input</th>
                    <th>Tgl Input</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($result && $result->num_rows > 0): while($row = $result->fetch_assoc()): ?>
                <tr>
                    <td><?= htmlspecialchars($row['nama_lengkap']) ?></td>
<td class="d-none d-md-table-cell"><?= htmlspecialchars($row['kelas']) ?></td>
<td class="d-none d-lg-table-cell"><?= htmlspecialchars($row['nama_jurusan'] ?? '-') ?></td>
                    <td><?= htmlspecialchars($row['nama_mapel']) ?></td>
                    <td><?= $row['semester'] ?></td>
                    <td><?= htmlspecialchars($row['tahun_pelajaran']) ?></td>
                    <td><span class="badge <?= $row['total_nilai'] >=75 ? 'bg-success' : 'bg-warning' ?>">
                        <?= round($row['total_nilai'],1) ?>%
                    </span></td>
                    <td><?= htmlspecialchars($row['guru_nama'] ?? 'N/A') ?></td>
                    <td><?= date('d/m/Y', strtotime($row['input_date'])) ?></td>
                    <td>
                        <a href="#" class="btn btn-sm btn-outline-primary">Detail</a>
                        <a href="#" class="btn btn-sm btn-outline-warning">Edit</a>
                    </td>
                </tr>
                <?php endwhile; else: ?>
                <tr><td colspan="9" class="text-center py-4">Tidak ada data ujian praktek.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Pagination -->
    <?php if($total_pages > 1): ?>
    <nav aria-label="Pagination">
        <ul class="pagination justify-content-center">
            <?php
            $query = $_GET;
            $start = max(1, $page-2);
            $end = min($total_pages, $page+2);
            for($i=$start; $i<=$end; $i++):
                $query['page'] = $i;
                $link = '?' . http_build_query($query);
            ?>
            <li class="page-item <?= $i==$page ? 'active' : '' ?>">
                <a class="page-link" href="<?= $link ?>"><?= $i ?></a>
            </li>
            <?php endfor; ?>
        </ul>
    </nav>
    <?php endif; ?>

    <div class="mt-3">
        <a href="admin.php" class="btn btn-secondary me-2"><i class="bi bi-arrow-left"></i> Dashboard</a>
        <a href="../guru/manage_items_ujian.php" class="btn btn-warning" target="_blank">Kelola Items</a>
    </div>
</div>
</body>
</html>

