<?php
session_start();
include '../config/koneksi.php';

// Include app config if it exists
if (file_exists('../config/app_config.php')) { include '../config/app_config.php'; }
$currentPage = basename($_SERVER['SCRIPT_NAME']);

// Check if user is logged in as admin, guru, atau walas
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['admin', 'guru', 'walas'])) {
    header("Location: ../login.php");
    exit;
}

$id_guru = $_SESSION['id_guru'];

// Get guru's data
$query = "SELECT nama_guru, nip, mapel FROM guru WHERE id_guru = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $id_guru);
$stmt->execute();
$result = $stmt->get_result();
$guru = $result->fetch_assoc();

// Handle save/update nilai US
$message = '';

// Handle import Excel untuk nilai US
use PhpOffice\PhpSpreadsheet\IOFactory;
if (file_exists('../vendor/autoload.php')) {
    require '../vendor/autoload.php';
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['import_excel_us']) && isset($_FILES['excel_file_us'])) {
    if ($_FILES['excel_file_us']['error'] === UPLOAD_ERR_OK) {
        try {
            $spreadsheet = IOFactory::load($_FILES['excel_file_us']['tmp_name']);
            $worksheet = $spreadsheet->getActiveSheet();

            $id_kelas = intval($_POST['id_kelas']);
            $id_mapel = intval($_POST['id_mapel']);
            $tahun_pelajaran = $_POST['tahun_pelajaran'];
            
            $success_count = 0;
            $skipped_nis_not_found = 0;
            $skipped_invalid_nilai = 0;

            // Prepared statements untuk keamanan
            $stmt_nis_check = $conn->prepare("SELECT id_siswa FROM tb_siswa WHERE nis = ?");
            $stmt_check = $conn->prepare("SELECT id_nilai_us FROM tb_nilai_us WHERE id_siswa = ? AND id_mapel = ? AND tahun_pelajaran = ?");
            $stmt_update = $conn->prepare("UPDATE tb_nilai_us SET nilai = ? WHERE id_siswa = ? AND id_mapel = ? AND tahun_pelajaran = ?");
            $stmt_insert = $conn->prepare("INSERT INTO tb_nilai_us (id_siswa, id_mapel, tahun_pelajaran, nilai) VALUES (?, ?, ?, ?)");

            // Mulai dari baris 2 (lewati header)
            foreach ($worksheet->getRowIterator(2) as $row) {
                $cellIterator = $row->getCellIterator();
                $cellIterator->setIterateOnlyExistingCells(false);
                $data = [];
                foreach ($cellIterator as $cell) {
                    $data[] = trim($cell->getValue());
                }

                $nis = $data[0] ?? '';
                $nilai = $data[1] ?? '';

                if (empty($nis)) continue;

                // Konversi nilai ke float, lewati jika tidak valid
                $nilai_float = is_numeric($nilai) ? floatval($nilai) : null;
                if ($nilai_float !== null && ($nilai_float < 0 || $nilai_float > 100)) {
                    $skipped_invalid_nilai++;
                    continue;
                }
                if ($nilai_float === null) continue;

                // Cari siswa berdasarkan NIS
                $stmt_nis_check->bind_param("s", $nis);
                $stmt_nis_check->execute();
                $result_siswa = $stmt_nis_check->get_result();
                if ($result_siswa->num_rows === 0) {
                    $skipped_nis_not_found++;
                    continue;
                }
                $id_siswa = $result_siswa->fetch_assoc()['id_siswa'];

                // Cek apakah record sudah ada
                $stmt_check->bind_param("iis", $id_siswa, $id_mapel, $tahun_pelajaran);
                $stmt_check->execute();
                $result_check = $stmt_check->get_result();

                if ($result_check->num_rows > 0) {
                    // Update record yang sudah ada
                    $stmt_update->bind_param("diis", $nilai_float, $id_siswa, $id_mapel, $tahun_pelajaran);
                    if ($stmt_update->execute()) {
                        $success_count++;
                    }
                } else {
                    // Insert record baru
                    $stmt_insert->bind_param("iid", $id_siswa, $id_mapel, $tahun_pelajaran, $nilai_float);
                    if ($stmt_insert->execute()) {
                        $success_count++;
                    }
                }
            }

            $message = "$success_count nilai US berhasil diimpor.";
            if ($skipped_nis_not_found > 0) $message .= " $skipped_nis_not_found baris dilewati (NIS tidak ditemukan).";
            if ($skipped_invalid_nilai > 0) $message .= " $skipped_invalid_nilai baris dilewati (nilai tidak valid).";

        } catch (Exception $e) {
            $message = "Terjadi kesalahan: " . $e->getMessage();
        }
    } else {
        $message = "Gagal mengunggah file. Kode Error: " . $_FILES['excel_file_us']['error'];
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['simpan_nilai'])) {
    $id_kelas = intval($_POST['id_kelas']);
    $id_mapel = intval($_POST['id_mapel']);
    $tahun_pelajaran = $_POST['tahun_pelajaran'];
    
    $saved_count = 0;
    
    // Loop through all POST data to find nilai_ patterns
    foreach ($_POST as $key => $value) {
        if (strpos($key, 'nilai_') === 0) {
            $id_siswa = intval(substr($key, 6));
            $nilai = $value !== '' ? floatval($value) : null;
            
            if ($nilai !== null && ($nilai < 0 || $nilai > 100)) {
                $message = "Nilai harus antara 0-100!";
                continue;
            }
            
            // Check if record exists
            $check = $conn->prepare("SELECT id_nilai_us FROM tb_nilai_us WHERE id_siswa = ? AND id_mapel = ? AND tahun_pelajaran = ?");
            $check->bind_param("iis", $id_siswa, $id_mapel, $tahun_pelajaran);
            $check->execute();
            $resultCheck = $check->get_result();

            if ($resultCheck->num_rows > 0) {
                if ($nilai === null) {
                    // Delete if nilai is empty
                    $delete = $conn->prepare("DELETE FROM tb_nilai_us WHERE id_siswa = ? AND id_mapel = ? AND tahun_pelajaran = ?");
                    $delete->bind_param("iis", $id_siswa, $id_mapel, $tahun_pelajaran);
                    $delete->execute();
                } else {
                    // Update
                    $update = $conn->prepare("UPDATE tb_nilai_us SET nilai_us = ? WHERE id_siswa = ? AND id_mapel = ? AND tahun_pelajaran = ?");
                    $update->bind_param("diis", $nilai, $id_siswa, $id_mapel, $tahun_pelajaran);
                    $update->execute();
                    $saved_count++;
                }
            } else {
                if ($nilai !== null) {
                    // Insert
                    $insert = $conn->prepare("INSERT INTO tb_nilai_us (id_siswa, id_mapel, tahun_pelajaran, nilai_us, id_guru) VALUES (?, ?, ?, ?, ?)");
                    $insert->bind_param("iisdi", $id_siswa, $id_mapel, $tahun_pelajaran, $nilai, $id_guru);
                    $insert->execute();
                    $saved_count++;
                }
            }
        }
    }
    
    if ($saved_count > 0) {
        $message = "$saved_count nilai US berhasil disimpan!";
    }
}

