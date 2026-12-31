<?php
session_start();
date_default_timezone_set('Asia/Jakarta');
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// Kompatibilitas URL lama (?tab=rekap atau ?export=rekap diarahkan ke halaman rekap.php)
if ((isset($_GET['tab']) && $_GET['tab'] === 'rekap') || (isset($_GET['export']) && $_GET['export'] === 'rekap')) {
    $qs = $_GET;
    unset($qs['tab']);
    $target = 'rekap.php' . (!empty($qs) ? ('?' . http_build_query($qs)) : '');
    header('Location: ' . $target);
    exit;
}

require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

sdm_require_auth();
sdm_ensure_role($conn);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$filter_tanggal = $_GET['tanggal'] ?? date('Y-m-d');
$filter_guru    = trim($_GET['nama_guru'] ?? '');
$filter_ruangan = trim($_GET['ruangan'] ?? '');

// =========================================================================
// EXPORT EXCEL (.xlsx) — HARIAN
// =========================================================================
if (isset($_GET['export']) && $_GET['export'] === 'harian') {
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();

    $sql = "SELECT
                tg.ruangan,
                tg.nama_guru,
                tg.nama_mapel,
                tg.status_tugas,
                MAX(tg.dibuat_pada) AS dibuat_pada,
                k.nama_kelas
            FROM tugas_guru tg
            LEFT JOIN tb_kelas k ON tg.id_kelas = k.id_kelas
            WHERE tg.ruangan IS NOT NULL AND tg.ruangan != ''";
    $conditions = ["DATE(tg.dibuat_pada) = ?"];
    $params = [$filter_tanggal];
    $types = 's';

    if ($filter_guru !== '') {
        $conditions[] = "tg.nama_guru LIKE ?";
        $params[] = "%" . $filter_guru . "%";
        $types .= 's';
    }
    if ($filter_ruangan !== '') {
        $conditions[] = "tg.ruangan LIKE ?";
        $params[] = "%" . $filter_ruangan . "%";
        $types .= 's';
    }

    $sql .= " AND " . implode(" AND ", $conditions) . "
            GROUP BY
                tg.ruangan, tg.nama_guru, tg.nama_mapel, tg.status_tugas, k.nama_kelas,
                FLOOR(UNIX_TIMESTAMP(tg.dibuat_pada) / 1800)
            ORDER BY
                LENGTH(tg.ruangan), tg.ruangan, MAX(tg.dibuat_pada) ASC";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();

    $sheet->setCellValue('A1', 'Laporan Guru Harian (Dashboard SDM)');
    $sheet->mergeCells('A1:F1');
    $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16);
    $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    $sheet->setCellValue('A2', 'Tanggal: ' . date('d F Y', strtotime($filter_tanggal)));
    $sheet->mergeCells('A2:F2');
    $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    $headers = ['No Ruangan', 'Nama Guru', 'Mata Pelajaran', 'Status Tugas', 'Kelas', 'Jam Pelajaran'];
    $sheet->fromArray($headers, null, 'A4');
    $sheet->getStyle('A4:F4')->getFont()->setBold(true);

    $rowNum = 5;
    $roomMappings = [];
    while ($row = $result->fetch_assoc()) {
        $roomKey = $row['ruangan'];
        if (!isset($roomMappings[$roomKey])) {
            $roomMappings[$roomKey] = [];
        }
        $roomMappings[$roomKey][] = $row;
    }
    $stmt->close();

    foreach ($roomMappings as $room => $teachers) {
        $startRow = $rowNum;
        foreach ($teachers as $teacherData) {
            $sheet->setCellValue('B' . $rowNum, $teacherData['nama_guru']);
            $sheet->setCellValue('C' . $rowNum, $teacherData['nama_mapel']);
            $sheet->setCellValue('D' . $rowNum, $teacherData['status_tugas']);
            $sheet->setCellValue('E' . $rowNum, $teacherData['nama_kelas'] ?? '-');
            $sheet->setCellValue('F' . $rowNum, date('H:i', strtotime($teacherData['dibuat_pada'])));
            $rowNum++;
        }
        $sheet->setCellValue('A' . $startRow, $room);
        if (count($teachers) > 1) {
            $sheet->mergeCells('A' . $startRow . ':A' . ($rowNum - 1));
            $sheet->getStyle('A' . $startRow)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        }
    }

    foreach (range('A', 'F') as $col) {
        $sheet->getColumnDimension($col)->setAutoSize(true);
    }

    $filename = 'laporan_harian_guru_sdm_' . $filter_tanggal . '.xlsx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="' . $filename . '"');
    header('Cache-Control: max-age=0');
    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

