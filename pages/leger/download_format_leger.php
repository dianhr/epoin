<?php
require '../../vendor/autoload.php';
include '../../config/koneksi.php';
session_start();

// Cek autentikasi admin
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;

$semester = isset($_GET['semester']) ? intval($_GET['semester']) : 1;

// Get filter values
$filter_jurusan = isset($_GET['id_jurusan']) ? intval($_GET['id_jurusan']) : null;
$filter_kelas = isset($_GET['id_kelas']) ? intval($_GET['id_kelas']) : null;

// Validasi: Pastikan setidaknya salah satu filter dipilih
if (empty($filter_jurusan) && empty($filter_kelas)) {
    echo "<script>
        alert('Silakan pilih filter Jurusan atau Kelas terlebih dahulu sebelum mendownload format import!');
        window.location.href = 'import_leger.php';
    </script>";
    exit;
}


// If filter_kelas is set, get the Jurusan from kelas
$nama_jurusan = '';
$nama_kelas = '';

if ($filter_kelas) {
    $kelas_info = $conn->query("SELECT id_jurusan, nama_kelas FROM tb_kelas WHERE id_kelas = " . intval($filter_kelas))->fetch_assoc();
    $filter_jurusan = $kelas_info['id_jurusan'] ?? null;
    $nama_kelas = $kelas_info['nama_kelas'] ?? '';
}

if ($filter_jurusan) {
    $jurusan_info = $conn->query("SELECT nama_jurusan FROM jurusan WHERE id_jurusan = " . intval($filter_jurusan))->fetch_assoc();
    $nama_jurusan = $jurusan_info['nama_jurusan'] ?? '';
}

// Create new Spreadsheet
$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Format Import Leger Nilai');

// Get mapel umum (id_jurusan IS NULL)
$mapel_umum_result = $conn->query("SELECT id_mapel, nama_mapel FROM mapel WHERE id_jurusan IS NULL ORDER BY COALESCE(urutan, 999), nama_mapel");
$mapel_umum = [];
while ($row = $mapel_umum_result->fetch_assoc()) {
    $mapel_umum[] = $row;
}

// Get mapel Jurusan - filtered or all
if ($filter_jurusan) {
    $mapel_jurusan_result = $conn->query("
        SELECT m.id_mapel, m.nama_mapel, j.nama_jurusan, j.id_jurusan 
        FROM mapel m 
        INNER JOIN jurusan j ON m.id_jurusan = j.id_jurusan
        WHERE m.id_jurusan = " . intval($filter_jurusan) . "
        ORDER BY COALESCE(m.urutan, 999), j.nama_jurusan, m.nama_mapel
    ");
} else {
    $mapel_jurusan_result = $conn->query("
        SELECT m.id_mapel, m.nama_mapel, j.nama_jurusan, j.id_jurusan 
        FROM mapel m 
        INNER JOIN jurusan j ON m.id_jurusan = j.id_jurusan
        ORDER BY COALESCE(m.urutan, 999), j.nama_jurusan, m.nama_mapel
    ");
}

$mapel_jurusan_by_jurusan = [];
while ($row = $mapel_jurusan_result->fetch_assoc()) {
    $jurusan = $row['nama_jurusan'];
    if (!isset($mapel_jurusan_by_jurusan[$jurusan])) {
        $mapel_jurusan_by_jurusan[$jurusan] = [];
    }
    $mapel_jurusan_by_jurusan[$jurusan][] = $row;
}

// Calculate column counts
$col_mapel_umum = count($mapel_umum);
$col_mapel_jurusan = 0;
foreach ($mapel_jurusan_by_jurusan as $jurusan => $mapels) {
    $col_mapel_jurusan += count($mapels);
}

// Total columns: No(1) + Nama(1) + NIS(1) + Mapel Umum + Mapel Jurusan
$total_mapel_cols = $col_mapel_umum + $col_mapel_jurusan;

$col_count = 3 + $total_mapel_cols; // A=No, B=Nama, C=NIS, D+=mapel

// Set column widths
$sheet->getColumnDimension('A')->setWidth(8);   // No
$sheet->getColumnDimension('B')->setWidth(30);  // Nama
$sheet->getColumnDimension('C')->setWidth(15);  // NIS
for ($i = 1; $i <= $total_mapel_cols; $i++) {
    $col = chr(ord('D') + $i - 1);
    $sheet->getColumnDimension($col)->setWidth(18);
}

// Header styling
$headerStyle = [
    'font' => ['bold' => true],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D9D9D9']],
    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]
];

$headerUmumStyle = [

    'font' => ['bold' => true],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'B4C6E7']], // Blue for umum
    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]
];

