<?php
require '../../vendor/autoload.php';
include '../../config/koneksi.php';
session_start();

// Cek autentikasi admin atau kurikulum (mendukung multi-role)
$session_level_exp = strtolower(trim((string)($_SESSION['level'] ?? '')));
$session_roles_exp = isset($_SESSION['roles']) && is_array($_SESSION['roles'])
    ? array_map(function ($r) { return strtolower(trim((string)$r)); }, $_SESSION['roles'])
    : [];
$has_exp_access = in_array($session_level_exp, ['admin', 'kurikulum'], true)
    || !empty(array_intersect($session_roles_exp, ['admin', 'kurikulum']));
if (!$has_exp_access) {
    header("Location: ../../login.php");
    exit;
}

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

// Function to convert column number to Excel column letter
function getExcelColumn($columnNumber) {
    $column = '';
    while ($columnNumber > 0) {
        $columnNumber--;
        $column = chr(65 + ($columnNumber % 26)) . $column;
        $columnNumber = intval($columnNumber / 26);
    }
    return $column;
}

// Get filter values
$filter_tingkat = isset($_GET['tingkat']) ? $_GET['tingkat'] : '';
$filter_kelas = isset($_GET['kelas']) ? intval($_GET['kelas']) : 0;
$filter_semester = isset($_GET['semester']) ? intval($_GET['semester']) : 1;
$filter_tahun = isset($_GET['tahun']) ? $_GET['tahun'] : '2024/2025';
$filter_jurusan = isset($_GET['id_jurusan']) ? intval($_GET['id_jurusan']) : null;

// If filter_kelas is set, get the Jurusan from kelas
if ($filter_kelas) {
    $kelas_info = $conn->query("SELECT id_jurusan FROM tb_kelas WHERE id_kelas = " . intval($filter_kelas))->fetch_assoc();
    $filter_jurusan = $kelas_info['id_jurusan'] ?? null;
}

// Get mapel based on Jurusan filter (mapel umum + mapel Jurusan)
$mapel_array = [];
if ($filter_jurusan) {
    // Get mapel umum
    $mapel_umum_result = $conn->query("SELECT id_mapel, nama_mapel, id_jurusan FROM mapel WHERE id_jurusan IS NULL ORDER BY nama_mapel");
    while ($row = $mapel_umum_result->fetch_assoc()) {
        $mapel_array[] = $row;
    }
    // Get mapel for specific Jurusan
    $mapel_jurusan_result = $conn->query("
        SELECT m.id_mapel, m.nama_mapel, m.id_jurusan, j.nama_jurusan 
        FROM mapel m 
        INNER JOIN jurusan j ON m.id_jurusan = j.id_jurusan
        WHERE m.id_jurusan = " . intval($filter_jurusan) . "
        ORDER BY m.nama_mapel
    ");
    while ($row = $mapel_jurusan_result->fetch_assoc()) {
        $mapel_array[] = $row;
    }
} else {
    // Get all mapel
    $mapel_result = $conn->query("SELECT * FROM mapel ORDER BY nama_mapel");
    while ($row = $mapel_result->fetch_assoc()) {
        $mapel_array[] = $row;
    }
}

// Get students with optional class or tingkat filter
$where_conditions = [];
if ($filter_kelas > 0) {
    $where_conditions[] = "s.id_kelas = " . intval($filter_kelas);
} elseif (!empty($filter_tingkat)) {
    $tingkat_safe = $conn->real_escape_string($filter_tingkat);
    $where_conditions[] = "k.nama_kelas LIKE '$tingkat_safe%'";
}

$where_clause = !empty($where_conditions) ? "WHERE " . implode(' AND ', $where_conditions) : "";

$siswa_result = $conn->query("SELECT s.*, k.nama_kelas 
    FROM tb_siswa s 
    LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas 
    $where_clause
    ORDER BY k.nama_kelas, s.nama_siswa");

// Get nilai for current semester and tahun pelajaran
$nilai_by_siswa_pelajaran = [];
$semester_safe = intval($filter_semester);
$tahun_safe = $conn->real_escape_string($filter_tahun);
$nilai_query = $conn->query("SELECT * FROM tb_leger_nilai WHERE semester = $semester_safe AND tahun_pelajaran = '$tahun_safe'");
while ($row = $nilai_query->fetch_assoc()) {
    $nilai_by_siswa_pelajaran[$row['id_siswa']][$row['id_pelajaran']] = $row['nilai'];
}

// Get kelas name for title
$kelas_name = 'Semua Kelas';
$jurusan_name = '';
if ($filter_kelas > 0) {
    $kelas_data = $conn->query("SELECT k.nama_kelas, j.nama_jurusan FROM tb_kelas k LEFT JOIN jurusan j ON k.id_jurusan = j.id_jurusan WHERE k.id_kelas = $filter_kelas")->fetch_assoc();
    if ($kelas_data) {
        $kelas_name = $kelas_data['nama_kelas'];
        $jurusan_name = $kelas_data['nama_jurusan'] ?? '';
    }
} elseif (!empty($filter_tingkat)) {
    $kelas_name = 'Tingkat ' . $filter_tingkat;
} elseif ($filter_jurusan) {
    $jurusan_data = $conn->query("SELECT nama_jurusan FROM jurusan WHERE id_jurusan = " . intval($filter_jurusan))->fetch_assoc();
    $jurusan_name = $jurusan_data['nama_jurusan'] ?? '';
}

// Calculate column count
$totalMapelCols = count($mapel_array);
$lastDataCol = 5 + $totalMapelCols; // E = column 5, then + mapel count
$lastColLetter = getExcelColumn($lastDataCol);

// Create Spreadsheet
$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Leger Nilai');

// Set column widths
$sheet->getColumnDimension('A')->setWidth(8);   // No
$sheet->getColumnDimension('B')->setWidth(20);  // NIS
$sheet->getColumnDimension('C')->setWidth(35);  // Nama
$sheet->getColumnDimension('D')->setWidth(20);  // Kelas
for ($i = 0; $i < $totalMapelCols; $i++) {
    $col = getExcelColumn(5 + $i); // Start from column E (5)
    $sheet->getColumnDimension($col)->setWidth(15);
}
$sheet->getColumnDimension(getExcelColumn($lastDataCol))->setWidth(12); // Rata-rata

// Header styling
$headerStyle = [
    'font' => ['bold' => true],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D9D9D9']],
    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]
];

$mapelUmumStyle = [
    'font' => ['bold' => true],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'B4C6E7']], // Blue for umum
    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]
];

