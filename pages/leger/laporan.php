<?php
require '../../vendor/autoload.php';
include '../../config/koneksi.php';
session_start();

// Cek autentikasi admin
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Get filter values
$filter_tahun = isset($_GET['filter_tahun']) ? $_GET['filter_tahun'] : '2024/2025';
$filter_semester = isset($_GET['filter_semester']) ? intval($_GET['filter_semester']) : 1;
$filter_kelas = isset($_GET['filter_kelas']) ? intval($_GET['filter_kelas']) : 0;

// Available tahun pelajaran
$tahun_pelajaran_options = ['2023/2024', '2024/2025', '2025/2026'];

// Get all classes
$report_kelas = [];
$kelas_result_all = $conn->query("SELECT * FROM tb_kelas ORDER BY nama_kelas");
while ($k = $kelas_result_all->fetch_assoc()) {
    $report_kelas[] = $k;
}

// Get all mapel
$report_mapel = [];
$mapel_result_all = $conn->query("SELECT * FROM mapel ORDER BY COALESCE(urutan, 999), id_jurusan, nama_mapel");
while ($m = $mapel_result_all->fetch_assoc()) {
    $report_mapel[] = $m;
}

// Build report data: count nilai per kelas per mapel
$report_data = [];
$report_tahun_safe = $conn->real_escape_string($filter_tahun);
$report_semester_safe = intval($filter_semester);

// Filter by kelas if selected
$where_kelas_filter = "";
if ($filter_kelas > 0) {
    $where_kelas_filter = " WHERE k.id_kelas = " . intval($filter_kelas);
}

