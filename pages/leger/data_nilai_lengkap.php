
<?php
include '../../config/koneksi.php';
session_start();

// Cek autentikasi
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['admin', 'guru'])) {
    header("Location: ../../login.php");
    exit;
}

$filter_tahun = isset($_GET['tahun']) ? $_GET['tahun'] : '2024/2025';
$filter_kelas = isset($_GET['kelas']) ? intval($_GET['kelas']) : 0;
$filter_semester = isset($_GET['semester']) ? intval($_GET['semester']) : 0;

// Get available kelas
$kelas_result = $conn->query("SELECT * FROM tb_kelas ORDER BY nama_kelas");
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tabel Nilai Lengkap - Reguler + US</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        .table-container { max-height: 70vh; overflow-y: auto; }
        th { white-space: nowrap; position: sticky; top: 0; z-index: 10; }
        .nilai-reg { background-color: #e7f3ff; }
        .nilai-us { background-color: #fff3cd; font-weight: bold; }
        .nilai-akhir { background-color: #d4edda; font-weight: bold; font-size: 1.1em; }
    </style>
</head>
<body>
    <div class="container-fluid mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="bi bi-table"></i> Tabel Nilai Lengkap - Reguler + US</h2>
            <a href="../index.php" class="btn btn-secondary"><i class="bi bi-arrow-left"></i> Kembali</a>
        </div>

        <!-- Filters -->
        <div class="card mb-4">
            <div class="card-body">
                <form method="GET">
                    <?php
                    // Ambil tahun pelajaran dari tabel tb_tahun_ajaran (dinamis)
                    $tahun_pelajaran_options = [];
                    $tahun_query = $conn->query("SELECT tahun_ajaran FROM tb_tahun_ajaran ORDER BY tahun_ajaran DESC");
                    while ($row = $tahun_query->fetch_assoc()) {
                        $tahun_pelajaran_options[] = $row['tahun_ajaran'];
                    }
                    // Jika tabel kosong, set default
                    if (empty($tahun_pelajaran_options)) {
                        $tahun_pelajaran_options = ['2023/2024', '2024/2025', '2025/2026'];
                    }
                    ?>
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">Tahun Pelajaran</label>
                            <select name="tahun" class="form-select" onchange="this.form.submit()">
                                <?php foreach($tahun_pelajaran_options as $th): ?>
                                    <option value="<?= $th ?>" <?= $filter_tahun == $th ? 'selected' : '' ?>><?= $th ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Kelas</label>
                            <select name="kelas" class="form-select" onchange="this.form.submit()">
                                <option value="0">Semua Kelas</option>
                                <?php while ($k = $kelas_result->fetch_assoc()): ?>
                                <option value="<?= $k['id_kelas'] ?>" <?= $filter_kelas == $k['id_kelas'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($k['nama_kelas']) ?>
                                </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Semester</label>
                            <select name="semester" class="form-select" onchange="this.form.submit()">
                                <option value="0">Semua Semester</option>
                                <?php for ($i = 1; $i <= 6; $i++): ?>
                                <option value="<?= $i ?>" <?= $filter_semester == $i ? 'selected' : '' ?>>Semester <?= $i ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Main Table -->
        <div class="table-responsive table-container">
            <table class="table table-striped table-hover table-bordered">
                <thead class="table-dark sticky-top">
                    <tr>
                        <th style="width: 50px;">No</th>
                        <th>NIS</th>
                        <th>Nama Siswa</th>
                        <th>Kelas</th>
                        <?php
                        $mapel_result = $conn->query("SELECT * FROM mapel ORDER BY COALESCE(urutan, 999), nama_mapel");
                        while ($mapel = $mapel_result->fetch_assoc()): ?>
                        <th><?= htmlspecialchars($mapel['nama_mapel']) ?></th>
                        <?php endwhile; ?>
                        <th>Reguler (1-6)</th>
                        <th>US</th>
                        <th class="nilai-akhir">Nilai Akhir</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $where = "1=1";
                    $params = [];
                    $types = '';
                    if ($filter_kelas > 0) {
                        $where .= " AND s.id_kelas = ?";
                        $params[] = $filter_kelas;
                        $types .= 'i';
                    }
                    $tahun_safe = $conn->real_escape_string($filter_tahun);
                    if ($filter_semester > 0) {
                        $where .= " AND ln.semester = ?";
                        $params[] = $filter_semester;
                        $types .= 'i';
                    }

                    $sql = "SELECT s.id_siswa, s.nis, s.nama_siswa, k.nama_kelas,
                            AVG(ln.nilai) as rata_reguler,
                            AVG(nu.nilai_us) as rata_us
                            FROM tb_siswa s 
                            LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
                            LEFT JOIN tb_leger_nilai ln ON ln.id_siswa = s.id_siswa AND ln.tahun_pelajaran = '$tahun_safe'" . ($filter_semester > 0 ? " AND ln.semester = $filter_semester" : "") . "
                            LEFT JOIN tb_nilai_us nu ON nu.id_siswa = s.id_siswa AND nu.id_mapel = ln.id_pelajaran AND nu.tahun_pelajaran = '$tahun_safe'
                            WHERE $where
                            GROUP BY s.id_siswa
                            ORDER BY k.nama_kelas, s.nama_siswa";

                    $stmt = $conn->prepare($sql);
                    if (!empty($params)) {
                        $stmt->bind_param($types, ...$params);
                    }
                    $stmt->execute();
                    $result = $stmt->get_result();
                    
                    $no = 1;
                    while ($row = $result->fetch_assoc()): 
                        $rata_reg = $row['rata_reguler'] ? number_format($row['rata_reguler'], 2) : '-';
                        $rata_us = $row['rata_us'] ? number_format($row['rata_us'], 2) : '-';
                        $nilai_akhir = $rata_reg !== '-' && $rata_us !== '-' ? 
                            number_format(($rata_reg * 0.7 + $rata_us * 0.3), 2) : '-';
                    ?>
                    <tr>
                        <td><?= $no++ ?></td>
                        <td><?= htmlspecialchars($row['nis']) ?></td>
                        <td><?= htmlspecialchars($row['nama_siswa']) ?></td>
                        <td><?= htmlspecialchars($row['nama_kelas']) ?></td>
                        <?php
                        $mapel_result2 = $conn->query("SELECT * FROM mapel ORDER BY COALESCE(urutan, 999), nama_mapel");
                        while ($mapel2 = $mapel_result2->fetch_assoc()): 
                            $reg = $conn->query("SELECT nilai FROM tb_leger_nilai WHERE id_siswa = {$row['id_siswa']} AND id_pelajaran = {$mapel2['id_mapel']} AND tahun_pelajaran = '$tahun_safe'" . ($filter_semester > 0 ? " AND semester = $filter_semester" : "") . " LIMIT 1")->fetch_assoc()['nilai'] ?? '';
                            $us = $conn->query("SELECT nilai_us FROM tb_nilai_us WHERE id_siswa = {$row['id_siswa']} AND id_mapel = {$mapel2['id_mapel']} AND tahun_pelajaran = '$tahun_safe' LIMIT 1")->fetch_assoc()['nilai_us'] ?? '';
                        ?>
                        <td>
                            <small class="nilai-reg"><?= $reg ? number_format($reg, 0) : '-' ?></small>
                            <br><small class="nilai-us"><?= $us ? number_format($us, 0) : '' ?></small>
                        </td>
                        <?php endwhile; ?>
                        <td class="nilai-reg fw-bold"><?= $rata_reg ?></td>
                        <td class="nilai-us fw-bold"><?= $rata_us ?></td>
                        <td class="nilai-akhir fw-bold"><?= $nilai_akhir ?></td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>