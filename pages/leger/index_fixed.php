<?php
require '../../vendor/autoload.php';
include '../../config/koneksi.php';
session_start();

if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

$message = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_nilai'])) {
    $id_siswa = intval($_POST['id_siswa']);
    $id_pelajaran = intval($_POST['id_pelajaran']);
    $semester = intval($_POST['semester']);
    $tahun_pelajaran = $_POST['tahun_pelajaran'];
    $nilai = intval($_POST['nilai']);

    // If mapel is PKL, update data_pkl table
    if ($id_pelajaran == $pkl_mapel_id && $pkl_mapel_id !== null) {
        $check = $conn->prepare("SELECT id_pkl FROM data_pkl WHERE id_siswa = ?");
        $check->bind_param("i", $id_siswa);
        $check->execute();
        $result = $check->get_result();

        if ($result->num_rows > 0) {
            $update = $conn->prepare("UPDATE data_pkl SET nilai_pkl = ? WHERE id_siswa = ?");
            $update->bind_param("ii", $nilai, $id_siswa);
        } else {
            $update = $conn->prepare("INSERT INTO data_pkl (id_siswa, nilai_pkl) VALUES (?, ?)");
            $update->bind_param("ii", $id_siswa, $nilai);
        }
        
        if ($update->execute()) {
            $message = "Nilai PKL berhasil disimpan!";
        } else {
            $message = "Gagal menyimpan nilai PKL: " . $conn->error;
        }
    } else {
        $check = $conn->prepare("SELECT id_leger FROM tb_leger_nilai WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ?");
        $check->bind_param("iiis", $id_siswa, $id_pelajaran, $semester, $tahun_pelajaran);
        $check->execute();
        $result = $check->get_result();

        if ($result->num_rows > 0) {
            $update = $conn->prepare("UPDATE tb_leger_nilai SET nilai = ? WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ?");
            $update->bind_param("diiis", $nilai, $id_siswa, $id_pelajaran, $semester, $tahun_pelajaran);
        } else {
            $update = $conn->prepare("INSERT INTO tb_leger_nilai (id_siswa, id_pelajaran, semester, tahun_pelajaran, nilai) VALUES (?, ?, ?, ?, ?)");
            $update->bind_param("iiisd", $id_siswa, $id_pelajaran, $semester, $tahun_pelajaran, $nilai);
        }

        if ($update->execute()) {
            $message = "Nilai berhasil disimpan!";
        } else {
            $message = "Gagal menyimpan nilai: " . $conn->error;
        }
    }
}

$filter_tingkat = isset($_GET['filter_tingkat']) ? $_GET['filter_tingkat'] : '';
$filter_kelas = isset($_GET['filter_kelas']) ? intval($_GET['filter_kelas']) : 0;
$filter_semester = isset($_GET['filter_semester']) ? intval($_GET['filter_semester']) : 1;
$filter_tahun = isset($_GET['filter_tahun']) ? $_GET['filter_tahun'] : '2024/2025';

$tahun_pelajaran_options = ['2023/2024', '2024/2025', '2025/2026'];
$tingkat_options = ['', 'X', 'XI', 'XII'];

$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = isset($_GET['limit']) ? intval($_GET['limit']) : 50;
$offset = ($page - 1) * $limit;

$id_jurusan_kelas = NULL;
if ($filter_kelas > 0) {
    $kelas_query = $conn->query("SELECT id_jurusan FROM tb_kelas WHERE id_kelas = $filter_kelas");
    if ($kelas_row = $kelas_query->fetch_assoc()) {
        $id_jurusan_kelas = $kelas_row['id_jurusan'];
    }
} elseif (!empty($filter_tingkat)) {
    $kelas_query = $conn->query("SELECT k.id_jurusan FROM tb_kelas k WHERE k.nama_kelas LIKE '$filter_tingkat%' LIMIT 1");
    if ($kelas_row = $kelas_query->fetch_assoc()) {
        $id_jurusan_kelas = $kelas_row['id_jurusan'];
    }
}

$jurusan_name = '';
if ($id_jurusan_kelas) {
    $j_result = $conn->query("SELECT nama_jurusan FROM jurisdiction WHERE id_jurusan = $id_jurusan_kelas");
    if ($j_row = $j_result->fetch_assoc()) {
        $jurusan_name = $j_row['nama_jurusan'];
    }
}

