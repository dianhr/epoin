<?php
session_start();
date_default_timezone_set('Asia/Jakarta');
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Color;

sdm_require_auth();
sdm_ensure_role($conn);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$filter_mulai = $_GET['tanggal_mulai'] ?? date('Y-m-01');
$filter_akhir = $_GET['tanggal_akhir'] ?? date('Y-m-t');

// Hitung total hari kerja (Senin-Jumat) dalam rentang tanggal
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

$sql_rekap = "SELECT
                g.id_guru,
                g.nama_guru,
                g.jumlah_kelas,
                COALESCE(SUM(t.jumlah_kehadiran), 0) AS jumlah_kehadiran,
                $total_hari_kerja AS total_hari_kerja,
                $jumlah_minggu_penuh AS jumlah_minggu_penuh,
                $sisa_hari_kerja AS sisa_hari_kerja,
                (g.jumlah_kelas * $jumlah_minggu_penuh) + ($sisa_hari_kerja * (g.jumlah_kelas / 5)) AS total_kehadiran_seharusnya,
                GROUP_CONCAT(DISTINCT t.daftar_ruangan ORDER BY t.daftar_ruangan SEPARATOR ', ') AS daftar_ruangan,
                COALESCE(ROUND(
                    (COALESCE(SUM(t.jumlah_kehadiran), 0) /
                    NULLIF((g.jumlah_kelas * $jumlah_minggu_penuh) + ($sisa_hari_kerja * (g.jumlah_kelas / 5)), 0)) * 100, 2), 0) AS persentase_kehadiran
            FROM guru g
            LEFT JOIN (
                SELECT id_guru,
                       DATE(tanggal) AS tanggal,
                       COUNT(DISTINCT CASE WHEN status_tugas IN ('Tidak Ada', 'Diberikan') THEN id_kelas END) AS jumlah_kehadiran,
                       GROUP_CONCAT(DISTINCT ruangan ORDER BY ruangan SEPARATOR ', ') AS daftar_ruangan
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
$rekap_bulanan = $stmt_rekap->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt_rekap->close();

// =========================================================================
// EXPORT EXCEL (.xlsx) — REKAP RENTANG TANGGAL
// =========================================================================
if (isset($_GET['export']) && $_GET['export'] === 'rekap') {
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();

    $sheet->setCellValue('A1', 'Rekapitulasi Kehadiran & Mapping Guru (Dashboard SDM)');
    $sheet->mergeCells('A1:G1');
    $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16);
    $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    $sheet->setCellValue('A2', 'Periode: ' . date('d M Y', strtotime($filter_mulai)) . ' - ' . date('d M Y', strtotime($filter_akhir)));
    $sheet->mergeCells('A2:G2');
    $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    $headers = ['No', 'Nama Guru', 'Daftar Ruangan', 'Kewajiban/minggu', 'Realisasi Total (Kelas)', 'Target Total (Kelas)', '% Kehadiran'];
    $sheet->fromArray($headers, null, 'A4');
    $sheet->getStyle('A4:G4')->getFont()->setBold(true);

    $rowNum = 5;
    $no = 1;
    $total_realisasi = 0;
    $total_persentase = 0;
    $jumlah_guru = count($rekap_bulanan);

    foreach ($rekap_bulanan as $rekap) {
        $persentase = (float)$rekap['persentase_kehadiran'];
        $total_realisasi += (int)$rekap['jumlah_kehadiran'];
        $total_persentase += $persentase;

        if ($persentase >= 80) {
            $fillColor = new Color('009933');
        } elseif ($persentase >= 60) {
            $fillColor = new Color('FF9900');
        } else {
            $fillColor = new Color('CC0000');
        }

        $sheet->setCellValue('A' . $rowNum, $no++);
        $sheet->setCellValue('B' . $rowNum, $rekap['nama_guru']);
        $sheet->setCellValue('C' . $rowNum, $rekap['daftar_ruangan'] ?? '');
        $sheet->setCellValue('D' . $rowNum, (int)$rekap['jumlah_kelas']);
        $sheet->setCellValue('E' . $rowNum, (int)$rekap['jumlah_kehadiran']);
        $sheet->setCellValue('F' . $rowNum, (int)$rekap['total_kehadiran_seharusnya']);
        $sheet->setCellValue('G' . $rowNum, $rekap['persentase_kehadiran'] . '%');
        $sheet->getStyle('G' . $rowNum)->getFont()->setColor($fillColor)->setBold(true);
        $rowNum++;
    }

    $avg_persentase = $jumlah_guru > 0 ? round($total_persentase / $jumlah_guru, 2) : 0;

    $sheet->setCellValue('A' . $rowNum, '');
    $sheet->setCellValue('B' . $rowNum, '');
    $sheet->mergeCells('B' . $rowNum . ':C' . $rowNum);
    $sheet->setCellValue('D' . $rowNum, 'TOTAL / RATA-RATA');
    $sheet->getStyle('D' . $rowNum)->getFont()->setBold(true);
    $sheet->setCellValue('E' . $rowNum, $total_realisasi . ' kelas');
    $sheet->getStyle('E' . $rowNum)->getFont()->setBold(true)->setColor(new Color('0066CC'));
    $sheet->setCellValue('F' . $rowNum, '');
    $sheet->setCellValue('G' . $rowNum, $avg_persentase . '%');
    $sheet->getStyle('G' . $rowNum)->getFont()->setBold(true);

    if ($avg_persentase >= 80) {
        $sheet->getStyle('G' . $rowNum)->getFont()->setColor(new Color('009933'));
    } elseif ($avg_persentase >= 60) {
        $sheet->getStyle('G' . $rowNum)->getFont()->setColor(new Color('FF9900'));
    } else {
        $sheet->getStyle('G' . $rowNum)->getFont()->setColor(new Color('CC0000'));
    }

    $sheet->getStyle('D' . $rowNum . ':G' . $rowNum)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

    foreach (range('A', 'G') as $col) {
        $sheet->getColumnDimension($col)->setAutoSize(true);
    }

    $filename = 'rekap_guru_sdm_' . $filter_mulai . '_sd_' . $filter_akhir . '.xlsx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="' . $filename . '"');
    header('Cache-Control: max-age=0');
    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

