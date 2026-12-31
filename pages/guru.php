<?php
session_start();
error_reporting(E_ALL);
// Jangan tampilkan error ke pengunjung halaman admin; cukup dicatat di log server
ini_set('display_errors', 0);
ini_set('log_errors', 1);

include '../config/koneksi.php';

// --- NEW: EXPORT LOGIC (Dependencies moved to top) ---
require '../vendor/autoload.php';
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

// Cek autentikasi admin -- dipindah ke atas file supaya blok export di bawahnya ikut terlindungi
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header("Location: ../login.php");
    exit;
}

// Check database connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// --- NEW: EXPORT LOGIC ---
if (isset($_GET['export'])) {
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();

    if ($_GET['export'] === 'harian') {
        // Get filters
        $filter_tanggal = $_GET['tanggal'] ?? date('Y-m-d');
        $filter_guru = $_GET['nama_guru'] ?? '';
        $filter_ruangan = $_GET['ruangan'] ?? '';

        // Build query (same as the display one)
        $sql = "SELECT 
                    tg.ruangan, 
                    tg.nama_guru, 
                    tg.nama_mapel, 
                    tg.status_tugas, 
                    MAX(tg.dibuat_pada) as dibuat_pada,
                    k.nama_kelas 
                FROM tugas_guru tg
                LEFT JOIN tb_kelas k ON tg.id_kelas = k.id_kelas
                WHERE tg.ruangan IS NOT NULL AND tg.ruangan != ''";
        $conditions = [];
        $params = [];
        $types = '';
        $conditions[] = "DATE(tg.dibuat_pada) = ?";
        $params[] = $filter_tanggal;
        $types .= 's';
        if (!empty($filter_guru)) {
            $conditions[] = "tg.nama_guru LIKE ?";
            $params[] = "%" . $filter_guru . "%";
            $types .= 's';
        }
        if (!empty($filter_ruangan)) {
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

        // Set Headers
        $sheet->setCellValue('A1', 'Laporan Guru Harian');
        $sheet->mergeCells('A1:F1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->setCellValue('A2', 'Tanggal: ' . date('d F Y', strtotime($filter_tanggal)));
        $sheet->mergeCells('A2:F2');
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $headers = ['No Ruangan', 'Nama Guru', 'Mata Pelajaran', 'Status Tugas', 'Kelas', 'Jam Pelajaran'];
        $sheet->fromArray($headers, NULL, 'A4');
        $sheet->getStyle('A4:F4')->getFont()->setBold(true);

        // Populate data
        $rowNum = 5;
        $roomMappings = [];
        while ($row = $result->fetch_assoc()) {
            $roomKey = $row['ruangan'];
            if (!isset($roomMappings[$roomKey])) {
                $roomMappings[$roomKey] = [];
            }
            $roomMappings[$roomKey][] = $row;
        }

        foreach ($roomMappings as $room => $teachers) {
            $startRow = $rowNum;
            foreach ($teachers as $index => $teacherData) {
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

        foreach (range('A', 'G') as $col) { $sheet->getColumnDimension($col)->setAutoSize(true); }

        $filename = 'laporan_harian_guru_' . $filter_tanggal . '.xlsx';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $filename . '"');
        header('Cache-Control: max-age=0');
        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;

    } elseif ($_GET['export'] === 'rekap') {
        $filter_mulai = $_GET['tanggal_mulai'] ?? date('Y-m-01');
        $filter_akhir = $_GET['tanggal_akhir'] ?? date('Y-m-t');

                // LOGIKA MINGGUAN BARU UNTUK EXPORT
                // 1. Hitung total hari kerja (Senin-Jumat) dalam rentang tanggal
                $stmt_hari_export = $conn->prepare("SELECT COUNT(DISTINCT DATE(tanggal)) as total_hari_kerja 
                              FROM tugas_guru 
                              WHERE DATE(tanggal) BETWEEN ? AND ? 
                              AND DAYOFWEEK(tanggal) BETWEEN 2 AND 6");
                $stmt_hari_export->bind_param('ss', $filter_mulai, $filter_akhir);
                $stmt_hari_export->execute();
                $res_hari_export = $stmt_hari_export->get_result();
                $row_hari_export = $res_hari_export->fetch_assoc();
                $total_hari_kerja_export = $row_hari_export['total_hari_kerja'] ?? 0;

                // 2. Hitung minggu penuh dan sisa hari kerja sesuai permintaan
                $jumlah_minggu_penuh_export = floor($total_hari_kerja_export / 5); // 5 hari kerja/minggu
                $sisa_hari_kerja_export = $total_hari_kerja_export % 5;

                // 3. Query utama export
                $sql_rekap = "SELECT
                                                g.id_guru,
                                                g.nama_guru,
                                                g.jumlah_kelas, -- Jumlah kewajiban kelas/minggu (tetap 10 kelas/minggu)
                                                COALESCE(SUM(t.jumlah_kehadiran), 0) AS jumlah_kehadiran,
                                                $total_hari_kerja_export AS total_hari_kerja,
                                                $jumlah_minggu_penuh_export AS jumlah_minggu_penuh,
                                                $sisa_hari_kerja_export AS sisa_hari_kerja,
                                                -- Total kehadiran yang seharusnya: (minggu penuh × 10) + (sisa hari × 2)
                                                (g.jumlah_kelas * $jumlah_minggu_penuh_export) + ($sisa_hari_kerja_export * (g.jumlah_kelas / 5)) AS total_kehadiran_seharusnya,
                                                GROUP_CONCAT(DISTINCT t.daftar_ruangan ORDER BY t.daftar_ruangan SEPARATOR ', ') AS daftar_ruangan,
                                                -- Rumus persentase: (Total Kehadiran Realisasi ÷ Total Kehadiran Seharusnya) × 100%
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
                                                        AND DAYOFWEEK(tanggal) BETWEEN 2 AND 6 -- Hanya hitung hari kerja Senin-Jumat
                                                    GROUP BY id_guru, DATE(tanggal)
                                                ) t ON t.id_guru = g.id_guru
                                            GROUP BY g.id_guru, g.nama_guru, g.jumlah_kelas
                                            ORDER BY g.nama_guru ASC";
        $stmt_rekap = $conn->prepare($sql_rekap);
// Hanya 2 parameter string! Tetap aman
$stmt_rekap->bind_param('ss', $filter_mulai, $filter_akhir);
        $stmt_rekap->execute();
        $result_rekap = $stmt_rekap->get_result();

        $sheet->setCellValue('A1', 'Rekapitulasi Kehadiran & Mapping Guru')->mergeCells('A1:G1')->getStyle('A1')->getFont()->setBold(true)->setSize(16);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->setCellValue('A2', 'Periode: ' . date('d M Y', strtotime($filter_mulai)) . ' - ' . date('d M Y', strtotime($filter_akhir)))->mergeCells('A2:G2');
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $headers = ['No', 'Nama Guru', 'Daftar Ruangan', 'Kewajiban/minggu', 'Realisasi Total (Kelas)', 'Target Total (Kelas)', '% Kehadiran', 'Total Hari Kerja', 'Minggu Penuh', 'Sisa Hari Kerja'];
        $sheet->fromArray($headers, NULL, 'A4')->getStyle('A4:G4')->getFont()->setBold(true);

        $rowNum = 5; $no = 1;
        while ($rekap = $result_rekap->fetch_assoc()) {
            $persentase = (float)$rekap['persentase_kehadiran'];
            
            // Tentukan warna berdasarkan persentase
            if ($persentase >= 80) {
                $fillColor = new \PhpOffice\PhpSpreadsheet\Style\Color('009933'); // Hijau (success)
            } elseif ($persentase >= 60) {
                $fillColor = new \PhpOffice\PhpSpreadsheet\Style\Color('FF9900'); // Kuning (warning)
            } else {
                $fillColor = new \PhpOffice\PhpSpreadsheet\Style\Color('CC0000'); // Merah (danger)
            }
            
            $sheet->setCellValue('A' . $rowNum, $no++);
            $sheet->setCellValue('B' . $rowNum, $rekap['nama_guru']);
            $sheet->setCellValue('C' . $rowNum, $rekap['daftar_ruangan']);
            $sheet->setCellValue('D' . $rowNum, (int)$rekap['jumlah_kelas']);
            $sheet->setCellValue('E' . $rowNum, (int)$rekap['jumlah_kehadiran']);
            $sheet->setCellValue('F' . $rowNum, (int)$rekap['total_kehadiran_seharusnya']);
            $sheet->setCellValue('G' . $rowNum, $rekap['persentase_kehadiran'] . '%');
            
            // Terapkan warna pada kolom persentase (kolom G)
            $sheet->getStyle('G' . $rowNum)->getFont()->setColor($fillColor)->setBold(true);
            
            $rowNum++;
        }
        
        // --- TAMBAHKAN BARIS RINGKASAN DI AKHIR TABEL ---
        $sheet->setCellValue('A' . $rowNum, '');
        $sheet->setCellValue('B' . $rowNum, '')->mergeCells('B' . $rowNum.':C' . $rowNum); // Kosongkan kolom B-C
        $sheet->setCellValue('D' . $rowNum, 'TOTAL / RATA-RATA');
        $sheet->getStyle('D' . $rowNum)->getFont()->setBold(true);
        
        // Hitung total realisasi dan rata-rata persentase
        $stmt_rekap->execute();
        $result_rekap = $stmt_rekap->get_result();
        $total_realisasi = 0;
        $total_persentase = 0;
        $jumlah_guru = 0;
        
        while ($row = $result_rekap->fetch_assoc()) {
            $total_realisasi += (int)$row['jumlah_kehadiran'];
            $total_persentase += (float)$row['persentase_kehadiran'];
            $jumlah_guru++;
        }
        
        $avg_persentase = $jumlah_guru > 0 ? round($total_persentase / $jumlah_guru, 2) : 0;
        
        // Isi nilai ke dalam sel
        $sheet->setCellValue('E' . $rowNum, $total_realisasi . ' kelas'); // Total Kehadiran Realisasi
        $sheet->getStyle('E' . $rowNum)->getFont()->setBold(true)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('0066CC')); // Warna biru
        
        $sheet->setCellValue('F' . $rowNum, '');
        $sheet->setCellValue('G' . $rowNum, $avg_persentase . '%'); // Rata-rata Persentase
        $sheet->getStyle('G' . $rowNum)->getFont()->setBold(true);
        
        // Tentukan warna untuk rata-rata persentase
        if ($avg_persentase >= 80) {
            $sheet->getStyle('G' . $rowNum)->getFont()->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('009933'));
        } elseif ($avg_persentase >= 60) {
            $sheet->getStyle('G' . $rowNum)->getFont()->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('FF9900'));
        } else {
            $sheet->getStyle('G' . $rowNum)->getFont()->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('CC0000'));
        }
        
        // Tambahkan border pada baris ringkasan
        $sheet->getStyle('D' . $rowNum.':G' . $rowNum)->getBorders()->getAllBorders()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);

        // Atur lebar kolom otomatis setelah semua cell dibuat
        foreach (range('A', 'G') as $col) { 
            $sheet->getColumnDimension($col)->setAutoSize(true); 
        }

        $filename = 'rekap_guru_' . $filter_mulai . '_sd_' . $filter_akhir . '.xlsx';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $filename . '"');
        header('Cache-Control: max-age=0');
        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }
}