$mapelJurusanStyle = [
    'font' => ['bold' => true],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F8CBAD']], // Orange for Jurusan
    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]
];

// Title
$sheet->mergeCells('A1:' . $lastColLetter . '1');
$sheet->setCellValue('A1', 'LEGER NILAI SEMESTER ' . $filter_semester);
$sheet->getStyle('A1')->getFont()->setBold(true);
$sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

$sheet->mergeCells('A2:' . $lastColLetter . '2');
$sheet->setCellValue('A2', 'Tahun Pelajaran: ' . $filter_tahun);
$sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

$sheet->mergeCells('A3:' . $lastColLetter . '3');
$sheet->setCellValue('A3', 'Kelas: ' . $kelas_name . ($jurusan_name ? " ($jurusan_name)" : ""));
$sheet->getStyle('A3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

// Header row
$headerRow = 5;
$sheet->setCellValue('A' . $headerRow, 'No');
$sheet->setCellValue('B' . $headerRow, 'NIS');
$sheet->setCellValue('C' . $headerRow, 'Nama Siswa');
$sheet->setCellValue('D' . $headerRow, 'Kelas');

for ($i = 0; $i < $totalMapelCols; $i++) {
    $col = getExcelColumn(5 + $i);
    $mapel = $mapel_array[$i];
    $mapel_name = $mapel['nama_mapel'];
    if (!empty($mapel['id_jurusan'])) {
        $jur = $conn->query("SELECT nama_jurusan FROM jurusan WHERE id_jurusan = " . intval($mapel['id_jurusan']))->fetch_assoc();
        if ($jur) {
            $mapel_name .= ' (' . substr($jur['nama_jurusan'], 0, 3) . ')';
        }
    }
    $sheet->setCellValue($col . $headerRow, $mapel_name);
    
    // Apply style based on mapel type
    if (empty($mapel['id_jurusan'])) {
        $sheet->getStyle($col . $headerRow)->applyFromArray($mapelUmumStyle);
    } else {
        $sheet->getStyle($col . $headerRow)->applyFromArray($mapelJurusanStyle);
    }
}
$sheet->setCellValue(getExcelColumn($lastDataCol) . $headerRow, 'Rata-rata');
$sheet->getStyle(getExcelColumn($lastDataCol) . $headerRow)->applyFromArray($headerStyle);

// Apply header style to first 4 columns
$sheet->getStyle('A' . $headerRow . ':D' . $headerRow)->applyFromArray($headerStyle);

// Data rows
$no = 1;
$row_num = $headerRow + 1;
while ($siswa = $siswa_result->fetch_assoc()) {
    $sheet->setCellValue('A' . $row_num, $no);
    $sheet->setCellValue('B' . $row_num, $siswa['nis']);
    $sheet->setCellValue('C' . $row_num, $siswa['nama_siswa']);
    $sheet->setCellValue('D' . $row_num, $siswa['nama_kelas'] ?? '-');
    
    $total_nilai = 0;
    $count_nilai = 0;
    
    for ($i = 0; $i < $totalMapelCols; $i++) {
        $col = getExcelColumn(5 + $i);
        $mapel = $mapel_array[$i];
        $nilai = $nilai_by_siswa_pelajaran[$siswa['id_siswa']][$mapel['id_mapel']] ?? '-';
        if (is_numeric($nilai)) {
            $total_nilai += floatval($nilai);
            $count_nilai++;
        }
        $sheet->setCellValue($col . $row_num, $nilai);
    }
    
    $rata = $count_nilai > 0 ? number_format($total_nilai / $count_nilai, 2) : '-';
    $sheet->setCellValue(getExcelColumn($lastDataCol) . $row_num, $rata);
    
    $no++;
    $row_num++;
}

// Output
$filename = "leger_nilai_semester_{$filter_semester}_{$filter_tahun}";
if (!empty($filter_tingkat)) {
    $filename .= "_tingkat_{$filter_tingkat}";
}
$filename .= ".xlsx";

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="' . $filename . '"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