if ($id_jurusan_kelas) {
    $mapel_query = "SELECT * FROM mapel WHERE id_jurusan IS NULL OR id_jURSOR = $id_jurusan_kelas ORDER BY COALESCE(urutan, 999), id_jURSOR, nama_mapel";
} else {
    $mapel_query = "SELECT * FROM mapel ORDER BY COALESCE(urutan, 999), id_jURSOR, nama_mapel";
}
$mapel_result = $conn->query($mapel_query);
$mapel_array = [];
while ($row = $mapel_result->fetch_assoc()) {
    $mapel_array[] = $row;
}

$where_kelas = "";
if (!empty($filter_tingkat)) {
    $where_kelas = " WHERE nama_kelas LIKE '" . $conn->real_escape_string($filter_tingkat) . "%'";
}
$kelas_result = $conn->query("SELECT * FROM tb_kelas" . $where_kelas . " ORDER BY nama_kelas");

$kelas_ids = [];
$kelas_map = [];
while ($k = $kelas_result->fetch_assoc()) {
    $kelas_ids[] = $k['id_kelas'];
    $kelas_map[$k['id_kelas']] = $k['nama_kelas'];
}

$count_sql = "SELECT COUNT(*) as total FROM tb_siswa s";
$where_conditions = [];

if (!empty($filter_tingkat) && !empty($kelas_ids)) {
    $where_conditions[] = "s.id_kelas IN (" . implode(',', $kelas_ids) . ")";
} elseif ($filter_kelas > 0) {
    $where_conditions[] = "s.id_kelas = " . intval($filter_kelas);
}

if (!empty($where_conditions)) {
    $count_sql .= " WHERE " . implode(' AND ', $where_conditions);
}

$count_result = $conn->query($count_sql);
$total_siswa = $count_result->fetch_assoc()['total'];
$total_pages = ceil($total_siswa / $limit);

if (!empty($kelas_ids) && $filter_kelas == 0) {
    $siswa_query = $conn->prepare("SELECT s.*, k.nama_kelas FROM tb_siswa s LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas WHERE s.id_kelas IN (" . implode(',', array_fill(0, count($kelas_ids), '?')) . ") ORDER BY k.nama_kelas, s.nama_siswa LIMIT ? OFFSET ?");
    $params = array_merge($kelas_ids, [$limit, $offset]);
    $types = str_repeat('i', count($kelas_ids)) . 'ii';
    $siswa_query->bind_param($types, ...$params);
    $siswa_query->execute();
    $siswa_result = $siswa_query->get_result();
} elseif ($filter_kelas > 0) {
    $siswa_query = $conn->prepare("SELECT s.*, k.nama_kelas FROM tb_siswa s LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas WHERE s.id_kelas = ? ORDER BY k.nama_kelas, s.nama_siswa LIMIT ? OFFSET ?");
    $siswa_query->bind_param("iii", $filter_kelas, $limit, $offset);
    $siswa_query->execute();
    $siswa_result = $siswa_query->get_result();
} else {
    $siswa_result = $conn->query("SELECT s.*, k.nama_kelas FROM tb_siswa s LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas ORDER BY k.nama_kelas, s.nama_siswa LIMIT $limit OFFSET $offset");
}

$nilai_by_siswa_pelajaran = [];
$semester_safe = intval($filter_semester);
$tahun_safe = $conn->real_escape_string($filter_tahun);
$nilai_query = $conn->query("SELECT * FROM tb_leger_nilai WHERE semester = $semester_safe AND tahun_pelajaran = '$tahun_safe'");

if ($nilai_query && $nilai_query instanceof mysqli_result) {
    while ($row = $nilai_query->fetch_assoc()) {
        $nilai_by_siswa_pelajaran[$row['id_siswa']][$row['id_pelajaran']] = $row['nilai'];
    }
}