// (Cek autentikasi admin + koneksi database sudah dipindah ke atas file, sebelum blok export)

// --- PERUBAHAN: Logika Filter Pencarian ---
// Ambil nilai filter dari GET request, dengan nilai default
$filter_tanggal = $_GET['tanggal'] ?? date('Y-m-d');
$filter_guru = $_GET['nama_guru'] ?? '';
$filter_ruangan = $_GET['ruangan'] ?? '';

// Bangun query secara dinamis dan aman
// --- PERBAIKAN: Mengelompokkan data per menit untuk menghindari duplikat ---
$sql = "SELECT 
            tg.ruangan, 
            tg.nama_guru, 
            tg.nama_mapel, 
            tg.status_tugas, 
            MAX(tg.dibuat_pada) as dibuat_pada, -- Ambil waktu terbaru dalam grup
            k.nama_kelas 
        FROM tugas_guru tg
        LEFT JOIN tb_kelas k ON tg.id_kelas = k.id_kelas
        WHERE tg.ruangan IS NOT NULL AND tg.ruangan != ''";
$conditions = [];
$params = [];
$types = '';

// Selalu filter berdasarkan tanggal
$conditions[] = "DATE(tg.dibuat_pada) = ?";
$params[] = $filter_tanggal;
$types .= 's';

