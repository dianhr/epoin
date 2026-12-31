<?php
require '../../vendor/autoload.php';
include '../../config/koneksi.php';
session_start();

// Cek autentikasi admin
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

use PhpOffice\PhpSpreadsheet\IOFactory;

$message = '';
$error = '';

// Get filter values from URL
$filter_kelas = isset($_GET['filter_kelas']) ? intval($_GET['filter_kelas']) : 0;
$filter_mapel = isset($_GET['filter_mapel']) ? intval($_GET['filter_mapel']) : 0;
$filter_semester = isset($_GET['filter_semester']) ? intval($_GET['filter_semester']) : 1;
$filter_tahun = isset($_GET['filter_tahun']) ? $_GET['filter_tahun'] : '2024/2025';

// Available options
$tahun_pelajaran_options = ['2023/2024', '2024/2025', '2025/2026'];

// Handle file upload
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['import_nilai'])) {
    $id_pelajaran = intval($_POST['id_pelajaran']);
    $semester = intval($_POST['semester']);
    $tahun_pelajaran = $_POST['tahun_pelajaran'];
    
    if (!isset($_FILES['file_excel']) || $_FILES['file_excel']['error'] !== UPLOAD_ERR_OK) {
        $error = "Pilih file Excel terlebih dahulu!";
    } else {
        $fileTmpPath = $_FILES['file_excel']['tmp_name'];
        $fileName = $_FILES['file_excel']['name'];
        $fileSize = $_FILES['file_excel']['size'];
        $fileType = $_FILES['file_excel']['type'];
        
        // Check file extension
        $allowedExtensions = ['xlsx', 'xls'];
        $fileNameCmps = explode(".", $fileName);
        $fileExtension = strtolower(end($fileNameCmps));
        
        if (!in_array($fileExtension, $allowedExtensions)) {
            $error = "File harus berformat Excel (.xlsx atau .xls)";
        } else {
            try {
                // Read Excel file
                $spreadsheet = IOFactory::load($fileTmpPath);
                $sheet = $spreadsheet->getActiveSheet();
                $rows = $sheet->toArray();
                
                $imported_count = 0;
                $skipped_count = 0;
                
                // Skip header row (row 0)
                for ($i = 1; $i < count($rows); $i++) {
                    $row = $rows[$i];
                    
                    // Expected format: No | NIS | Nama | Nilai
                    $nis = trim($row[1] ?? '');
                    $nilai = $row[3] ?? '';
                    
                    if (empty($nis)) {
                        $skipped_count++;
                        continue;
                    }
                    
                    // Find student by NIS
                    $siswa_query = $conn->query("SELECT id_siswa FROM tb_siswa WHERE nis = '" . $conn->real_escape_string($nis) . "'");
                    
                    if ($siswa_query && $siswa_row = $siswa_query->fetch_assoc()) {
                        $id_siswa = $siswa_row['id_siswa'];
                        
                        // Convert nilai to integer if not empty
                        $nilai_int = null;
                        if ($nilai !== '' && $nilai !== null) {
                            $nilai_int = intval($nilai);
                            if ($nilai_int < 0 || $nilai_int > 100) {
                                $skipped_count++;
                                continue;
                            }
                        }
                        
                        // Check if record exists
                        $check = $conn->prepare("SELECT id_leger FROM tb_leger_nilai WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ?");
                        $check->bind_param("iiis", $id_siswa, $id_pelajaran, $semester, $tahun_pelajaran);
                        $check->execute();
                        $result = $check->get_result();
                        
                        if ($result->num_rows > 0) {
                            if ($nilai_int === null) {
                                // Delete if nilai is empty
                                $delete = $conn->prepare("DELETE FROM tb_leger_nilai WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ?");
                                $delete->bind_param("iiis", $id_siswa, $id_pelajaran, $semester, $tahun_pelajaran);
                                $delete->execute();
                            } else {
                                // Update
                                $update = $conn->prepare("UPDATE tb_leger_nilai SET nilai = ? WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ?");
                                $update->bind_param("iiiis", $nilai_int, $id_siswa, $id_pelajaran, $semester, $tahun_pelajaran);
                                $update->execute();
                            }
                            $imported_count++;
                        } else {
                            if ($nilai_int !== null) {
                                // Insert
                                $insert = $conn->prepare("INSERT INTO tb_leger_nilai (id_siswa, id_pelajaran, semester, tahun_pelajaran, nilai) VALUES (?, ?, ?, ?, ?)");
                                $insert->bind_param("iiisi", $id_siswa, $id_pelajaran, $semester, $tahun_pelajaran, $nilai_int);
                                $insert->execute();
                                $imported_count++;
                            }
                        }
                    } else {
                        $skipped_count++;
                    }
                }
                
                if ($imported_count > 0) {
                    $message = "$imported_count nilai berhasil diimport!";
                    if ($skipped_count > 0) {
                        $message .= " ($skipped_count data dilewati)";
                    }
                } else {
                    $error = "Tidak ada nilai yang diimport. Pastikan NIS siswa benar.";
                }
                
            } catch (Exception $e) {
                $error = "Error membaca file Excel: " . $e->getMessage();
            }
        }
    }
}