// KPI Ringkasan
$avg_kehadiran_per_week = 0;
$avg_persentase_per_week = 0;
$total_realisasi_all = 0;
$total_target_all = 0;
if (!empty($rekap_bulanan)) {
    $guru_aktif = array_filter($rekap_bulanan, fn($r) => (float)$r['jumlah_kehadiran'] > 0);
    $cnt_aktif = count($guru_aktif);
    $total_realisasi_all = array_sum(array_map(fn($r) => (int)$r['jumlah_kehadiran'], $rekap_bulanan));
    $total_target_all = array_sum(array_map(fn($r) => (float)$r['total_kehadiran_seharusnya'], $rekap_bulanan));
    if ($cnt_aktif > 0) {
        $avg_kehadiran_per_week = round(array_sum(array_map(fn($r) => (float)$r['jumlah_kehadiran'], $guru_aktif)) / $cnt_aktif, 2);
        $avg_persentase_per_week = round(array_sum(array_map(fn($r) => (float)$r['persentase_kehadiran'], $guru_aktif)) / $cnt_aktif, 2);
    }
}

// Tren harian dalam rentang tanggal untuk ML Rekap
$ml_rekap_trend_rows = [];
try {
    $st_rtrend = $conn->prepare("
        SELECT DATE(tanggal) AS tgl,
               COUNT(*) AS total_sesi,
               COUNT(DISTINCT id_guru) AS total_guru,
               COUNT(DISTINCT ruangan) AS total_ruangan
        FROM tugas_guru
        WHERE ruangan IS NOT NULL AND ruangan != ''
          AND DATE(tanggal) BETWEEN ? AND ?
          AND DAYOFWEEK(tanggal) BETWEEN 2 AND 6
        GROUP BY DATE(tanggal)
        ORDER BY DATE(tanggal) ASC
    ");
    if ($st_rtrend) {
        $st_rtrend->bind_param('ss', $filter_mulai, $filter_akhir);
        $st_rtrend->execute();
        $res_rt = $st_rtrend->get_result();
        while ($rrt = $res_rt->fetch_assoc()) {
            $ml_rekap_trend_rows[] = $rrt;
        }
        $st_rtrend->close();
    }
} catch (Throwable $e) {
}

$guru_ml_payload = [
    'filter_tanggal'   => $filter_akhir,
    'filter_mulai'     => $filter_mulai,
    'filter_akhir'     => $filter_akhir,
    'total_hari_kerja' => $total_hari_kerja,
    'signatories'      => sdm_get_signatories($conn),
    'daily'            => [],
    'trend'            => [],
    'rekap_trend'      => $ml_rekap_trend_rows,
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
        min-height: 140px;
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
    #rekapTable td {
        white-space: normal;
        word-wrap: break-word;
        vertical-align: middle;
    }
    #rekapTable th:nth-child(2), #rekapTable td:nth-child(2) {
        min-width: 190px;
        max-width: 230px;
        text-align: left;
    }
    #rekapTable th:nth-child(3), #rekapTable td:nth-child(3) {
        min-width: 220px;
        max-width: 280px;
        text-align: left;
    }
