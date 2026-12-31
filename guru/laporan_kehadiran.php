<?php
session_start();
include '../config/koneksi.php';

// Include app config if it exists
if (file_exists('../config/app_config.php')) { include '../config/app_config.php'; }
$currentPage = basename($_SERVER['SCRIPT_NAME']);

if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['guru', 'walas'])) {
    header('Location: ../login.php');
    exit;
}

// Ambil daftar kelas yang diampu guru dari guru_mapel_kelas
$id_guru_login = isset($_SESSION['id_guru']) ? (int)$_SESSION['id_guru'] : 0;
$kelas_diampu_list = [];
$allowed_kelas_ids = [];
if ($id_guru_login > 0) {
    $stmt_kd = $conn->prepare("
        SELECT DISTINCT k.id_kelas, k.nama_kelas
        FROM guru_mapel_kelas gm
        JOIN tb_kelas k ON gm.id_kelas = k.id_kelas
        WHERE gm.id_guru = ?
        ORDER BY k.nama_kelas ASC
    ");
    if ($stmt_kd) {
        $stmt_kd->bind_param("i", $id_guru_login);
        if ($stmt_kd->execute()) {
            $res_kd = $stmt_kd->get_result();
            while ($rk = $res_kd->fetch_assoc()) {
                $kelas_diampu_list[] = $rk;
                $allowed_kelas_ids[(int)$rk['id_kelas']] = true;
            }
        }
        $stmt_kd->close();
    }
}
$allowed_kelas_in_sql = !empty($allowed_kelas_ids)
    ? ' AND s.id_kelas IN (' . implode(',', array_map('intval', array_keys($allowed_kelas_ids))) . ')'
    : ' AND 1=0';

// Handle Excel Export FIRST (before HTML)
if (isset($_POST['export_excel'])) {
    require_once '../vendor/autoload.php';
    
    // Reuse exact filter logic from GET (POST form preserves them)
    $kelas_filter = $_POST['kelas'] ?? $_GET['kelas'] ?? '';
    if ($kelas_filter !== '' && !isset($allowed_kelas_ids[(int)$kelas_filter])) {
        $kelas_filter = '';
    }
    $tanggal_start = $_POST['start'] ?? $_GET['start'] ?? date('Y-m-d', strtotime('-7 days'));
    $tanggal_end = $_POST['end'] ?? $_GET['end'] ?? date('Y-m-d');
    
    $kelas_nama = '';
    if ($kelas_filter) {
        $stmt_kelas = $conn->prepare("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = ?");
        $stmt_kelas->bind_param("i", $kelas_filter);
        $stmt_kelas->execute();
        $kelas_result = $stmt_kelas->get_result();
        if ($kelas_row = $kelas_result->fetch_assoc()) {
            $kelas_nama = strtolower(str_replace(' ', '_', $kelas_row['nama_kelas']));
        }
        $stmt_kelas->close();
    }
    
    // Base params for WHERE: kelas + dates
    $base_where_params = $kelas_filter ? [$kelas_filter, $tanggal_start, $tanggal_end] : [$tanggal_start, $tanggal_end];
    $where = "WHERE 1=1";
    if ($kelas_filter) {
        $where .= " AND s.id_kelas = ?";
    } else {
        $where .= $allowed_kelas_in_sql;
    }
    $where .= " AND a.tanggal BETWEEN ? AND ?";
    
    // Export: perbaiki urutan parameter
    if ($kelas_filter) {
        $export_params = [$tanggal_start, $tanggal_end, $kelas_filter, $tanggal_start, $tanggal_end];
        $export_types = 'ssiss';  // poin_start, poin_end, id_kelas, absensi_start, absensi_end
    } else {
        $export_params = [$tanggal_start, $tanggal_end, $tanggal_start, $tanggal_end];
        $export_types = 'ssss';
    }
    
    // Full summary query
    $sql_export = "SELECT 
        s.id_siswa, s.nama_siswa, s.nis, k.nama_kelas, 
        COUNT(*) as total_hari,
        SUM(CASE WHEN LOWER(TRIM(a.status)) = 'hadir' THEN 1 ELSE 0 END) as hadir_count,
        SUM(CASE WHEN LOWER(TRIM(a.status)) = 'izin' THEN 1 ELSE 0 END) as izin_count,
        SUM(CASE WHEN LOWER(TRIM(a.status)) = 'sakit' THEN 1 ELSE 0 END) as sakit_count,
        SUM(CASE WHEN LOWER(TRIM(a.status)) = 'alfa' THEN 1 ELSE 0 END) as alfa_count,
        COALESCE(sp.total_poin, 0) as total_poin,
        ROUND((SUM(CASE WHEN LOWER(TRIM(a.status)) = 'hadir' THEN 1 ELSE 0 END) / COUNT(*)) * 100, 1) as hadir_pct
    FROM absensi a
    JOIN tb_siswa s ON a.id_siswa = s.id_siswa
    JOIN tb_kelas k ON s.id_kelas = k.id_kelas
    LEFT JOIN (
        SELECT id_siswa, SUM(poin) AS total_poin
        FROM poin
        WHERE tanggal BETWEEN ? AND ?
        GROUP BY id_siswa
    ) sp ON sp.id_siswa = s.id_siswa
    $where
    GROUP BY s.id_siswa, s.nama_siswa, s.nis, k.nama_kelas, sp.total_poin
    ORDER BY hadir_pct DESC, s.nama_siswa";
    
    $stmt_export = $conn->prepare($sql_export);
if (!$stmt_export->bind_param($export_types, ...$export_params)) {
    error_log("Export bind_param failed. Types: $export_types, Params count: " . count($export_params) . ", Error: " . $stmt_export->error);
    die('Export bind param error');
}

    $stmt_export->execute();
    $export_result = $stmt_export->get_result();
    
    // Create spreadsheet
    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Laporan Kehadiran');
    
    // Headers
    $headers = ['No', 'Siswa', 'NIS', 'Kelas', 'Hadir', 'Izin', 'Sakit', 'Alfa', 'Poin', 'Total (%Hadir)'];
    $sheet->fromArray($headers, NULL, 'A1');
    
    // Style headers
    $headerRange = 'A1:J1';
    $headerStyle = [
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
    'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '4472C4']],
    'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
    'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN]]
    ];
    $sheet->getStyle($headerRange)->applyFromArray($headerStyle);
    

    // Data rows
    $rowNum = 2;
    $hadir_total = 0; $izin_total = 0; $sakit_total = 0; $alfa_total = 0; $total_hari_all = 0; $total_records_export = 0;
    while ($row = $export_result->fetch_assoc()) {
        $sheet->fromArray([
            $rowNum - 1,
            $row['nama_siswa'],
            $row['nis'],
            $row['nama_kelas'],
            $row['hadir_count'],
            $row['izin_count'],
            $row['sakit_count'],
            $row['alfa_count'],
            $row['total_poin'],
            $row['total_hari'] . ' (' . $row['hadir_pct'] . '%)'
        ], NULL, 'A' . $rowNum);
        
        // Color counts
        $dataStyle = [
            'font' => ['bold' => true],
            'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN]]
        ];
        $sheet->getStyle('E' . $rowNum . ':H' . $rowNum)->applyFromArray($dataStyle);
        
        $hadir_total += $row['hadir_count'];
        $izin_total += $row['izin_count'];
        $sakit_total += $row['sakit_count'];
        $alfa_total += $row['alfa_count'];
        $total_hari_all += $row['total_hari'];
        $total_records_export++;
        $rowNum++;
    }
    
    // Totals row
    $totalsRow = $rowNum;
    $sheet->fromArray([
        '',
        'TOTAL',
        '',
        '',
        $hadir_total,
        $izin_total,
        $sakit_total,
        $alfa_total,
        '',
        $total_hari_all . ' (' . ($total_hari_all > 0 ? round(($hadir_total / $total_hari_all) * 100, 1) : 0) . '%)'
    ], NULL, 'A' . $totalsRow);
    $totalsStyle = [
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
        'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FF0000']],
        'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THICK]]
    ];
    $sheet->getStyle('A' . $totalsRow . ':J' . $totalsRow)->applyFromArray($totalsStyle);
    
    // Filter info
    $sheet->setCellValue('A' . ($totalsRow + 2), 'Filter:');
    $sheet->setCellValue('B' . ($totalsRow + 2), "Kelas: " . ($kelas_nama ?: 'Semua'));
    $sheet->setCellValue('B' . ($totalsRow + 3), "Periode: $tanggal_start s/d $tanggal_end");
    $sheet->setCellValue('B' . ($totalsRow + 4), "Total Siswa: $total_records_export");
    $filterStyle = [
        'font' => ['italic' => true]
    ];
    $sheet->getStyle('A' . ($totalsRow + 2) . ':B' . ($totalsRow + 4))->applyFromArray($filterStyle);
    
    // Auto-size columns
    foreach(range('A','J') as $col) {
        $sheet->getColumnDimension($col)->setAutoSize(true);
    }
    
    // Output
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    $kelas_str = $kelas_nama ? 'kelas_' . $kelas_nama . '_' : '';
    $start_formatted = date('d:m:Y', strtotime($tanggal_start));
    $end_formatted = date('d:m:Y', strtotime($tanggal_end));
    header('Content-Disposition: attachment;filename="laporan_kehadiran_' . $kelas_str . $start_formatted . '-' . $end_formatted . '.xlsx"');
    header('Cache-Control: max-age=0');
    
    $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