// Dynamic PKL detection - supports both localhost (45) and cloud (40)
$pkl_mapel_id = null;
$pkl_mapel_query = $conn->query("SELECT id_mapel FROM mapel WHERE nama_mapel LIKE '%Praktek Kerja Lapangan%' OR nama_mapel LIKE '%PKL%' OR nama_mapel = 'Praktek Kerja Lapangan' LIMIT 1");
if ($pkl_mapel_query && $pkl_row = $pkl_mapel_query->fetch_assoc()) {
    $pkl_mapel_id = $pkl_row['id_mapel'];
}
if ($pkl_mapel_id === null) {
    $check_id = $conn->query("SELECT id_mapel FROM mapel WHERE id_mapel IN (40, 45) LIMIT 1");
    if ($check_id && $row = $check_id->fetch_assoc()) {
        $pkl_mapel_id = $row['id_mapel'];
    }
}

$pkl_nilai_by_siswa = [];
$pkl_query = $conn->query("SELECT id_siswa, nilai_pkl FROM data_pkl WHERE nilai_pkl IS NOT NULL AND nilai_pkl != ''");
if ($pkl_query && $pkl_query instanceof mysqli_result) {
    while ($row = $pkl_query->fetch_assoc()) {
        $pkl_nilai_by_siswa[$row['id_siswa']] = $row['nilai_pkl'];
    }
}

$us_nilai_by_siswa_mapel = [];
$us_query = $conn->query("SELECT id_siswa, id_mapel, nilai_us FROM tb_nilai_us WHERE nilai_us IS NOT NULL");
if ($us_query && $us_query instanceof mysqli_result) {
    while ($row = $us_query->fetch_assoc()) {
        $us_nilai_by_siswa_mapel[$row['id_siswa']][$row['id_mapel']] = $row['nilai_us'];
    }
}