</style>
HTML;

sdm_render_layout_start('Rekapitulasi Rentang Tanggal', 'rekap', $extraHead);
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
        <h3 class="fw-bold mb-1">Rekapitulasi Kehadiran &amp; Mapping Guru</h3>
        <p class="mb-0 small opacity-75">Periode <?= date('d M Y', strtotime($filter_mulai)) ?> s.d. <?= date('d M Y', strtotime($filter_akhir)) ?> (<?= number_format($total_hari_kerja) ?> hari kerja aktif).</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="?tanggal_mulai=<?= urlencode($filter_mulai) ?>&tanggal_akhir=<?= urlencode($filter_akhir) ?>&export=rekap" class="btn btn-warning fw-bold text-dark rounded-3 px-3">
            <i class="fas fa-file-excel me-1"></i> Export Excel
        </a>
        <a href="grafik_tahunan.php" class="btn btn-light text-success fw-bold rounded-3 px-3">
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
                    <span class="label">Total Kehadiran Realisasi</span>
                    <div class="icon-wrap bg-primary bg-opacity-10 text-primary">
                        <i class="fas fa-user-check"></i>
                    </div>
                </div>
                <p class="value"><?= number_format($avg_kehadiran_per_week, 2) ?></p>
                <div class="meta">Rata-rata kelas diajar per guru aktif</div>
            </div>
        </div>
    </div>
    <div class="col-md-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body">
                <div class="top-row">
                    <span class="label">Rata-rata Persentase Kehadiran</span>
                    <div class="icon-wrap bg-success bg-opacity-10 text-success">
                        <i class="fas fa-chart-line"></i>
                    </div>
                </div>
                <p class="value"><?= number_format($avg_persentase_per_week, 2) ?>%</p>
                <div class="meta">Dari total kewajiban mengajar</div>
            </div>
        </div>
    </div>
    <div class="col-md-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body">
                <div class="top-row">
                    <span class="label">Total Realisasi / Target</span>
                    <div class="icon-wrap bg-info bg-opacity-10 text-info">
                        <i class="fas fa-layer-group"></i>
                    </div>
                </div>
                <p class="value"><?= number_format($total_realisasi_all) ?> <span class="fs-6 text-muted">/ <?= number_format(round($total_target_all)) ?></span></p>
                <div class="meta">Akumulasi kelas seluruh guru</div>
            </div>
        </div>
    </div>
    <div class="col-md-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body">
                <div class="top-row">
                    <span class="label">Hari Kerja &amp; Guru</span>
                    <div class="icon-wrap bg-warning bg-opacity-10 text-warning">
                        <i class="fas fa-calendar-check"></i>
                    </div>
                </div>
                <p class="value"><?= number_format($total_hari_kerja) ?> <span class="fs-6 text-muted">Hari</span></p>
                <div class="meta"><?= count($rekap_bulanan) ?> guru terdaftar</div>
            </div>
        </div>
    </div>
</div>