// Get filter values
// Get tahun pelajaran from database (same as in dashboard/settings.php)
$tahun_pelajaran_options = [];
$active_tahun = '';
$tahun_result = $conn->query("SELECT tahun_ajaran, is_active FROM tb_tahun_ajaran ORDER BY tahun_ajaran DESC");
while ($row = $tahun_result->fetch_assoc()) {
    $tahun_pelajaran_options[] = $row['tahun_ajaran'];
    if ($row['is_active'] == 1) {
        $active_tahun = $row['tahun_ajaran'];
    }
}
// Fallback jika tidak ada data di database
if (empty($tahun_pelajaran_options)) {
    $tahun_pelajaran_options = ['2023/2024', '2024/2025', '2025/2026'];
}

$filter_kelas = isset($_GET['filter_kelas']) ? intval($_GET['filter_kelas']) : 0;
$filter_mapel = isset($_GET['filter_mapel']) ? intval($_GET['filter_mapel']) : 0;
// Gunakan tahun ajaran yang aktif sebagai default, jika ada
$default_tahun = !empty($active_tahun) ? $active_tahun : (!empty($tahun_pelajaran_options[0]) ? $tahun_pelajaran_options[0] : '2024/2025');
$filter_tahun = isset($_GET['filter_tahun']) ? $_GET['filter_tahun'] : $default_tahun;
$filter_tingkat = 'xii';