// Tambahkan filter nama guru jika ada
if (!empty($filter_guru)) {
    $conditions[] = "tg.nama_guru LIKE ?";
    $params[] = "%" . $filter_guru . "%";
    $types .= 's';
}

// Tambahkan filter ruangan jika ada
if (!empty($filter_ruangan)) {
    $conditions[] = "tg.ruangan LIKE ?";
    $params[] = "%" . $filter_ruangan . "%";
    $types .= 's';
}

// --- PERBAIKAN: GROUP BY per menit dan ORDER BY waktu yang diagregasi ---
$sql .= " AND " . implode(" AND ", $conditions) . " 
        GROUP BY 
            tg.ruangan, 
            tg.nama_guru, 
            tg.nama_mapel, 
            tg.status_tugas, 
            k.nama_kelas, 
            FLOOR(UNIX_TIMESTAMP(tg.dibuat_pada) / 1800) -- Group by 30-minute intervals (1800 detik)
        ORDER BY 
            LENGTH(tg.ruangan), 
            tg.ruangan, 
            MAX(tg.dibuat_pada) ASC";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

if (!$result) {
    die("Query failed: " . $conn->error);
}

// Initialize array for room mappings
$roomMappings = [];
while ($row = $result->fetch_assoc()) {
    $roomKey = $row['ruangan'];
    if (!isset($roomMappings[$roomKey])) {
        $roomMappings[$roomKey] = [];
    }
    $roomMappings[$roomKey][] = [
        'nama_guru' => $row['nama_guru'],
        'nama_mapel' => $row['nama_mapel'],
        'status_tugas' => $row['status_tugas'],
        'nama_kelas' => $row['nama_kelas'],
        'jam_pelajaran' => date('H:i', strtotime($row['dibuat_pada']))
    ];
}

// --- FITUR BARU: Logika Rekapitulasi Bulanan ---
$rekap_bulanan = [];
// Ambil filter rentang tanggal, jika tidak ada, gunakan awal dan akhir bulan dari tanggal harian
$filter_mulai = $_GET['tanggal_mulai'] ?? date('Y-m-01', strtotime($filter_tanggal));
$filter_akhir = $_GET['tanggal_akhir'] ?? date('Y-m-t', strtotime($filter_tanggal));

// Query untuk rekap bulanan
// Query rekapitulasi dijalankan setiap kali halaman dibuka: tabel rekap DAN kartu
// statistik di atas memakai data ini, jadi tidak boleh bergantung pada tab aktif

