<?php
session_start();
include '../config/koneksi.php';

require_once '../vendor/autoload.php';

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

// Ambil daftar tahun pelajaran dari tb_tahun_ajaran dan tentukan tahun ajaran aktif sebagai default
$tahun_pelajaran_options = [];
$active_tahun = '';
$tahun_res = @$conn->query("SELECT tahun_ajaran, is_active FROM tb_tahun_ajaran ORDER BY tahun_ajaran DESC");
if ($tahun_res) {
    while ($tr = $tahun_res->fetch_assoc()) {
        $tahun_pelajaran_options[] = $tr['tahun_ajaran'];
        if ((int)$tr['is_active'] === 1 && $active_tahun === '') {
            $active_tahun = $tr['tahun_ajaran'];
        }
    }
}
if (empty($tahun_pelajaran_options)) {
    $tahun_awal_default = intval(date('Y')) - (intval(date('n')) < 7 ? 1 : 0);
    $tahun_pelajaran_options = [$tahun_awal_default . '/' . ($tahun_awal_default + 1)];
}
$default_tahun = $active_tahun !== '' ? $active_tahun : $tahun_pelajaran_options[0];

// Define filter variables first (fix undefined variable)
$filter_kelas = isset($_GET['filter_kelas']) ? intval($_GET['filter_kelas']) : 0;
$filter_mapel = isset($_GET['filter_mapel']) ? intval($_GET['filter_mapel']) : 0;
$filter_semester = isset($_GET['filter_semester']) ? intval($_GET['filter_semester']) : 1;
$filter_tahun = isset($_GET['filter_tahun']) && trim($_GET['filter_tahun']) !== '' ? trim($_GET['filter_tahun']) : $default_tahun;

// Load dynamic item names from mapel_items table
$dynamic_items = ['Teknik Pelaksanaan', 'Keselamatan Kerja', 'Efisiensi Waktu', 'Kreativitas Solusi', 'Kualitas Hasil']; // Default
if ($filter_mapel > 0) {
    $stmt_items = $conn->prepare("SELECT items_json FROM mapel_items WHERE id_mapel = ?");
    $stmt_items->bind_param("i", $filter_mapel);
    $stmt_items->execute();
    $result_items = $stmt_items->get_result();
    if ($result_items->num_rows > 0) {
        $row = $result_items->fetch_assoc();
        $dynamic_items = json_decode($row['items_json'], true) ?: $dynamic_items;
    }
}
$item_names = [];
$item_count = count($dynamic_items);
for ($i = 0; $i < min($item_count, 10); $i++) {
    $item_names["item" . ($i+1)] = $dynamic_items[$i];
}