// =========================================================================
// QUERY DATA HARIAN
// =========================================================================
$sql = "SELECT
            tg.ruangan,
            tg.nama_guru,
            tg.nama_mapel,
            tg.status_tugas,
            MAX(tg.dibuat_pada) AS dibuat_pada,
            k.nama_kelas
        FROM tugas_guru tg
        LEFT JOIN tb_kelas k ON tg.id_kelas = k.id_kelas
        WHERE tg.ruangan IS NOT NULL AND tg.ruangan != ''";
$conditions = ["DATE(tg.dibuat_pada) = ?"];
$params = [$filter_tanggal];
$types = 's';

if ($filter_guru !== '') {
    $conditions[] = "tg.nama_guru LIKE ?";
    $params[] = "%" . $filter_guru . "%";
    $types .= 's';
}
if ($filter_ruangan !== '') {
    $conditions[] = "tg.ruangan LIKE ?";
    $params[] = "%" . $filter_ruangan . "%";
    $types .= 's';
}

$sql .= " AND " . implode(" AND ", $conditions) . "
        GROUP BY
            tg.ruangan,
            tg.nama_guru,
            tg.nama_mapel,
            tg.status_tugas,
            k.nama_kelas,
            FLOOR(UNIX_TIMESTAMP(tg.dibuat_pada) / 1800)
        ORDER BY
            LENGTH(tg.ruangan),
            tg.ruangan,
            MAX(tg.dibuat_pada) ASC";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

$roomMappings = [];
while ($row = $result->fetch_assoc()) {
    $roomKey = $row['ruangan'];
    if (!isset($roomMappings[$roomKey])) {
        $roomMappings[$roomKey] = [];
    }
    $roomMappings[$roomKey][] = [
        'nama_guru'     => $row['nama_guru'],
        'nama_mapel'    => $row['nama_mapel'],
        'status_tugas'  => $row['status_tugas'],
        'nama_kelas'    => $row['nama_kelas'],
        'jam_pelajaran' => date('H:i', strtotime($row['dibuat_pada'])),
    ];
}
$stmt->close();

// Konteks bulan berjalan (untuk analisis ML & KPI di halaman harian)
$filter_mulai = date('Y-m-01', strtotime($filter_tanggal));
$filter_akhir = date('Y-m-t', strtotime($filter_tanggal));