// 🔥 LOGIKA MINGGUAN BARU: Prehitung hari kerja di PHP dulu (tidak merusak parameter binding)
// 1. Hitung total hari kerja (Senin-Jumat) dalam rentang tanggal
$stmt_hari = $conn->prepare("SELECT COUNT(DISTINCT DATE(tanggal)) as total_hari_kerja 
                              FROM tugas_guru 
                              WHERE DATE(tanggal) BETWEEN ? AND ? 
                              AND DAYOFWEEK(tanggal) BETWEEN 2 AND 6");
$stmt_hari->bind_param('ss', $filter_mulai, $filter_akhir);
$stmt_hari->execute();
$res_hari = $stmt_hari->get_result();
$row_hari = $res_hari->fetch_assoc();
$total_hari_kerja = $row_hari['total_hari_kerja'] ?? 0;

// 2. Hitung minggu penuh dan sisa hari kerja sesuai permintaan Anda
$jumlah_minggu_penuh = floor($total_hari_kerja / 5); // 5 hari kerja/minggu
$sisa_hari_kerja = $total_hari_kerja % 5;

// 3. Query utama TIDAK membutuhkan subquery berulang, karena nilai sudah dihitung di PHP!
$sql_rekap = "SELECT
                                g.id_guru,
                                g.nama_guru,
                                g.jumlah_kelas, -- Jumlah kewajiban kelas/minggu (tetap 10 kelas/minggu)
                                COALESCE(SUM(t.jumlah_kehadiran), 0) AS jumlah_kehadiran,
                                $total_hari_kerja AS total_hari_kerja,
                                $jumlah_minggu_penuh AS jumlah_minggu_penuh,
                                $sisa_hari_kerja AS sisa_hari_kerja,
                                -- Total kehadiran yang seharusnya: (minggu penuh × 10) + (sisa hari × 2)
                                (g.jumlah_kelas * $jumlah_minggu_penuh) + ($sisa_hari_kerja * (g.jumlah_kelas / 5)) AS total_kehadiran_seharusnya,
                                GROUP_CONCAT(DISTINCT t.daftar_ruangan ORDER BY t.daftar_ruangan SEPARATOR ', ') AS daftar_ruangan,
                                -- Rumus persentase: (Total Kehadiran Realisasi ÷ Total Kehadiran Seharusnya) × 100%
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
// Hanya 2 parameter string! Tetap aman, tidak ada masalah binding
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
        return (float) $row['jumlah_kehadiran'] > 0;
    });

    $total_kehadiran = array_sum(array_map(function ($row) {
        return (float) $row['jumlah_kehadiran'];
    }, $guru_dengan_kehadiran));
    $total_persentase = array_sum(array_map(function ($row) {
        return (float) $row['persentase_kehadiran'];
    }, $guru_dengan_kehadiran));

    // Hitung jumlah hari kerja (Senin-Jumat) dalam rentang tanggal
    $start = new DateTime($filter_mulai);
    $end = new DateTime($filter_akhir);
    $interval = new DateInterval('P1D');
    $date_range = new DatePeriod($start, $interval, $end->modify('+1 day'));
    
    $working_days = 0;
    foreach ($date_range as $date) {
        $day_of_week = $date->format('N'); // 1=Senin, 5=Jumat
        if ($day_of_week >= 1 && $day_of_week <= 5) {
            $working_days++;
        }
    }
    
    $weeks_count = max(1, (int) ceil($working_days / 5)); // 5 hari kerja = 1 minggu
    $jumlah_data_kehadiran = count($guru_dengan_kehadiran);

    $avg_kehadiran_per_week = $jumlah_data_kehadiran > 0 ? round($total_kehadiran / $jumlah_data_kehadiran, 2) : 0;
    $avg_persentase_per_week = $jumlah_data_kehadiran > 0 ? round($total_persentase / $jumlah_data_kehadiran, 2) : 0;
}

// ===== DATA TAMBAHAN UNTUK ANALISIS MACHINE LEARNING & LAPORAN KEPALA SEKOLAH =====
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
                'ruangan' => $rm_key,
                'nama_guru' => $td['nama_guru'],
                'kelas' => $td['nama_kelas'] ?? '-',
                'jam' => $td['jam_pelajaran'],
            ];
        }
    }
}

// Tren 14 hari kerja terakhir sampai $filter_tanggal untuk Deteksi Anomali (Z-Score)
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
} catch (Throwable $e) {}

// Tren harian dalam rentang tanggal Rekap ($filter_mulai s.d. $filter_akhir)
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
} catch (Throwable $e) {}

$guru_ml_payload = [
    'filter_tanggal' => $filter_tanggal,
    'filter_mulai'   => $filter_mulai,
    'filter_akhir'   => $filter_akhir,
    'total_hari_kerja' => (int)$total_hari_kerja,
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
// --- PERUBAHAN: Logika untuk Tab Aktif ---
$active_tab = $_GET['tab'] ?? 'harian';

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Guru</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .table th, .table td {
            text-align: center;
            vertical-align: middle;
        }
        .room-table {
            margin-bottom: 3rem;
        }
        .stat-card {
            border: 0;
            border-radius: 18px;
            background: linear-gradient(135deg, #ffffff 0%, #f4f9ff 100%);
            box-shadow: 0 8px 22px rgba(15, 23, 42, 0.08);
            border: 1px solid rgba(13, 110, 253, 0.08);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
            min-height: 155px;
        }
        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 28px rgba(15, 23, 42, 0.12);
        }
        .stat-card .card-body {
            display: flex;
            flex-direction: column;
            justify-content: center;
            height: 100%;
            padding: 1.25rem 1.3rem;
        }
        .stat-card .top-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-bottom: 0.9rem;
        }
        .stat-card .label {
            font-size: 0.8rem;
            letter-spacing: 0.02em;
            color: #64748b;
            font-weight: 700;
            text-transform: none;
            line-height: 1.4;
            max-width: 78%;
        }
        .stat-card .icon-wrap {
            width: 48px;
            height: 48px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.15rem;
            flex-shrink: 0;
        }
        .stat-card .value-block {
            display: flex;
            align-items: baseline;
            justify-content: center;
            text-align: center;
            gap: 0.35rem;
        }
        .stat-card .value {
            font-size: clamp(1.7rem, 2vw, 2.6rem);
            font-weight: 800;
            margin: 0;
            color: #0f172a;
            line-height: 1.1;
        }
        .stat-card .meta {
            font-size: 0.8rem;
            color: #64748b;
            text-align: center;
            margin-top: 0.35rem;
            font-weight: 600;
        }
        .stats-wrap {
            max-width: 960px;
            margin: 0 auto 1.5rem auto;
        }
    </style>
