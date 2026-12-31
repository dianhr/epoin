<?php
require '../../vendor/autoload.php';
include '../../config/koneksi.php';
session_start();

// Cek autentikasi admin
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Handle update/save nilai - loop through all students
$message = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['simpan_nilai'])) {
    $id_pelajaran = intval($_POST['id_pelajaran']);
    $semester = intval($_POST['semester']);
    $tahun_pelajaran = $_POST['tahun_pelajaran'];
    
    $saved_count = 0;
    
    // Loop through all POST data to find nilai_X patterns
    foreach ($_POST as $key => $value) {
        if (strpos($key, 'nilai_') === 0) {
            $id_siswa = intval(substr($key, 6)); // Extract student ID from nilai_X
            $nilai = $value !== '' ? intval($value) : null;
            
            if ($nilai !== null && ($nilai < 0 || $nilai > 100)) {
                $message = "Nilai harus antara 0-100!";
                continue;
            }
            
            // Check if record exists
            $check = $conn->prepare("SELECT id_leger FROM tb_leger_nilai WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ?");
            $check->bind_param("iiis", $id_siswa, $id_pelajaran, $semester, $tahun_pelajaran);
            $check->execute();
            $result = $check->get_result();

            if ($result->num_rows > 0) {
                if ($nilai === null) {
                    // Delete if nilai is empty
                    $delete = $conn->prepare("DELETE FROM tb_leger_nilai WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ?");
                    $delete->bind_param("iiis", $id_siswa, $id_pelajaran, $semester, $tahun_pelajaran);
                    $delete->execute();
                } else {
                    // Update
                    $update = $conn->prepare("UPDATE tb_leger_nilai SET nilai = ? WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ?");
                    $update->bind_param("iiiis", $nilai, $id_siswa, $id_pelajaran, $semester, $tahun_pelajaran);
                    $update->execute();
                    $saved_count++;
                }
            } else {
                if ($nilai !== null) {
                    // Insert
                    $insert = $conn->prepare("INSERT INTO tb_leger_nilai (id_siswa, id_pelajaran, semester, tahun_pelajaran, nilai) VALUES (?, ?, ?, ?, ?)");
                    $insert->bind_param("iiisi", $id_siswa, $id_pelajaran, $semester, $tahun_pelajaran, $nilai);
                    $insert->execute();
                    $saved_count++;
                }
            }
        }
    }
    
    if ($saved_count > 0) {
        $message = "$saved_count nilai berhasil disimpan!";
    }
}


// Get filter values
$filter_tingkat = isset($_GET['filter_tingkat']) ? $_GET['filter_tingkat'] : '';
$filter_kelas = isset($_GET['filter_kelas']) ? intval($_GET['filter_kelas']) : 0;
$filter_mapel = isset($_GET['filter_mapel']) ? intval($_GET['filter_mapel']) : 0;
$filter_semester = isset($_GET['filter_semester']) ? intval($_GET['filter_semester']) : 1;
$filter_tahun = isset($_GET['filter_tahun']) ? $_GET['filter_tahun'] : '2024/2025';

// Available tahun pelajaran
$tahun_pelajaran_options = ['2023/2024', '2024/2025', '2025/2026'];

// Get id_jurusan from selected class
$id_jurusan_kelas = null;
if ($filter_kelas > 0) {
    $kelas_query = $conn->query("SELECT id_jurusan FROM tb_kelas WHERE id_kelas = $filter_kelas");
    if ($kelas_row = $kelas_query->fetch_assoc()) {
        $id_jurusan_kelas = $kelas_row['id_jurusan'];
    }
}

// Get mapel options based on selected class
if ($id_jurusan_kelas) {
    $mapel_query = "SELECT * FROM mapel WHERE id_jurusan IS NULL OR id_jurusan = $id_jurusan_kelas ORDER BY COALESCE(urutan, 999), id_jurusan, nama_mapel";
} else {
    $mapel_query = "SELECT * FROM mapel ORDER BY COALESCE(urutan, 999), id_jurusan, nama_mapel";
}
$mapel_result = $conn->query($mapel_query);
$mapel_array = [];
while ($row = $mapel_result->fetch_assoc()) {
    $mapel_array[] = $row;
}