// Handle regular save
$message = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['simpan_nilai'])) {
    $id_mapel = intval($_POST['id_mapel']);
    $semester = intval($_POST['semester']);
    $tahun_pelajaran = $_POST['tahun_pelajaran'];
    
    $saved_count = 0;
    
    // Loop through all POST data to find nilai_ patterns
    foreach ($_POST as $key => $value) {
        if (strpos($key, 'nilai_') === 0) {
            $id_siswa = intval(substr($key, 6));
            $nilai = $value !== '' ? floatval($value) : null;
            
            // Check if record exists
            $check = $conn->prepare("SELECT id_ujian FROM tb_ujian_praktek WHERE id_siswa = ? AND id_mapel = ? AND semester = ? AND tahun_pelajaran = ?");
            $check->bind_param("iiis", $id_siswa, $id_mapel, $semester, $tahun_pelajaran);
            $check->execute();
            $resultCheck = $check->get_result();

            if ($resultCheck->num_rows > 0) {
                if ($nilai === null) {
                    // Delete if nilai is empty
                    $delete = $conn->prepare("DELETE FROM tb_ujian_praktek WHERE id_siswa = ? AND id_mapel = ? AND semester = ? AND tahun_pelajaran = ?");
                    $delete->bind_param("iiis", $id_siswa, $id_mapel, $semester, $tahun_pelajaran);
                    $delete->execute();
                } else {
                    // Update specific item
                    $item_idx = substr($key, strlen('nilai_'));
                    $update_key = "item" . $item_idx . "_score";
                    $update = $conn->prepare("UPDATE tb_ujian_praktek SET `$update_key` = ? WHERE id_siswa = ? AND id_mapel = ? AND semester = ? AND tahun_pelajaran = ?");
                    $update->bind_param("diis", $nilai, $id_siswa, $id_mapel, $semester, $tahun_pelajaran);
                    if ($update->execute()) $saved_count++;
                }
            } else {
                if ($nilai !== null) {
                    // Insert new record
                    $insert = $conn->prepare("INSERT INTO tb_ujian_praktek (id_siswa, id_mapel, semester, tahun_pelajaran, input_by) VALUES (?, ?, ?, ?, ?)");
                    $insert->bind_param("iiisi", $id_siswa, $id_mapel, $semester, $tahun_pelajaran, $id_guru);
                    if ($insert->execute()) {
                        $item_idx = substr($key, strlen('nilai_'));
                        $update_key = "item" . $item_idx . "_score";
                        $update = $conn->prepare("UPDATE tb_ujian_praktek SET `$update_key` = ? WHERE id_siswa = ? AND id_mapel = ? AND semester = ? AND tahun_pelajaran = ?");
                        $update->bind_param("diis", $nilai, $id_siswa, $id_mapel, $semester, $tahun_pelajaran);
                        $update->execute();
                        $saved_count++;
                    }
                }
            }
        } elseif (strpos($key, 'catatan_') === 0) {
            $id_siswa = intval(substr($key, 8));
            $catatan = trim($value);
            
            $update = $conn->prepare("UPDATE tb_ujian_praktek SET catatan = ? WHERE id_siswa = ? AND id_mapel = ? AND semester = ? AND tahun_pelajaran = ?");
            $update->bind_param("siiis", $catatan, $id_siswa, $id_mapel, $semester, $tahun_pelajaran);
            $update->execute();
        }
    }
    
    if ($saved_count > 0) {
        $message = "$saved_count item nilai berhasil disimpan!";
    }
}

// Handle Excel Import
$import_errors = [];
$import_preview = null;

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['preview_import']) && $filter_kelas > 0 && $filter_mapel > 0) {
    if (isset($_FILES['excel_file']) && $_FILES['excel_file']['error'] == 0) {
        require_once '../vendor/autoload.php';
        $file_tmp = $_FILES['excel_file']['tmp_name'];
        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file_tmp);
        $sheet = $spreadsheet->getActiveSheet();
        $headers = $sheet->rangeToArray('1:1')[0];
        
        // Map headers to items
        $item_header_positions = [];
        $nis_pos = false;
        $catatan_pos = false;
        for ($col = 0; $col < count($headers); $col++) {
            $header = trim($headers[$col]);
            if (strtolower($header) == 'nis') {
                $nis_pos = $col;
            } elseif (in_array($header, array_values($item_names))) {
                $index = array_search($header, array_values($item_names)) + 1;
                $item_header_positions[$index] = $col;
            } elseif (strtolower($header) == 'catatan') {
                $catatan_pos = $col;
            }
        }
        
        if (!$nis_pos) {
            $import_errors[] = 'Header NIS tidak ditemukan';
        }
        if (count($item_header_positions) != $item_count) {
            $import_errors[] = 'Header item tidak lengkap: ' . implode(', ', array_values($item_names));
        }
        
        if (empty($import_errors)) {
            $preview_data = [];
            $nis_to_id = [];
            foreach ($siswa_list as $s) {
                $nis_to_id[$s['nis']] = $s['id_siswa'];
            }
            
            for ($row = 2; $row <= $sheet->getHighestRow() && count($preview_data) < 100; $row++) {
                $nis = trim($sheet->getCellByColumnAndRow($nis_pos + 1, $row)->getValue());
                if (!$nis || !isset($nis_to_id[$nis])) continue;
                
                $data = ['id_siswa' => $nis_to_id[$nis], 'nis' => $nis];
                foreach ($item_header_positions as $item_idx => $col) {
                    $value = $sheet->getCellByColumnAndRow($col + 1, $row)->getValue();
                    $data["item$item_idx"] = is_numeric($value) ? floatval($value) : null;
                }
                if ($catatan_pos !== false) {
                    $data['catatan'] = trim($sheet->getCellByColumnAndRow($catatan_pos + 1, $row)->getValue() ?? '');
                }
                $preview_data[] = $data;
            }
            $import_preview = $preview_data;
        }
    }
}