<!-- Filter Rentang Tanggal -->
<div class="sdm-card mb-4">
    <div class="sdm-card-header bg-light">
        <h6 class="mb-0 fw-bold"><i class="fas fa-calendar-alt me-2 text-success"></i>Pilih Rentang Tanggal</h6>
    </div>
    <div class="p-3 p-md-4">
        <form method="GET" action="rekap.php">
            <div class="row g-2 align-items-end">
                <div class="col-md">
                    <label for="tanggal_mulai" class="form-label small fw-semibold">Tanggal Mulai</label>
                    <input type="date" class="form-control" id="tanggal_mulai" name="tanggal_mulai" value="<?= sdm_h($filter_mulai) ?>">
                </div>
                <div class="col-md">
                    <label for="tanggal_akhir" class="form-label small fw-semibold">Tanggal Akhir</label>
                    <input type="date" class="form-control" id="tanggal_akhir" name="tanggal_akhir" value="<?= sdm_h($filter_akhir) ?>">
                </div>
                <div class="col-md-auto">
                    <button type="submit" class="btn btn-primary w-100"><i class="fas fa-search me-1"></i>Tampilkan Rekap</button>
                </div>
                <div class="col-md-auto">
                    <button type="submit" name="export" value="rekap" class="btn btn-success w-100"><i class="fas fa-file-excel me-1"></i>Export</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Panel Analisis Machine Learning (Periode Rekap) -->