function getPaginationUrl($page) {
    global $filter_tingkat, $filter_kelas, $filter_semester, $filter_tahun, $limit;
    return "?page=$page&filter_tingkat=$filter_tingkat&filter_kelas=$filter_kelas&filter_semester=$filter_semester&filter_tahun=$filter_tahun&limit=$limit";
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Leger Nilai - Matrix View</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .table-container { overflow-x: auto; max-height: 70vh; }
        .nilai-input { width: 60px; text-align: center; padding: 2px 5px; font-size: 12px; }
        .subject-header { writing-mode: vertical-rl; text-orientation: mixed; height: 150px; white-space: nowrap; font-size: 11px; font-weight: bold; }
        .student-row:hover { background-color: #f8f9fa; }
        .semester-tabs { margin-bottom: 20px; }
        .nav-tabs .nav-link.active { font-weight: bold; background-color: #0d6efd; color: white !important; }
        .pagination-info { font-size: 14px; color: #6c757d; }
        .mapel-umum { background-color: #e7f1ff; }
        .mapel-jurusan { background-color: #fff3cd; }
        .dropdown-menu-custom { min-width: 250px; }
    </style>
</head>
<body>
    <div class="container-fluid mt-3">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2><i class="fas fa-file-alt"></i> Leger Nilai</h2>
            <div class="d-flex gap-2">
                <a href="../../dashboard/admin.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Kembali</a>
                <div class="dropdown">
                    <button class="btn btn-primary dropdown-toggle" type="button" data-bs-toggle="dropdown"><i class="fas fa-cog"></i> Management Nilai</button>
                    <ul class="dropdown-menu dropdown-menu-custom">
                        <li><h6 class="dropdown-header">Pengaturan</h6></li>
                        <li><a class="dropdown-item" href="manage_mapel_jurusan.php"><i class="fas fa-book"></i> Setting Mata Pelajaran</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><h6 class="dropdown-header">Import / Export</h6></li>
                        <li><a class="dropdown-item" href="import_leger.php"><i class="fas fa-upload"></i> Import Nilai (Excel)</a></li>
                        <li><a class="dropdown-item" href="download_format_leger.php?semester=<?= $filter_semester ?>&id_kelas=<?= $filter_kelas ?>"><i class="fas fa-file-download"></i> Download Format Import</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="export_excel.php?semester=<?= $filter_semester ?>&kelas=<?= $filter_kelas ?>&tingkat=<?= $filter_tingkat ?>&tahun=<?= $filter_tahun ?>&id_jurusan=<?= $id_jurusan_kelas ?? '' ?>" target="_blank"><i class="fas fa-file-excel"></i> Export Excel</a></li>
                        <li><a class="dropdown-item" href="export_leger_pdf.php?semester=<?= $filter_semester ?>&kelas=<?= $filter_kelas ?>&tingkat=<?= $filter_tingkat ?>&tahun=<?= $filter_tahun ?>&id_jurusan=<?= $id_jurusan_kelas ?? '' ?>" target="_blank"><i class="fas fa-file-pdf"></i> Export PDF</a></li>
                    </ul>
                </div>
                <div class="dropdown">
                    <button class="btn btn-success dropdown-toggle" type="button" data-bs-toggle="dropdown"><i class="fas fa-edit"></i> CRUD Nilai</button>
                    <ul class="dropdown-menu dropdown-menu-custom">
                        <li><a class="dropdown-item" href="index.php"><i class="fas fa-table"></i> Input Nilai (Matrix)</a></li>
                        <li><a class="dropdown-item" href="input_nilai_per_mapel.php"><i class="fas fa-book"></i> Input Nilai per Mapel</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="data_leger_nilai.php"><i class="fas fa-list"></i> Data Leger Nilai</a></li>
                    </ul>
                </div>
        </div>

        <?php if ($message): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <div class="card mb-3">
            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-2">
                        <label class="form-label">Tahun Pelajaran</label>
                        <select name="filter_tahun" class="form-select" onchange="this.form.submit()">
                            <?php foreach ($tahun_pelajaran_options as $tahun): ?>
                            <option value="<?= $tahun ?>" <?= $filter_tahun == $tahun ? 'selected' : '' ?>><?= $tahun ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Tingkat</label>
                        <select name="filter_tingkat" class="form-select" onchange="this.form.submit()">
                            <option value="">-- Semua Tingkat --</option>
                            <?php foreach ($tingkat_options as $tingkat): ?>
                            <?php if (!empty($tingkat)): ?>
                            <option value="<?= $tingkat ?>" <?= $filter_tingkat == $tingkat ? 'selected' : '' ?>><?= $tingkat ?></option>
                            <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Filter Kelas</label>
                        <select name="filter_kelas" class="form-select" onchange="this.form.submit()">
                            <option value="0">-- Semua Kelas --</option>
                            <?php $kelas_result_filter = $conn->query("SELECT * FROM tb_kelas" . ($filter_tingkat ? " WHERE nama_kelas LIKE '$filter_tingkat%'" : "") . " ORDER BY nama_kelas"); ?>
                            <?php while ($k = $kelas_result_filter->fetch_assoc()): ?>
                            <option value="<?= $k['id_kelas'] ?>" <?= $filter_kelas == $k['id_kelas'] ? 'selected' : '' ?>><?= htmlspecialchars($k['nama_kelas']) ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Semester</label>
                        <select name="filter_semester" class="form-select" onchange="this.form.submit()">
                            <?php for ($i = 1; $i <= 6; $i++): ?>
                            <option value="<?= $i ?>" <?= $filter_semester == $i ? 'selected' : '' ?>>Semester <?= $i ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Data per Halaman</label>
                        <select name="limit" class="form-select" onchange="this.form.submit()">
                            <option value="10" <?= $limit == 10 ? 'selected' : '' ?>>10</option>
                            <option value="20" <?= $limit == 20 ? 'selected' : '' ?>>20</option>
                            <option value="30" <?= $limit == 30 ? 'selected' : '' ?>>30</option>
                            <option value="50" <?= $limit == 50 ? 'selected' : '' ?>>50</option>
                        </select>
                    </div>
                </form>
            </div>

        <ul class="nav nav-tabs semester-tabs">
            <?php for ($i = 1; $i <= 6; $i++): ?>
            <li class="nav-item">
                <a class="nav-link <?= $filter_semester == $i ? 'active' : '' ?>" href="?filter_semester=<?= $i ?>&filter_kelas=<?= $filter_kelas ?>&filter_tingkat=<?= $filter_tingkat ?>&filter_tahun=<?= $filter_tahun ?>&page=1&limit=<?= $limit ?>">Semester <?= $i ?></a>
            </li>
            <?php endfor; ?>
        </ul>

        <div class="alert alert-info mb-2">
            <small>
                <strong>Petunjuk:</strong> Klik pada nilai untuk mengedit langsung. Tekan Enter untuk menyimpan.
                | PKL hanya tampil di Semester 5
                | US hanya tampil di Semester 6
                <?php if (!empty($filter_tingkat)): ?> | Tingkat: <strong><?= $filter_tingkat ?></strong><?php endif; ?>
                <?php if ($jurusan_name): ?> | Jurusan: <strong><?= htmlspecialchars($jurusan_name) ?></strong><?php endif; ?>
                | Tahun Pelajaran: <strong><?= $filter_tahun ?></strong>
            </small>
        </div>

        <div class="table-container">
            <form method="POST" id="nilaiForm">
                <input type="hidden" name="update_nilai" value="1">
                <input type="hidden" name="id_siswa" id="input_id_siswa">
                <input type="hidden" name="id_pelajaran" id="input_id_pelajaran">
                <input type="hidden" name="semester" value="<?= $filter_semester ?>">
                <input type="hidden" name="tahun_pelajaran" value="<?= $filter_tahun ?>">
                <input type="hidden" name="nilai" id="input_nilai">
                
                <table class="table table-bordered table-sm" id="legerTable">
                    <thead class="table-dark">
                        <tr>
                            <th rowspan="2" class="text-center align-middle" style="width: 50px;">No</th>
                            <th rowspan="2" class="text-center align-middle">NIS</th>
                            <th rowspan="2" class="text-center align-middle">Nama Siswa</th>
                            <th rowspan="2" class="text-center align-middle">Kelas</th>
                            <?php foreach ($mapel_array as $mapel): ?>
                            <?php 
                            $is_pkl = ($pkl_mapel_id !== null && $mapel['id_mapel'] == $pkl_mapel_id);
                            $show_pkl = $is_pkl && ($filter_semester == 5);
                            if ($is_pkl && !$show_pkl) { continue; }
                            ?>
                            <th class="text-center subject-header <?= $mapel['id_jurusan'] ? 'mapel-jurusan' : 'mapel-umum' ?>" title="<?= htmlspecialchars($mapel['nama_mapel']) ?>"><?= htmlspecialchars($mapel['nama_mapel']) ?></th>
                            <?php if ($filter_semester == 6): ?>
                            <th class="text-center subject-header" style="background-color: #6c5ce7; color: white;">US</th>
                            <?php endif; ?>
                            <?php endforeach; ?>
                            <th rowspan="2" class="text-center align-middle">Rata-rata</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $no = $offset + 1;
                        while ($siswa = $siswa_result->fetch_assoc()): 
                            $total_nilai = 0;
                            $count_nilai = 0;
                        ?>
                        <tr class="student-row">
                            <td class="text-center"><?= $no++ ?></td>
                            <td><?= htmlspecialchars($siswa['nis']) ?></td>
                            <td><?= htmlspecialchars($siswa['nama_siswa']) ?></td>
                            <td><?= htmlspecialchars($siswa['nama_kelas'] ?? '-') ?></td>
                            <?php foreach ($mapel_array as $mapel): ?>
                            <?php 
                            if ($pkl_mapel_id !== null && $mapel['id_mapel'] == $pkl_mapel_id && $filter_semester != 5) { continue; }
                            
                            if ($pkl_mapel_id !== null && $mapel['id_mapel'] == $pkl_mapel_id) {
                                $nilai = $pkl_nilai_by_siswa[$siswa['id_siswa']] ?? '';
                            } else {
                                $nilai = $nilai_by_siswa_pelajaran[$siswa['id_siswa']][$mapel['id_mapel']] ?? '';
                            }
                            if ($nilai !== '') {
                                $nilai_int = intval($nilai);
                                $total_nilai += $nilai_int;
                                $count_nilai++;
                                $nilai_display = ($nilai == $nilai_int) ? $nilai_int : $nilai;
                            } else {
                                $nilai_display = '';
                            }
                            ?>
                            <td class="text-center">
                                <input type="text" class="nilai-input form-control form-control-sm" value="<?= htmlspecialchars($nilai_display) ?>" data-id-siswa="<?= $siswa['id_siswa'] ?>" data-id-pelajaran="<?= $mapel['id_mapel'] ?>" data-nama-siswa="<?= htmlspecialchars($siswa['nama_siswa']) ?>" data-nama-pelajaran="<?= htmlspecialchars($mapel['nama_mapel']) ?>" placeholder="-" onchange="saveNilai(this)" onkeypress="if(event.key === 'Enter') { event.preventDefault(); saveNilai(this); }">
                            </td>
                            <?php if ($filter_semester == 6): ?>
                            <td class="text-center" style="background-color: #f0edff;"><?= isset($us_nilai_by_siswa_mapel[$siswa['id_siswa']][$mapel['id_mapel']]) ? number_format($us_nilai_by_siswa_mapel[$siswa['id_siswa']][$mapel['id_mapel']], 2) : '-' ?></td>
                            <?php endif; ?>
                            <?php endforeach; ?>
                            <td class="text-center fw-bold"><?= $count_nilai > 0 ? number_format($total_nilai / $count_nilai, 2) : '-' ?></td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </form>
        </div>

        <?php if ($total_pages > 1): ?>
        <nav aria-label="Page navigation" class="mt-3">
            <ul class="pagination justify-content-center">
                <?php if ($page > 1): ?>
                <li class="page-item"><a class="page-link" href="<?= getPaginationUrl(1) ?>"><i class="fas fa-angle-double-left"></i> First</a></li>
                <li class="page-item"><a class="page-link" href="<?= getPaginationUrl($page - 1) ?>"><i class="fas fa-angle-left"></i> Prev</a></li>
                <?php endif; ?>
                <?php
                $start_page = max(1, $page - 2);
                $end_page = min($total_pages, $page + 2);
                if ($start_page > 1): ?>
                <li class="page-item"><a class="page-link" href="<?= getPaginationUrl(1) ?>">1</a></li>
                <?php if ($start_page > 2): ?><li class="page-item disabled"><span class="page-link">...</span></li><?php endif; ?>
                <?php endif; ?>
                <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                <li class="page-item <?= $i == $page ? 'active' : '' ?>"><a class="page-link" href="<?= getPaginationUrl($i) ?>"><?= $i ?></a></li>
                <?php endfor; ?>
                <?php if ($end_page < $total_pages): ?>
                <?php if ($end_page < $total_pages - 1): ?><li class="page-item disabled"><span class="page-link">...</span></li><?php endif; ?>
                <li class="page-item"><a class="page-link" href="<?= getPaginationUrl($total_pages) ?>"><?= $total_pages ?></a></li>
                <?php endif; ?>
                <?php if ($page < $total_pages): ?>
                <li class="page-item"><a class="page-link" href="<?= getPaginationUrl($page + 1) ?>">Next <i class="fas fa-angle-right"></i></a></li>
                <li class="page-item"><a class="page-link" href="<?= getPaginationUrl($total_pages) ?>">Last <i class="fas fa-angle-double-right"></i></a></li>
                <?php endif; ?>
            </ul>
        </nav>
        <?php endif; ?>

        <div class="mt-3 text-muted">
            <div class="row">
                <div class="col-md-6">
                    <small>
                        <strong>Total Siswa:</strong> <?= $total_siswa ?> | 
                        <strong>Total Mata Pelajaran:</strong> <?= count($mapel_array) ?> |
                        <strong>Semester:</strong> <?= $filter_semester ?> |
                        <strong>Tahun:</strong> <?= $filter_tahun ?>
                        <?php if (!empty($filter_tingkat)): ?> | <strong>Tingkat:</strong> <?= $filter_tingkat ?><?php endif; ?>
                    </small>
                </div>
                <div class="col-md-6 text-end">
                    <small>Showing <?= $offset + 1 ?> to <?= min($offset + $siswa_result->num_rows, $total_siswa) ?> of <?= $total_siswa ?> entries</small>
                </div>
        </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function saveNilai(input) {
            const idSiswa = input.dataset.idSiswa;
            const idPelajaran = input.dataset.idPelajaran;
            const nilai = input.value;
            const nilaiInt = nilai !== '' ? parseInt(nilai, 10) : '';
            if (nilai !== '' && (isNaN(nilaiInt) || nilaiInt < 0 || nilaiInt > 100)) {
                alert('Nilai harus antara 0-100');
                input.focus();
                return;
            }
            document.getElementById('input_id_siswa').value = idSiswa;
            document.getElementById('input_id_pelajaran').value = idPelajaran;
            document.getElementById('input_nilai').value = nilaiInt;
            document.getElementById('nilaiForm').submit();
        }
    </script>
</body>
</html>