$stmt_hari = $conn->prepare("
    SELECT COUNT(DISTINCT DATE(tanggal)) AS total_hari_kerja
    FROM tugas_guru
    WHERE DATE(tanggal) BETWEEN ? AND ?
      AND DAYOFWEEK(tanggal) BETWEEN 2 AND 6
");
$stmt_hari->bind_param('ss', $filter_mulai, $filter_akhir);
$stmt_hari->execute();
$row_hari = $stmt_hari->get_result()->fetch_assoc();
$total_hari_kerja = (int)($row_hari['total_hari_kerja'] ?? 0);
$stmt_hari->close();

$jumlah_minggu_penuh = (int)floor($total_hari_kerja / 5);
$sisa_hari_kerja = $total_hari_kerja % 5;

$rekap_bulanan = [];
$sql_rekap = "SELECT
                g.id_guru,
                g.nama_guru,
                g.jumlah_kelas,
                COALESCE(SUM(t.jumlah_kehadiran), 0) AS jumlah_kehadiran,
                (g.jumlah_kelas * $jumlah_minggu_penuh) + ($sisa_hari_kerja * (g.jumlah_kelas / 5)) AS total_kehadiran_seharusnya,
                COALESCE(ROUND(
                    (COALESCE(SUM(t.jumlah_kehadiran), 0) /
                    NULLIF((g.jumlah_kelas * $jumlah_minggu_penuh) + ($sisa_hari_kerja * (g.jumlah_kelas / 5)), 0)) * 100, 2), 0) AS persentase_kehadiran
            FROM guru g
            LEFT JOIN (
                SELECT id_guru,
                       DATE(tanggal) AS tanggal,
                       COUNT(DISTINCT CASE WHEN status_tugas IN ('Tidak Ada', 'Diberikan') THEN id_kelas END) AS jumlah_kehadiran
                FROM tugas_guru
                WHERE DATE(tanggal) BETWEEN ? AND ?
                  AND ruangan IS NOT NULL AND ruangan != ''
                  AND DAYOFWEEK(tanggal) BETWEEN 2 AND 6
                GROUP BY id_guru, DATE(tanggal)
            ) t ON t.id_guru = g.id_guru
            GROUP BY g.id_guru, g.nama_guru, g.jumlah_kelas
            ORDER BY g.nama_guru ASC";

$stmt_rekap = $conn->prepare($sql_rekap);
$stmt_rekap->bind_param('ss', $filter_mulai, $filter_akhir);
$stmt_rekap->execute();
$res_rek = $stmt_rekap->get_result();
if ($res_rek) {
    $rekap_bulanan = $res_rek->fetch_all(MYSQLI_ASSOC);
}
$stmt_rekap->close();

$avg_kehadiran_per_week = 0;
$avg_persentase_per_week = 0;
if (!empty($rekap_bulanan)) {
    $guru_aktif = array_filter($rekap_bulanan, fn($r) => (float)$r['jumlah_kehadiran'] > 0);
    $cnt_aktif = count($guru_aktif);
    if ($cnt_aktif > 0) {
        $avg_kehadiran_per_week = round(array_sum(array_map(fn($r) => (float)$r['jumlah_kehadiran'], $guru_aktif)) / $cnt_aktif, 2);
        $avg_persentase_per_week = round(array_sum(array_map(fn($r) => (float)$r['persentase_kehadiran'], $guru_aktif)) / $cnt_aktif, 2);
    }
}

// Payload ML Harian
$ml_daily_sesi = 0;
$ml_daily_guru_set = [];
$ml_daily_diberikan = 0;
$ml_daily_tidak_ada = 0;
$ml_no_task_list = [];

foreach ($roomMappings as $rm_key => $rm_teachers) {
    foreach ($rm_teachers as $td) {
        $ml_daily_sesi++;
        $ml_daily_guru_set[$td['nama_guru']] = true;
        if (strcasecmp(trim((string)$td['status_tugas']), 'Diberikan') === 0) {
            $ml_daily_diberikan++;
        } elseif (strcasecmp(trim((string)$td['status_tugas']), 'Tidak Ada') === 0) {
            $ml_daily_tidak_ada++;
            $ml_no_task_list[] = [
                'ruangan'   => $rm_key,
                'nama_guru' => $td['nama_guru'],
                'kelas'     => $td['nama_kelas'] ?? '-',
                'jam'       => $td['jam_pelajaran'],
            ];
        }
    }
}

$ml_trend_rows = [];
try {
    $st_trend = $conn->prepare("
        SELECT DATE(dibuat_pada) AS tgl,
               COUNT(*) AS total_sesi,
               COUNT(DISTINCT nama_guru) AS total_guru,
               COUNT(DISTINCT ruangan) AS total_ruangan
        FROM tugas_guru
        WHERE ruangan IS NOT NULL AND ruangan != ''
          AND DATE(dibuat_pada) <= ?
          AND DAYOFWEEK(dibuat_pada) BETWEEN 2 AND 6
        GROUP BY DATE(dibuat_pada)
        ORDER BY DATE(dibuat_pada) DESC
        LIMIT 14
    ");
    if ($st_trend) {
        $st_trend->bind_param('s', $filter_tanggal);
        $st_trend->execute();
        $res_tr = $st_trend->get_result();
        while ($rtr = $res_tr->fetch_assoc()) {
            $ml_trend_rows[] = $rtr;
        }
        $st_trend->close();
        $ml_trend_rows = array_reverse($ml_trend_rows);
    }
} catch (Throwable $e) {
}

$guru_ml_payload = [
    'filter_tanggal'   => $filter_tanggal,
    'filter_mulai'     => $filter_mulai,
    'filter_akhir'     => $filter_akhir,
    'total_hari_kerja' => $total_hari_kerja,
    'signatories'      => sdm_get_signatories($conn),
    'daily' => [
        'total_sesi'    => $ml_daily_sesi,
        'total_guru'    => count($ml_daily_guru_set),
        'total_ruangan' => count($roomMappings),
        'jml_diberikan' => $ml_daily_diberikan,
        'jml_tidak_ada' => $ml_daily_tidak_ada,
        'no_task_list'  => array_slice($ml_no_task_list, 0, 15),
    ],
    'trend'       => $ml_trend_rows,
    'rekap_trend' => [],
    'rekap' => array_map(function ($r) {
        return [
            'nama_guru'                  => (string)($r['nama_guru'] ?? ''),
            'jumlah_kehadiran'           => (int)($r['jumlah_kehadiran'] ?? 0),
            'total_kehadiran_seharusnya' => (float)($r['total_kehadiran_seharusnya'] ?? 0),
            'persentase_kehadiran'       => (float)($r['persentase_kehadiran'] ?? 0),
        ];
    }, $rekap_bulanan),
];

$extraHead = <<<'HTML'
<style>
    .sdm-table th, .sdm-table td {
        text-align: center;
        vertical-align: middle;
    }
    .stat-card {
        border: 1px solid rgba(6, 95, 70, 0.1);
        border-radius: 18px;
        background: linear-gradient(135deg, #ffffff 0%, #f4fbf8 100%);
        box-shadow: 0 8px 20px rgba(15, 23, 42, 0.06);
        transition: transform 0.2s ease, box-shadow 0.2s ease;
        min-height: 140px;
    }
    .stat-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 12px 26px rgba(15, 23, 42, 0.1);
    }
    .stat-card .card-body {
        display: flex;
        flex-direction: column;
        justify-content: center;
        padding: 1.15rem 1.25rem;
    }
    .stat-card .top-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
        margin-bottom: 0.65rem;
    }
    .stat-card .label {
        font-size: 0.8rem;
        color: #64748b;
        font-weight: 700;
        line-height: 1.35;
    }
    .stat-card .icon-wrap {
        width: 44px;
        height: 44px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.1rem;
        flex-shrink: 0;
    }
    .stat-card .value {
        font-size: clamp(1.55rem, 2vw, 2.2rem);
        font-weight: 800;
        margin: 0;
        color: #0f172a;
        line-height: 1.1;
    }
    .stat-card .meta {
        font-size: 0.78rem;
        color: #64748b;
        margin-top: 0.35rem;
        font-weight: 600;
    }
</style>
HTML;

sdm_render_layout_start('Mapping Guru Harian', 'harian', $extraHead);
?>

<div class="sdm-hero d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
        <div class="sdm-emblem-bar">
            <?php if (file_exists(__DIR__ . '/../../assets/jabar.png')): ?>
                <img src="../../assets/jabar.png" alt="Jawa Barat">
            <?php endif; ?>
            <?php if (file_exists(__DIR__ . '/../../assets/logo.png')): ?>
                <img src="../../assets/logo.png" alt="SMKN 1 Cikampek">
            <?php endif; ?>
            <span>Gapura Pancawaluya &bull; Portal SDM</span>
        </div>
        <h3 class="fw-bold mb-1">Mapping Guru Harian</h3>
        <p class="mb-0 small opacity-75">Laporan kehadiran &amp; penugasan guru berdasarkan ruangan kelas pada tanggal <?= date('d F Y', strtotime($filter_tanggal)) ?>.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="rekap.php" class="btn btn-light text-success fw-bold rounded-3 px-3">
            <i class="bi bi-calendar2-week-fill me-1"></i> Rekap Rentang Tanggal
        </a>
        <a href="grafik_tahunan.php" class="btn btn-warning fw-bold text-dark rounded-3 px-3">
            <i class="bi bi-graph-up-arrow me-1"></i> Grafik Tahun Ajaran
        </a>
    </div>
</div>

<!-- Kartu KPI -->
<div class="row g-3 mb-4">
    <div class="col-md-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body">
                <div class="top-row">
                    <span class="label">Guru Tercatat Hari Ini</span>
                    <div class="icon-wrap bg-info bg-opacity-10 text-info">
                        <i class="fas fa-chalkboard-teacher"></i>
                    </div>
                </div>
                <p class="value"><?= number_format(count($ml_daily_guru_set)) ?></p>
                <div class="meta"><?= number_format($ml_daily_sesi) ?> sesi di <?= number_format(count($roomMappings)) ?> ruangan</div>
            </div>
        </div>
    </div>
    <div class="col-md-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body">
                <div class="top-row">
                    <span class="label">Status Tugas Diberikan</span>
                    <div class="icon-wrap bg-success bg-opacity-10 text-success">
                        <i class="fas fa-clipboard-check"></i>
                    </div>
                </div>
                <p class="value"><?= $ml_daily_sesi > 0 ? round(($ml_daily_diberikan / $ml_daily_sesi) * 100) : 0 ?>%</p>
                <div class="meta"><?= number_format($ml_daily_diberikan) ?> diberikan &bull; <?= number_format($ml_daily_tidak_ada) ?> tidak ada</div>
            </div>
        </div>
    </div>
    <div class="col-md-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body">
                <div class="top-row">
                    <span class="label">Rata-Rata Realisasi Bulan Ini</span>
                    <div class="icon-wrap bg-primary bg-opacity-10 text-primary">
                        <i class="fas fa-user-check"></i>
                    </div>
                </div>
                <p class="value"><?= number_format($avg_kehadiran_per_week, 2) ?></p>
                <div class="meta">Kelas diajar per guru aktif</div>
            </div>
        </div>
    </div>
    <div class="col-md-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body">
                <div class="top-row">
                    <span class="label">Persentase Kehadiran Bulan Ini</span>
                    <div class="icon-wrap bg-warning bg-opacity-10 text-warning">
                        <i class="fas fa-chart-line"></i>
                    </div>
                </div>
                <p class="value"><?= number_format($avg_persentase_per_week, 2) ?>%</p>
                <div class="meta">Hari kerja terdata: <?= number_format($total_hari_kerja) ?> hari</div>
            </div>
        </div>
    </div>
</div>

<!-- Form Pencarian Harian -->
<div class="sdm-card mb-4">
    <div class="sdm-card-header bg-light">
        <h6 class="mb-0 fw-bold"><i class="fas fa-search me-2 text-success"></i>Filter Mapping Guru Harian</h6>
    </div>
    <div class="p-3 p-md-4">
        <form method="GET" action="index.php">
            <div class="row g-2 align-items-end">
                <div class="col-md">
                    <label for="tanggal" class="form-label small fw-semibold">Tanggal</label>
                    <input type="date" class="form-control" id="tanggal" name="tanggal" value="<?= sdm_h($filter_tanggal) ?>">
                </div>
                <div class="col-md">
                    <label for="nama_guru" class="form-label small fw-semibold">Nama Guru</label>
                    <input type="text" class="form-control" id="nama_guru" name="nama_guru" placeholder="Cari nama guru..." value="<?= sdm_h($filter_guru) ?>">
                </div>
                <div class="col-md">
                    <label for="ruangan" class="form-label small fw-semibold">Nomor Ruangan</label>
                    <input type="text" class="form-control" id="ruangan" name="ruangan" placeholder="Cari nomor ruangan..." value="<?= sdm_h($filter_ruangan) ?>">
                </div>
                <div class="col-md-auto">
                    <button type="submit" class="btn btn-primary w-100"><i class="fas fa-search me-1"></i>Cari</button>
                </div>
                <div class="col-md-auto">
                    <a href="index.php" class="btn btn-secondary w-100"><i class="fas fa-sync-alt me-1"></i>Reset</a>
                </div>
                <div class="col-md-auto">
                    <button type="submit" name="export" value="harian" class="btn btn-success w-100"><i class="fas fa-file-excel me-1"></i>Export</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Panel Analisis Machine Learning & Rekomendasi Treatment (Harian) -->
<div class="card mb-4 border-0 shadow-sm rounded-4 overflow-hidden" style="border:1px solid #d1e7dd !important;">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2 py-2 px-3" style="background:linear-gradient(125deg,#043326 0%,#065f46 100%);color:#fff;">
        <div class="d-flex align-items-center gap-2">
            <i class="fas fa-brain text-warning"></i>
            <div>
                <div class="fw-bold" style="font-size:0.92rem;">Analisis Machine Learning &amp; Rekomendasi Treatment (Laporan ke Kepala Sekolah)</div>
                <div style="font-size:0.72rem;opacity:0.85;">Deteksi Anomali Harian (Z-Score), Klaster Kinerja Guru &amp; Perkiraan Tindak Lanjut Berjenjang</div>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <button type="button" class="btn btn-warning btn-sm rounded-pill px-3 fw-semibold text-dark" onclick="GuruMonitoringML.printExecutiveReport()">
                <i class="fas fa-print me-1"></i>Cetak Laporan Kepsek (F4)
            </button>
            <button type="button" class="btn btn-outline-light btn-sm rounded-pill px-3" data-bs-toggle="collapse" data-bs-target="#guruMlCollapse" aria-expanded="true">
                <i class="fas fa-chevron-down me-1"></i>Tampil/Sembunyi
            </button>
        </div>
    </div>
    <div id="guruMlCollapse" class="collapse show">
        <div class="card-body bg-light" id="guruMlPanelBody">
            <div class="text-center py-3 text-muted small">Memuat Analisis Machine Learning...</div>
        </div>
    </div>
</div>

<!-- Tabel Mapping Ruangan -->
<div class="sdm-card">
    <div class="sdm-card-header">
        <h6 class="mb-0 fw-bold"><i class="bi bi-geo-alt-fill text-success me-2"></i>Laporan Berdasarkan Ruangan Kelas (<?= date('d F Y', strtotime($filter_tanggal)) ?>)</h6>
        <span class="badge bg-success-subtle text-success rounded-pill px-3"><?= count($roomMappings) ?> Ruangan &bull; <?= $ml_daily_sesi ?> Sesi</span>
    </div>
    <div class="table-responsive">
        <table class="table table-bordered table-striped sdm-table mb-0">
            <thead class="table-dark">
                <tr>
                    <th>No Ruangan</th>
                    <th>Nama Guru</th>
                    <th>Mata Pelajaran</th>
                    <th>Status Tugas</th>
                    <th>Kelas</th>
                    <th>Jam Pelajaran</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($roomMappings)): ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted py-4">Tidak ada data laporan guru yang cocok dengan filter.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($roomMappings as $room => $teachers): ?>
                        <?php foreach ($teachers as $index => $teacherData): ?>
                            <tr>
                                <?php if ($index === 0): ?>
                                    <td rowspan="<?= count($teachers) ?>" class="fw-bold"><?= sdm_h($room) ?></td>
                                <?php endif; ?>
                                <td class="text-start"><?= sdm_h($teacherData['nama_guru']) ?></td>
                                <td><?= sdm_h($teacherData['nama_mapel']) ?></td>
                                <td><?= sdm_h($teacherData['status_tugas']) ?></td>
                                <td><?= sdm_h($teacherData['nama_kelas'] ?? '-') ?></td>
                                <td><?= sdm_h($teacherData['jam_pelajaran']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
$mlJson = json_encode($guru_ml_payload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
$mlJsVer = @filemtime(__DIR__ . '/../../assets/js/guru-monitoring-ml.js') ?: time();
$extraScripts = <<<HTML
<script type="application/json" id="guruMlPayload">{$mlJson}</script>
<script src="../../assets/js/guru-monitoring-ml.js?v={$mlJsVer}"></script>
HTML;

sdm_render_layout_end($extraScripts);
