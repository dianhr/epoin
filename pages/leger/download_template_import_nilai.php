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
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;

// Get filter values
$filter_kelas = isset($_GET['filter_kelas']) ? intval($_GET['filter_kelas']) : 0;
$filter_mapel = isset($_GET['filter_mapel']) ? intval($_GET['filter_mapel']) : 0;
$filter_semester = isset($_GET['filter_semester']) ? intval($_GET['filter_semester']) : 1;
$filter_tahun = isset($_GET['filter_tahun']) ? $_GET['filter_tahun'] : '2024/2025';

// Redirect if no kelas or mapel selected
if ($filter_kelas == 0 || $filter_mapel == 0) {
    echo "<script>
        alert('Silakan pilih Kelas dan Mata Pelajaran terlebih dahulu!');
        window.location.href = 'import_nilai_per_mapel.php';
    </script>";
    exit;
}

// Get kelas name
$kelas_name = '-';
$kelas_query = $conn->query("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = $filter_kelas");
if ($kelas_row = $kelas_query->fetch_assoc()) {
    $kelas_name = $kelas_row['nama_kelas'];
}

// Get mapel name
$mapel_name = '-';
$mapel_query = $conn->query("SELECT nama_mapel FROM mapel WHERE id_mapel = $filter_mapel");
if ($mapel_row = $mapel_query->fetch_assoc()) {
    $mapel_name = $mapel_row['nama_mapel'];
}

// Get students for selected class
$siswa_list = [];
$siswa_result = $conn->query("
    SELECT s.id_siswa, s.nis, s.nama_siswa, k.nama_kelas 
    FROM tb_siswa s 
    LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas 
    WHERE s.id_kelas = $filter_kelas
    ORDER BY s.nama_siswa
");
while ($row = $siswa_result->fetch_assoc()) {
    $siswa_list[] = $row;
}

// Get existing nilai for this mapel, semester, and tahun
$nilai_by_siswa = [];
$semester_safe = intval($filter_semester);
$tahun_safe = $conn->real_escape_string($filter_tahun);
$mapel_safe = intval($filter_mapel);

$nilai_query = $conn->query("
    SELECT id_siswa, nilai FROM tb_leger_nilai 
    WHERE id_pelajaran = $mapel_safe AND semester = $semester_safe AND tahun_pelajaran = '$tahun_safe'
");

if ($nilai_query) {
    while ($row = $nilai_query->fetch_assoc()) {
        $nilai_by_siswa[$row['id_siswa']] = $row['nilai'];
    }
}

// Create new Spreadsheet
$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Import Nilai');

// Header styling
$headerStyle = [
    'font' => ['bold' => true],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D9D9D9']],
    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]
];

// Set column widths
$sheet->getColumnDimension('A')->setWidth(8);   // No
$sheet->getColumnDimension('B')->setWidth(15);  // NIS
$sheet->getColumnDimension('C')->setWidth(30);  // Nama
$sheet->getColumnDimension('D')->setWidth(15); // Nilai

// Title
$sheet->mergeCells('A1:D1');
$sheet->setCellValue('A1', 'TEMPLATE IMPORT NILAI');
$sheet->getStyle('A1')->getFont()->setBold(true);
$sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

$sheet->mergeCells('A2:D2');
$sheet->setCellValue('A2', 'Mapel: ' . $mapel_name . ' | Kelas: ' . $kelas_name . ' | Semester: ' . $filter_semester . ' | Tahun: ' . $filter_tahun);
$sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

// Header row
$sheet->setCellValue('A4', 'No');
$sheet->setCellValue('B4', 'NIS');
$sheet->setCellValue('C4', 'Nama Siswa');
$sheet->setCellValue('D4', 'Nilai (0-100)');
$sheet->getStyle('A4:D4')->applyFromArray($headerStyle);

// Data validation for nilai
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

// Add student data
$row_num = 5;
$no = 1;
foreach ($siswa_list as $siswa) {
    $sheet->setCellValue('A' . $row_num, $no);
    $sheet->setCellValue('B' . $row_num, $siswa['nis']);
    $sheet->setCellValue('C' . $row_num, $siswa['nama_siswa']);
    
    // Get existing nilai
    $nilai = $nilai_by_siswa[$siswa['id_siswa']] ?? '';
    $sheet->setCellValue('D' . $row_num, $nilai);
    
    // Set data validation
    $sheet->getCell('D' . $row_num)->setDataValidation(clone $validationInteger);
    
    $row_num++;
    $no++;
}

// Build filename - Sanitize names for filename (remove special characters)
$sanitize_name = function($name) {
    return preg_replace('/[^a-zA-Z0-9_-]/', '_', $name);
};

$filename = 'template_import_nilai_' . $sanitize_name($mapel_name) . '_' . $sanitize_name($kelas_name) . '_semester_' . $filter_semester . '.xlsx';

// Output
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="' . $filename . '"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