$kk = $_GET;

$kelas_filter = $_GET['kelas'] ?? '';
if ($kelas_filter !== '' && !isset($allowed_kelas_ids[(int)$kelas_filter])) {
    $kelas_filter = '';
}
$tanggal_start = $_GET['start'] ?? date('Y-m-d', strtotime('-7 days'));
$tanggal_end = $_GET['end'] ?? date('Y-m-d');
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 50;
$offset = ($page - 1) * $limit;

// Define shared base_where_params and $where for GET requests (reuse export logic)
$base_where_params = $kelas_filter ? [$kelas_filter, $tanggal_start, $tanggal_end] : [$tanggal_start, $tanggal_end];
$where = "WHERE 1=1";
if ($kelas_filter) {
    $where .= " AND s.id_kelas = ?";
} else {
    $where .= $allowed_kelas_in_sql;
}
$where .= " AND a.tanggal BETWEEN ? AND ?";
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Kehadiran - E-Poin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style-guru.css?v=<?= filemtime(__DIR__ . '/../assets/css/style-guru.css') ?>" rel="stylesheet">
    <style>
        /* Mobile Card View untuk Laporan Kehadiran */
        .lap-mobile-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 14px;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.05);
        }
        .lap-mc-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 10px;
            padding-bottom: 10px;
            border-bottom: 1px solid #f1f5f9;
        }
        .lap-mc-name {
            font-weight: 750;
            font-size: 0.95rem;
            color: #0f172a;
            line-height: 1.25;
        }
        .lap-mc-sub {
            font-size: 0.78rem;
            color: #64748b;
            margin-top: 2px;
        }
        .lap-mc-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 6px;
            margin: 10px 0;
        }
        .lap-mc-stat {
            background: #f8fafc;
            border: 1px solid #e6ecf5;
            border-radius: 10px;
            padding: 6px 4px;
            text-align: center;
        }
        .lap-mc-stat .lbl {
            display: block;
            font-size: 0.66rem;
            color: #64748b;
            font-weight: 600;
        }
        .lap-mc-stat .val {
            display: block;
            font-size: 1rem;
            font-weight: 800;
            line-height: 1.2;
            margin-top: 2px;
        }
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
                Laporan Kehadiran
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
                <h2 class="mb-4"><i class="fas fa-file-alt me-2"></i>Laporan Kehadiran Siswa</h2>
                
                <form method="GET" class="row g-3 mb-4" id="filterForm">
                    <div class="col-md-3">
                <label>Kelas</label>
                <select name="kelas" class="form-select" onchange="this.form.submit()">
                    <option value=""><?= empty($kelas_diampu_list) ? '-- Belum ada kelas diampu --' : 'Semua Kelas Diampu' ?></option>
                    <?php foreach ($kelas_diampu_list as $k):
                        $selected = ((int)$k['id_kelas'] === (int)$kelas_filter) ? 'selected' : '';
                    ?>
                    <option value="<?= (int)$k['id_kelas'] ?>" <?= $selected ?>><?= htmlspecialchars($k['nama_kelas']) ?></option>
                    <?php endforeach; ?>
                </select>
                    </div>
                    <div class="col-md-3">
                <label>Tanggal Mulai</label>
                <input type="date" name="start" class="form-control" value="<?= htmlspecialchars($tanggal_start) ?>" onchange="this.form.submit()">
                    </div>
                    <div class="col-md-3">
                <label>Tanggal Akhir</label>
                <input type="date" name="end" class="form-control" value="<?= htmlspecialchars($tanggal_end) ?>" onchange="this.form.submit()">
                    </div>
                    <div class="col-6 col-md-2 d-flex align-items-end">
                <button type="submit" class="btn btn-primary w-100"><i class="fas fa-search me-1"></i>Filter</button>
                    </div>
                    <div class="col-6 col-md-1 d-flex align-items-end">
                <button type="button" onclick="resetForm()" class="btn btn-outline-secondary w-100" title="Reset"><i class="fas fa-undo"></i> <span class="d-md-none ms-1">Reset</span></button>
                    </div>
                    <div class="col-12 col-md-2 d-flex align-items-end">
                <button type="submit" name="export_excel" value="1" formmethod="POST" class="btn btn-success w-100"><i class="fas fa-file-excel me-1"></i>Export Laporan</button>
                    </div>
                </form>