</head>
<body>
    <div class="container-fluid mt-4">
        <h3 class="mb-4">Laporan Guru</h3>

        <div class="row g-3 mb-4 stats-wrap">
            <div class="col-md-6">
                <div class="card stat-card h-100">
                    <div class="card-body">
                        <div class="top-row">
                            <span class="label">Total Kehadiran Realisasi</span>
                            <div class="icon-wrap bg-primary bg-opacity-10 text-primary">
                                <i class="fas fa-user-check"></i>
                            </div>
                        </div>
                        <div class="value-block">
                            <p class="value"><?= number_format($avg_kehadiran_per_week, 2) ?></p>
                        </div>
                        <div class="meta">Total kelas yang diajar</div>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card stat-card h-100">
                    <div class="card-body">
                        <div class="top-row">
                            <span class="label">Rata-rata Persentase Kehadiran</span>
                            <div class="icon-wrap bg-success bg-opacity-10 text-success">
                                <i class="fas fa-chart-line"></i>
                            </div>
                        </div>
                        <div class="value-block">
                            <p class="value"><?= number_format($avg_persentase_per_week, 2) ?>%</p>
                        </div>
                        <div class="meta">Dari total kewajiban mengajar</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Navigasi Tab -->
        <ul class="nav nav-tabs" id="myTab" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link <?= $active_tab === 'harian' ? 'active' : '' ?>" id="harian-tab" data-bs-toggle="tab" data-bs-target="#harian-tab-pane" type="button" role="tab" aria-controls="harian-tab-pane" aria-selected="<?= $active_tab === 'harian' ? 'true' : 'false' ?>">Mapping Guru Harian</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?= $active_tab === 'rekap' ? 'active' : '' ?>" id="rekap-tab" data-bs-toggle="tab" data-bs-target="#rekap-tab-pane" type="button" role="tab" aria-controls="rekap-tab-pane" aria-selected="<?= $active_tab === 'rekap' ? 'true' : 'false' ?>">Rekapitulasi Rentang Tanggal</button>
            </li>
        </ul>

        <!-- Konten Tab -->
        <div class="tab-content" id="myTabContent">
            <!-- Tab Laporan Harian -->
            <div class="tab-pane fade <?= $active_tab === 'harian' ? 'show active' : '' ?>" id="harian-tab-pane" role="tabpanel" aria-labelledby="harian-tab" tabindex="0">
                <div class="p-3 border border-top-0 rounded-bottom bg-white">
                    <h4 class="mb-4 mt-3">📍 Mapping Guru Harian &mdash; Laporan Berdasarkan Ruangan Kelas (<?= date('d F Y', strtotime($filter_tanggal)) ?>)</h4>
                    <!-- Search Form -->
                    <div class="card mb-4 shadow-sm">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="fas fa-search me-2"></i>Pencarian</h5>
                        </div>
                        <div class="card-body">
                            <form method="GET" action="guru.php">
                                <input type="hidden" name="tab" value="harian">
                                <div class="row g-2 align-items-end">
                                    <div class="col-md">
                                        <label for="tanggal" class="form-label">Tanggal</label>
                                        <input type="date" class="form-control" id="tanggal" name="tanggal" value="<?= htmlspecialchars($filter_tanggal) ?>">
                                    </div>
                                    <div class="col-md">
                                        <label for="nama_guru" class="form-label">Nama Guru</label>
                                        <input type="text" class="form-control" id="nama_guru" name="nama_guru" placeholder="Cari nama guru..." value="<?= htmlspecialchars($filter_guru) ?>">
                                    </div>
                                    <div class="col-md">
                                        <label for="ruangan" class="form-label">Nomor Ruangan</label>
                                        <input type="text" class="form-control" id="ruangan" name="ruangan" placeholder="Cari nomor ruangan..." value="<?= htmlspecialchars($filter_ruangan) ?>">
                                    </div>
                                    <div class="col-md-auto">
                                        <button type="submit" class="btn btn-primary w-100"><i class="fas fa-search"></i> Cari</button>
                                    </div>
                                    <div class="col-md-auto">
                                        <a href="guru.php" class="btn btn-secondary w-100"><i class="fas fa-sync-alt"></i> Reset</a>
                                    </div>
                                    <div class="col-md-auto">
                                        <button type="submit" name="export" value="harian" class="btn btn-success w-100"><i class="fas fa-file-excel"></i> Export</button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Panel Analisis Machine Learning & Perkiraan Treatment (Laporan Kepala Sekolah) -->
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

                    <!-- Table for Rooms -->
                    <div class="room-table">
                        <div class="table-responsive">
                              <table class="table table-bordered table-striped">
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
                                            <td colspan="6" class="text-center">Tidak ada data laporan guru yang cocok dengan filter.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($roomMappings as $room => $teachers): ?>
                                            <?php foreach ($teachers as $index => $teacherData): ?>
                                                <tr>
                                                    <?php if ($index === 0): ?>
                                                        <td rowspan="<?= count($teachers) ?>"><?php echo htmlspecialchars($room); ?></td>
                                                    <?php endif; ?>
                                                    <td><?php echo htmlspecialchars($teacherData['nama_guru']); ?></td>
                                                    <td><?php echo htmlspecialchars($teacherData['nama_mapel']); ?></td>
                                                    <td><?php echo htmlspecialchars($teacherData['status_tugas']); ?></td>
                                                    <td><?php echo htmlspecialchars($teacherData['nama_kelas'] ?? '-'); ?></td>
                                                    <td><?php echo htmlspecialchars($teacherData['jam_pelajaran']); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tab Rekapitulasi -->
            <div class="tab-pane fade <?= $active_tab === 'rekap' ? 'show active' : '' ?>" id="rekap-tab-pane" role="tabpanel" aria-labelledby="rekap-tab" tabindex="0">
                <div class="p-3 border border-top-0 rounded-bottom bg-white">
                    <h4 class="mb-4 mt-3">🗓️ Rekapitulasi Kehadiran & Mapping Guru</h4>
                    <!-- Search Form (Date Range) -->
                    <div class="card mb-4 shadow-sm">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="fas fa-calendar-alt me-2"></i>Pilih Rentang Tanggal</h5>
                        </div>
                        <div class="card-body">
                            <form method="GET" action="guru.php">
                                <input type="hidden" name="tab" value="rekap">
                                <div class="row g-2 align-items-end">
                                    <div class="col-md">
                                        <label for="tanggal_mulai" class="form-label">Tanggal Mulai</label>
                                        <input type="date" class="form-control" id="tanggal_mulai" name="tanggal_mulai" value="<?= htmlspecialchars($filter_mulai) ?>">
                                    </div>
                                    <div class="col-md">
                                        <label for="tanggal_akhir" class="form-label">Tanggal Akhir</label>
                                        <input type="date" class="form-control" id="tanggal_akhir" name="tanggal_akhir" value="<?= htmlspecialchars($filter_akhir) ?>">
                                    </div>
                                    <div class="col-md-auto">
                                        <button type="submit" class="btn btn-primary w-100"><i class="fas fa-search"></i> Tampilkan Rekap</button>
                                    </div>
                                    <div class="col-md-auto">
                                        <button type="submit" name="export" value="rekap" class="btn btn-success w-100"><i class="fas fa-file-excel"></i> Export</button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Panel Analisis Machine Learning & Rekomendasi Treatment (Tab Rekap Rentang Tanggal) -->
                    <div class="card mb-4 border-0 shadow-sm rounded-4 overflow-hidden" style="border:1px solid #d1e7dd !important;">
                        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2 py-2 px-3" style="background:linear-gradient(125deg,#043326 0%,#065f46 100%);color:#fff;">
                            <div class="d-flex align-items-center gap-2">
                                <i class="fas fa-brain text-warning"></i>
                                <div>
                                    <div class="fw-bold" style="font-size:0.92rem;">Analisis Machine Learning &amp; Rekomendasi Treatment — Periode Rekap (Laporan ke Kepala Sekolah)</div>
                                    <div style="font-size:0.72rem;opacity:0.85;">Periode <?= htmlspecialchars($filter_mulai) ?> s.d. <?= htmlspecialchars($filter_akhir) ?> &bull; Klaster Kinerja, Tren Regresi Linear &amp; Tindak Lanjut Berjenjang</div>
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

                    <!-- Table for Monthly Recap -->
                    <div class="room-table">
                        <div class="table-responsive">
                              <style>
                                  #rekapTable td {
                                      white-space: normal;
                                      word-wrap: break-word;
                                  }
                                  #rekapTable th:nth-child(2), #rekapTable td:nth-child(2) { /* Kolom Nama Guru */
                                      min-width: 150px;
                                      max-width: 180px;
                                      text-align: left;
                                  }
                                  #rekapTable th:nth-child(3), #rekapTable td:nth-child(3) { /* Kolom Daftar Ruangan */
                                      min-width: 200px;
                                      max-width: 250px;
                                      text-align: left;
                                  }
                                  #rekapTable td {
                                      white-space: normal;
                                      word-wrap: break-word;
                                  }
                                  #rekapTable th:nth-child(2), #rekapTable td:nth-child(2) { /* Kolom Nama Guru */
                                      min-width: 200px;
                                      max-width: 220px;
                                      text-align: left;
                                  }
                                  #rekapTable th:nth-child(3), #rekapTable td:nth-child(3) { /* Kolom Daftar Ruangan */
                                      min-width: 250px;
                                      max-width: 300px;
                                      text-align: left;
                                  }
                                  #rekapTable th, #rekapTable td {
                                      vertical-align: middle;
                                  }
                              </style>
                              <table id="rekapTable" class="table table-bordered table-striped">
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
                                            <td colspan="8" class="text-center">Tidak ada data rekapitulasi untuk rentang tanggal yang dipilih.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php $no = 1; foreach ($rekap_bulanan as $rekap): ?>
                                            <tr>
                                                <td><?= $no++; ?></td>
                                                <td style="text-align: left;"><?= htmlspecialchars($rekap['nama_guru']); ?></td>
                                                <td style="text-align: left;"><?= htmlspecialchars($rekap['daftar_ruangan']); ?></td>
                                                <td><?= (int)$rekap['jumlah_kelas']; ?> kelas/minggu</td>
                                                <td><strong class="text-primary"><?= (int)$rekap['jumlah_kehadiran']; ?> kelas</strong></td>
                                                <td><strong class="text-secondary"><?= (int)$rekap['total_kehadiran_seharusnya']; ?> kelas</strong></td>
                                                <td><strong class="<?= $rekap['persentase_kehadiran'] >= 80 ? 'text-success' : ($rekap['persentase_kehadiran'] >= 60 ? 'text-warning' : 'text-danger') ?>"><?= htmlspecialchars($rekap['persentase_kehadiran']); ?>%</strong></td>
                                                <td class="d-flex gap-1">
                                                    <button type="button" class="btn btn-sm btn-info py-1 px-2" data-bs-toggle="modal" data-bs-target="#detailModal<?= $rekap['id_guru'] ?>">
                                                        <i class="fas fa-eye"></i> Detail
                                                    </button>
                                                    <button type="button" class="btn btn-sm btn-danger py-1 px-2" onclick="printModal('detailModal<?= $rekap['id_guru'] ?>')">
                                                        <i class="fas fa-print"></i> Cetak
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                            
                            <!-- Semua Modal Diletakkan Setelah Tabel -->
                            <?php if(!empty($rekap_bulanan)): ?>
                                <?php foreach ($rekap_bulanan as $rekap): ?>
                                    <!-- Modal Detail untuk Setiap Guru -->
                                    <div class="modal fade" id="detailModal<?= $rekap['id_guru'] ?>" tabindex="-1" aria-labelledby="detailModalLabel<?= $rekap['id_guru'] ?>" aria-hidden="true">
                                        <div class="modal-dialog modal-lg">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <h5 class="modal-title" id="detailModalLabel<?= $rekap['id_guru'] ?>">Detail Jadwal Mengajar - <?= htmlspecialchars($rekap['nama_guru']) ?> (<?= date('d M Y', strtotime($filter_mulai)) ?> - <?= date('d M Y', strtotime($filter_akhir)) ?>)</h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <!-- Ringkasan Kehadiran dengan Periode -->
                                                    <div class="card mb-4">
                                                        <div class="card-header bg-primary text-white">
                                                            <h6 class="mb-0">Ringkasan Kehadiran</h6>
                                                        </div>
                                                        <div class="card-body p-0">
                                                            <!-- Baris Periode Laporan -->
                                                            <div class="p-3 bg-light border-bottom">
                                                                <strong>Periode Laporan:</strong> <?= date('d M Y', strtotime($filter_mulai)) ?> - <?= date('d M Y', strtotime($filter_akhir)) ?>
                                                            </div>
                                                            <table class="table table-bordered mb-0">
                                                                <thead class="table-light">
                                                                    <tr>
                                                                        <th>Kewajiban/minggu</th>
                                                                        <th>Realisasi Total</th>
                                                                        <th>% Kehadiran</th>
                                                                    </tr>
                                                                </thead>
                                                                <tbody>
                                                                    <tr>
                                                                        <td><?= (int)$rekap['jumlah_kelas']; ?> kelas/minggu</td>
                                                                        <td><strong class="text-primary"><?= (int)$rekap['jumlah_kehadiran']; ?> kelas</strong></td>
                                                                        <td><strong class="<?= $rekap['persentase_kehadiran'] >= 80 ? 'text-success' : ($rekap['persentase_kehadiran'] >= 60 ? 'text-warning' : 'text-danger') ?>"><?= htmlspecialchars($rekap['persentase_kehadiran']); ?>%</strong></td>
                                                                    </tr>
                                                                </tbody>
                                                            </table>
                                                        </div>
                                                    </div>
                                                    
                                                    <!-- Tabel Detail Jadwal -->
                                                    <table class="table table-bordered table-striped">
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
                                                            <?php
                                                            // Query untuk mengambil detail jadwal guru sesuai filter tanggal
                                                            $id_guru = $rekap['id_guru'];
                                                            $query_detail = mysqli_query($conn, "
                                                                SELECT 
                                                                    tg.tanggal,
                                                                    tg.ruangan as nama_ruangan,
                                                                    tg.dibuat_pada,
                                                                    tg.nama_mapel,
                                                                    k.nama_kelas,
                                                                    CASE WHEN tg.status_tugas IN ('Tidak Ada', 'Diberikan') THEN 'Hadir' ELSE 'Tidak Hadir' END as status_kehadiran
                                                                FROM tugas_guru tg
                                                                LEFT JOIN tb_kelas k ON tg.id_kelas = k.id_kelas
                                                                WHERE tg.id_guru = '$id_guru'
                                                                AND DATE(tg.tanggal) BETWEEN '$filter_mulai' AND '$filter_akhir'
                                                                ORDER BY tg.tanggal ASC, tg.dibuat_pada ASC
                                                            ");
                                                            $no_detail = 1;
                                                            if(mysqli_num_rows($query_detail) > 0):
                                                                while($detail = mysqli_fetch_array($query_detail)):
                                                            ?>
                                                                <tr>
                                                                    <td><?= $no_detail++; ?></td>
                                                                    <td><?= date('d M Y', strtotime($detail['tanggal'])) ?></td>
                                                                    <td><?= htmlspecialchars($detail['nama_ruangan']) ?></td>
                                                                    <td><?= date('H:i', strtotime($detail['dibuat_pada'])) ?></td>
                                                                    <td><?= htmlspecialchars($detail['nama_mapel']) ?></td>
                                                                    <td><span class="badge <?= $detail['status_kehadiran'] == 'Hadir' ? 'bg-success' : 'bg-danger' ?>"><?= $detail['status_kehadiran'] ?></span></td>
                                                                </tr>
                                                            <?php
                                                                endwhile;
                                                            else:
                                                            ?>
                                                                <tr>
                                                                    <td colspan="6" class="text-center">Tidak ada data jadwal untuk periode ini.</td>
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
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>


        <div class="mt-4">
            <a href="../dashboard/admin.php" class="btn btn-secondary">Kembali ke Dashboard</a>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
function printModal(modalId) {
    const modal = document.getElementById(modalId);
    const modalInstance = new bootstrap.Modal(modal);
    modalInstance.show();
    
    setTimeout(() => {
        const modalContent = modal.cloneNode(true);
        // Kolom Hari sudah dihapus dari HTML, tidak perlu menghapus lagi
        const tables = modalContent.getElementsByTagName('table');
        if(tables.length > 0) {
            // Tidak ada lagi proses deleteCell karena kolom Hari sudah tidak ada
        }
        const printWindow = window.open('', '_blank', 'width=600,height=800');
        printWindow.document.write(`
            <!DOCTYPE html>
            <html lang="id">
            <head>
                <meta charset="UTF-8">
                <title>Cetak Jadwal Mengajar - <?= date('d M Y', strtotime($filter_mulai)) ?> - <?= date('d M Y', strtotime($filter_akhir)) ?></title>
                <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
                <style>
                 @media print {
    body { -webkit-print-color-adjust: exact; print-color-adjust: exact; margin: 0; padding: 10px; }
    .btn-close, .modal-footer { display: none !important; }
    @page { size: legal portrait; margin: 8mm; }
    tr { page-break-inside: avoid; }
}
.modal { display: block; position: relative; }
.modal-dialog { margin: 0 auto; max-width: 100%; width: 100%; }
.modal-content { padding: 10px; }
.table { width: 100% !important; max-width: 100% !important; font-size: 11px; }
.table th, .table td { 
    white-space: normal; 
    word-wrap: break-word; 
    padding: 4px !important;
    vertical-align: middle;
    line-height: 1.2;
}
/* Perkecil SEMUA lebar kolom sesuai permintaan */
.table:nth-child(2) th, .table:nth-child(2) td { /* TABEL DETAIL (kedua tabel) */
    padding: 4px 6px !important; /* Perkecil padding sel */
    font-size: 12px !important; /* Perkecil ukuran font */
}
/* 1. Kolom No (pertama) - PALING KECIL SEKALI LAGI */
.table:nth-child(2) th:nth-child(1), .table:nth-child(2) td:nth-child(1) { 
    max-width: 20px !important; 
    width: 20px !important; 
    text-align: center;
    padding: 2px 1px !important;
}
/* 2. Kolom Tanggal (kedua) - DIKECILKAN SEKALI LAGI */
.table:nth-child(2) th:nth-child(2), .table:nth-child(2) td:nth-child(2) { 
    max-width: 55px !important; 
    width: 55px !important; 
    padding: 2px 2px !important;
}
/* 3. Kolom Ruangan (ketiga) - DIKECILKAN SEKALI LAGI */
.table:nth-child(2) th:nth-child(3), .table:nth-child(2) td:nth-child(3) { 
    max-width: 45px !important; 
    width: 45px !important; 
    padding: 2px 2px !important;
}
/* 4. Kolom Jam Pelajaran (keempat) - DIKECILKAN SEKALI LAGI */
.table:nth-child(2) th:nth-child(4), .table:nth-child(2) td:nth-child(4) { 
    max-width: 60px !important; 
    width: 60px !important; 
    padding: 2px 2px !important;
}
/* 5. Kolom Mata Pelajaran (kelima) - DIPERLEBAR */
.table:nth-child(2) th:nth-child(5), .table:nth-child(2) td:nth-child(5) { 
    max-width: 140px !important; 
    width: 140px !important; 
    padding: 2px 3px !important;
}
/* 6. Kolom Status Kehadiran (terakhir) */
.table:nth-child(2) th:nth-child(6), .table:nth-child(2) td:nth-child(6) { 
    max-width: 75px !important; 
    width: 75px !important; 
    padding: 2px 3px !important;
}
/* Pastikan teks ter-wrap dengan baik dan tidak overflow */
.table td {
    word-wrap: break-word !important;
    white-space: normal !important;
}
/* Pastikan seluruh konten muat di kertas A4 (210mm lebar) - PORTRAIT */
@media print {
    @page { size: A4 portrait; margin: 8mm; } /* mode potrait dengan margin lebih kecil */
    body { font-size: 10px; } /* font size lebih kecil untuk muat portrait */
    .container { max-width: 100% !important; padding: 0 !important; }
    .table { width: 100% !important; }
}
/* CSS untuk tabel ringkasan */
.card { margin-bottom: 15px; }
.card-header { padding: 8px 12px; }
/* Pastikan tabel ringkasan juga terformat dengan baik */
.table:first-of-type th, .table:first-of-type td {
    text-align: center;
    width: 33.33%;
}
.container { max-width: 100% !important; width: 100%; padding: 0; }
h5.modal-title { font-size: 15px; margin-bottom: 10px; }
                </style>
            </head>
            <body>
                <div class="container">
                    ${modalContent.innerHTML}
                </div>
                <script>
                    window.onload = function() {
                        window.print();
                        window.onafterprint = function() {
                            window.close();
                            const originalModal = window.opener.document.getElementById('${modalId}');
                            const originalModalInstance = window.opener.bootstrap.Modal.getInstance(originalModal);
                            if(originalModalInstance) originalModalInstance.hide();
                        };
                    };
                <\/script>
            </body>
            </html>
        `);
        printWindow.document.close();
    }, 500);
}
 </script>
<script type="application/json" id="guruMlPayload"><?= json_encode($guru_ml_payload, JSON_UNESCAPED_UNICODE) ?></script>
<script src="../assets/js/guru-monitoring-ml.js?v=<?= @filemtime(__DIR__ . '/../assets/js/guru-monitoring-ml.js') ?: time() ?>"></script>
</body>
</html>