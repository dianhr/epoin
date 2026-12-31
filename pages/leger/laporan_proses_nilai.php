<?php
require '../../vendor/autoload.php';
include '../../config/koneksi.php';
session_start();

if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

$filter_tahun = isset($_GET['filter_tahun']) ? $_GET['filter_tahun'] : '2024/2025';
$filter_semester = isset($_GET['filter_semester']) ? intval($_GET['filter_semester']) : 1;
$filter_kelas = isset($_GET['filter_kelas']) ? intval($_GET['filter_kelas']) : 0;
$filter_mapel = isset($_GET['filter_mapel']) ? intval($_GET['filter_mapel']) : 0;
$filter_jenis = isset($_GET['filter_jenis']) ? $_GET['filter_jenis'] : 'regular'; // 'regular' or 'us'

$filter_tingkat = isset($_GET['filter_tingkat']) ? $_GET['filter_tingkat'] : '';

$tahun_pelajaran_options = ['2023/2024', '2024/2025', '2025/2026'];

// Get all classes - will be filtered based on tingkat
$all_kelas = [];
$kelas_query = "SELECT * FROM tb_kelas";
if ($filter_tingkat != '') {
    $kelas_query .= " WHERE nama_kelas LIKE '" . $conn->real_escape_string($filter_tingkat) . "-%'";
}
$kelas_query .= " ORDER BY nama_kelas";
$kelas_result = $conn->query($kelas_query);
while ($k = $kelas_result->fetch_assoc()) {
    $all_kelas[] = $k;
}

$all_mapel = [];
$mapel_result = $conn->query("SELECT * FROM mapel ORDER BY COALESCE(urutan, 999), nama_mapel");
while ($m = $mapel_result->fetch_assoc()) {
    $all_mapel[] = $m;
}

$semester_safe = intval($filter_semester);
$tahun_safe = $conn->real_escape_string($filter_tahun);

$where_siswa = [];
if ($filter_kelas > 0) {
    $where_siswa[] = "s.id_kelas = " . intval($filter_kelas);
}
if ($filter_tingkat != '') {
    $where_siswa[] = "k.nama_kelas LIKE '" . $conn->real_escape_string($filter_tingkat) . "-%'";
}
$where_siswa_sql = count($where_siswa) > 0 ? "WHERE " . implode(" AND ", $where_siswa) : "";

$query_siswa = "SELECT s.id_siswa, s.nis, s.nama_siswa, k.nama_kelas 
    FROM tb_siswa s 
    LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas 
    $where_siswa_sql 
    ORDER BY k.nama_kelas, s.nama_siswa";
$siswa_result = $conn->query($query_siswa);

$siswa_list = [];
while ($s = $siswa_result->fetch_assoc()) {
    $siswa_list[$s['id_siswa']] = $s;
}

$siswa_ids = array_keys($siswa_list);

$nilai_by_siswa_mapel = [];
if (!empty($siswa_ids)) {
    $ids_str = implode(',', array_map('intval', $siswa_ids));
    
    // Get nilai based on type (regular or US)
    if ($filter_jenis == 'us') {
        // Query untuk Nilai US dari tb_nilai_us
        $nilai_query = "SELECT id_siswa, id_mapel, nilai_us as nilai FROM tb_nilai_us 
            WHERE id_siswa IN ($ids_str) AND tahun_pelajaran = '$tahun_safe'";
    } else {
        // Query untuk Nilai Regular dari tb_leger_nilai
        $nilai_query = "SELECT id_siswa, id_pelajaran, nilai FROM tb_leger_nilai 
            WHERE id_siswa IN ($ids_str) AND semester = $semester_safe AND tahun_pelajaran = '$tahun_safe'";
    }
    $nilai_result = $conn->query($nilai_query);
    
    if ($nilai_result) {
        while ($n = $nilai_result->fetch_assoc()) {
            $mapel_key = ($filter_jenis == 'us') ? $n['id_mapel'] : $n['id_pelajaran'];
            $nilai_by_siswa_mapel[$n['id_siswa']][$mapel_key] = $n['nilai'];
        }
    }
    
    // Get PKL values (only for regular)
    if ($filter_jenis != 'us') {
        $pkl_query = "SELECT id_siswa, nilai_pkl FROM data_pkl WHERE id_siswa IN ($ids_str) AND nilai_pkl IS NOT NULL AND nilai_pkl != ''";
        $pkl_result = $conn->query($pkl_query);
        while ($p = $pkl_result->fetch_assoc()) {
            $nilai_by_siswa_mapel[$p['id_siswa']][45] = $p['nilai_pkl'];
        }
    }
}

