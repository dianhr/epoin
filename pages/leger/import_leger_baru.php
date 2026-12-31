<?php
require '../../vendor/autoload.php';
include '../../config/koneksi.php';
session_start();

if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

$message = '';
$message_type = '';

$tahun_pelajaran_options = ['2023/2024', '2024/2025', '2025/2026'];
$default_tahun = '2024/2025';

$filter_jurusan = isset($_GET['id_jurusan']) ? intval($_GET['id_jurusan']) : null;
$filter_kelas = isset($_GET['id_kelas']) ? intval($_GET['id_kelas']) : null;

$jurusan_result = $conn->query("SELECT id_jurusan, nama_jurusan FROM jurusan ORDER BY nama_jurusan");
$jurusan_list = [];
while ($row = $jurusan_result->fetch_assoc()) {
    $jurusan_list[] = $row;
}

$kelas_query = "SELECT id_kelas, nama_kelas, id_jurusan FROM tb_kelas";
if ($filter_jurusan) {
    $kelas_query .= " WHERE id_jurusan = " . intval($filter_jurusan);
}
$kelas_query .= " ORDER BY nama_kelas";
$kelas_result = $conn->query($kelas_query);
$kelas_list = [];
while ($row = $kelas_result->fetch_assoc()) {
    $kelas_list[] = $row;
}

