<?php
session_start();
include '../config/koneksi.php';
if (file_exists(__DIR__ . '/../includes/pkl_monitoring_db.php')) {
    require_once __DIR__ . '/../includes/pkl_monitoring_db.php';
}

if (!isset($_SESSION['level']) || $_SESSION['level'] != 'walas') {
    header("Location: ../login.php");
    exit;
}

$currentPage = basename($_SERVER['SCRIPT_NAME']);
$id_guru = (int)($_SESSION['id_guru'] ?? 0);

// Tahun pelajaran aktif & daftar opsi tahun pelajaran
$tahun_aktif = $conn->query("SELECT tahun_ajaran AS tahun_pelajaran FROM tb_tahun_ajaran WHERE is_active = 1 LIMIT 1");
$tahun_aktif_data = $tahun_aktif ? $tahun_aktif->fetch_assoc() : null;
$active_tahun_pelajaran = (is_array($tahun_aktif_data) && isset($tahun_aktif_data['tahun_pelajaran']))
    ? trim((string)$tahun_aktif_data['tahun_pelajaran'])
    : (date('Y') . '/' . (date('Y') + 1));

$tahun_options_map = [];
if ($res_ta_all = @$conn->query("SELECT tahun_ajaran FROM tb_tahun_ajaran ORDER BY tahun_ajaran DESC")) {
    while ($rta = $res_ta_all->fetch_assoc()) {
        $tv = trim((string)($rta['tahun_ajaran'] ?? ''));
        if ($tv !== '') $tahun_options_map[$tv] = true;
    }
}
$tahun_sekarang = (int)date('Y');
for ($i = $tahun_sekarang + 1; $i >= $tahun_sekarang - 3; $i--) {
    $tahun_options_map[$i . '/' . ($i + 1)] = true;
}
$tahun_options_map[$active_tahun_pelajaran] = true;
$tahun_options = array_keys($tahun_options_map);
rsort($tahun_options);

$tahun_pelajaran = isset($_GET['tahun_pelajaran']) && in_array(trim((string)$_GET['tahun_pelajaran']), $tahun_options, true)
    ? trim((string)$_GET['tahun_pelajaran'])
    : $active_tahun_pelajaran;

$semester_list = ['1', '2', '3', '4', '5', '6'];
$semester_filter = isset($_GET['semester']) ? trim((string)$_GET['semester']) : 'all';
if ($semester_filter !== 'all' && !in_array($semester_filter, $semester_list, true)) {
    $semester_filter = 'all';
}
$semester_label = ($semester_filter === 'all') ? 'Semua Semester (1–6)' : ('Semester ' . $semester_filter);