$report_data = [];
$total_siswa_dinilai = 0;

foreach ($siswa_list as $id_siswa => $siswa) {
    $kelas = $siswa['nama_kelas'] ?? 'Tanpa Kelas';
    
    $report_data[$kelas]['total_siswa'] = ($report_data[$kelas]['total_siswa'] ?? 0) + 1;
    
    $jumlah_nilai = 0;
    foreach ($all_mapel as $mapel) {
        if (isset($nilai_by_siswa_mapel[$id_siswa][$mapel['id_mapel']])) {
            $jumlah_nilai++;
        }
    }
    
    if ($jumlah_nilai > 0) {
        $report_data[$kelas]['siswa_dinilai'] = ($report_data[$kelas]['siswa_dinilai'] ?? 0) + 1;
        $total_siswa_dinilai++;
    }
}

$total_all_siswa = count($siswa_list);
$progress_global = $total_all_siswa > 0 ? round(($total_siswa_dinilai / $total_all_siswa) * 100) : 0;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Proses Nilai</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        * {
            box-sizing: border-box;
        }
        html, body {
            margin: 0;
            padding: 0;
            width: 100%;
            overflow-x: hidden;
        }
        body {
            background-color: #f5f6fa;
            font-size: 16px;
        }
        .full-width-container {
            width: 100% !important;
            max-width: 100% !important;
            padding: 20px 30px;
        }
        .stats-card {
            border-radius: 12px;
            padding: 25px 20px;
            color: white;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            height: 100%;
            min-height: 100px;
        }
        .stats-card h2 {
            font-size: 2.5rem;
            font-weight: bold;
            margin: 0;
        }
        .stats-card p {
            margin: 0;
            font-size: 1.1rem;
            opacity: 0.9;
        }
        .bg-total { background: linear-gradient(135deg, #4e73df, #2e59d9); }
        .bg-sudah { background: linear-gradient(135deg, #1cc88a, #17a673); }
        .bg-belum { background: linear-gradient(135deg, #f6c23e, #dda20a); }
        .bg-progress { background: linear-gradient(135deg, #36b9cc, #2c9faf); }
        
        .table-card {
            border-radius: 12px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            margin-bottom: 20px;
            width: 100%;
        }
        
        .table {
            width: 100% !important;
            margin-bottom: 0;
            font-size: 15px;
            border-collapse: separate;
            border-spacing: 0;
        }
        
        .table th {
            white-space: nowrap;
            padding: 16px 14px !important;
            font-size: 15px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .table td {
            padding: 14px 12px !important;
            font-size: 15px;
            vertical-align: middle;
        }
        
        .table tbody tr {
            height: 50px;
        }
        
        .table tbody tr:nth-of-type(odd) {
            background-color: rgba(0, 0, 0, 0.02);
        }
        
        .table tbody tr:hover {
            background-color: rgba(13, 110, 253, 0.08);
        }
        
        .table thead th {
            position: sticky;
            top: 0;
            z-index: 10;
        }
        
        .progress-lg {
            height: 30px;
            min-width: 150px;
        }
        .progress-lg .progress-bar {
            line-height: 30px;
            font-weight: bold;
            font-size: 14px;
        }
        
        .filter-form .form-select {
            font-size: 15px;
            padding: 10px 15px;
        }
        
        .filter-form label {
            font-size: 14px;
            margin-bottom: 5px;
        }
    </style>
</head>
<body>
    <div class="full-width-container">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="fas fa-tasks"></i> Laporan Proses Nilai</h2>
            <a href="../../dashboard/admin.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Kembali
            </a>
        </div>

        <div class="card mb-4" style="width: 100%;">
            <div class="card-body">
                <form method="GET" class="row g-3 filter-form">
                    <div class="col-md-2">
                        <label class="form-label fw-bold">Tahun Pelajaran</label>
                        <select name="filter_tahun" class="form-select" onchange="this.form.submit()">
                            <?php foreach ($tahun_pelajaran_options as $tahun): ?>
                            <option value="<?= $tahun ?>" <?= $filter_tahun == $tahun ? 'selected' : '' ?>><?= $tahun ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
<div class="col-md-2">
                        <label class="form-label fw-bold">Jenis Nilai</label>
                        <select name="filter_jenis" class="form-select" onchange="this.form.submit()">
                            <option value="regular" <?= $filter_jenis == 'regular' ? 'selected' : '' ?>>Nilai Regular</option>
                            <option value="us" <?= $filter_jenis == 'us' ? 'selected' : '' ?>>Nilai US (Ujian Sekolah)</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fw-bold">Semester</label>
                        <select name="filter_semester" class="form-select" onchange="this.form.submit()">
                            <?php for ($i = 1; $i <= 6; $i++): ?>
                            <option value="<?= $i ?>" <?= $filter_semester == $i ? 'selected' : '' ?>>Semester <?= $i ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fw-bold">Tingkat</label>
                        <select name="filter_tingkat" class="form-select" onchange="this.form.submit()">
                            <option value="">-- Semua Tingkat --</option>
                            <option value="x" <?= $filter_tingkat == 'x' ? 'selected' : '' ?>>Kelas X</option>
                            <option value="xi" <?= $filter_tingkat == 'xi' ? 'selected' : '' ?>>Kelas XI</option>
                            <option value="xii" <?= $filter_tingkat == 'xii' ? 'selected' : '' ?>>Kelas XII</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold">Filter Kelas</label>
                        <select name="filter_kelas" class="form-select" onchange="this.form.submit()">
                            <option value="0">-- Semua Kelas --</option>
                            <?php foreach ($all_kelas as $k): ?>
                            <option value="<?= $k['id_kelas'] ?>" <?= $filter_kelas == $k['id_kelas'] ? 'selected' : '' ?>><?= htmlspecialchars($k['nama_kelas']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold">Filter Mapel</label>
                        <select name="filter_mapel" class="form-select" onchange="this.form.submit()">
                            <option value="0">-- Semua Mapel --</option>
                            <?php foreach ($all_mapel as $m): ?>
                            <option value="<?= $m['id_mapel'] ?>" <?= $filter_mapel == $m['id_mapel'] ? 'selected' : '' ?>><?= htmlspecialchars($m['nama_mapel']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </form>
            </div>

        <div class="row g-4 mb-4" style="width: 100%; margin: 0;">
            <div class="col-md-3" style="padding: 0 10px;">
                <div class="stats-card bg-total">
                    <p>Total Siswa</p>
                    <h2><?= number_format($total_all_siswa) ?></h2>
                </div>
            </div>
            <div class="col-md-3" style="padding: 0 10px;">
                <div class="stats-card bg-sudah">
                    <p>Sudah Dinilai</p>
                    <h2><?= number_format($total_siswa_dinilai) ?></h2>
                </div>
            </div>
            <div class="col-md-3" style="padding: 0 10px;">
                <div class="stats-card bg-belum">
                    <p>Belum Dinilai</p>
                    <h2><?= number_format(max(0, $total_all_siswa - $total_siswa_dinilai)) ?></h2>
                </div>
            </div>
            <div class="col-md-3" style="padding: 0 10px;">
                <div class="stats-card bg-progress">
                    <p>Progress</p>
                    <h2><?= $progress_global ?>%</h2>
                </div>
            </div>
        </div>

        <div class="card table-card">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><i class="fas fa-building"></i> Rekap per Kelas</h5>
            </div>
            <div class="card-body" style="padding: 0;">
                <div style="overflow-x: auto; width: 100%;">
                    <table class="table table-hover table-striped table-bordered" style="width: 100%; min-width: 600px;">
                        <thead class="table-dark">
                            <tr>
                                <th class="text-center" style="width: 80px;">No</th>
                                <th style="min-width: 180px;">Kelas</th>
                                <th class="text-center" style="width: 160px;">Total Siswa</th>
                                <th class="text-center" style="width: 160px;">Sudah Dinilai</th>
                                <th style="min-width: 300px;">Progress</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $no = 1; foreach ($report_data as $kelas => $data): ?>
                            <tr>
                                <td class="text-center"><?= $no++ ?></td>
                                <td class="fw-bold"><?= htmlspecialchars($kelas) ?></td>
                                <td class="text-center"><?= number_format($data['total_siswa']) ?></td>
                                <td class="text-center"><?= number_format($data['siswa_dinilai'] ?? 0) ?></td>
                                <td>
                                    <?php 
                                    $progress = $data['total_siswa'] > 0 ? round(($data['siswa_dinilai'] ?? 0) / $data['total_siswa'] * 100) : 0;
                                    $color = $progress >= 100 ? 'bg-success' : ($progress >= 50 ? 'bg-warning' : 'bg-danger');
                                    ?>
                                    <div class="progress progress-lg">
                                        <div class="progress-bar <?= $color ?>" role="progressbar" style="width: <?= $progress ?>%;">
                                            <?= $progress ?>% (<?= $data['siswa_dinilai'] ?? 0 ?>/<?= $data['total_siswa'] ?>)
                                        </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (count($report_data) == 0): ?>
                            <tr><td colspan="5" class="text-center">Tidak ada data</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
        </div>

        <div class="card table-card">
            <div class="card-header bg-dark text-white">
                <h5 class="mb-0"><i class="fas fa-list"></i> Detail Siswa dan Nilai</h5>
            </div>
            <div class="card-body" style="padding: 0;">
                <div style="overflow-x: auto; width: 100%;">
                    <table class="table table-hover table-striped table-bordered" id="detailTable" style="width: 100%; min-width: 900px;">
                        <thead class="table-dark">
                            <tr>
                                <th class="text-center" style="width: 80px;">No</th>
                                <th style="min-width: 140px;">NIS</th>
                                <th style="min-width: 250px;">Nama Siswa</th>
                                <th style="min-width: 180px;">Kelas</th>
                                <th class="text-center" style="width: 180px;">Jumlah Mapel</th>
                                <th class="text-center" style="width: 140px;">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $no = 1;
                            foreach ($siswa_list as $id_siswa => $siswa): 
                                $jumlah_nilai = 0;
                                foreach ($all_mapel as $mapel) {
                                    if (isset($nilai_by_siswa_mapel[$id_siswa][$mapel['id_mapel']])) {
                                        $jumlah_nilai++;
                                    }
                                }
                                $total_mapel = count($all_mapel);
                            ?>
                            <tr>
                                <td class="text-center"><?= $no++ ?></td>
                                <td><?= htmlspecialchars($siswa['nis'] ?? '-') ?></td>
                                <td class="fw-bold"><?= htmlspecialchars($siswa['nama_siswa']) ?></td>
                                <td><?= htmlspecialchars($siswa['nama_kelas'] ?? '-') ?></td>
                                <td class="text-center">
                                    <span class="badge bg-primary fs-6"><?= $jumlah_nilai ?> / <?= $total_mapel ?></span>
                                </td>
                                <td class="text-center">
                                    <?php if ($jumlah_nilai == $total_mapel): ?>
                                    <span class="badge bg-success fs-6">Lengkap</span>
                                    <?php elseif ($jumlah_nilai > 0): ?>
                                    <span class="badge bg-warning fs-6"><?= $jumlah_nilai ?></span>
                                    <?php else: ?>
                                    <span class="badge bg-danger fs-6">Belum</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (count($siswa_list) == 0): ?>
                            <tr><td colspan="6" class="text-center">Belum ada data siswa</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
        </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
