<?php
session_start();
include '../config/koneksi.php';
require_once __DIR__ . '/_auth.php';
hubin_require_auth();

// Load PHPSpreadsheet
require_once '../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

// Available tingkat options (define early!)
$tingkat_options = ['x', 'xi', 'xii'];

// Get filter values from GET parameters
$filter_kelas   = isset($_GET['kelas'])   ? $_GET['kelas'] : 0;
$filter_tingkat = isset($_GET['tingkat']) ? $_GET['tingkat'] : '';

// Validasi koneksi database
if (!$conn) {
    error_log("ERROR: Koneksi database gagal!");
    die("Koneksi database gagal");
}

// Konversi filter_kelas ke integer jika berupa string nama kelas
if (!is_numeric($filter_kelas) && !empty($filter_kelas)) {
    $kelas_name = strtolower($filter_kelas);
    $search_names = [$kelas_name];
    if (strpos($kelas_name, 'xii-') === 0) {
        $base_name = substr($kelas_name, 4);
        $search_names[] = 'xii ' . str_replace('-', ' ', $base_name);
        $search_names[] = 'xii-' . str_replace(' ', '-', $base_name);
        $search_names[] = 'xii.' . str_replace('-', '.', $base_name);
    }

    $filter_kelas = 0;
    foreach ($search_names as $name) {
        $search_id_query = "SELECT id_kelas FROM tb_kelas WHERE LOWER(nama_kelas) = '$name'";
        $search_id_result = $conn->query($search_id_query);
        if ($search_id_result && $search_id_result->num_rows > 0) {
            $kelas_row = $search_id_result->fetch_assoc();
            $filter_kelas = intval($kelas_row['id_kelas']);
            break;
        }
    }

    if ($filter_kelas == 0) {
        $like_query = "SELECT id_kelas, nama_kelas FROM tb_kelas WHERE LOWER(nama_kelas) LIKE '%$kelas_name%' ORDER BY nama_kelas LIMIT 1";
        $like_result = $conn->query($like_query);
        if ($like_result && $like_result->num_rows > 0) {
            $row = $like_result->fetch_assoc();
            $filter_kelas = intval($row['id_kelas']);
        }
    }
} else {
    $filter_kelas = intval($filter_kelas);
}

// Query to get student PKL data with GROUP BY to handle duplicates in data_pkl
$query = "
    SELECT
        s.nama_siswa,
        COALESCE(k.nama_kelas, 'Tidak ada kelas') AS nama_kelas,
        COALESCE(p.nama_perusahaan, '-') AS nama_perusahaan,
        COALESCE(DATE_FORMAT(MAX(dp.mulai), '%d/%m/%Y'), '-') AS mulai_pkl,
        COALESCE(DATE_FORMAT(MAX(dp.akhir), '%d/%m/%Y'), '-') AS akhir_pkl,
        COALESCE(p.pembimbing_industri, '-') AS pembimbing_industri,
        COALESCE(g.nama_guru, '-') AS nama_guru,
        MAX(dp.nilai_pkl) AS nilai_pkl
    FROM tb_siswa s
    LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
    LEFT JOIN data_pkl dp ON s.id_siswa = dp.id_siswa
    LEFT JOIN perusahaan p ON dp.id_perusahaan = p.id_perusahaan
    LEFT JOIN guru g ON dp.id_guru = g.id_guru
    WHERE 1=1
";

// Apply filters cumulatively (same logic as index.php)
if ($filter_kelas > 0) {
    $query .= " AND s.id_kelas = $filter_kelas";
}
if ($filter_tingkat && in_array(strtolower($filter_tingkat), $tingkat_options)) {
    $query .= " AND (LOWER(k.nama_kelas) LIKE '" . $conn->real_escape_string(strtolower($filter_tingkat)) . "%' OR k.nama_kelas IS NULL)";
}

$query .= " GROUP BY s.id_siswa ORDER BY k.nama_kelas, s.nama_siswa";

$result = $conn->query($query);