<div class="card mb-4 border-0 shadow-sm rounded-4 overflow-hidden" style="border:1px solid #d1e7dd !important;">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2 py-2 px-3" style="background:linear-gradient(125deg,#043326 0%,#065f46 100%);color:#fff;">
        <div class="d-flex align-items-center gap-2">
            <i class="fas fa-brain text-warning"></i>
            <div>
                <div class="fw-bold" style="font-size:0.92rem;">Analisis Machine Learning &amp; Rekomendasi Treatment &mdash; Periode Rekap (Laporan ke Kepala Sekolah)</div>
                <div style="font-size:0.72rem;opacity:0.85;">Periode <?= sdm_h($filter_mulai) ?> s.d. <?= sdm_h($filter_akhir) ?> &bull; Klaster Kinerja, Tren Regresi Linear &amp; Tindak Lanjut Berjenjang</div>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <button type="button" class="btn btn-warning btn-sm rounded-pill px-3 fw-semibold text-dark" onclick="GuruMonitoringML.printRekapExecutiveReport()">
                <i class="fas fa-print me-1"></i>Cetak Laporan Periode (F4)
            </button>
            <button type="button" class="btn btn-outline-light btn-sm rounded-pill px-3" data-bs-toggle="collapse" data-bs-target="#guruMlRekapCollapse" aria-expanded="true">
                <i class="fas fa-chevron-down me-1"></i>Tampil/Sembunyi
            </button>
        </div>
    </div>
    <div id="guruMlRekapCollapse" class="collapse show">
        <div class="card-body bg-light" id="guruMlRekapBody">
            <div class="text-center py-3 text-muted small">Memuat Analisis Machine Learning Periode Rekap...</div>
        </div>
    </div>
</div>

<!-- Tabel Rekap -->
<div class="sdm-card">
    <div class="sdm-card-header">
        <h6 class="mb-0 fw-bold"><i class="bi bi-table text-success me-2"></i>Daftar Rekapitulasi Kehadiran Guru</h6>
        <span class="badge bg-primary-subtle text-primary rounded-pill px-3"><?= count($rekap_bulanan) ?> Guru</span>
    </div>
    <div class="table-responsive">
        <table id="rekapTable" class="table table-bordered table-striped sdm-table mb-0">
            <thead class="table-dark">
                <tr>
                    <th>No</th>
                    <th style="text-align: left;">Nama Guru</th>
                    <th style="text-align: left;">Daftar Ruangan (<?= date('d M Y', strtotime($filter_mulai)) ?> - <?= date('d M Y', strtotime($filter_akhir)) ?>)</th>
                    <th>Kewajiban/minggu</th>
                    <th>Realisasi Total</th>
                    <th>Target Total</th>
                    <th>% Kehadiran</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rekap_bulanan)): ?>
                    <tr>
                        <td colspan="8" class="text-center text-muted py-4">Tidak ada data rekapitulasi untuk rentang tanggal yang dipilih.</td>
                    </tr>
                <?php else: ?>
                    <?php $no = 1; foreach ($rekap_bulanan as $rekap): ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td style="text-align: left;"><?= sdm_h($rekap['nama_guru']) ?></td>
                            <td style="text-align: left;"><?= sdm_h($rekap['daftar_ruangan'] ?? '-') ?></td>
                            <td><?= (int)$rekap['jumlah_kelas'] ?> kelas/minggu</td>
                            <td><strong class="text-primary"><?= (int)$rekap['jumlah_kehadiran'] ?> kelas</strong></td>
                            <td><strong class="text-secondary"><?= (int)$rekap['total_kehadiran_seharusnya'] ?> kelas</strong></td>
                            <td>
                                <strong class="<?= $rekap['persentase_kehadiran'] >= 80 ? 'text-success' : ($rekap['persentase_kehadiran'] >= 60 ? 'text-warning' : 'text-danger') ?>">
                                    <?= sdm_h($rekap['persentase_kehadiran']) ?>%
                                </strong>
                            </td>
                            <td>
                                <div class="d-flex justify-content-center gap-1">
                                    <button type="button" class="btn btn-sm btn-info text-white py-1 px-2" data-bs-toggle="modal" data-bs-target="#detailModal<?= (int)$rekap['id_guru'] ?>">
                                        <i class="fas fa-eye"></i> Detail
                                    </button>
                                    <button type="button" class="btn btn-sm btn-danger py-1 px-2" onclick="printModal('detailModal<?= (int)$rekap['id_guru'] ?>')">
                                        <i class="fas fa-print"></i> Cetak
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Detail Jadwal per Guru -->
<?php
if (!empty($rekap_bulanan)):
    $stmt_detail = $conn->prepare("
        SELECT
            tg.tanggal,
            tg.ruangan AS nama_ruangan,
            tg.dibuat_pada,
            tg.nama_mapel,
            k.nama_kelas,
            CASE WHEN tg.status_tugas IN ('Tidak Ada', 'Diberikan') THEN 'Hadir' ELSE 'Tidak Hadir' END AS status_kehadiran
        FROM tugas_guru tg
        LEFT JOIN tb_kelas k ON tg.id_kelas = k.id_kelas
        WHERE tg.id_guru = ?
          AND DATE(tg.tanggal) BETWEEN ? AND ?
        ORDER BY tg.tanggal ASC, tg.dibuat_pada ASC
    ");
    foreach ($rekap_bulanan as $rekap):
        $gid = (int)$rekap['id_guru'];
        $detail_rows = [];
        if ($stmt_detail) {
            $stmt_detail->bind_param('iss', $gid, $filter_mulai, $filter_akhir);
            $stmt_detail->execute();
            $res_det = $stmt_detail->get_result();
            while ($dr = $res_det->fetch_assoc()) {
                $detail_rows[] = $dr;
            }
        }
?>
<div class="modal fade" id="detailModal<?= $gid ?>" tabindex="-1" aria-labelledby="detailModalLabel<?= $gid ?>" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="detailModalLabel<?= $gid ?>">Detail Jadwal Mengajar - <?= sdm_h($rekap['nama_guru']) ?> (<?= date('d M Y', strtotime($filter_mulai)) ?> - <?= date('d M Y', strtotime($filter_akhir)) ?>)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="card mb-4">
                    <div class="card-header bg-primary text-white">
                        <h6 class="mb-0">Ringkasan Kehadiran</h6>
                    </div>
                    <div class="card-body p-0">
                        <div class="p-3 bg-light border-bottom">
                            <strong>Periode Laporan:</strong> <?= date('d M Y', strtotime($filter_mulai)) ?> - <?= date('d M Y', strtotime($filter_akhir)) ?>
                        </div>
                        <table class="table table-bordered mb-0 sdm-table">
                            <thead class="table-light">
                                <tr>
                                    <th>Kewajiban/minggu</th>
                                    <th>Realisasi Total</th>
                                    <th>% Kehadiran</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td><?= (int)$rekap['jumlah_kelas'] ?> kelas/minggu</td>
                                    <td><strong class="text-primary"><?= (int)$rekap['jumlah_kehadiran'] ?> kelas</strong></td>
                                    <td>
                                        <strong class="<?= $rekap['persentase_kehadiran'] >= 80 ? 'text-success' : ($rekap['persentase_kehadiran'] >= 60 ? 'text-warning' : 'text-danger') ?>">
                                            <?= sdm_h($rekap['persentase_kehadiran']) ?>%
                                        </strong>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <table class="table table-bordered table-striped sdm-table">
                    <thead class="table-primary">
                        <tr>
                            <th>No</th>
                            <th>Tanggal</th>
                            <th>Ruangan</th>
                            <th>Jam Pelajaran</th>
                            <th>Mata Pelajaran</th>
                            <th>Status Kehadiran</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($detail_rows)): ?>
                            <?php $no_detail = 1; foreach ($detail_rows as $detail): ?>
                                <tr>
                                    <td><?= $no_detail++ ?></td>
                                    <td><?= date('d M Y', strtotime($detail['tanggal'])) ?></td>
                                    <td><?= sdm_h($detail['nama_ruangan']) ?></td>
                                    <td><?= date('H:i', strtotime($detail['dibuat_pada'])) ?></td>
                                    <td><?= sdm_h($detail['nama_mapel']) ?></td>
                                    <td>
                                        <span class="badge <?= $detail['status_kehadiran'] === 'Hadir' ? 'bg-success' : 'bg-danger' ?>">
                                            <?= sdm_h($detail['status_kehadiran']) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="text-center text-muted">Tidak ada data jadwal untuk periode ini.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>