if ($filter_jurusan) {
    $mapel_umum_result = $conn->query("SELECT id_mapel, nama_mapel FROM mapel WHERE id_jurusan IS NULL ORDER BY nama_mapel");
    $mapel_umum = [];
    while ($row = $mapel_umum_result->fetch_assoc()) {
        $mapel_umum[] = $row;
    }
    
    $mapel_jurusan_result = $conn->query("
        SELECT m.id_mapel, m.nama_mapel, j.nama_jurusan, j.id_jurusan 
        FROM mapel m 
        INNER JOIN jurusan j ON m.id_jurusan = j.id_jurusan
        WHERE m.id_jurusan = " . intval($filter_jurusan) . "
        ORDER BY j.nama_jurusan, m.nama_mapel
    ");
    $mapel_jurusan = [];
    while ($row = $mapel_jurusan_result->fetch_assoc()) {
        $mapel_jurusan[] = $row;
    }
} elseif ($filter_kelas) {
    $kelas_info = $conn->query("SELECT id_jurusan FROM tb_kelas WHERE id_kelas = " . intval($filter_kelas))->fetch_assoc();
    $filter_jurusan = $kelas_info['id_jurusan'] ?? null;
    
    $mapel_umum_result = $conn->query("SELECT id_mapel, nama_mapel FROM mapel WHERE id_jurusan IS NULL ORDER BY nama_mapel");
    $mapel_umum = [];
    while ($row = $mapel_umum_result->fetch_assoc()) {
        $mapel_umum[] = $row;
    }
    
    if ($filter_jurusan) {
        $mapel_jurusan_result = $conn->query("
            SELECT m.id_mapel, m.nama_mapel, j.nama_jurusan, j.id_jurusan 
            FROM mapel m 
            INNER JOIN jurusan j ON m.id_jurusan = j.id_jurusan
            WHERE m.id_jurusan = " . intval($filter_jurusan) . "
            ORDER BY j.nama_jurusan, m.nama_mapel
        ");
    } else {
        $mapel_jurusan_result = $conn->query("SELECT id_mapel, nama_mapel FROM mapel WHERE 1=0");
    }
    $mapel_jurusan = [];
    while ($row = $mapel_jurusan_result->fetch_assoc()) {
        $mapel_jurusan[] = $row;
    }
} else {
    $mapel_umum_result = $conn->query("SELECT id_mapel, nama_mapel FROM mapel WHERE id_jurusan IS NULL ORDER BY nama_mapel");
    $mapel_umum = [];
    while ($row = $mapel_umum_result->fetch_assoc()) {
        $mapel_umum[] = $row;
    }
    
    $mapel_jurusan_result = $conn->query("
        SELECT m.id_mapel, m.nama_mapel, j.nama_jurusan, j.id_jurusan 
        FROM mapel m 
        INNER JOIN jurusan j ON m.id_jurusan = j.id_jurusan
        ORDER BY j.nama_jurusan, m.nama_mapel
    ");
    $mapel_jurusan = [];
    while ($row = $mapel_jurusan_result->fetch_assoc()) {
        $mapel_jurusan[] = $row;
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['excel_file'])) {
    $file = $_FILES['excel_file'];

    if ($file['error'] == 0) {
        $allowed_types = ['application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];
        if (in_array($file['type'], $allowed_types)) {
            try {
                $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file['tmp_name']);
                
                $sheetNames = $spreadsheet->getSheetNames();
                $worksheet = null;
                
                foreach ($sheetNames as $index => $name) {
                    if (stripos($name, 'Format Import') !== false || stripos($name, 'Leger') !== false) {
                        $worksheet = $spreadsheet->getSheetByName($name);
                        break;
                    }
                }
                
                if ($worksheet === null) {
                    foreach ($sheetNames as $index => $name) {
                        if (stripos($name, 'Daftar') === false) {
                            $worksheet = $spreadsheet->getSheetByName($name);
                            break;
                        }
                    }
                }
                
                if ($worksheet === null) {
                    $worksheet = $spreadsheet->getSheet(0);
                }
                
                $rows = $worksheet->toArray();

                $success_count = 0;
                $error_count = 0;
                $errors = [];
                $imported_classes = [];
                $semester = isset($_POST['semester']) ? intval($_POST['semester']) : 1;
                $tahun_pelajaran = isset($_POST['tahun_pelajaran']) ? $_POST['tahun_pelajaran'] : $default_tahun;

                if (count($rows) < 5) {
                    throw new Exception("File Excel terlalu kosong");
                }

                $header_row = $rows[3];

                $mapel_lookup = [];
                foreach ($mapel_umum as $m) {
                    $key = strtolower(trim($m['nama_mapel']));
                    $mapel_lookup[$key] = ['id' => $m['id_mapel'], 'type' => 'umum'];
                }
                foreach ($mapel_jurusan as $m) {
                    $key = strtolower(trim($m['nama_mapel'] . ' (' . $m['nama_jurusan'] . ')'));
                    $mapel_lookup[$key] = ['id' => $m['id_mapel'], 'type' => 'jurusan'];
                }
                
                $mapel_columns = [];
                for ($col_idx = 3; $col_idx < count($header_row); $col_idx++) {
                    $header_name = trim($header_row[$col_idx] ?? '');
                    $header_key = strtolower($header_name);
                    
                    if (!empty($header_name) && isset($mapel_lookup[$header_key])) {
                        $mapel_columns[$col_idx] = $mapel_lookup[$header_key]['id'];
                    }
                }

                if (empty($mapel_columns)) {
                    throw new Exception("Tidak ada kolom mapel yang ditemukan di header. Pastikan format Excel benar.");
                }

                for ($i = 4; $i < count($rows); $i++) {
                    $row = $rows[$i];
                    
                    $nis = trim($row[2] ?? '');

                    if (empty($nis)) {
                        continue;
                    }


                    $siswa_query = $conn->prepare("SELECT s.id_siswa, k.id_jurusan, k.id_kelas, k.nama_kelas FROM tb_siswa s LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas WHERE s.nis = ?");
                    $siswa_query->bind_param("s", $nis);
                    $siswa_query->execute();
                    $siswa_result = $siswa_query->get_result();

                    if ($siswa_result->num_rows == 0) {
                        $error_count++;
                        $errors[] = "Baris Excel " . ($i + 1) . ": NIS $nis tidak ditemukan";
                        continue;
                    }

                    $siswa_data = $siswa_result->fetch_assoc();
                    $id_siswa = $siswa_data['id_siswa'];
                    
                    // Track imported class
                    if (!empty($siswa_data['nama_kelas']) && !in_array($siswa_data['nama_kelas'], $imported_classes)) {
                        $imported_classes[] = $siswa_data['nama_kelas'];
                    }

                    $row_success = 0;
                    $row_errors = 0;

                    foreach ($mapel_columns as $col_idx => $id_pelajaran) {
                        $nilai = trim($row[$col_idx] ?? '');
                        
                        if ($nilai === '' || $nilai === null) {
                            continue;
                        }

                        $nilai_float = floatval($nilai);
                        if ($nilai_float < 0 || $nilai_float > 100) {
                            $row_errors++;
                            continue;
                        }

                        $check = $conn->prepare("SELECT id_leger FROM tb_leger_nilai WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ?");
                        $check->bind_param("iiis", $id_siswa, $id_pelajaran, $semester, $tahun_pelajaran);
                        $check->execute();
                        $check_result = $check->get_result();

                        if ($check_result->num_rows > 0) {
                            $update = $conn->prepare("UPDATE tb_leger_nilai SET nilai = ? WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ?");
                            $update->bind_param("diiis", $nilai_float, $id_siswa, $id_pelajaran, $semester, $tahun_pelajaran);
                            if ($update->execute()) {
                                $row_success++;
                            }
                        } else {
                            $insert = $conn->prepare("INSERT INTO tb_leger_nilai (id_siswa, id_pelajaran, semester, tahun_pelajaran, nilai) VALUES (?, ?, ?, ?, ?)");
                            $insert->bind_param("iiisd", $id_siswa, $id_pelajaran, $semester, $tahun_pelajaran, $nilai_float);
                            if ($insert->execute()) {
                                $row_success++;
                            }
                        }
                    }

                    if ($row_success > 0) {
                        $success_count++;
                    }
                }

                // Build detailed success message
                $class_display = !empty($imported_classes) ? implode(", ", $imported_classes) : "Data tidak tersedia";
                $message = "<strong>✓ Import Berhasil!</strong><br>";
                $message .= "Jumlah: $success_count data siswa | ";
                $message .= "Semester: $semester | ";
                $message .= "Tahun: $tahun_pelajaran<br>";
                $message .= "<small>Kelas: $class_display</small>";
                $message_type = 'success';



                
                if (!empty($errors)) {
                    $message .= "<br><br><strong class='text-warning'>⚠️ NIS tidak ditemukan di database:</strong><br><small>" . implode(", ", array_slice($errors, 0, 20));
                    if (count($errors) > 20) {
                        $message .= "... dan " . (count($errors) - 20) . " lainnya";
                    }
                    $message .= "</small>";
                }


            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'danger';
            }
        } else {
            $message = "Tipe file tidak valid";
            $message_type = 'danger';
        }
    } else {
        $message = "Error saat upload file";
        $message_type = 'danger';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Import Leger Nilai</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-4">
        <div class="row justify-content-center">
            <div class="col-md-10">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h4 class="mb-0"><i class="fas fa-file-import"></i> Import Leger Nilai</h4>
                    </div>
                    <div class="card-body">
                        <?php if ($message): ?>
                        <div class="alert alert-<?= $message_type ?> alert-dismissible fade show" role="alert">
                            <?= $message ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                        <?php endif; ?>

                        <form method="GET" class="mb-4">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label">Filter Jurusan</label>
                                    <select name="id_jurusan" class="form-select" onchange="this.form.submit()">
                                        <option value="">-- Semua Jurusan --</option>
                                        <?php foreach ($jurusan_list as $j): ?>
                                        <option value="<?= $j['id_jurusan'] ?>" <?= $filter_jurusan == $j['id_jurusan'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($j['nama_jurusan']) ?>
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Filter Kelas</label>
                                    <select name="id_kelas" class="form-select" onchange="this.form.submit()">
                                        <option value="">-- Semua Kelas --</option>
                                        <?php foreach ($kelas_list as $k): ?>
                                        <option value="<?= $k['id_kelas'] ?>" <?= $filter_kelas == $k['id_kelas'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($k['nama_kelas']) ?>
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-4 d-flex align-items-end">
                                    <?php if ($filter_jurusan || $filter_kelas): ?>
                                    <a href="import_leger.php" class="btn btn-outline-secondary">Reset</a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </form>

                        <div class="mb-3">
                            <a href="download_format_leger.php?semester=1<?= $filter_jurusan ? '&id_jurusan=' . $filter_jurusan : '' ?><?= $filter_kelas ? '&id_kelas=' . $filter_kelas : '' ?>" class="btn btn-success">
                                <i class="fas fa-download"></i> Download Format
                            </a>
                        </div>

                        <!-- Info Box -->
                        <div class="alert alert-info" role="alert">
                            <h6 class="alert-heading"><i class="fas fa-info-circle"></i> Informasi Import</h6>
                            <ul class="mb-0 small">
                                <li><strong>Auto-Mapping:</strong> Sistem secara otomatis mengenali nama mata pelajaran di file Excel, <u>tidak perlu urutan kolom sama</u> dengan template</li>
                                <li><strong>Fleksibel:</strong> Anda bisa mengubah urutan mata pelajaran dalam file Excel tanpa masalah</li>
                                <li><strong>Yang Penting:</strong> Nama mata pelajaran harus <strong>TEPAT</strong> sesuai database</li>
                                <li><strong>Kolom NIS, Nama, Kelas:</strong> Harus tetap di posisi awal (tidak boleh dipindahkan)</li>
                            </ul>
                        </div>

                        <hr>

                        <form method="POST" enctype="multipart/form-data">
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label class="form-label">Tahun Pelajaran</label>
                                    <select name="tahun_pelajaran" class="form-select" required>
                                        <?php foreach ($tahun_pelajaran_options as $tahun): ?>
                                        <option value="<?= $tahun ?>" <?= $default_tahun == $tahun ? 'selected' : '' ?>>
                                            <?= $tahun ?>
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Semester</label>
                                    <select name="semester" class="form-select" required>
                                        <?php for ($i = 1; $i <= 6; $i++): ?>
                                        <option value="<?= $i ?>">Semester <?= $i ?></option>
                                        <?php endfor; ?>
                                    </select>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">File Excel</label>
                                <input type="file" name="excel_file" class="form-control" accept=".xls,.xlsx" required>
                            </div>

                            <div class="d-flex justify-content-between">
                                <a href="index.php" class="btn btn-secondary">
                                    <i class="fas fa-arrow-left"></i> Kembali
                                </a>
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-upload"></i> Import
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="card mt-3">
                    <div class="card-header bg-info text-white">
                        <h5 class="mb-0"><i class="fas fa-info-circle"></i> Petunjuk</h5>
                    </div>
                    <div class="card-body">
                        <ol>
                            <li>Download format Excel terlebih dahulu</li>
                            <li>Isi data nilai sesuai format</li>
                            <li>Pastikan NIS siswa sudah terdaftar</li>
                            <li>Nilai harus antara 0-100</li>
                            <li>Pilih tahun pelajaran dan semester</li>
                            <li>Upload file Excel</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