// Get selected mapel info
$selected_mapel = null;
if ($filter_mapel > 0) {
    foreach ($mapel_array as $m) {
        if ($m['id_mapel'] == $filter_mapel) {
            $selected_mapel = $m;
            break;
        }
    }
}

// Get students for selected class
$siswa_list = [];
if ($filter_kelas > 0) {
    $siswa_result = $conn->query("
        SELECT s.*, k.nama_kelas 
        FROM tb_siswa s 
        LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas 
        WHERE s.id_kelas = $filter_kelas
        ORDER BY s.nama_siswa
    ");
    while ($row = $siswa_result->fetch_assoc()) {
        $siswa_list[] = $row;
    }
}

// Get nilai for selected mapel, semester, and tahun
$nilai_by_siswa = [];
if ($filter_mapel > 0 && $filter_kelas > 0) {
    $semester_safe = intval($filter_semester);
    $tahun_safe = $conn->real_escape_string($filter_tahun);
    $mapel_safe = intval($filter_mapel);
    
    $nilai_query = $conn->query("
        SELECT id_siswa, nilai FROM tb_leger_nilai 
        WHERE id_pelajaran = $mapel_safe AND semester = $semester_safe AND tahun_pelajaran = '$tahun_safe'
    ");
    
    if ($nilai_query) {
        while ($row = $nilai_query->fetch_assoc()) {
            $nilai_by_siswa[$row['id_siswa']] = $row['nilai'];
        }
    }
}

// Get mapel name for display
$mapel_name = $selected_mapel ? $selected_mapel['nama_mapel'] : '-';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Input Nilai per Mapel</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .nilai-input {
            width: 80px;
            text-align: center;
        }
        .student-row:hover {
            background-color: #f8f9fa;
        }
    </style>
</head>
<body>
    <div class="container-fluid mt-3">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2><i class="fas fa-edit"></i> Input Nilai per Mapel</h2>
            <div class="d-flex gap-2">
                <a href="import_nilai_per_mapel.php?filter_kelas=<?= $filter_kelas ?>&filter_mapel=<?= $filter_mapel ?>&filter_semester=<?= $filter_semester ?>&filter_tahun=<?= $filter_tahun ?>" class="btn btn-success">
                    <i class="fas fa-upload"></i> Import dari Excel
                </a>
                <a href="index.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Kembali ke Leger
                </a>
            </div>
        </div>


        <?php if ($message): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <!-- Filters -->
        <div class="card mb-3">
            <div class="card-body">
                <form method="GET" class="row g-3">

                    <div class="col-md-2">
                        <label class="form-label">Tahun Pelajaran</label>
                        <select name="filter_tahun" class="form-select" onchange="this.form.submit()">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Tingkat</label>
                        <select name="filter_tingkat" class="form-select" onchange="this.form.submit()">
                            <option value="">-- Semua Tingkat --</option>
                            <option value="X" <?= $filter_tingkat == 'X' ? 'selected' : '' ?>>X</option>
                            <option value="XI" <?= $filter_tingkat == 'XI' ? 'selected' : '' ?>>XI</option>
                            <option value="XII" <?= $filter_tingkat == 'XII' ? 'selected' : '' ?>>XII</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Kelas</label>
                        <select name="filter_kelas" class="form-select" onchange="this.form.submit()">

                            <?php foreach ($tahun_pelajaran_options as $tahun): ?>
                            <option value="<?= $tahun ?>" <?= $filter_tahun == $tahun ? 'selected' : '' ?>>
                                <?= $tahun ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Kelas</label>
                        <select name="filter_kelas" class="form-select" onchange="this.form.submit()">

                            <option value="0">-- Pilih Kelas --</option>
                            <?php 
                            $kelas_where = $filter_tingkat ? "WHERE nama_kelas LIKE '" . $conn->real_escape_string($filter_tingkat) . "%'" : '';
                            $kelas_result_filter = $conn->query("SELECT * FROM tb_kelas $kelas_where ORDER BY nama_kelas");
                            while ($k = $kelas_result_filter->fetch_assoc()): 
                            ?>
                            <option value="<?= $k['id_kelas'] ?>" <?= $filter_kelas == $k['id_kelas'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($k['nama_kelas']) ?>
                            </option>
                            <?php endwhile; ?>

                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Mata Pelajaran</label>
                        <select name="filter_mapel" class="form-select" onchange="this.form.submit()">
                            <option value="0">-- Pilih Mapel --</option>
                            <?php foreach ($mapel_array as $mapel): ?>
                            <option value="<?= $mapel['id_mapel'] ?>" <?= $filter_mapel == $mapel['id_mapel'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($mapel['nama_mapel']) ?> 
                                <?php if($mapel['id_jurusan']): ?> (<?= $mapel['id_jurusan'] ?>)<?php endif; ?>
                            </option>

                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Semester</label>
                        <select name="filter_semester" class="form-select" onchange="this.form.submit()">
                            <?php for ($i = 1; $i <= 6; $i++): ?>
                            <option value="<?= $i ?>" <?= $filter_semester == $i ? 'selected' : '' ?>>
                                Semester <?= $i ?>
                            </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                </form>
            </div>
        </div>

        <!-- Info -->
        <?php if ($filter_kelas > 0 && $filter_mapel > 0): ?>
        <div class="alert alert-info mb-3">
            <strong>Kelas:</strong> <?= $filter_kelas > 0 ? htmlspecialchars($kelas_result_filter->fetch_assoc()['nama_kelas'] ?? '-') : '-' ?> |
            <strong>Mata Pelajaran:</strong> <?= $mapel_name ?> |
            <strong>Semester:</strong> <?= $filter_semester ?> |
            <strong>Tahun:</strong> <?= $filter_tahun ?>
        </div>

        <!-- Data Table -->
        <div class="card">
            <div class="card-body">
                <form method="POST">
                    <input type="hidden" name="simpan_nilai" value="1">
                    <input type="hidden" name="id_pelajaran" value="<?= $filter_mapel ?>">
                    <input type="hidden" name="semester" value="<?= $filter_semester ?>">
                    <input type="hidden" name="tahun_pelajaran" value="<?= $filter_tahun ?>">
                    
                    <table class="table table-bordered table-striped">
                        <thead class="table-dark">
                            <tr>
                                <th style="width: 50px;">No</th>
                                <th>NIS</th>
                                <th>Nama Siswa</th>
                                <th>Kelas</th>
                                <th style="width: 120px;">Nilai (0-100)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $no = 1;
                            foreach ($siswa_list as $siswa): 
                                $nilai = $nilai_by_siswa[$siswa['id_siswa']] ?? '';
                            ?>
                            <tr class="student-row">
                                <td class="text-center"><?= $no++ ?></td>
                                <td><?= htmlspecialchars($siswa['nis']) ?></td>
                                <td><?= htmlspecialchars($siswa['nama_siswa']) ?></td>
                                <td><?= htmlspecialchars($siswa['nama_kelas'] ?? '-') ?></td>
                                <td>
                                    <input type="hidden" name="id_siswa_<?= $siswa['id_siswa'] ?>" value="<?= $siswa['id_siswa'] ?>">
                                    <input type="number" 
                                           class="form-control nilai-input" 
                                           name="nilai_<?= $siswa['id_siswa'] ?>"
                                           value="<?= htmlspecialchars($nilai) ?>"
                                           min="0" 
                                           max="100"
                                           placeholder="-">
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            
                            <?php if (count($siswa_list) == 0): ?>
                            <tr>
                                <td colspan="5" class="text-center py-4">
                                    <em>Silakan pilih kelas terlebih dahulu</em>
                                </td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                    
                    <?php if (count($siswa_list) > 0): ?>
                    <div class="text-end mt-3">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Simpan Semua Nilai
                        </button>
                    </div>
                    <?php endif; ?>
                </form>
            </div>
        </div>
        <?php elseif ($filter_kelas > 0): ?>
        <div class="alert alert-warning">
            Silakan pilih Mata Pelajaran terlebih dahulu
        </div>
        <?php else: ?>
        <div class="alert alert-warning">
            Silakan pilih Kelas dan Mata Pelajaran terlebih dahulu
        </div>
        <?php endif; ?>

        <!-- Info -->
        <div class="mt-3 text-muted">
            <small>
                <strong>Petunjuk:</strong> Masukkan nilai antara 0-100. Kosongkan jika tidak ada nilai.
            </small>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