// Ambil data walas & kelas
$stmt = $conn->prepare("
    SELECT g.nama_guru, g.id_kelas, k.nama_kelas
    FROM guru g
    LEFT JOIN tb_kelas k ON k.id_kelas = g.id_kelas
    WHERE g.id_guru = ?
    LIMIT 1
");
$stmt->bind_param("i", $id_guru);
$stmt->execute();
$guru = $stmt->get_result()->fetch_assoc();
$stmt->close();

$id_kelas = (int)($guru['id_kelas'] ?? 0);
$nama_kelas = (string)($guru['nama_kelas'] ?? '');

if ($id_kelas <= 0) {
    die("<div class='alert alert-warning text-center m-4'>Data kelas tidak ditemukan untuk akun wali kelas ini.</div>");
}

// Ambil seluruh siswa di kelas perwalian
$siswa_map = [];
$stSw = $conn->prepare("SELECT id_siswa, nis, nama_siswa FROM tb_siswa WHERE id_kelas = ? ORDER BY nama_siswa ASC");
$stSw->bind_param('i', $id_kelas);
$stSw->execute();
$resSw = $stSw->get_result();
while ($row = $resSw->fetch_assoc()) {
    $sid = (int)$row['id_siswa'];
    $siswa_map[$sid] = [
        'id_siswa'   => $sid,
        'nama_siswa' => (string)$row['nama_siswa'],
        'nis'        => (string)($row['nis'] ?? '-'),
        'nama_kelas' => $nama_kelas,
        'nilai_map'  => [],
        'rata_rata'  => null,
        'total_nilai'=> 0.0,
        'rank'       => null,
    ];
}
$stSw->close();

$pkl_target_sem = function_exists('pkl_get_leger_semester') ? pkl_get_leger_semester($conn) : 5;
$pkl_mapel_id = function_exists('pkl_get_mapel_id') ? pkl_get_mapel_id($conn) : 0;
if ($pkl_mapel_id <= 0) {
    if ($rPm = @$conn->query("SELECT id_mapel FROM mapel WHERE LOWER(nama_mapel) LIKE '%pkl%' OR LOWER(nama_mapel) LIKE '%praktik kerja%' OR LOWER(nama_mapel) LIKE '%praktek kerja%' LIMIT 1")) {
        if ($rpmRow = $rPm->fetch_assoc()) $pkl_mapel_id = (int)$rpmRow['id_mapel'];
    }
}

if (!empty($siswa_map)) {
    $sidsIn = implode(',', array_map('intval', array_keys($siswa_map)));

    // Ambil nilai dari tb_leger_nilai
    if ($semester_filter === 'all') {
        $stLn = $conn->prepare("
            SELECT id_siswa, id_pelajaran, semester, MAX(nilai) AS nilai_max
            FROM tb_leger_nilai
            WHERE id_siswa IN ({$sidsIn}) AND tahun_pelajaran = ? AND semester BETWEEN 1 AND 6 AND nilai IS NOT NULL AND nilai > 0
            GROUP BY id_siswa, id_pelajaran, semester
        ");
        if ($stLn) {
            $stLn->bind_param('s', $tahun_pelajaran);
        }
    } else {
        $semInt = (int)$semester_filter;
        $stLn = $conn->prepare("
            SELECT id_siswa, id_pelajaran, semester, MAX(nilai) AS nilai_max
            FROM tb_leger_nilai
            WHERE id_siswa IN ({$sidsIn}) AND tahun_pelajaran = ? AND semester = ? AND nilai IS NOT NULL AND nilai > 0
            GROUP BY id_siswa, id_pelajaran, semester
        ");
        if ($stLn) {
            $stLn->bind_param('si', $tahun_pelajaran, $semInt);
        }
    }

    if (!empty($stLn) && $stLn->execute()) {
        $resLn = $stLn->get_result();
        while ($rln = $resLn->fetch_assoc()) {
            $sid = (int)$rln['id_siswa'];
            $key = (int)$rln['id_pelajaran'] . '_' . (int)$rln['semester'];
            if (isset($siswa_map[$sid])) {
                $siswa_map[$sid]['nilai_map'][$key] = (float)$rln['nilai_max'];
            }
        }
        $stLn->close();
    }

    // Gabungkan nilai PKL (data_pkl / pkl_nilai_capaian) jika semester PKL termasuk dalam filter aktif
    $includePklSem = ($semester_filter === 'all') || ((int)$semester_filter === $pkl_target_sem);
    if ($includePklSem) {
        $resPkl = @$conn->query("
            SELECT dp.id_siswa,
                   dp.nilai_pkl,
                   (SELECT AVG(pnc.nilai) FROM pkl_nilai_capaian pnc WHERE pnc.id_pkl = dp.id_pkl AND pnc.nilai IS NOT NULL) AS avg_cap
            FROM data_pkl dp
            WHERE dp.id_siswa IN ({$sidsIn})
        ");
        if ($resPkl) {
            $pklKey = ($pkl_mapel_id > 0 ? $pkl_mapel_id : -9999) . '_' . $pkl_target_sem;
            while ($rp = $resPkl->fetch_assoc()) {
                $sid = (int)$rp['id_siswa'];
                if (!isset($siswa_map[$sid])) continue;
                $pklVal = null;
                if ($rp['nilai_pkl'] !== null && $rp['nilai_pkl'] !== '' && is_numeric($rp['nilai_pkl']) && (float)$rp['nilai_pkl'] > 0) {
                    $pklVal = (float)$rp['nilai_pkl'];
                } elseif ($rp['avg_cap'] !== null && is_numeric($rp['avg_cap']) && (float)$rp['avg_cap'] > 0) {
                    $pklVal = round((float)$rp['avg_cap'], 2);
                }
                if ($pklVal !== null && $pklVal > 0 && (!isset($siswa_map[$sid]['nilai_map'][$pklKey]) || $siswa_map[$sid]['nilai_map'][$pklKey] <= 0)) {
                    $siswa_map[$sid]['nilai_map'][$pklKey] = $pklVal;
                }
            }
        }
    }

    // Hitung rata-rata & rangking di kelas
    foreach ($siswa_map as &$sw) {
        $vals = array_values($sw['nilai_map']);
        if (!empty($vals)) {
            $sw['total_nilai'] = array_sum($vals);
            $sw['rata_rata']   = round($sw['total_nilai'] / count($vals), 2);
        }
    }
    unset($sw);
}

$ranking_rows = array_values($siswa_map);
usort($ranking_rows, function ($a, $b) {
    $ra = $a['rata_rata'] ?? -1;
    $rb = $b['rata_rata'] ?? -1;
    if ($ra !== $rb) return $rb <=> $ra;
    if ($a['total_nilai'] !== $b['total_nilai']) return $b['total_nilai'] <=> $a['total_nilai'];
    return strcasecmp($a['nama_siswa'], $b['nama_siswa']);
});

$rk = 1;
foreach ($ranking_rows as &$rr) {
    if ($rr['rata_rata'] !== null) {
        $rr['rank'] = $rk++;
    }
}
unset($rr);

// Export Excel 1 Halaman F4 (Folio)
if (isset($_GET['export']) && $_GET['export'] === 'excel') {
    require_once __DIR__ . '/../vendor/autoload.php';

    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Rangking Kelas');

    // Pengaturan Halaman F4 / Folio (215mm x 330mm), Portrait, Fit 1 Halaman (1x1)
    $pageSetup = $sheet->getPageSetup();
    $pageSetup->setPaperSize(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_FOLIO);
    $pageSetup->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_PORTRAIT);
    $pageSetup->setFitToPage(true);
    $pageSetup->setFitToWidth(1);
    $pageSetup->setFitToHeight(1);
    $pageSetup->setHorizontalCentered(true);

    $margins = $sheet->getPageMargins();
    $margins->setTop(0.45);
    $margins->setBottom(0.45);
    $margins->setLeft(0.5);
    $margins->setRight(0.5);
    $margins->setHeader(0.2);
    $margins->setFooter(0.2);

    // Judul Dokumen
    $sheet->mergeCells('A1:E1');
    $sheet->setCellValue('A1', 'DAFTAR RANGKING SISWA KELAS ' . strtoupper($nama_kelas));
    $sheet->getStyle('A1')->applyFromArray([
        'font' => ['bold' => true, 'size' => 13, 'name' => 'Arial'],
        'alignment' => [
            'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
            'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
        ],
    ]);
    $sheet->getRowDimension(1)->setRowHeight(22);

    $sheet->mergeCells('A2:E2');
    $sheet->setCellValue('A2', $semester_label . ' — Tahun Pelajaran ' . $tahun_pelajaran);
    $sheet->getStyle('A2')->applyFromArray([
        'font' => ['bold' => true, 'size' => 10, 'name' => 'Arial', 'color' => ['rgb' => '334155']],
        'alignment' => [
            'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
            'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
        ],
    ]);
    $sheet->getRowDimension(2)->setRowHeight(18);

    $sheet->mergeCells('A3:E3');
    $sheet->setCellValue('A3', 'Wali Kelas: ' . ($guru['nama_guru'] ?? '-'));
    $sheet->getStyle('A3')->applyFromArray([
        'font' => ['italic' => true, 'size' => 9.5, 'name' => 'Arial', 'color' => ['rgb' => '475569']],
        'alignment' => [
            'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
        ],
    ]);
    $sheet->getRowDimension(3)->setRowHeight(16);

    // Header Tabel (Baris 5)
    $headerRow = 5;
    $headers = ['A' => 'Nama', 'B' => 'NIS', 'C' => 'Kelas', 'D' => 'Rata-rata Nilai', 'E' => 'Rangking di Kelas'];
    foreach ($headers as $col => $text) {
        $sheet->setCellValue($col . $headerRow, $text);
    }
    $sheet->getStyle("A{$headerRow}:E{$headerRow}")->applyFromArray([
        'font' => ['bold' => true, 'size' => 10, 'name' => 'Arial', 'color' => ['rgb' => 'FFFFFF']],
        'fill' => [
            'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
            'startColor' => ['rgb' => '065F46'],
        ],
        'alignment' => [
            'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
            'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
        ],
        'borders' => [
            'allBorders' => [
                'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                'color' => ['rgb' => '1E293B'],
            ],
        ],
    ]);
    $sheet->getRowDimension($headerRow)->setRowHeight(22);

    // Isi Data Siswa
    $rNum = $headerRow + 1;
    foreach ($ranking_rows as $row) {
        $sheet->setCellValue('A' . $rNum, $row['nama_siswa']);
        $sheet->setCellValueExplicit('B' . $rNum, (string)($row['nis'] ?: '-'), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValue('C' . $rNum, $row['nama_kelas']);
        if ($row['rata_rata'] !== null) {
            $sheet->setCellValue('D' . $rNum, (float)$row['rata_rata']);
            $sheet->getStyle('D' . $rNum)->getNumberFormat()->setFormatCode('0.00');
        } else {
            $sheet->setCellValue('D' . $rNum, '-');
        }
        $sheet->setCellValue('E' . $rNum, $row['rank'] !== null ? (int)$row['rank'] : '-');

        // Zebra striping ringan + highlight Top 3
        $fillHex = ($rNum % 2 === 0) ? 'FFFFFF' : 'F8FAFC';
        if ($row['rank'] === 1) $fillHex = 'FEF9C3';
        elseif ($row['rank'] === 2) $fillHex = 'F1F5F9';
        elseif ($row['rank'] === 3) $fillHex = 'FFEDD5';

        $sheet->getStyle("A{$rNum}:E{$rNum}")->applyFromArray([
            'font' => ['size' => 9.5, 'name' => 'Arial', 'bold' => ($row['rank'] !== null && $row['rank'] <= 3)],
            'fill' => [
                'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['rgb' => $fillHex],
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                    'color' => ['rgb' => 'CBD5E1'],
                ],
            ],
            'alignment' => [
                'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getStyle("B{$rNum}:E{$rNum}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        $sheet->getRowDimension($rNum)->setRowHeight(18);
        $rNum++;
    }

    // Blok Tanda Tangan Wali Kelas
    $ttdRow = $rNum + 2;
    $bulanIndo = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    $tglCetak = date('d') . ' ' . ($bulanIndo[(int)date('n')] ?? date('M')) . ' ' . date('Y');

    $sheet->mergeCells("D{$ttdRow}:E{$ttdRow}");
    $sheet->setCellValue("D{$ttdRow}", 'Cikampek, ' . $tglCetak);
    $sheet->mergeCells('D' . ($ttdRow + 1) . ':E' . ($ttdRow + 1));
    $sheet->setCellValue('D' . ($ttdRow + 1), 'Wali Kelas ' . $nama_kelas . ',');
    $sheet->mergeCells('D' . ($ttdRow + 5) . ':E' . ($ttdRow + 5));
    $sheet->setCellValue('D' . ($ttdRow + 5), (string)($guru['nama_guru'] ?? '........................'));
    $sheet->getStyle("D{$ttdRow}:E" . ($ttdRow + 5))->applyFromArray([
        'font' => ['size' => 9.5, 'name' => 'Arial'],
        'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
    ]);
    $sheet->getStyle('D' . ($ttdRow + 5))->getFont()->setBold(true)->setUnderline(true);

    // Lebar kolom proporsional untuk F4 Portrait
    $sheet->getColumnDimension('A')->setWidth(36);
    $sheet->getColumnDimension('B')->setWidth(15);
    $sheet->getColumnDimension('C')->setWidth(16);
    $sheet->getColumnDimension('D')->setWidth(17);
    $sheet->getColumnDimension('E')->setWidth(18);

    // Set Print Area tepat sampai baris tanda tangan
    $pageSetup->setPrintArea('A1:E' . ($ttdRow + 5));

    $safeKelas = preg_replace('/[^A-Za-z0-9_\-]+/', '_', $nama_kelas);
    $safeSem = $semester_filter === 'all' ? 'All_Semester' : ('Semester_' . $semester_filter);
    $filename = 'Rangking_' . $safeKelas . '_' . $safeSem . '.xlsx';

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: max-age=0');
    $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

$exportExcelUrl = 'rangking_walas.php?' . http_build_query([
    'semester' => $semester_filter,
    'tahun_pelajaran' => $tahun_pelajaran,
    'export' => 'excel',
]);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rangking Kelas <?= htmlspecialchars($nama_kelas) ?> - E-Poin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style-guru.css?v=<?= filemtime(__DIR__ . '/../assets/css/style-guru.css') ?>" rel="stylesheet">
    <style>
        .rank-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 34px;
            height: 28px;
            padding: 0 10px;
            border-radius: 999px;
            font-weight: 700;
            font-size: 0.84rem;
        }
        .rank-1 { background: linear-gradient(135deg, #facc15, #eab308); color: #422006; }
        .rank-2 { background: linear-gradient(135deg, #cbd5e1, #94a3b8); color: #0f172a; }
        .rank-3 { background: linear-gradient(135deg, #fdba74, #ea580c); color: #fff; }
        .rank-other { background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; }
        @media print {
            .sidebar, .navbar-fb, .sidebar-overlay, .no-print { display: none !important; }
            .container-fb { margin-left: 0 !important; width: 100% !important; }
            main { padding: 0 !important; }
        }
    </style>
</head>
<body class="guru-dashboard-page">
    <nav class="navbar-fb d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center flex-grow-1">
            <button class="mobile-menu-btn me-2" id="sidebarToggleButton" type="button" aria-label="Buka menu navigasi" aria-controls="sidebar" aria-expanded="false" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <div class="welcome-text">
                <i class="fas fa-trophy text-warning me-2"></i>
                Rangking Kelas
                <span class="welcome-subject" style="color:#606770;font-weight:normal;font-size:14px;"> (<?= htmlspecialchars($nama_kelas) ?>)</span>
            </div>
        </div>
        <a href="../logout.php" class="nav-icon" title="Logout" aria-label="Keluar"><i class="fas fa-sign-out-alt"></i></a>
    </nav>

    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

    <div class="container-fb">
        <div class="sidebar" id="sidebar">
            <?php include '_sidebar.php'; ?>
        </div>
        <main class="flex-grow-1 d-flex flex-column">
            <div class="container-fluid">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h4 class="mb-0 fw-bold">
                            <i class="fas fa-trophy text-warning me-2"></i>Rangking Kelas <?= htmlspecialchars($nama_kelas) ?>
                        </h4>
                        <div class="small text-muted"><?= htmlspecialchars($semester_label) ?> &bull; Tahun Pelajaran <?= htmlspecialchars($tahun_pelajaran) ?></div>
                    </div>
                    <a href="<?= htmlspecialchars($exportExcelUrl) ?>" class="btn btn-success btn-sm rounded-pill px-3 fw-semibold no-print">
                        <i class="fas fa-file-excel me-1"></i>Cetak Excel (1 Hal F4)
                    </a>
                </div>

                <!-- Filter Bar -->
                <div class="card border-0 shadow-sm rounded-4 mb-3 no-print">
                    <div class="card-body py-3">
                        <div class="d-flex flex-wrap justify-content-between align-items-end gap-3">
                            <form method="GET" class="d-flex flex-wrap align-items-end gap-3">
                                <div>
                                    <label for="filter_semester" class="form-label small fw-semibold mb-1">Filter Semester</label>
                                    <select name="semester" id="filter_semester" class="form-select form-select-sm" style="min-width: 195px;" onchange="this.form.submit()">
                                        <option value="all" <?= $semester_filter === 'all' ? 'selected' : '' ?>>Semua Semester (All)</option>
                                        <?php foreach ($semester_list as $sem_opt): ?>
                                            <option value="<?= $sem_opt ?>" <?= $semester_filter === $sem_opt ? 'selected' : '' ?>>
                                                Semester <?= $sem_opt ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <label for="filter_tahun" class="form-label small fw-semibold mb-1">Tahun Pelajaran</label>
                                    <select name="tahun_pelajaran" id="filter_tahun" class="form-select form-select-sm" style="min-width: 155px;" onchange="this.form.submit()">
                                        <?php foreach ($tahun_options as $tahun_opt): ?>
                                            <option value="<?= htmlspecialchars($tahun_opt) ?>" <?= $tahun_pelajaran === $tahun_opt ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($tahun_opt) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </form>
                            <div style="min-width: 220px;">
                                <label for="cariRangkingSiswa" class="form-label small fw-semibold mb-1">Cari Siswa</label>
                                <input type="search" id="cariRangkingSiswa" class="form-control form-control-sm" placeholder="Ketik nama atau NIS...">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tabel Rangking -->
                <div class="card border-0 shadow-sm rounded-4">
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0" id="tabelRangkingWalas">
                                <thead class="table-dark">
                                    <tr>
                                        <th>Nama</th>
                                        <th style="width: 140px;">NIS</th>
                                        <th style="width: 150px;">Kelas</th>
                                        <th class="text-center" style="width: 160px;">Rata-rata Nilai</th>
                                        <th class="text-center" style="width: 170px;">Rangking di Kelas</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($ranking_rows)): ?>
                                        <tr>
                                            <td colspan="5" class="text-center text-muted py-4">Belum ada data siswa di kelas ini.</td>
                                        </tr>
                                    <?php else: foreach ($ranking_rows as $row):
                                        $rkVal = $row['rank'];
                                        $rkCls = $rkVal === 1 ? 'rank-1' : ($rkVal === 2 ? 'rank-2' : ($rkVal === 3 ? 'rank-3' : 'rank-other'));
                                    ?>
                                        <tr class="row-rangking-item">
                                            <td class="fw-semibold text-dark"><?= htmlspecialchars($row['nama_siswa']) ?></td>
                                            <td class="text-muted"><?= htmlspecialchars($row['nis'] ?: '-') ?></td>
                                            <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($row['nama_kelas']) ?></span></td>
                                            <td class="text-center fw-bold <?= $row['rata_rata'] !== null ? 'text-success' : 'text-muted' ?>">
                                                <?= $row['rata_rata'] !== null ? number_format((float)$row['rata_rata'], 2) : '-' ?>
                                            </td>
                                            <td class="text-center">
                                                <?php if ($rkVal !== null): ?>
                                                    <span class="rank-pill <?= $rkCls ?>">
                                                        <?php if ($rkVal <= 3): ?><i class="fas fa-medal me-1"></i><?php endif; ?>
                                                        <?= (int)$rkVal ?>
                                                    </span>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function toggleSidebar() {
            const sb = document.getElementById('sidebar');
            const ov = document.getElementById('sidebarOverlay');
            if (sb) sb.classList.toggle('active');
            if (ov) ov.classList.toggle('active');
        }
        function closeSidebar() {
            const sb = document.getElementById('sidebar');
            const ov = document.getElementById('sidebarOverlay');
            if (sb) sb.classList.remove('active');
            if (ov) ov.classList.remove('active');
        }
        (function () {
            const inp = document.getElementById('cariRangkingSiswa');
            if (!inp) return;
            inp.addEventListener('input', function () {
                const q = this.value.trim().toLowerCase();
                document.querySelectorAll('#tabelRangkingWalas tbody tr.row-rangking-item').forEach(tr => {
                    tr.classList.toggle('d-none', q !== '' && !tr.textContent.toLowerCase().includes(q));
                });
            });
        })();
    </script>
</body>
</html>
