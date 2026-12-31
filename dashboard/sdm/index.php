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

// =========================================================================
// EXPORT EXCEL (.xlsx) — HARIAN & REKAP RENTANG TANGGAL
// =========================================================================
if (isset($_GET['export'])) {
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();

    if ($_GET['export'] === 'harian') {
        $filter_tanggal = $_GET['tanggal'] ?? date('Y-m-d');
        $filter_guru = trim($_GET['nama_guru'] ?? '');
        $filter_ruangan = trim($_GET['ruangan'] ?? '');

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
    } elseif ($_GET['export'] === 'rekap') {
        $filter_mulai = $_GET['tanggal_mulai'] ?? date('Y-m-01');
        $filter_akhir = $_GET['tanggal_akhir'] ?? date('Y-m-t');

        $stmt_hari_export = $conn->prepare("
            SELECT COUNT(DISTINCT DATE(tanggal)) AS total_hari_kerja
            FROM tugas_guru
            WHERE DATE(tanggal) BETWEEN ? AND ?
              AND DAYOFWEEK(tanggal) BETWEEN 2 AND 6
        ");
        $stmt_hari_export->bind_param('ss', $filter_mulai, $filter_akhir);
        $stmt_hari_export->execute();
        $row_hari_export = $stmt_hari_export->get_result()->fetch_assoc();
        $total_hari_kerja_export = (int)($row_hari_export['total_hari_kerja'] ?? 0);
        $stmt_hari_export->close();

        $jumlah_minggu_penuh_export = (int)floor($total_hari_kerja_export / 5);
        $sisa_hari_kerja_export = $total_hari_kerja_export % 5;

        $sql_rekap = "SELECT
                        g.id_guru,
                        g.nama_guru,
                        g.jumlah_kelas,
                        COALESCE(SUM(t.jumlah_kehadiran), 0) AS jumlah_kehadiran,
                        $total_hari_kerja_export AS total_hari_kerja,
                        $jumlah_minggu_penuh_export AS jumlah_minggu_penuh,
                        $sisa_hari_kerja_export AS sisa_hari_kerja,
                        (g.jumlah_kelas * $jumlah_minggu_penuh_export) + ($sisa_hari_kerja_export * (g.jumlah_kelas / 5)) AS total_kehadiran_seharusnya,
                        GROUP_CONCAT(DISTINCT t.daftar_ruangan ORDER BY t.daftar_ruangan SEPARATOR ', ') AS daftar_ruangan,
                        COALESCE(ROUND(
                            (COALESCE(SUM(t.jumlah_kehadiran), 0) /
                            NULLIF((g.jumlah_kelas * $jumlah_minggu_penuh_export) + ($sisa_hari_kerja_export * (g.jumlah_kelas / 5)), 0)) * 100, 2), 0) AS persentase_kehadiran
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
        $rows_export = $stmt_rekap->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt_rekap->close();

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
        $jumlah_guru = count($rows_export);

        foreach ($rows_export as $rekap) {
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
}

// =========================================================================
// FILTER & QUERY DATA HARIAN
// =========================================================================
$filter_tanggal = $_GET['tanggal'] ?? date('Y-m-d');
$filter_guru    = trim($_GET['nama_guru'] ?? '');
$filter_ruangan = trim($_GET['ruangan'] ?? '');
$active_tab     = (isset($_GET['tab']) && $_GET['tab'] === 'rekap') ? 'rekap' : 'harian';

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

// =========================================================================
// QUERY REKAPITULASI RENTANG TANGGAL
// =========================================================================
$rekap_bulanan = [];
$filter_mulai = $_GET['tanggal_mulai'] ?? date('Y-m-01', strtotime($filter_tanggal));
$filter_akhir = $_GET['tanggal_akhir'] ?? date('Y-m-t', strtotime($filter_tanggal));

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
$result_rekap = $stmt_rekap->get_result();
if ($result_rekap) {
    $rekap_bulanan = $result_rekap->fetch_all(MYSQLI_ASSOC);
}
$stmt_rekap->close();

$avg_kehadiran_per_week = 0;
$avg_persentase_per_week = 0;
if (!empty($rekap_bulanan)) {
    $guru_dengan_kehadiran = array_filter($rekap_bulanan, function ($row) {
        return (float)$row['jumlah_kehadiran'] > 0;
    });
    $total_kehadiran = array_sum(array_map(function ($row) {
        return (float)$row['jumlah_kehadiran'];
    }, $guru_dengan_kehadiran));
    $total_persentase = array_sum(array_map(function ($row) {
        return (float)$row['persentase_kehadiran'];
    }, $guru_dengan_kehadiran));
    $jumlah_data_kehadiran = count($guru_dengan_kehadiran);

    $avg_kehadiran_per_week = $jumlah_data_kehadiran > 0 ? round($total_kehadiran / $jumlah_data_kehadiran, 2) : 0;
    $avg_persentase_per_week = $jumlah_data_kehadiran > 0 ? round($total_persentase / $jumlah_data_kehadiran, 2) : 0;
}

// =========================================================================
// PAYLOAD ANALISIS MACHINE LEARNING & LAPORAN KEPALA SEKOLAH
// =========================================================================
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
    'filter_tanggal'   => $filter_tanggal,
    'filter_mulai'     => $filter_mulai,
    'filter_akhir'     => $filter_akhir,
    'total_hari_kerja' => $total_hari_kerja,
    'daily' => [
        'total_sesi'    => $ml_daily_sesi,
        'total_guru'    => count($ml_daily_guru_set),
        'total_ruangan' => count($roomMappings),
        'jml_diberikan' => $ml_daily_diberikan,
        'jml_tidak_ada' => $ml_daily_tidak_ada,
        'no_task_list'  => array_slice($ml_no_task_list, 0, 15),
    ],
    'trend'       => $ml_trend_rows,
    'rekap_trend' => $ml_rekap_trend_rows,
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
        min-height: 145px;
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
        margin-bottom: 0.7rem;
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
        font-size: clamp(1.55rem, 2vw, 2.25rem);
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

sdm_render_layout_start('Dashboard SDM & Monitoring Guru', $active_tab, $extraHead);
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
        <h3 class="fw-bold mb-1">Dashboard SDM &amp; Monitoring Kehadiran Guru</h3>
        <p class="mb-0 small opacity-75">Pantau mapping guru harian per ruangan, rekapitulasi kehadiran rentang tanggal, analisis ML kinerja, dan laporan Kepala Sekolah.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="kepegawaian.php" class="btn btn-light text-success fw-bold rounded-3 px-3">
            <i class="bi bi-person-badge-fill me-1"></i> Data Kepegawaian
        </a>
        <a href="?tab=rekap&tanggal_mulai=<?= urlencode($filter_mulai) ?>&tanggal_akhir=<?= urlencode($filter_akhir) ?>&export=rekap" class="btn btn-warning fw-bold text-dark rounded-3 px-3">
            <i class="fas fa-file-excel me-1"></i> Export Rekap Excel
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
                    <span class="label">Total Guru Terdaftar</span>
                    <div class="icon-wrap bg-warning bg-opacity-10 text-warning">
                        <i class="fas fa-users"></i>
                    </div>
                </div>
                <p class="value"><?= number_format(count($rekap_bulanan)) ?></p>
                <div class="meta">Hari kerja terdata: <?= number_format($total_hari_kerja) ?> hari</div>
            </div>
        </div>
    </div>
</div>

<!-- Navigasi Tab -->
<ul class="nav nav-tabs" id="sdmTab" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link fw-semibold <?= $active_tab === 'harian' ? 'active' : '' ?>" id="harian-tab" data-bs-toggle="tab" data-bs-target="#harian-tab-pane" type="button" role="tab" aria-controls="harian-tab-pane" aria-selected="<?= $active_tab === 'harian' ? 'true' : 'false' ?>">
            <i class="bi bi-geo-alt-fill me-1"></i>Mapping Guru Harian
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link fw-semibold <?= $active_tab === 'rekap' ? 'active' : '' ?>" id="rekap-tab" data-bs-toggle="tab" data-bs-target="#rekap-tab-pane" type="button" role="tab" aria-controls="rekap-tab-pane" aria-selected="<?= $active_tab === 'rekap' ? 'true' : 'false' ?>">
            <i class="bi bi-calendar2-week-fill me-1"></i>Rekapitulasi Rentang Tanggal
        </button>
    </li>
</ul>

<!-- Konten Tab -->
<div class="tab-content" id="sdmTabContent">
    <!-- Tab Mapping Guru Harian -->
    <div class="tab-pane fade <?= $active_tab === 'harian' ? 'show active' : '' ?>" id="harian-tab-pane" role="tabpanel" aria-labelledby="harian-tab" tabindex="0">
        <div class="p-3 p-md-4 border border-top-0 rounded-bottom bg-white shadow-sm">
            <h5 class="fw-bold mb-3">📍 Mapping Guru Harian &mdash; Laporan Berdasarkan Ruangan Kelas (<?= date('d F Y', strtotime($filter_tanggal)) ?>)</h5>

            <div class="card mb-4 border shadow-none">
                <div class="card-header bg-light">
                    <h6 class="mb-0 fw-bold"><i class="fas fa-search me-2 text-success"></i>Pencarian</h6>
                </div>
                <div class="card-body">
                    <form method="GET" action="index.php">
                        <input type="hidden" name="tab" value="harian">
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
                                <a href="index.php?tab=harian" class="btn btn-secondary w-100"><i class="fas fa-sync-alt me-1"></i>Reset</a>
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
    </div>

    <!-- Tab Rekapitulasi Rentang Tanggal -->
    <div class="tab-pane fade <?= $active_tab === 'rekap' ? 'show active' : '' ?>" id="rekap-tab-pane" role="tabpanel" aria-labelledby="rekap-tab" tabindex="0">
        <div class="p-3 p-md-4 border border-top-0 rounded-bottom bg-white shadow-sm">
            <h5 class="fw-bold mb-3">🗓️ Rekapitulasi Kehadiran &amp; Mapping Guru</h5>

            <div class="card mb-4 border shadow-none">
                <div class="card-header bg-light">
                    <h6 class="mb-0 fw-bold"><i class="fas fa-calendar-alt me-2 text-success"></i>Pilih Rentang Tanggal</h6>
                </div>
                <div class="card-body">
                    <form method="GET" action="index.php">
                        <input type="hidden" name="tab" value="rekap">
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
$mlJson = json_encode($guru_ml_payload, JSON_UNESCAPED_UNICODE);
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