<script>
        function resetPagination() {
            const url = new URL(window.location);
            url.searchParams.delete('page');
            window.location = url.toString();
        }
        
        function resetForm() {
            document.querySelector('select[name="kelas"]').value = '';
            document.querySelector('input[name="start"]').value = '<?= date('Y-m-d', strtotime('-7 days')) ?>';
            document.querySelector('input[name="end"]').value = '<?= date('Y-m-d') ?>';
            resetPagination();
        }
        </script>

        <?php
        // Using shared $where and $base_where_params

// Count: use base_where_params (WHERE only)
$sql_count = "SELECT COUNT(*) as total FROM (
    SELECT s.id_siswa FROM absensi a
    JOIN tb_siswa s ON a.id_siswa = s.id_siswa
    JOIN tb_kelas k ON s.id_kelas = k.id_kelas
    $where
    GROUP BY s.id_siswa
) counts";
$stmt_count = $conn->prepare($sql_count);
if (!$stmt_count) {
    die('Count query prepare failed: ' . $conn->error);
}
$count_types = $kelas_filter ? 'iss' : 'ss';  // kelas=i, dates=s
$stmt_count->bind_param($count_types, ...$base_where_params);
$stmt_count->execute();
$total_records = $stmt_count->get_result()->fetch_assoc()['total'];
$total_pages = ceil($total_records / $limit);