<?php
    endforeach;
    if ($stmt_detail) {
        $stmt_detail->close();
    }
endif;

$periodeLabelPrint = date('d M Y', strtotime($filter_mulai)) . ' - ' . date('d M Y', strtotime($filter_akhir));
$mlJson = json_encode($guru_ml_payload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
$mlJsVer = @filemtime(__DIR__ . '/../../assets/js/guru-monitoring-ml.js') ?: time();

$extraScripts = <<<HTML
<script>
function printModal(modalId) {
    const modal = document.getElementById(modalId);
    const modalInstance = bootstrap.Modal.getOrCreateInstance(modal);
    modalInstance.show();

    setTimeout(() => {
        const modalContent = modal.cloneNode(true);
        const printWindow = window.open('', '_blank', 'width=700,height=850');
        if (!printWindow) return;
        printWindow.document.write(`
            <!DOCTYPE html>
            <html lang="id">
            <head>
                <meta charset="UTF-8">
                <title>Cetak Jadwal Mengajar - {$periodeLabelPrint}</title>
                <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
                <style>
                    @media print {
                        body { -webkit-print-color-adjust: exact; print-color-adjust: exact; margin: 0; padding: 10px; font-size: 10px; }
                        .btn-close, .modal-footer { display: none !important; }
                        @page { size: A4 portrait; margin: 8mm; }
                        tr { page-break-inside: avoid; }
                    }
                    .modal { display: block; position: relative; }
                    .modal-dialog { margin: 0 auto; max-width: 100%; width: 100%; }
                    .modal-content { padding: 10px; }
                    .table { width: 100% !important; max-width: 100% !important; font-size: 11px; }
                    .table th, .table td { white-space: normal; word-wrap: break-word; padding: 4px !important; vertical-align: middle; line-height: 1.2; text-align: center; }
                    .table:first-of-type th, .table:first-of-type td { width: 33.33%; }
                    .container { max-width: 100% !important; width: 100%; padding: 0; }
                    h5.modal-title { font-size: 15px; margin-bottom: 10px; }
                </style>
            </head>
            <body>
                <div class="container">
                    \${modalContent.innerHTML}
                </div>
                <script>
                    window.onload = function() {
                        window.print();
                        window.onafterprint = function() {
                            window.close();
                            if (window.opener) {
                                const originalModal = window.opener.document.getElementById('\${modalId}');
                                if (originalModal) {
                                    const inst = window.opener.bootstrap.Modal.getInstance(originalModal);
                                    if (inst) inst.hide();
                                }
                            }
                        };
                    };
                <\/script>
            </body>
            </html>
        `);
        printWindow.document.close();
    }, 450);
}
</script>
<script type="application/json" id="guruMlPayload">{$mlJson}</script>
<script src="../../assets/js/guru-monitoring-ml.js?v={$mlJsVer}"></script>
HTML;

sdm_render_layout_end($extraScripts);