// Remove tingkat filter - only kelas XII allowed

// Get guru's assigned subjects from guru_mapel table
$mapel_list = [];
$guru_id_mapel = 0;

// Try to get mapel from guru_mapel table first
// Show ALL mapel in the school
$mapel_query = $conn->query("
    SELECT id_mapel, nama_mapel FROM mapel ORDER BY nama_mapel
");

if ($mapel_query && $mapel_query->num_rows > 0) {
    // Get from guru_mapel table
    while ($row = $mapel_query->fetch_assoc()) {
        $mapel_list[] = $row;
    }
    
    // Auto-select first mapel if not set
    if (!isset($_GET['filter_mapel']) && count($mapel_list) > 0) {
        $filter_mapel = $mapel_list[0]['id_mapel'];
    }
} else {
    // Fallback: Get from guru.mapel column (single subject)
    $guru_mapel_name = '';
    if (!empty($guru['mapel'])) {
        $guru_mapel_name = $guru['mapel'];
    }

    // Find the id_mapel that matches the guru's subject name
    $all_mapel_result = $conn->query("SELECT id_mapel, nama_mapel FROM mapel ORDER BY nama_mapel");
    while ($row = $all_mapel_result->fetch_assoc()) {
        $mapel_list[] = $row;
        // Check if this mapel matches the guru's subject
        if ($guru_mapel_name != '' && strtolower(trim($row['nama_mapel'])) == strtolower(trim($guru_mapel_name))) {
            $guru_id_mapel = $row['id_mapel'];
        }
    }

    // Auto-select guru's mapel if no filter is explicitly set
    if (!isset($_GET['filter_mapel']) && $guru_id_mapel > 0) {
        $filter_mapel = $guru_id_mapel;
    }
}

// Get classes where this guru is walas
$kelas_walas = [];
if (!empty($_SESSION['id_kelas'])) {
    $kelas_walas[] = $_SESSION['id_kelas'];
}

// Get all kelas for selection
$kelas_result = $conn->query("SELECT * FROM tb_kelas ORDER BY nama_kelas");

// Get selected kelas name
$selected_kelas_name = '-';
if ($filter_kelas > 0) {
    $kelas_name_result = $conn->query("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = " . intval($filter_kelas));
    if ($kelas_name_row = $kelas_name_result->fetch_assoc()) {
        $selected_kelas_name = $kelas_name_row['nama_kelas'];
    }
}

// Get selected mapel name
$selected_mapel_name = '-';
if ($filter_mapel > 0) {
    foreach ($mapel_list as $m) {
        if ($m['id_mapel'] == $filter_mapel) {
            $selected_mapel_name = $m['nama_mapel'];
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

// Get nilai US for selected class, mapel, and tahun
$nilai_by_siswa = [];
if ($filter_kelas > 0 && $filter_mapel > 0) {
    $tahun_safe = $conn->real_escape_string($filter_tahun);
    $mapel_safe = intval($filter_mapel);
    $nilai_query = $conn->query("
        SELECT id_siswa, nilai_us FROM tb_nilai_us 
        WHERE tahun_pelajaran = '$tahun_safe' AND id_mapel = $mapel_safe
    ");
    
    if ($nilai_query) {
        while ($row = $nilai_query->fetch_assoc()) {
            $nilai_by_siswa[$row['id_siswa']] = $row['nilai_us'];
        }
    }
}

// Handle import nilai US from Excel
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['import_nilai_us'])) {
    if (!isset($_FILES['file_excel']) || $_FILES['file_excel']['error'] !== UPLOAD_ERR_OK) {
        $message = "Pilih file Excel terlebih dahulu!";
    } else {
        $fileTmpPath = $_FILES['file_excel']['tmp_name'];
        $fileName = $_FILES['file_excel']['name'];
        
        // Check file extension
        $allowedExtensions = ['xlsx', 'xls'];
        $fileNameCmps = explode(".", $fileName);
        $fileExtension = strtolower(end($fileNameCmps));
        
        if (!in_array($fileExtension, $allowedExtensions)) {
            $message = "File harus berformat Excel (.xlsx atau .xls)";
        } else {
            // Use fully qualified class names
            require '../vendor/autoload.php';
            
            try {
                $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($fileTmpPath);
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
                        
                        // Convert nilai to float if not empty
                        $nilai_float = null;
                        if ($nilai !== '' && $nilai !== null) {
                            $nilai_float = floatval($nilai);
                            if ($nilai_float < 0 || $nilai_float > 100) {
                                $skipped_count++;
                                continue;
                            }
                        }
                        
                        // Check if record exists
                        $check = $conn->prepare("SELECT id_nilai_us FROM tb_nilai_us WHERE id_siswa = ? AND id_mapel = ? AND tahun_pelajaran = ?");
                        $check->bind_param("iis", $id_siswa, $filter_mapel, $filter_tahun);
                        $check->execute();
                        $result = $check->get_result();
                        
                        if ($result->num_rows > 0) {
                            if ($nilai_float === null) {
                                // Delete if nilai is empty
                                $delete = $conn->prepare("DELETE FROM tb_nilai_us WHERE id_siswa = ? AND id_mapel = ? AND tahun_pelajaran = ?");
                                $delete->bind_param("iis", $id_siswa, $filter_mapel, $filter_tahun);
                                $delete->execute();
                            } else {
                                // Update
                                $update = $conn->prepare("UPDATE tb_nilai_us SET nilai_us = ? WHERE id_siswa = ? AND id_mapel = ? AND tahun_pelajaran = ?");
                                $update->bind_param("diis", $nilai_float, $id_siswa, $filter_mapel, $filter_tahun);
                                $update->execute();
                            }
                            $imported_count++;
                        } else {
                            if ($nilai_float !== null) {
                                // Insert
                                $insert = $conn->prepare("INSERT INTO tb_nilai_us (id_siswa, id_mapel, tahun_pelajaran, nilai_us, id_guru) VALUES (?, ?, ?, ?, ?)");
                                $insert->bind_param("iisdi", $id_siswa, $filter_mapel, $filter_tahun, $nilai_float, $id_guru);
                                $insert->execute();
                                $imported_count++;
                            }
                        }
                    } else {
                        $skipped_count++;
                    }
                }
                
                if ($imported_count > 0) {
                    $message = "$imported_count nilai US berhasil diimport!";
                    if ($skipped_count > 0) {
                        $message .= " ($skipped_count data dilewati)";
                    }
                    // Refresh nilai data
                    $nilai_by_siswa = [];
                    $tahun_safe = $conn->real_escape_string($filter_tahun);
                    $mapel_safe = intval($filter_mapel);
                    $nilai_query = $conn->query("
                        SELECT id_siswa, nilai_us FROM tb_nilai_us 
                        WHERE tahun_pelajaran = '$tahun_safe' AND id_mapel = $mapel_safe
                    ");
                    if ($nilai_query) {
                        while ($row = $nilai_query->fetch_assoc()) {
                            $nilai_by_siswa[$row['id_siswa']] = $row['nilai_us'];
                        }
                    }
                } else {
                    $message = "Tidak ada nilai yang diimport. Pastikan NIS siswa benar.";
                }
                
            } catch (Exception $e) {
                $message = "Error membaca file Excel: " . $e->getMessage();
            }
        }
    }
}

// Handle download template
if (isset($_GET['download_template']) && $filter_kelas > 0 && $filter_mapel > 0) {
    require '../vendor/autoload.php';
    
    // Get kelas name
    $kelas_name = '-';
    $kelas_query = $conn->query("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = $filter_kelas");
    if ($kelas_row = $kelas_query->fetch_assoc()) {
        $kelas_name = $kelas_row['nama_kelas'];
    }
    
    // Get mapel name
    $mapel_name = '-';
    $mapel_query = $conn->query("SELECT nama_mapel FROM mapel WHERE id_mapel = $filter_mapel");
    if ($mapel_row = $mapel_query->fetch_assoc()) {
        $mapel_name = $mapel_row['nama_mapel'];
    }
    
    // Get students for selected class
    $siswa_list = [];
    $siswa_result = $conn->query("
        SELECT s.id_siswa, s.nis, s.nama_siswa, k.nama_kelas 
        FROM tb_siswa s 
        LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas 
        WHERE s.id_kelas = $filter_kelas
        ORDER BY s.nama_siswa
    ");
    while ($row = $siswa_result->fetch_assoc()) {
        $siswa_list[] = $row;
    }
    
    // Get existing nilai US
    $nilai_by_siswa_template = [];
    $tahun_safe = $conn->real_escape_string($filter_tahun);
    $nilai_query = $conn->query("
        SELECT id_siswa, nilai_us FROM tb_nilai_us 
        WHERE tahun_pelajaran = '$tahun_safe' AND id_mapel = $filter_mapel
    ");
    if ($nilai_query) {
        while ($row = $nilai_query->fetch_assoc()) {
            $nilai_by_siswa_template[$row['id_siswa']] = $row['nilai_us'];
        }
    }
    
    // Create new Spreadsheet using fully qualified class name
    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Import Nilai US');
    
    // Header styling
    $headerStyle = [
        'font' => ['bold' => true],
        'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER, 'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER],
        'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D9D9D9']],
        'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN]]
    ];
    
    // Set column widths
    $sheet->getColumnDimension('A')->setWidth(8);   // No
    $sheet->getColumnDimension('B')->setWidth(15);  // NIS
    $sheet->getColumnDimension('C')->setWidth(30);  // Nama
    $sheet->getColumnDimension('D')->setWidth(15);  // Nilai
    
    // Title
    $sheet->mergeCells('A1:D1');
    $sheet->setCellValue('A1', 'TEMPLATE IMPORT NILAI US');
    $sheet->getStyle('A1')->getFont()->setBold(true);
    $sheet->getStyle('A1')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
    
    $sheet->mergeCells('A2:D2');
    $sheet->setCellValue('A2', 'Mapel: ' . $mapel_name . ' | Kelas: ' . $kelas_name . ' | Tahun: ' . $filter_tahun);
    $sheet->getStyle('A2')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
    
    // Header row
    $sheet->setCellValue('A4', 'No');
    $sheet->setCellValue('B4', 'NIS');
    $sheet->setCellValue('C4', 'Nama Siswa');
    $sheet->setCellValue('D4', 'Nilai US (0-100)');
    $sheet->getStyle('A4:D4')->applyFromArray($headerStyle);
    
    // Data validation for nilai
    $validation = new \PhpOffice\PhpSpreadsheet\Cell\DataValidation();
    $validation->setType(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::TYPE_DECIMAL);
    $validation->setErrorStyle(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::STYLE_STOP);
    $validation->setAllowBlank(true);
    $validation->setShowInputMessage(true);
    $validation->setShowErrorMessage(true);
    $validation->setErrorTitle('Nilai Tidak Valid');
    $validation->setError('Nilai harus berupa angka antara 0-100');
    $validation->setPromptTitle('Nilai US');
    $validation->setPrompt('Masukkan nilai antara 0-100');
    $validation->setFormula1('0');
    $validation->setFormula2('100');
    
    // Add student data
    $row_num = 5;
    $no = 1;
    foreach ($siswa_list as $siswa) {
        $sheet->setCellValue('A' . $row_num, $no);
        $sheet->setCellValue('B' . $row_num, $siswa['nis']);
        $sheet->setCellValue('C' . $row_num, $siswa['nama_siswa']);
        
        // Get existing nilai
        $nilai = $nilai_by_siswa_template[$siswa['id_siswa']] ?? '';
        $sheet->setCellValue('D' . $row_num, $nilai);
        
        // Set data validation
        $sheet->getCell('D' . $row_num)->setDataValidation(clone $validation);
        
        $row_num++;
        $no++;
    }
    
    // Build filename
    $filename = 'template_import_nilai_us_' . str_replace(' ', '_', $mapel_name) . '_' . str_replace(' ', '_', $kelas_name) . '.xlsx';
    
    // Output
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="' . $filename . '"');
    header('Cache-Control: max-age=0');
    
    $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kirim Nilai US (ASAJ) - E-Poin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style-guru.css?v=<?= filemtime(__DIR__ . '/../assets/css/style-guru.css') ?>" rel="stylesheet">
    <style>
        .nilai-input { width: 100px; text-align: center; }
        .student-row:hover { background-color: #f8f9fa; }
    </style>
</head>
<body>
    <nav class="navbar-fb d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center">
            <button class="mobile-menu-btn me-2" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <div class="welcome-text">
                <i class="fas fa-file-alt me-2"></i>
                Kirim Nilai US (ASAJ)
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="../logout.php" class="nav-icon" title="Logout"><i class="fas fa-sign-out-alt"></i></a>
        </div>
    </nav>

    <!-- Sidebar Overlay -->
    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

    <div class="container-fb">
        <div class="sidebar" id="sidebar">
            <?php include '_sidebar.php'; ?>
        </div>

        <div class="flex-grow-1 d-flex flex-column">
            <div class="group-card">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="mb-0"><i class="fas fa-edit"></i> Input Nilai US (Ujian Sekolah)</h2>
                    <a href="index.php" class="btn btn-secondary btn-sm">
                        <i class="fas fa-arrow-left"></i> Kembali
                    </a>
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
                <div class="col-md-3">
                    <label class="form-label">Tahun Pelajaran</label>
                    <select name="filter_tahun" class="form-select" onchange="this.form.submit()">
                        <?php 
                        // Reset pointer to start of result set
                        $tahun_result->data_seek(0);
                        while ($tahun_row = $tahun_result->fetch_assoc()): 
                            // Hanya tahun yang aktif yang bisa dipilih, tahun non-aktif dinonaktifkan
                            $is_active = $tahun_row['is_active'] == 1;
                        ?>
                        <option value="<?= htmlspecialchars($tahun_row['tahun_ajaran']) ?>" 
                            <?= $filter_tahun == $tahun_row['tahun_ajaran'] ? 'selected' : '' ?> 
                            <?= !$is_active ? 'disabled' : '' ?>>
                            <?= htmlspecialchars($tahun_row['tahun_ajaran']) ?> <?= !$is_active ? '(Non-Aktif)' : '' ?>
                        </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <!-- Tingkat filter removed - only kelas XII allowed -->
                <div class="col-md-3">
                    <label class="form-label">Kelas</label>
                    <select name="filter_kelas" class="form-select" onchange="this.form.submit()">
                        <option value="0">-- Pilih Kelas --</option>
                        <?php 
                        // Show ALL kelas XII in the school (nama_kelas dimulai dengan 'xii')
$kelas_result_filter = $conn->query("SELECT * FROM tb_kelas WHERE nama_kelas LIKE 'xii%' ORDER BY nama_kelas");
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
                        <option value="0">-- Pilih Mata Pelajaran --</option>
                        <?php foreach ($mapel_list as $mapel): ?>
                        <option value="<?= $mapel['id_mapel'] ?>" <?= $filter_mapel == $mapel['id_mapel'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($mapel['nama_mapel']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </form>
        </div>
    </div>

    <!-- Info -->
    <?php if ($filter_kelas > 0 && $filter_mapel > 0): ?>
    <div class="alert alert-info mb-3">
        <strong>Kelas:</strong> <?= htmlspecialchars($selected_kelas_name) ?> |
        <strong>Tahun Pelajaran:</strong> <?= $filter_tahun ?> |
        <strong>Mata Pelajaran:</strong> <?= htmlspecialchars($selected_mapel_name) ?>
    </div>

    <!-- Data Table -->
    <div class="card">
        <div class="card-body">
            <?php if (!empty($message)): ?>
            <div class="alert <?= strpos($message, 'berhasil') !== false ? 'alert-success' : 'alert-danger' ?> mb-3">
                <?= htmlspecialchars($message) ?>
            </div>
            <?php endif; ?>

            <!-- Form Simpan Manual + Import Excel di bawah tabel (sesuai permintaan) -->
            <form method="POST">
                <input type="hidden" name="simpan_nilai" value="1">
                <input type="hidden" name="id_kelas" value="<?= $filter_kelas ?>">
                <input type="hidden" name="id_mapel" value="<?= $filter_mapel ?>">
                <input type="hidden" name="tahun_pelajaran" value="<?= $filter_tahun ?>">
                
                <table class="table table-bordered table-striped">
                    <thead class="table-dark">
                        <tr>
                            <th style="width: 50px;">No</th>
                            <th>NIS</th>
                            <th>Nama Siswa</th>
                            <th>Kelas</th>
                            <th style="width: 150px;">Nilai US (0-100)</th>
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
                                       step="0.01"
                                       placeholder="-">
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        
                        <?php if (count($siswa_list) == 0): ?>
                        <tr>
                            <td colspan="5" class="text-center py-4">
                                <em>Tidak ada siswa di kelas ini</em>
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
                
                <?php if (count($siswa_list) > 0): ?>
                <div class="text-end mt-3">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Simpan Semua Nilai US
                    </button>
                </div>
                <?php endif; ?>
            </form>
        </div>
    </div>
    <?php elseif ($filter_kelas > 0 && $filter_mapel == 0): ?>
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
            <strong>Petunjuk:</strong> Masukkan nilai US antara 0-100. Kosongkan jika tidak ada nilai.
        </small>
    </div>

    <!-- Import Excel Section -->
    <?php if ($filter_kelas > 0 && $filter_mapel > 0): ?>
    <div class="card mt-3">
        <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0"><i class="fas fa-file-import"></i> Import Nilai US dari Excel</h5>
            <a href="?<?= http_build_query(array_merge($_GET, ['download_template' => 1])) ?>" class="btn btn-light btn-sm">
                <i class="fas fa-download"></i> Download Template
            </a>
        </div>
        <div class="card-body">
            <div class="alert alert-info">
                <strong>Format Excel yang diperlukan:</strong>
                <table class="table table-bordered table-sm mt-2">
                    <thead class="table-light">
                        <tr>
                            <th>No</th>
                            <th>NIS</th>
                            <th>Nama Siswa</th>
                            <th>Nilai US (0-100)</th>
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
                <small>Kolom: No | NIS | Nama | Nilai US</small>
            </div>

            <form method="POST" enctype="multipart/form-data" class="row g-3">
                <input type="hidden" name="import_nilai_us" value="1">
                <input type="hidden" name="id_kelas" value="<?= $filter_kelas ?>">
                <input type="hidden" name="id_mapel" value="<?= $filter_mapel ?>">
                <input type="hidden" name="tahun_pelajaran" value="<?= $filter_tahun ?>">
                
                <div class="col-md-6">
                    <label class="form-label">Pilih File Excel</label>
                    <input type="file" name="file_excel" class="form-control" accept=".xlsx,.xls" required>
                </div>
                <div class="col-md-6 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-upload"></i> Import Nilai US
                    </button>
                </div>
            </form>

            <hr>

            <div class="row">
                <div class="col-md-6">
                    <h6>Informasi Import:</h6>
                    <ul>
                        <li><strong>Kelas:</strong> <?= htmlspecialchars($selected_kelas_name) ?></li>
                        <li><strong>Mata Pelajaran:</strong> <?= htmlspecialchars($selected_mapel_name) ?></li>
                        <li><strong>Tahun:</strong> <?= $filter_tahun ?></li>
                    </ul>
                </div>
                <div class="col-md-6">
                    <h6>Petunjuk:</h6>
                    <ol>
                        <li>Siapkan file Excel dengan format: No | NIS | Nama | Nilai US</li>
                        <li>NIS siswa harus sesuai dengan database</li>
                        <li>Nilai harus berupa angka 0-100</li>
                        <li>Jika NIS tidak ditemukan, data akan dilewati</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
            </div> <!-- end of group-card -->

            <!-- Footer -->
            <footer class="text-center mt-3 py-3">
                <i class="fas fa-school me-2"></i>
                E-Poin - Sistem Informasi Akademik &copy; <?php echo date('Y'); ?>
            </footer>
        </div> <!-- end of flex-grow-1 -->
    </div> <!-- end of container-fb -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
    function toggleSidebar() {
        document.getElementById('sidebar').classList.toggle('active');
        document.getElementById('sidebarOverlay').classList.toggle('active');
    }
    
    function closeSidebar() {
        document.getElementById('sidebar').classList.remove('active');
        document.getElementById('sidebarOverlay').classList.remove('active');
    }
</script>
<script src="../assets/js/guru-sidebar.js?v=<?= filemtime(__DIR__ . '/../assets/js/guru-sidebar.js') ?>"></script>
</body>
</html>