$headerJurusanStyle = [
    'font' => ['bold' => true],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F8CBAD']], // Orange for Jurusan
    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]
];

// Data validation for nilai (integer 0-100)
$validationInteger = new DataValidation();
$validationInteger->setType(DataValidation::TYPE_WHOLE);
$validationInteger->setErrorStyle(DataValidation::STYLE_STOP);
$validationInteger->setAllowBlank(true);
$validationInteger->setShowInputMessage(true);
$validationInteger->setShowErrorMessage(true);
$validationInteger->setErrorTitle('Nilai Tidak Valid');
$validationInteger->setError('Nilai harus berupa bilangan bulat antara 0-100');
$validationInteger->setPromptTitle('Nilai');
$validationInteger->setPrompt('Masukkan nilai antara 0-100');
$validationInteger->setFormula1('0');
$validationInteger->setFormula2('100');

$titleCol = $sheet->getHighestColumn();
$sheet->mergeCells('A1:' . $titleCol . '1');
$sheet->setCellValue('A1', 'FORMAT IMPORT LEGER NILAI SEMESTER ' . $semester);
$sheet->getStyle('A1')->getFont()->setBold(true);
$sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

$sheet->mergeCells('A2:' . $titleCol . '2');
$sheet->setCellValue('A2', 'Kolom: No | Nama Siswa | NIS | Mapel Umum | Mapel Jurusan');
$sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
$sheet->getStyle('A2')->getFont()->setSize(10);

// Build header row
$headerRow = 4;
$sheet->setCellValue('A' . $headerRow, 'No');
$sheet->setCellValue('B' . $headerRow, 'Nama');
$sheet->setCellValue('C' . $headerRow, 'NIS');

// Add Mapel Umum headers
$col_idx = 'D';
foreach ($mapel_umum as $mapel) {
    $sheet->setCellValue($col_idx . $headerRow, $mapel['nama_mapel']);
    $sheet->getStyle($col_idx . $headerRow)->applyFromArray($headerUmumStyle);
    $col_idx++;
}

// Add Mapel Jurusan headers (grouped by Jurusan)
foreach ($mapel_jurusan_by_jurusan as $jurusan => $mapels) {
    foreach ($mapels as $mapel) {
        $sheet->setCellValue($col_idx . $headerRow, $mapel['nama_mapel'] . ' (' . $jurusan . ')');
        $sheet->getStyle($col_idx . $headerRow)->applyFromArray($headerJurusanStyle);
        $col_idx++;
    }
}