$sql_summary_paginated = "SELECT 
                    s.id_siswa, s.nama_siswa, s.nis, k.nama_kelas, 
                    COUNT(*) as total_hari,
                    SUM(CASE WHEN LOWER(TRIM(a.status)) = 'hadir' THEN 1 ELSE 0 END) as hadir_count,
                    SUM(CASE WHEN LOWER(TRIM(a.status)) = 'izin' THEN 1 ELSE 0 END) as izin_count,
                    SUM(CASE WHEN LOWER(TRIM(a.status)) = 'sakit' THEN 1 ELSE 0 END) as sakit_count,
                    SUM(CASE WHEN LOWER(TRIM(a.status)) = 'alfa' THEN 1 ELSE 0 END) as alfa_count,
                    COALESCE(sp.total_poin, 0) as total_poin,
                    ROUND((SUM(CASE WHEN LOWER(TRIM(a.status)) = 'hadir' THEN 1 ELSE 0 END) / COUNT(*)) * 100, 1) as hadir_pct
                FROM absensi a
                JOIN tb_siswa s ON a.id_siswa = s.id_siswa
                JOIN tb_kelas k ON s.id_kelas = k.id_kelas
                LEFT JOIN (
                    SELECT id_siswa, SUM(poin) AS total_poin
                    FROM poin
                    WHERE tanggal BETWEEN ? AND ?
                    GROUP BY id_siswa
                ) sp ON sp.id_siswa = s.id_siswa
                $where
                GROUP BY s.id_siswa, s.nama_siswa, s.nis, k.nama_kelas, sp.total_poin
                ORDER BY hadir_pct DESC, s.nama_siswa
                LIMIT ? OFFSET ?";