// Get id_jurusan from selected class
$id_jurusan_kelas = null;
if ($filter_kelas > 0) {
    $kelas_query = $conn->query("SELECT id_jurusan FROM tb_kelas WHERE id_kelas = $filter_kelas");
    if ($kelas_row = $kelas_query->fetch_assoc()) {
        $id_jurusan_kelas = $kelas_row['id_jurusan'];
    }
}

// Get mapel options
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
foreach ($mapel_array as $m) {
    if ($m['id_mapel'] == $filter_mapel) {
        $selected_mapel = $m;
        break;
    }
}
$mapel_name = $selected_mapel ? $selected_mapel['nama_mapel'] : '-';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Import Nilai per Mapel</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .template-table {
            font-size: 12px;
        }
    </style>
</head>
<body>
    <div class="container-fluid mt-3">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2><i class="fas fa-upload"></i> Import Nilai per Mapel</h2>
            <a href="input_nilai_per_mapel.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Kembali
            </a>
        </div>

        <?php if ($message): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($error) ?>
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
                            $kelas_result_filter = $conn->query("SELECT * FROM tb_kelas ORDER BY nama_kelas");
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

        <!-- Import Form -->
        <?php if ($filter_kelas > 0 && $filter_mapel > 0): ?>
        <div class="card mb-3">
            <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="fas fa-file-import"></i> Import Nilai Excel</h5>
                <a href="download_template_import_nilai.php?filter_kelas=<?= $filter_kelas ?>&filter_mapel=<?= $filter_mapel ?>&filter_semester=<?= $filter_semester ?>&filter_tahun=<?= $filter_tahun ?>" class="btn btn-light btn-sm">
                    <i class="fas fa-download"></i> Download Template
                </a>
            </div>

            <div class="card-body">
                <div class="alert alert-info">
                    <strong>Format Excel yang diperlukan:</strong>
                    <table class="table table-bordered table-sm mt-2 template-table">
                        <thead class="table-light">
                            <tr>
                                <th>No</th>
                                <th>NIS</th>
                                <th>Nama Siswa</th>
                                <th>Nilai (0-100)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $siswa_sample = $conn->query("SELECT nis, nama_siswa FROM tb_siswa WHERE id_kelas = $filter_kelas ORDER BY nama_siswa LIMIT 5");
                            $no = 1;
                            while ($s = $siswa_sample->fetch_assoc()):
                            ?>
                            <tr>
                                <td><?= $no++ ?></td>
                                <td><?= htmlspecialchars($s['nis']) ?></td>
                                <td><?= htmlspecialchars($s['nama_siswa']) ?></td>
                                <td>0-100</td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                    <small>Kolom: No | NIS | Nama | Nilai</small>
                </div>

                <form method="POST" enctype="multipart/form-data" class="row g-3">
                    <input type="hidden" name="import_nilai" value="1">
                    <input type="hidden" name="id_pelajaran" value="<?= $filter_mapel ?>">
                    <input type="hidden" name="semester" value="<?= $filter_semester ?>">
                    <input type="hidden" name="tahun_pelajaran" value="<?= $filter_tahun ?>">
                    
                    <div class="col-md-6">
                        <label class="form-label">Pilih File Excel</label>
                        <input type="file" name="file_excel" class="form-control" accept=".xlsx,.xls" required>
                    </div>
                    <div class="col-md-6 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-upload"></i> Import Nilai
                        </button>
                    </div>
                </form>

                <hr>

                <div class="row">
                    <div class="col-md-6">
                        <h6>Informasi Import:</h6>
                        <ul>
                    <li><strong>Kelas:</strong> <?= htmlspecialchars($kelas_result_filter->fetch_assoc()['nama_kelas'] ?? '-') ?></li>
                    <li>
                        <a href="download_template_import_nilai.php?filter_kelas=<?= $filter_kelas ?>&filter_mapel=<?= $filter_mapel ?>&filter_semester=<?= $filter_semester ?>&filter_tahun=<?= $filter_tahun ?>" class="btn btn-sm btn-outline-primary">
                            <i class="fas fa-download"></i> Download Template dengan Nama Siswa
                        </a>
                    </li>

                            <li><strong>Mata Pelajaran:</strong> <?= $mapel_name ?></li>
                            <li><strong>Semester:</strong> <?= $filter_semester ?></li>
                            <li><strong>Tahun:</strong> <?= $filter_tahun ?></li>
                        </ul>
                    </div>
                    <div class="col-md-6">
                        <h6>Petunjuk:</h6>
                        <ol>
                            <li>Siapkan file Excel dengan format: No | NIS | Nama | Nilai</li>
                            <li>NIS siswa harus sesuai dengan database</li>
                            <li>Nilai harus berupa angka 0-100</li>
                            <li>Jika NIS tidak ditemukan, data akan dilewati</li>
                        </ol>
                    </div>
                </div>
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
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