// Get count of nilai per kelas per mapel from tb_leger_nilai
$report_query = $conn->query("
    SELECT k.id_kelas, k.nama_kelas, ln.id_pelajaran, COUNT(ln.id_siswa) as jumlah_nilai, COUNT(DISTINCT s.id_siswa) as total_siswa
    FROM tb_kelas k
    LEFT JOIN tb_siswa s ON s.id_kelas = k.id_kelas
    LEFT JOIN tb_leger_nilai ln ON ln.id_siswa = s.id_siswa AND ln.semester = $report_semester_safe AND ln.tahun_pelajaran = '$report_tahun_safe'
    $where_kelas_filter
    GROUP BY k.id_kelas, k.nama_kelas, ln.id_pelajaran
    ORDER BY k.nama_kelas
");

if ($report_query) {
    while ($row = $report_query->fetch_assoc()) {
        $report_data[$row['id_kelas']][$row['id_pelajaran']] = [
            'jumlah_nilai' => intval($row['jumlah_nilai']),
            'total_siswa' => intval($row['total_siswa'])
        ];
    }
}

// Also get PKL data for report (mapel ID 45)
$pkl_report_query = $conn->query("
    SELECT k.id_kelas, COUNT(DISTINCT dp.id_siswa) as jumlah_nilai, COUNT(DISTINCT s.id_siswa) as total_siswa
    FROM tb_kelas k
    LEFT JOIN tb_siswa s ON s.id_kelas = k.id_kelas
    LEFT JOIN data_pkl dp ON dp.id_siswa = s.id_siswa AND dp.nilai_pkl IS NOT NULL AND dp.nilai_pkl != ''
    $where_kelas_filter
    GROUP BY k.id_kelas
");

if ($pkl_report_query) {
    while ($row = $pkl_report_query->fetch_assoc()) {
        $report_data[$row['id_kelas']][45] = [
            'jumlah_nilai' => intval($row['jumlah_nilai']),
            'total_siswa' => intval($row['total_siswa'])
        ];
    }
}

// Get statistics summary
$total_siswa_all = 0;
$total_nilai_entered = 0;
foreach ($report_data as $kelas_id => $mapel_data) {
    foreach ($mapel_data as $mapel_id => $data) {
        $total_nilai_entered += $data['jumlah_nilai'];
    }
}

$total_mapel = count($report_mapel);
$total_kelas = count($report_kelas);
$total_expected = $total_kelas * $total_mapel;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Nilai - Leger</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .subject-header {
            writing-mode: vertical-rl;
            text-orientation: mixed;
            height: 120px;
            white-space: nowrap;
            font-size: 10px;
            font-weight: bold;
        }
        .table-responsive {
            overflow-x: auto;
        }
    </style>
</head>
<body>
    <div class="container-fluid mt-3">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2><i class="fas fa-chart-bar"></i> Laporan Penginputan Nilai</h2>
            <a href="../../dashboard/admin.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Kembali
            </a>
        </div>

        <!-- Filters -->
        <div class="card mb-3">
            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label">Tahun Pelajaran</label>
                        <select name="filter_tahun" class="form-select" onchange="this.form.submit()">
                            <?php foreach ($tahun_pelajaran_options as $tahun): ?>
                            <option value="<?= $tahun ?>" <?= $filter_tahun == $tahun ? 'selected' : '' ?>>
                                <?= $tahun ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Semester</label>
                        <select name="filter_semester" class="form-select" onchange="this.form.submit()">
                            <?php for ($i = 1; $i <= 6; $i++): ?>
                            <option value="<?= $i ?>" <?= $filter_semester == $i ? 'selected' : '' ?>>
                                Semester <?= $i ?>
                            </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Filter Kelas</label>
                        <select name="filter_kelas" class="form-select" onchange="this.form.submit()">
                            <option value="0">-- Semua Kelas --</option>
                            <?php foreach ($report_kelas as $k): ?>
                            <option value="<?= $k['id_kelas'] ?>" <?= $filter_kelas == $k['id_kelas'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($k['nama_kelas']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </form>
            </div>

        <!-- Summary Cards -->
        <div class="row mb-3">
            <div class="col-md-3">
                <div class="card text-white bg-primary">
                    <div class="card-body">
                        <h5 class="card-title">Total Kelas</h5>
                        <h2><?= $total_kelas ?></h2>
                    </div>
            </div>
            <div class="col-md-3">
                <div class="card text-white bg-info">
                    <div class="card-body">
                        <h5 class="card-title">Total Mapel</h5>
                        <h2><?= $total_mapel ?></h2>
                    </div>
            </div>
            <div class="col-md-3">
                <div class="card text-white bg-success">
                    <div class="card-body">
                        <h5 class="card-title">Nilai Diinput</h5>
                        <h2><?= $total_nilai_entered ?></h2>
                    </div>
            </div>
            <div class="col-md-3">
                <div class="card text-white bg-warning">
                    <div class="card-body">
                        <h5 class="card-title">Tahun/Semester</h5>
                        <h6><?= $filter_tahun ?>/S<?= $filter_semester ?></h6>
                    </div>
            </div>

        <!-- Report Table -->
        <div class="card">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><i class="fas fa-table"></i> Detail Laporan Nilai per Kelas</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-sm table-striped">
                        <thead class="table-dark">
                            <tr>
                                <th rowspan="2" class="text-center align-middle">No</th>
                                <th rowspan="2" class="text-center align-middle">Kelas</th>
                                <th colspan="<?= count($report_mapel) + 1 ?>" class="text-center">Mata Pelajaran</th>
                            </tr>
                            <tr>
                                <?php foreach ($report_mapel as $rm): ?>
                                <th class="text-center subject-header" title="<?= htmlspecialchars($rm['nama_mapel']) ?>">
                                    <?= htmlspecialchars(substr($rm['nama_mapel'], 0, 8)) ?>
                                </th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $no = 1;
                            foreach ($report_kelas as $kelas): 
                                // Skip if filtering by kelas and this is not the selected one
                                if ($filter_kelas > 0 && $filter_kelas != $kelas['id_kelas']) {
                                    continue;
                                }
                            ?>
                            <tr>
                                <td class="text-center"><?= $no++ ?></td>
                                <td><?= htmlspecialchars($kelas['nama_kelas']) ?></td>
                                <?php foreach ($report_mapel as $rm): 
                                    $data = $report_data[$kelas['id_kelas']][$rm['id_mapel']] ?? null;
                                    $jumlah = $data ? $data['jumlah_nilai'] : 0;
                                    $total = $data ? $data['total_siswa'] : 0;
                                    
                                    // Determine status color
                                    if ($jumlah == 0) {
                                        $badgeClass = 'bg-danger';
                                        $badgeText = '0';
                                    } elseif ($jumlah < $total) {
                                        $badgeClass = 'bg-warning text-dark';
                                        $badgeText = $jumlah;
                                    } else {
                                        $badgeClass = 'bg-success';
                                        $badgeText = $jumlah;
                                    }
                                ?>
                                <td class="text-center">
                                    <span class="badge <?= $badgeClass ?>"><?= $badgeText ?></span>
                                </td>
                                <?php endforeach; ?>
                            </tr>
                            <?php endforeach; ?>
                            
                            <?php if (count($report_kelas) == 0): ?>
                            <tr>
                                <td colspan="<?= count($report_mapel) + 2 ?>" class="text-center py-4">
                                    <em>Belum ada data kelas</em>
                                </td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Legend -->
                <div class="mt-3">
                    <small>
                        <span class="badge bg-success">Lengkap</span> = Semua siswa sudah dinilai &nbsp;
                        <span class="badge bg-warning text-dark">Angka</span> = Sebagian siswa sudah dinilai &nbsp;
                        <span class="badge bg-danger">0</span> = Belum ada nilai yang diinput
                    </small>
                </div>
        </div>

        <!-- Back to Leger -->
        <div class="mt-3 text-center">
            <a href="index.php" class="btn btn-primary">
                <i class="fas fa-edit"></i> Input Nilai Leger
            </a>
        </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