$stmt_summary_paginated = $conn->prepare($sql_summary_paginated);
if (!$stmt_summary_paginated) {
    die('Paginated query prepare failed: ' . $conn->error);
}
// Perbaiki urutan parameter agar SESUAI dengan urutan ? di query:
// Query urutan ?: 
// 1. p.tanggal BETWEEN ? AND ? (2 parameter)
// 2. $where: jika ada kelas (s.id_kelas = ?), lalu a.tanggal BETWEEN ? AND ? (3 parameter jika ada kelas, 2 jika tidak)
// 3. LIMIT ?, OFFSET ? (2 parameter)
if ($kelas_filter) {
    // Urutan: p.start, p.end, kelas, a.start, a.end, limit, offset
    $paginated_params = [$tanggal_start, $tanggal_end, $kelas_filter, $tanggal_start, $tanggal_end, $limit, $offset];
    $paginated_types = 'ssissii';  // s(poin_start), s(poin_end), i(kelas), s(absensi_start), s(absensi_end), i(limit), i(offset)
} else {
    // Urutan: p.start, p.end, a.start, a.end, limit, offset
    $paginated_params = [$tanggal_start, $tanggal_end, $tanggal_start, $tanggal_end, $limit, $offset];
    $paginated_types = 'ssssii';  // s(poin_start), s(poin_end), s(absensi_start), s(absensi_end), i(limit), i(offset)
}
if (!$stmt_summary_paginated->bind_param($paginated_types, ...$paginated_params)) {
    error_log("Paginated bind_param failed. Types: $paginated_types, Params: " . count($paginated_params));
    die('Bind param error');
}

$stmt_summary_paginated->execute();
$result = $stmt_summary_paginated->get_result();

// Full summary for totals: same as count but with aggregates, use base_where_params (WHERE only)
$sql_summary_full = "SELECT 
    SUM(CASE WHEN LOWER(TRIM(a.status)) = 'hadir' THEN 1 ELSE 0 END) as hadir_total,
    SUM(CASE WHEN LOWER(TRIM(a.status)) = 'izin' THEN 1 ELSE 0 END) as izin_total,
    SUM(CASE WHEN LOWER(TRIM(a.status)) = 'sakit' THEN 1 ELSE 0 END) as sakit_total,
    SUM(CASE WHEN LOWER(TRIM(a.status)) = 'alfa' THEN 1 ELSE 0 END) as alfa_total,
    COUNT(*) as total_hari_all,
    COALESCE(SUM(sp.total_poin), 0) as total_poin_all