// Create filename with filters
$filename = "Data-PKL";
if ($filter_tingkat) $filename .= "-Tingkat" . strtoupper($filter_tingkat);
if ($filter_kelas > 0) {
    $kelas_query = "SELECT nama_kelas FROM tb_kelas WHERE id_kelas = $filter_kelas";
    $kelas_result = $conn->query($kelas_query);
    if ($kelas_result && $kelas_row = $kelas_result->fetch_assoc()) {
        $filename .= "-" . str_replace(' ', '', $kelas_row['nama_kelas']);
    }
}
$filename .= "-" . date('Y-m-d') . ".xlsx";

// Create new Spreadsheet object
$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Data PKL');

// Set starting row
$row_num = 1;

// Write filter information (only once!)
$filter_info = [];
if ($filter_tingkat) $filter_info[] = "Tingkat: " . strtoupper($filter_tingkat);
if ($filter_kelas > 0) {
    $kelas_query = "SELECT nama_kelas FROM tb_kelas WHERE id_kelas = $filter_kelas";
    $kelas_result = $conn->query($kelas_query);
    if ($kelas_result && $kelas_row = $kelas_result->fetch_assoc()) {
        $filter_info[] = "Kelas: " . $kelas_row['nama_kelas'];
    }
}

if (!empty($filter_info)) {
    $sheet->setCellValue('A' . $row_num, 'FILTER AKTIF: ' . implode(' | ', $filter_info));
    $row_num += 2; // Skip one row for spacing
}

// Set headers - NO Total Poin column
$headers = ['No', 'Nama Siswa', 'Kelas', 'Perusahaan', 'Mulai PKL', 'Akhir PKL', 'Pembimbing Industri', 'Guru Pembimbing', 'Nilai PKL'];
$col = 'A';
foreach ($headers as $header) {
    $sheet->setCellValue($col . $row_num, $header);
    $col++;
}

// Apply header styling
$header_style = [
    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '4472C4']],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']]]
];
$sheet->getStyle('A' . $row_num . ':I' . $row_num)->applyFromArray($header_style);
$row_num++;

// Write data
$no = 1;
$data_start_row = $row_num;

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        // Normalize nilai_pkl: NULL, empty string, or 0 => display '-'
        $nilai_display = '-';
        $nilai_raw = $row['nilai_pkl'];
        if (isset($nilai_raw) && $nilai_raw !== '' && $nilai_raw !== null && $nilai_raw != 0) {
            $nilai_display = trim($nilai_raw);
        }

        $sheet->setCellValue('A' . $row_num, $no++);
        $sheet->setCellValue('B' . $row_num, $row['nama_siswa']);
        $sheet->setCellValue('C' . $row_num, $row['nama_kelas']);
        $sheet->setCellValue('D' . $row_num, $row['nama_perusahaan']);
        $sheet->setCellValue('E' . $row_num, $row['mulai_pkl']);
        $sheet->setCellValue('F' . $row_num, $row['akhir_pkl']);
        $sheet->setCellValue('G' . $row_num, $row['pembimbing_industri']);
        $sheet->setCellValue('H' . $row_num, $row['nama_guru']);
        $sheet->setCellValue('I' . $row_num, $nilai_display);
        $row_num++;
    }

    // Apply data styling
    $data_style = [
        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']]],
        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER]
    ];
    $sheet->getStyle('A' . $data_start_row . ':I' . ($row_num - 1))->applyFromArray($data_style);
} else {
    // Write empty data message
    $sheet->setCellValue('A' . $row_num, '1');
    $sheet->setCellValue('B' . $row_num, 'Tidak ada data');
    $row_num++;
}

// Auto-size columns
foreach (range('A', 'I') as $columnID) {
    $sheet->getColumnDimension($columnID)->setAutoSize(true);
}

// Set headers for download
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: max-age=0');

// Create Excel file and output
$writer = new Xlsx($spreadsheet);
$writer->save('php://output');

// Close connection
$conn->close();
exit;