// Get filter values (re-defined after POST handling)
$filter_tingkat = isset($_GET['filter_tingkat']) ? $_GET['filter_tingkat'] : 'x';
$filter_kelas = isset($_GET['filter_kelas']) ? intval($_GET['filter_kelas']) : 0;
$filter_mapel = isset($_GET['filter_mapel']) ? intval($_GET['filter_mapel']) : 0;
$filter_semester = isset($_GET['filter_semester']) ? intval($_GET['filter_semester']) : 1;
$filter_tahun = isset($_GET['filter_tahun']) && trim($_GET['filter_tahun']) !== '' ? trim($_GET['filter_tahun']) : $default_tahun;

// Available options
$tingkat_options = ['x', 'xi', 'xii'];

// Get only the subjects assigned to this teacher in Edit Guru
$mapel_array = [];
$mapel_stmt = $conn->prepare("SELECT m.* FROM guru_mapel gm JOIN mapel m ON gm.id_mapel = m.id_mapel WHERE gm.id_guru = ? ORDER BY m.nama_mapel");
$mapel_stmt->bind_param("i", $id_guru);
$mapel_stmt->execute();
$mapel_result = $mapel_stmt->get_result();
while ($row = $mapel_result->fetch_assoc()) {
    $mapel_array[] = $row;
}
$mapel_stmt->close();

if (empty($mapel_array) && !empty($guru['mapel'])) {
    $mapel_stmt = $conn->prepare("SELECT * FROM mapel WHERE nama_mapel = ? ORDER BY nama_mapel");
    $mapel_stmt->bind_param("s", $guru['mapel']);
    $mapel_stmt->execute();
    $mapel_result = $mapel_stmt->get_result();
    while ($row = $mapel_result->fetch_assoc()) {
        $mapel_array[] = $row;
    }
    $mapel_stmt->close();
}

// Auto-select first mapel
if ($filter_mapel == 0 && count($mapel_array) > 0) {
    $filter_mapel = $mapel_array[0]['id_mapel'];
}

// Get siswa list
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