// Get sample students - filtered by Jurusan if specified
if ($filter_kelas) {
    $siswa_result = $conn->query("
        SELECT s.id_siswa, s.nis, s.nama_siswa, k.nama_kelas, j.nama_jurusan 
        FROM tb_siswa s 
        LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
        LEFT JOIN jurusan j ON k.id_jurusan = j.id_jurusan
        WHERE s.id_kelas = " . intval($filter_kelas) . "
        ORDER BY k.nama_kelas, s.nama_siswa 
        LIMIT 50
    ");
} elseif ($filter_jurusan) {
    $siswa_result = $conn->query("
        SELECT s.id_siswa, s.nis, s.nama_siswa, k.nama_kelas, j.nama_jurusan 
        FROM tb_siswa s 
        LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
        LEFT JOIN jurusan j ON k.id_jurusan = j.id_jurusan
        WHERE k.id_jurusan = " . intval($filter_jurusan) . "
        ORDER BY k.nama_kelas, s.nama_siswa 
        LIMIT 50
    ");
} else {

    $siswa_result = $conn->query("
        SELECT s.id_siswa, s.nis, s.nama_siswa, k.nama_kelas, j.nama_jurusan 
        FROM tb_siswa s 
        LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
        LEFT JOIN jurusan j ON k.id_jurusan = j.id_jurusan
        ORDER BY k.nama_kelas, s.nama_siswa 
        LIMIT 50
    ");
}


$siswa_list = [];
while ($row = $siswa_result->fetch_assoc()) {
    $siswa_list[] = $row;
}

// Add sample data rows
$row_num = 5;
$no = 1;
foreach ($siswa_list as $siswa) {
    $sheet->setCellValue('A' . $row_num, $no);
    $sheet->setCellValue('B' . $row_num, $siswa['nama_siswa']);
    $sheet->setCellValueExplicit(
        'C' . $row_num,
        (string) $siswa['nis'],
        \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
    );
    
    // Empty cells for nilai (to be filled by user)
    for ($i = 1; $i <= $total_mapel_cols; $i++) {
        $col = chr(ord('D') + $i - 1);
        $sheet->setCellValue($col . $row_num, '');
        // Set data validation for integer values 0-100
        $sheet->getCell($col . $row_num)->setDataValidation(clone $validationInteger);
    }
    
    $row_num++;
    $no++;
}

// Add more rows with validation (total 55 rows including header)
for ($extra_row = $row_num; $extra_row <= 55; $extra_row++) {
    for ($i = 1; $i <= $total_mapel_cols; $i++) {
        $col = chr(ord('D') + $i - 1);
        $sheet->setCellValue($col . $extra_row, '');
        $sheet->getCell($col . $extra_row)->setDataValidation(clone $validationInteger);
    }
}

// Add reference sheet
$refSheet = $spreadsheet->createSheet();
$refSheet->setTitle('Daftar Mapel');

// Reference header
$refSheet->setCellValue('A1', 'DAFTAR MATA PELAJARAN');
$refSheet->getStyle('A1')->getFont()->setBold(true);

$refSheet->setCellValue('A3', 'ID');
$refSheet->setCellValue('B3', 'Nama Mata Pelajaran');
$refSheet->setCellValue('C3', 'Jenis');
$refSheet->setCellValue('D3', 'Jurusan');
$refSheet->getStyle('A3:D3')->applyFromArray($headerStyle);

// Mapel Umum
$refRow = 4;
foreach ($mapel_umum as $mapel) {
    $refSheet->setCellValue('A' . $refRow, $mapel['id_mapel']);
    $refSheet->setCellValue('B' . $refRow, $mapel['nama_mapel']);
    $refSheet->setCellValue('C' . $refRow, 'Umum');
    $refSheet->setCellValue('D' . $refRow, '-');
    $refRow++;
}

// Mapel Jurusan
foreach ($mapel_jurusan_by_jurusan as $jurusan => $mapels) {
    foreach ($mapels as $mapel) {
        $refSheet->setCellValue('A' . $refRow, $mapel['id_mapel']);
        $refSheet->setCellValue('B' . $refRow, $mapel['nama_mapel']);
        $refSheet->setCellValue('C' . $refRow, 'jurusan');
        $refSheet->setCellValue('D' . $refRow, $jurusan);
        $refRow++;
    }
}

// Set column widths for reference sheet
$refSheet->getColumnDimension('A')->setWidth(10);
$refSheet->getColumnDimension('B')->setWidth(30);
$refSheet->getColumnDimension('C')->setWidth(12);
$refSheet->getColumnDimension('D')->setWidth(20);

// Build filename with filter info
// Sanitize names for filename (remove special characters)
$sanitize_name = function($name) {
    return preg_replace('/[^a-zA-Z0-9_-]/', '_', $name);
};

$filename = 'format_import_leger_nilai_semester_' . $semester;
if ($filter_jurusan && !empty($nama_jurusan)) {
    $filename .= '_jurusan_' . $sanitize_name($nama_jurusan);
}
if ($filter_kelas && !empty($nama_kelas)) {
    $filename .= '_kelas_' . $sanitize_name($nama_kelas);
}
$filename .= '.xlsx';


// Output
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="' . $filename . '"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