FROM absensi a
JOIN tb_siswa s ON a.id_siswa = s.id_siswa
JOIN tb_kelas k ON s.id_kelas = k.id_kelas
LEFT JOIN (
    SELECT id_siswa, SUM(poin) AS total_poin
    FROM poin
    WHERE tanggal BETWEEN ? AND ?
    GROUP BY id_siswa
) sp ON sp.id_siswa = s.id_siswa
$where";
$stmt_summary_full = $conn->prepare($sql_summary_full);
if (!$stmt_summary_full) {
    die('Full summary prepare failed: ' . $conn->error);
}
// Perbaiki urutan parameter untuk full summary juga
if ($kelas_filter) {
    $full_params = [$tanggal_start, $tanggal_end, $kelas_filter, $tanggal_start, $tanggal_end];
    $full_types = 'ssiss';  // poin_start, poin_end, id_kelas, absensi_start, absensi_end
} else {
    $full_params = [$tanggal_start, $tanggal_end, $tanggal_start, $tanggal_end];
    $full_types = 'ssss';
}
$stmt_summary_full = $conn->prepare($sql_summary_full);
if (!$stmt_summary_full) {
    die('Full summary prepare failed: ' . $conn->error);
}
// Perbaiki urutan parameter untuk full summary agar sesuai dengan urutan ? di query
if ($kelas_filter) {
    $full_params = [$tanggal_start, $tanggal_end, $kelas_filter, $tanggal_start, $tanggal_end];
    $full_types = 'ssiss';  // poin_start(s), poin_end(s), id_kelas(i), absensi_start(s), absensi_end(s)
} else {
    $full_params = [$tanggal_start, $tanggal_end, $tanggal_start, $tanggal_end];
    $full_types = 'ssss';   // poin_start(s), poin_end(s), absensi_start(s), absensi_end(s)
}
if (!$stmt_summary_full->bind_param($full_types, ...$full_params)) {
    error_log("Full summary bind_param failed. Types: $full_types, Params count: " . count($full_params) . ", Error: " . $stmt_summary_full->error);
    die('Full summary bind param error');
}
$stmt_summary_full->execute();
$result_full = $stmt_summary_full->get_result();
$row_full = [];
if ($result_full && $row_full_temp = $result_full->fetch_assoc()) {
    $row_full = $row_full_temp;
}
$hadir_total = $row_full['hadir_total'] ?? 0;
$izin_total = $row_full['izin_total'] ?? 0;
$sakit_total = $row_full['sakit_total'] ?? 0;
$alfa_total = $row_full['alfa_total'] ?? 0;
$total_hari_all = $row_full['total_hari_all'] ?? 0;
$total_poin_all = $row_full['total_poin_all'] ?? 0;
$stmt_summary_full->close();
?>

     
        <?php if ($total_pages > 1): ?>
        <nav aria-label="Attendance pagination">
            <ul class="pagination justify-content-center">
                <?php
                // First page
                if ($page > 1):
                ?>
                <li class="page-item">
                    <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => 1, 'kelas' => $kelas_filter, 'start' => $tanggal_start, 'end' => $tanggal_end])) ?>">First</a>
                </li>
                <?php endif; ?>

                <?php // Previous page 
                if ($page > 1):
                ?>
                <li class="page-item">
                    <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">Previous</a>
                </li>
                <?php endif; ?>

                <?php
                // Show 5 pages max, centered around current page
                $start = max(1, $page - 2);
                $end = min($total_pages, $page + 2);
                if ($start > 1) {
                    echo '<li class="page-item"><a class="page-link" href="?page=1">1</a></li>';
                    if ($start > 2) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                }
                for ($i = $start; $i <= $end; $i++):
                ?>
                <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                    <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>"><?= $i ?></a>
                </li>
                <?php endfor; 
                if ($end < $total_pages) {
                    if ($end < $total_pages - 1) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                    echo '<li class="page-item"><a class="page-link" href="?page=' . $total_pages . '">'. $total_pages .'</a></li>';
                }
                ?>

                <?php // Next page
                if ($page < $total_pages):
                ?>
                <li class="page-item">
                    <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>">Next</a>
                </li>
                <?php endif; ?>

                <?php // Last page 
                if ($page < $total_pages):
                ?>
                <li class="page-item">
                    <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $total_pages])) ?>">Last</a>
                </li>
                <?php endif; ?>
            </ul>
        </nav>
        <?php endif; ?>

        <?php if ($total_records > 0): ?>
        <div class="text-center mb-3">
            <small>Showing <?= (($page-1)*$limit + 1) ?> to <?= min($page*$limit, $total_records) ?> of <?= number_format($total_records) ?> results</small>
        </div>
        <?php endif; ?>

        <?php
            $rows_laporan = [];
            while ($r_lap = $result->fetch_assoc()) {
                $rows_laporan[] = $r_lap;
            }

            echo '<div class="row g-2 mb-4">';
            echo '<div class="col-4 col-md-2"><div class="card bg-success text-white border-0 rounded-3 h-100"><div class="card-body text-center py-2 px-1"><h4 class="mb-0 fw-bold">' . $hadir_total . '</h4><small>Hadir</small></div></div></div>';
            echo '<div class="col-4 col-md-2"><div class="card bg-warning text-white border-0 rounded-3 h-100"><div class="card-body text-center py-2 px-1"><h4 class="mb-0 fw-bold">' . $izin_total . '</h4><small>Izin</small></div></div></div>';
            echo '<div class="col-4 col-md-2"><div class="card bg-info text-white border-0 rounded-3 h-100"><div class="card-body text-center py-2 px-1"><h4 class="mb-0 fw-bold">' . $sakit_total . '</h4><small>Sakit</small></div></div></div>';
            echo '<div class="col-4 col-md-2"><div class="card bg-danger text-white border-0 rounded-3 h-100"><div class="card-body text-center py-2 px-1"><h4 class="mb-0 fw-bold">' . $alfa_total . '</h4><small>Alfa</small></div></div></div>';
            echo '<div class="col-4 col-md-2"><div class="card bg-secondary text-white border-0 rounded-3 h-100"><div class="card-body text-center py-2 px-1"><h4 class="mb-0 fw-bold">' . number_format($total_poin_all) . '</h4><small>Total Poin</small></div></div></div>';
            echo '<div class="col-4 col-md-2"><div class="card bg-dark text-white border-0 rounded-3 h-100"><div class="card-body text-center py-2 px-1"><h4 class="mb-0 fw-bold">' . $total_hari_all . '</h4><small>Total Hari</small></div></div></div>';
            echo '</div>';

            if (!empty($rows_laporan)):
        ?>
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <div class="small text-muted fw-semibold"><i class="fas fa-users me-1"></i>Daftar Rekap Kehadiran (<?= count($rows_laporan) ?> siswa di halaman ini)</div>
                <input type="search" id="cariLaporanSiswa" class="form-control form-control-sm rounded-pill px-3" style="max-width:260px;" placeholder="Cari nama / NIS / kelas...">
            </div>

            <!-- Tampilan PC / Desktop: Tabel -->
            <div class="table-responsive d-none d-md-block">
                <table class="table table-striped table-hover align-middle" id="tabelLaporanKehadiran">
                    <thead class="table-dark">
                        <tr><th>No</th><th>Siswa</th><th>NIS</th><th>Kelas</th><th>Hadir</th><th>Izin</th><th>Sakit</th><th>Alfa</th><th>Poin</th><th>Total (%Hadir)</th></tr>
                    </thead>
                    <tbody>
                    <?php $no = $offset + 1; foreach ($rows_laporan as $row): ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td class="fw-semibold"><?= htmlspecialchars($row['nama_siswa']) ?></td>
                            <td><?= htmlspecialchars($row['nis']) ?></td>
                            <td><?= htmlspecialchars($row['nama_kelas']) ?></td>
                            <td><span class="badge bg-success"><?= (int)$row['hadir_count'] ?></span></td>
                            <td><span class="badge bg-warning text-dark"><?= (int)$row['izin_count'] ?></span></td>
                            <td><span class="badge bg-info text-dark"><?= (int)$row['sakit_count'] ?></span></td>
                            <td><span class="badge bg-danger"><?= (int)$row['alfa_count'] ?></span></td>
                            <td><span class="badge bg-secondary"><?= (int)$row['total_poin'] ?></span></td>
                            <td><strong><?= (int)$row['total_hari'] ?> (<?= htmlspecialchars((string)$row['hadir_pct']) ?>%)</strong></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Tampilan HP / Mobile: Card per Siswa -->
            <div class="d-md-none" id="laporanKehadiranMobileCards">
                <div class="d-flex flex-column gap-3">
                    <?php foreach ($rows_laporan as $row):
                        $pct = (float)$row['hadir_pct'];
                        $barCls = ($pct >= 90) ? 'bg-success' : (($pct >= 75) ? 'bg-primary' : 'bg-danger');
                        $borderTop = ($pct >= 90) ? '#16a34a' : (($pct >= 75) ? '#2563eb' : '#dc2626');
                        $badgeCls = ($pct >= 90) ? 'text-bg-success' : (($pct >= 75) ? 'text-bg-primary' : 'text-bg-danger');
                    ?>
                    <div class="lap-mobile-card" style="border-top: 3px solid <?= $borderTop ?>;">
                        <div class="lap-mc-header">
                            <div class="flex-grow-1 min-w-0">
                                <div class="lap-mc-name"><?= htmlspecialchars($row['nama_siswa']) ?></div>
                                <div class="lap-mc-sub">
                                    <?= htmlspecialchars($row['nama_kelas']) ?>
                                    <?php if (!empty($row['nis'])): ?> &bull; NIS <?= htmlspecialchars($row['nis']) ?><?php endif; ?>
                                </div>
                            </div>
                            <span class="badge rounded-pill <?= $badgeCls ?> flex-shrink-0"><?= htmlspecialchars((string)$row['hadir_pct']) ?>% Hadir</span>
                        </div>
                        <div class="progress rounded-pill mt-2" style="height:6px;background:#e2e8f0;">
                            <div class="progress-bar <?= $barCls ?> rounded-pill" style="width:<?= min(100, max(0, $pct)) ?>%;"></div>
                        </div>
                        <div class="lap-mc-grid">
                            <div class="lap-mc-stat">
                                <span class="lbl">Hadir</span>
                                <span class="val text-success"><?= (int)$row['hadir_count'] ?></span>
                            </div>
                            <div class="lap-mc-stat">
                                <span class="lbl">Izin</span>
                                <span class="val text-warning"><?= (int)$row['izin_count'] ?></span>
                            </div>
                            <div class="lap-mc-stat">
                                <span class="lbl">Sakit</span>
                                <span class="val text-info"><?= (int)$row['sakit_count'] ?></span>
                            </div>
                            <div class="lap-mc-stat">
                                <span class="lbl">Alfa</span>
                                <span class="val text-danger"><?= (int)$row['alfa_count'] ?></span>
                            </div>
                        </div>
                        <div class="d-flex justify-content-between align-items-center small text-muted pt-2 border-top">
                            <span>Total Hari: <strong class="text-dark"><?= (int)$row['total_hari'] ?></strong></span>
                            <span>Poin Pelanggaran: <strong class="<?= (int)$row['total_poin'] > 0 ? 'text-danger' : 'text-dark' ?>"><?= (int)$row['total_poin'] ?></strong></span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div id="laporanSiswaKosong" class="d-none p-4 text-center text-muted small">Tidak ada siswa yang cocok dengan pencarian.</div>
        <?php endif; ?>
        <?php if ($total_records === 0) {
            echo '<div class="alert alert-info">Tidak ada data kehadiran untuk filter ini.</div>';
        }
        ?>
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
        const cariLapEl = document.getElementById('cariLaporanSiswa');
        if (cariLapEl) {
            cariLapEl.addEventListener('input', function () {
                const q = this.value.trim().toLowerCase();
                let visible = 0;
                document.querySelectorAll('#tabelLaporanKehadiran tbody tr').forEach(function (tr) {
                    const ok = !q || tr.textContent.toLowerCase().includes(q);
                    tr.style.display = ok ? '' : 'none';
                    if (ok) visible++;
                });
                document.querySelectorAll('#laporanKehadiranMobileCards .lap-mobile-card').forEach(function (card) {
                    const ok = !q || card.textContent.toLowerCase().includes(q);
                    card.style.display = ok ? '' : 'none';
                });
                const emptyEl = document.getElementById('laporanSiswaKosong');
                if (emptyEl) emptyEl.classList.toggle('d-none', visible > 0);
            });
        }
    </script>
    <script src="../assets/js/guru-sidebar.js?v=<?= filemtime(__DIR__ . '/../assets/js/guru-sidebar.js') ?>"></script>
</body>
</html>