// Get existing data
$data_by_siswa = [];
if ($filter_mapel > 0 && $filter_kelas > 0) {
    $semester_safe = intval($filter_semester);
    $tahun_safe = $conn->real_escape_string($filter_tahun);
    $mapel_safe = intval($filter_mapel);
    
    $score_fields = [];
    for ($i = 1; $i <= $item_count; $i++) {
        $score_fields[] = "item{$i}_score";
    }
    $score_fields_str = implode(', ', $score_fields);
    $nilai_query = $conn->query("
        SELECT id_siswa, $score_fields_str, catatan, total_nilai
        FROM tb_ujian_praktek 
        WHERE id_mapel = $mapel_safe AND semester = $semester_safe AND tahun_pelajaran = '$tahun_safe'
    ");
    
    if ($nilai_query) {
        while ($row = $nilai_query->fetch_assoc()) {
            $data_by_siswa[$row['id_siswa']] = $row;
        }
    }
}

// Get mapel name
$mapel_name = '';
foreach ($mapel_array as $m) {
    if ($m['id_mapel'] == $filter_mapel) {
        $mapel_name = $m['nama_mapel'];
        break;
    }
}

// FIXED Download template Excel handler v2 - anti-corrupt
if (isset($_GET['download_template']) && $_GET['download_template'] == '1' && $filter_kelas > 0 && $filter_mapel > 0) {
    while (ob_get_level()) ob_end_clean();
    
    // Ensure siswa_list loaded
    if (empty($siswa_list)) {
        $siswa_result = $conn->query("
            SELECT s.*, k.nama_kelas 
            FROM tb_siswa s 
            LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas 
            WHERE s.id_kelas = " . intval($filter_kelas) . "
            ORDER BY s.nama_siswa LIMIT 1
        ");
        if ($siswa_result) $siswa_list[] = $siswa_result->fetch_assoc();
    }
    
    // Load dynamic items safe
    $dynamic_items = ['Teknik Pelaksanaan', 'Keselamatan Kerja', 'Efisiensi Waktu', 'Kreativitas Solusi', 'Kualitas Hasil'];
    $items_result = $conn->query("SELECT items_json FROM mapel_items WHERE id_mapel = " . intval($filter_mapel));
    if ($items_result && $row = $items_result->fetch_assoc()) {
        $dynamic_items = json_decode($row['items_json'], true) ?: $dynamic_items;
    }
    $item_names = [];
    $item_count = min(count($dynamic_items), 10);
    for ($i = 0; $i < $item_count; $i++) {
        $item_names["item" . ($i+1)] = $dynamic_items[$i];
    }
    
    // Names safe
    $stmt_kelas = $conn->prepare("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = ?");
    $stmt_kelas->bind_param("i", $filter_kelas);
    $stmt_kelas->execute();
    $kelas_name = $stmt_kelas->get_result()->fetch_assoc()['nama_kelas'] ?? 'kelas';
    
    $stmt_mapel = $conn->prepare("SELECT nama_mapel FROM mapel WHERE id_mapel = ?");
    $stmt_mapel->bind_param("i", $filter_mapel);
    $stmt_mapel->execute();
    $mapel_name_dl = $stmt_mapel->get_result()->fetch_assoc()['nama_mapel'] ?? 'mapel';
    $safe_filename = preg_replace('/[^a-z0-9_-]/i', '_', $mapel_name_dl . '_' . $kelas_name . '_s' . $filter_semester . '_' . str_replace('/', '_', $filter_tahun));
    
    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Template Ujian Praktek');
    
    // Headers Row 1
    $sheet->setCellValue('A1', 'NIS');
    $col_num = 2;
    $header_items = array_values($item_names);
    foreach ($header_items as $item_name) {
        $sheet->setCellValueByColumnAndRow($col_num, 1, $item_name);
        $col_num++;
    }
    $catatan_col = $col_num;
    $sheet->setCellValueByColumnAndRow($catatan_col, 1, 'Catatan');
    
    // Title Row 2 merged A2 to catatan_col2
    $merge_range = 'A2:' . \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($catatan_col) . '2';
    $sheet->mergeCells($merge_range);
    $sheet->setCellValue('A2', "TEMPLATE UJIAN PRAKTEK\n" . $mapel_name_dl . " - " . $kelas_name . "\nSemester " . $filter_semester . " " . $filter_tahun);
    $sheet->getStyle('A2')->getFont()->setSize(14)->setBold(true);
    $sheet->getStyle('A2')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER)
        ->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER)->setWrapText(true);
    
    // Header row 1 styling
    $header_range = 'A1:' . \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($catatan_col) . '1';
    $sheet->getStyle($header_range)->getFont()->setBold(true);
    $sheet->getStyle($header_range)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
    $sheet->getStyle($header_range)->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
        ->getStartColor()->setARGB('FF4472C4');
    
    // Instructions A3-A6
    $sheet->setCellValue('A3', 'PETUNJUK ISI:');
    $sheet->getStyle('A3')->getFont()->setBold(true);
    $sheet->setCellValue('A4', '• NIS tepat sama dengan siswa kelas ini (lihat tabel bawah)');
    $sheet->setCellValue('A5', '• Nilai per item: 0-20 atau kosong untuk HAPUS data lama');
    $sheet->setCellValue('A6', '• Simpan .xlsx lalu upload via tombol Import');
    
    // Sample row starting Row 8
    $sample_row = 8;
    $sample_nis = !empty($siswa_list) ? $siswa_list[0]['nis'] : 'NIS001';
    $sheet->setCellValue('A' . $sample_row, $sample_nis);
    $sheet->setCellValue('B' . $sample_row, 16.5);
    if ($item_count > 1) $sheet->setCellValue('C' . $sample_row, 18.0);
    $sheet->setCellValueByColumnAndRow($catatan_col, $sample_row, 'Contoh catatan: Siswa sangat kreatif');
    
    // Style sample row
    $sample_range = 'A' . $sample_row . ':' . \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($catatan_col) . $sample_row;
    $sheet->getStyle($sample_range)->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
        ->getStartColor()->setARGB('FFE8F6E8');
    
    // Data validation for item scores (B10:L1000) 0-20
    $item_last_col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($catatan_col - 1);
    $validation_range = 'B10:' . $item_last_col . '1000';
    $validation = $sheet->getDataValidation($validation_range);
    $validation->setType(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::TYPE_DECIMAL);
    $validation->setOperator(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::OPERATOR_BETWEEN);
    $validation->setFormula1('0');
    $validation->setFormula2('20');
    $validation->setAllowBlank(true);
    $validation->setShowDropDown(true);
    
    // Freeze panes
    $sheet->freezePane('A3');
    
    // Auto-size all columns A to catatan_col
    $last_col_letter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($catatan_col);
    foreach (range('A', $last_col_letter) as $col_letter) {
        $sheet->getColumnDimension($col_letter)->setAutoSize(true);
    }
    
    // Full headers
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="template_ujian_praktek_' . $safe_filename . '.xlsx"');
    header('Cache-Control: max-age=0');
    header('Pragma: public');
    header('Expires: 0');
    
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
    <title>Ujian Praktek - E-Poin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style-guru.css?v=<?= filemtime(__DIR__ . '/../assets/css/style-guru.css') ?>" rel="stylesheet">
    <style>
        .nilai-input { width: 70px; text-align: center; }
        .student-row:hover { background-color: #f8f9fa; }
        .item-header { background-color: #e9ecef; font-weight: bold; }
        .total-col { background-color: #d4edda; font-weight: bold; }
    </style>
</head>
<body>
    <nav class="navbar-fb d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center">
            <button class="mobile-menu-btn me-2" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <div class="welcome-text">
                <i class="fas fa-flask me-2"></i>
                Input Ujian Praktek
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
                    <h2 class="mb-0"><i class="fas fa-flask"></i> Input Ujian Praktek (<?= $item_count ?> Item Uji)</h2>
                    <div>
                        <a href="manage_items_ujian.php?mapel=<?= $filter_mapel ?>" class="btn btn-info btn-sm me-2"><i class="fas fa-cogs"></i> Kelola Item</a>
                        <a href="index.php" class="btn btn-secondary btn-sm">
                            <i class="fas fa-arrow-left"></i> Kembali
                        </a>
                    </div>
                </div>

    <?php if ($message): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <?= htmlspecialchars($message) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <?php if (!empty($import_errors)): ?>
    <div class="alert alert-danger">
        <ul>
            <?php foreach ($import_errors as $err): ?>
            <li><?= htmlspecialchars($err) ?></li>
            <?php endforeach; ?>
        </ul>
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
                <div class="col-md-1">
                    <label class="form-label">Tingkat</label>
                    <select name="filter_tingkat" class="form-select form-select-sm" onchange="this.form.submit()">
                        <?php foreach ($tingkat_options as $tingkat): ?>
                        <option value="<?= $tingkat ?>" <?= $filter_tingkat == $tingkat ? 'selected' : '' ?>>
                            <?= strtoupper($tingkat) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-1">
                    <label class="form-label">Kelas</label>
                    <select name="filter_kelas" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="0">-- Pilih Kelas --</option>
                        <?php 
                        $kelas_query = "SELECT * FROM tb_kelas WHERE nama_kelas LIKE '$filter_tingkat%' ORDER BY nama_kelas";
                        $kelas_result_filter = $conn->query($kelas_query);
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
                <div class="col-md-1">
                    <label class="form-label">Semester</label>
                    <select name="filter_semester" class="form-select form-select-sm" onchange="this.form.submit()">
                        <?php for ($i = 1; $i <= 6; $i++): ?>
                        <option value="<?= $i ?>" <?= $filter_semester == $i ? 'selected' : '' ?>>
                            Semester <?= $i ?>
                        </option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="col-md-1 d-flex align-items-end">
                    <?php if ($filter_kelas > 0 && $filter_mapel > 0): ?>
                    <a href="download_template.php?<?= http_build_query($_GET) ?>" class="btn btn-success btn-sm" target="_blank">
                        <i class="fas fa-file-excel"></i> <strong>Download Template Excel</strong>
                    </a>
                    <?php endif; ?>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Mapel Terpilih</label>
                    <input type="text" class="form-control" value="<?= htmlspecialchars($mapel_name) ?>" readonly>
                </div>
            </form>
        </div>
    </div>

    <?php if ($filter_kelas > 0 && $filter_mapel > 0): ?>
    <div class="alert alert-info">
        <strong>Konfigurasi:</strong> <?= htmlspecialchars($siswa_list[0]['nama_kelas'] ?? '-') ?> | <?= strtoupper($filter_tingkat) ?> | <?= htmlspecialchars($mapel_name) ?> | Semester <?= $filter_semester ?> | <?= $filter_tahun ?> | <?= count($siswa_list) ?> siswa
    </div>

    <?php if ($import_preview): ?>
    <div class="card mb-4">
        <div class="card-header bg-primary text-white d-flex justify-content-between">
            <h6><i class="fas fa-table"></i> Preview Data Excel (<?= count($import_preview) ?> baris)</h6>
            <div>
                <form method="POST" class="d-inline">
                    <input type="hidden" name="id_mapel" value="<?= $filter_mapel ?>">
                    <input type="hidden" name="semester" value="<?= $filter_semester ?>">
                    <input type="hidden" name="tahun_pelajaran" value="<?= $filter_tahun ?>">
                    <input type="hidden" name="simpan_nilai" value="1">
                    <?php foreach ($import_preview as $idx => $row): ?>
                    <input type="hidden" name="import_data[<?= $idx ?>][id_siswa]" value="<?= $row['id_siswa'] ?>">
                    <?php foreach (array_keys($item_names) as $item_key): ?>
                    <input type="hidden" name="import_data[<?= $idx ?>][<?= $item_key ?>]" value="<?= $row[$item_key] ?? '' ?>">
                    <?php endforeach; ?>
                    <?php endforeach; ?>
                    <button type="submit" class="btn btn-success btn-sm" onclick="return confirm('Simpan <?= count($import_preview) ?> data?')">
                        <i class="fas fa-save"></i> Simpan Semua
                    </button>
                </form>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-sm table-striped">
                <thead class="table-dark">
                    <tr>
                        <th>NIS</th>
                        <?php foreach ($item_names as $name): ?>
                        <th><?= htmlspecialchars($name) ?></th>
                        <?php endforeach; ?>
                        <th>Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($import_preview as $row): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($row['nis']) ?></strong></td>
                        <?php foreach (array_keys($item_names) as $item_key): ?>
                        <td class="text-center"><?= $row[$item_key] ?? '-' ?></td>
                        <?php endforeach; ?>
                        <td><?= htmlspecialchars($row['catatan'] ?? '') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- Excel Import Form -->
    <?php if ($filter_kelas > 0 && $filter_mapel > 0 && !$import_preview): ?>
    <div class="card mb-4">
        <div class="card-header bg-success text-white">
            <h6><i class="fas fa-file-excel"></i> 📥 Import Nilai dari Excel</h6>
        </div>
        <div class="card-body">
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="preview_import" value="1">
                <div class="row">
                    <div class="col-md-8">
                        <h6>Format Excel (wajib header persis):</h6>
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>NIS</th>
                                        <?php foreach ($item_names as $name): ?>
                                        <th><?= htmlspecialchars($name) ?></th>
                                        <?php endforeach; ?>
                                        <th>Catatan</th>
                                    </tr>
                                </thead>
                            </table>
                        </div>
                        <small class="text-muted">
                            • NIS harus sama dengan siswa kelas ini<br>
                            • Nilai kosong = hapus/hapus data lama<br>
                            • Max 100 baris per import
                        </small>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold">Upload .xlsx</label>
                        <input type="file" name="excel_file" class="form-control" accept=".xlsx" required>
                        <button type="submit" class="btn btn-primary mt-2 w-100">
                            <i class="fas fa-eye"></i> Preview & Import
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <!-- Main Data Table -->
    <?php
    $is_pjok_mapel = (bool)preg_match('/pjok|jasmani|olahraga/i', (string)($mapel_name ?? ''));
    $fisik_by_siswa = [];
    if ($is_pjok_mapel && !empty($siswa_list)) {
        $siswa_ids = array_map(function($s) { return (int)$s['id_siswa']; }, $siswa_list);
        $in_ids = implode(',', $siswa_ids);
        $res_fisik = @$conn->query("SELECT id_siswa, tinggi_badan, berat_badan, imt, kategori_imt FROM fisik_siswa WHERE id_siswa IN ($in_ids)");
        if ($res_fisik) {
            while ($rf = $res_fisik->fetch_assoc()) {
                $fisik_by_siswa[(int)$rf['id_siswa']] = $rf;
            }
        }
    }
    ?>
    <div class="card">
        <div class="card-body p-0">
            <form method="POST">
                <input type="hidden" name="simpan_nilai" value="1">
                <input type="hidden" name="id_mapel" value="<?= $filter_mapel ?>">
                <input type="hidden" name="semester" value="<?= $filter_semester ?>">
                <input type="hidden" name="tahun_pelajaran" value="<?= $filter_tahun ?>">
                
                <div class="table-responsive">
                    <table class="table table-bordered table-striped mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th style="width: 50px;">No</th>
                                <th style="width: 100px;">NIS</th>
                                <th>Nama Siswa</th>
                                <th style="width: 100px;">Kelas</th>
                                <?php foreach ($item_names as $item_key => $item_name): ?>
                                <th class="item-header text-center"><?= htmlspecialchars($item_name) ?></th>
                                <?php endforeach; ?>
                                <th class="total-col text-center">Rata-rata (/100)</th>
                                <th style="width: 150px;">Catatan</th>
                                <?php if ($is_pjok_mapel): ?>
                                <th style="width: 185px;" class="text-center">Status IMT</th>
                                <th style="width: 145px;" class="text-center">Aksi</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $no = 1; foreach ($siswa_list as $siswa): 
                                $data = $data_by_siswa[$siswa['id_siswa']] ?? [];
                                $fisik = $fisik_by_siswa[(int)$siswa['id_siswa']] ?? null;
                            ?>
                            <tr class="student-row">
                                <td class="text-center"><?= $no++ ?></td>
                                <td><?= htmlspecialchars($siswa['nis']) ?></td>
                                <td><?= htmlspecialchars($siswa['nama_siswa']) ?></td>
                                <td><?= htmlspecialchars($siswa['nama_kelas'] ?? '-') ?></td>
                                <?php foreach ($item_names as $item_key => $item_name): 
                                    $score_key = $item_key . '_score';
                                    $nilai = $data[$score_key] ?? '';
                                ?>
                                <td class="text-center">
                                    <input type="number" class="form-control form-control-sm nilai-input" 
                                        name="nilai_<?= substr($item_key, 4) ?>_<?= $siswa['id_siswa'] ?>"
                                        value="<?= htmlspecialchars($nilai) ?>" step="0.5" placeholder="-">
                                </td>
                                <?php endforeach; ?>
                                <td class="total-col text-center fw-bold" style="color: #155724;">
                                    <?= number_format(($data['total_nilai'] ?? 0), 1) ?>
                                </td>
                                <td>
                                    <input type="text" class="form-control form-control-sm" 
                                        name="catatan_<?= $siswa['id_siswa'] ?>"
                                        value="<?= htmlspecialchars($data['catatan'] ?? '') ?>" placeholder="Catatan...">
                                </td>
                                <?php if ($is_pjok_mapel): ?>
                                <td class="text-center align-middle">
                                    <?php if ($fisik && !empty($fisik['kategori_imt']) && $fisik['imt'] !== null):
                                        $kat = $fisik['kategori_imt'];
                                        $badgeCls = ($kat === 'Normal') ? 'bg-success' : (($kat === 'Obesitas') ? 'bg-danger' : 'bg-warning text-dark');
                                    ?>
                                        <span class="badge <?= $badgeCls ?> text-wrap" style="font-size:11px; line-height:1.3;">
                                            Status IMT: <?= htmlspecialchars($kat) ?> (<?= number_format((float)$fisik['imt'], 2) ?>)
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted small">Belum diisi</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center align-middle">
                                    <a href="cetak_surat_uprak_pjok.php?id_siswa=<?= (int)$siswa['id_siswa'] ?>&id_mapel=<?= (int)$filter_mapel ?>&semester=<?= (int)$filter_semester ?>&tahun_pelajaran=<?= urlencode($filter_tahun) ?>"
                                       target="_blank"
                                       class="btn btn-outline-primary btn-sm text-nowrap"
                                       title="Cetak Surat Keterangan Hasil Ujian Praktek PJOK">
                                        <i class="fas fa-print me-1"></i>Cetak Surat
                                    </a>
                                </td>
                                <?php endif; ?>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($siswa_list)): ?>
                            <tr>
                                <td colspan="<?= 4 + count($item_names) + 2 + ($is_pjok_mapel ? 2 : 0) ?>" class="text-center py-4 text-muted">
                                    Pilih kelas terlebih dahulu
                                </td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                
                <?php if (!empty($siswa_list)): ?>
                <div class="card-footer bg-light text-end">
                    <small class="text-muted d-block mb-2">
                        Petunjuk: Isi nilai per item (0-20). Tombol simpan update semua perubahan.
                    </small>
                    <button type="submit" class="btn btn-success btn-lg">
                        <i class="fas fa-save"></i> Simpan Semua Nilai (<?= count($siswa_list) ?> siswa)
                    </button>
                </div>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <?php elseif ($filter_kelas > 0): ?>
    <div class="alert alert-warning text-center">
        <i class="fas fa-exclamation-triangle"></i> Pilih Mata Pelajaran terlebih dahulu
    </div>
    <?php else: ?>
    <div class="alert alert-warning text-center">
        <i class="fas fa-exclamation-triangle"></i> Pilih Kelas dan Mata Pelajaran terlebih dahulu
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

// Auto-calculate row totals
document.addEventListener('input', function(e) {
    if (e.target.classList.contains('nilai-input')) {
        const row = e.target.closest('tr');
        const inputs = row.querySelectorAll('.nilai-input');
        let total = 0, count = 0;
        inputs.forEach(inp => {
            const val = parseFloat(inp.value) || 0;
            total += val;
            if (val > 0) count++;
        });
        const avg = count > 0 ? total / count : 0;
        const totalCell = row.querySelector('.total-col');
        if (totalCell) totalCell.textContent = avg.toFixed(1);
    }
});
</script>
<script src="../assets/js/guru-sidebar.js?v=<?= filemtime(__DIR__ . '/../assets/js/guru-sidebar.js') ?>"></script>
</body>
</html>