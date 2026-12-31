<?php
session_start();
include '../config/koneksi.php';

// Cek login sebagai guru
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'guru') {
    header("Location: ../login.php");
    exit;
}

// Ambil parameter filter
$filter_kelas = isset($_GET['filter_kelas']) ? intval($_GET['filter_kelas']) : 0;
$filter_mapel = isset($_GET['filter_mapel']) ? intval($_GET['filter_mapel']) : 0;
$filter_semester = isset($_GET['filter_semester']) ? intval($_GET['filter_semester']) : 1;
$filter_tahun = isset($_GET['filter_tahun']) ? $_GET['filter_tahun'] : '';

// Validasi filter
if ($filter_kelas == 0 || $filter_mapel == 0) {
    header("Location: input_nilai_mapel.php");
    exit;
}

// Ambil data siswa
$siswa_list = [];
$kelas_name = '';
$mapel_name = '';

// Dapatkan nama kelas
$kelas_result = $conn->query("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = $filter_kelas");
if ($kelas_result->num_rows > 0) {
    $kelas_data = $kelas_result->fetch_assoc();
    $kelas_name = $kelas_data['nama_kelas'];
}

// Dapatkan nama mapel
$mapel_result = $conn->query("SELECT nama_mapel FROM mapel WHERE id_mapel = $filter_mapel");
if ($mapel_result->num_rows > 0) {
    $mapel_data = $mapel_result->fetch_assoc();
    $mapel_name = $mapel_data['nama_mapel'];
}

// Ambil daftar siswa
$siswa_result = $conn->query("
    SELECT s.id_siswa, s.nis, s.nama_siswa 
    FROM tb_siswa s 
    WHERE s.id_kelas = $filter_kelas
    ORDER BY s.nama_siswa
");
while ($row = $siswa_result->fetch_assoc()) {
    $siswa_list[] = $row;
}

// Inisialisasi Spreadsheet (setelah PHPSpreadsheet terinstal)
require '../vendor/autoload.php';
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();

// Set header
$sheet->setCellValue('A1', 'Template Impor Nilai');
$sheet->mergeCells('A1:C1');
$sheet->getStyle('A1')->getFont()->setBold(true);
$sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

// Set informasi
$sheet->setCellValue('A3', 'Kelas: ' . $kelas_name);
$sheet->setCellValue('A4', 'Mata Pelajaran: ' . $mapel_name);
$sheet->setCellValue('A5', 'Semester: ' . $filter_semester);
$sheet->setCellValue('A6', 'Tahun Pelajaran: ' . $filter_tahun);

// Set header tabel data
$sheet->setCellValue('A8', 'ID Siswa');
$sheet->setCellValue('B8', 'NIS');
$sheet->setCellValue('C8', 'Nama Siswa');
$sheet->setCellValue('D8', 'Nilai (0-100)');
$sheet->getStyle('A8:D8')->getFont()->setBold(true);

// Isi data siswa
$row = 9;
foreach ($siswa_list as $siswa) {
    $sheet->setCellValue('A' . $row, $siswa['id_siswa']);
    $sheet->setCellValue('B' . $row, $siswa['nis']);
    $sheet->setCellValue('C' . $row, $siswa['nama_siswa']);
    $sheet->setCellValue('D' . $row, ''); // Kolom nilai kosong
    $row++;
}

// Set lebar kolom
$sheet->getColumnDimension('A')->setWidth(12);
$sheet->getColumnDimension('B')->setWidth(15);
$sheet->getColumnDimension('C')->setWidth(30);
$sheet->getColumnDimension('D')->setWidth(15);

// Download file
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="template_nilai_' . $kelas_name . '_' . $mapel_name . '.xlsx"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
?><?php
session_start();
include '../config/koneksi.php';

// Cek login sebagai guru
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'guru') {
    header("Location: ../login.php");
    exit;
}

// Ambil parameter filter
$filter_kelas = isset($_GET['filter_kelas']) ? intval($_GET['filter_kelas']) : 0;
$filter_mapel = isset($_GET['filter_mapel']) ? intval($_GET['filter_mapel']) : 0;
$filter_semester = isset($_GET['filter_semester']) ? intval($_GET['filter_semester']) : 1;
$filter_tahun = isset($_GET['filter_tahun']) ? $_GET['filter_tahun'] : '';

// Validasi filter
if ($filter_kelas == 0 || $filter_mapel == 0) {
    header("Location: input_nilai_mapel.php");
    exit;
}

// Ambil data siswa
$siswa_list = [];
$kelas_name = '';
$mapel_name = '';

// Dapatkan nama kelas
$kelas_result = $conn->query("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = $filter_kelas");
if ($kelas_result->num_rows > 0) {
    $kelas_data = $kelas_result->fetch_assoc();
    $kelas_name = $kelas_data['nama_kelas'];
}

// Dapatkan nama mapel
$mapel_result = $conn->query("SELECT nama_mapel FROM mapel WHERE id_mapel = $filter_mapel");
if ($mapel_result->num_rows > 0) {
    $mapel_data = $mapel_result->fetch_assoc();
    $mapel_name = $mapel_data['nama_mapel'];
}

// Ambil daftar siswa
$siswa_result = $conn->query("
    SELECT s.id_siswa, s.nis, s.nama_siswa 
    FROM tb_siswa s 
    WHERE s.id_kelas = $filter_kelas
    ORDER BY s.nama_siswa
");
while ($row = $siswa_result->fetch_assoc()) {
    $siswa_list[] = $row;
}

// Inisialisasi Spreadsheet (setelah PHPSpreadsheet terinstal)
require '../vendor/autoload.php';
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();

// Set header
$sheet->setCellValue('A1', 'Template Impor Nilai');
$sheet->mergeCells('A1:C1');
$sheet->getStyle('A1')->getFont()->setBold(true);
$sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

// Set informasi
$sheet->setCellValue('A3', 'Kelas: ' . $kelas_name);
$sheet->setCellValue('A4', 'Mata Pelajaran: ' . $mapel_name);
$sheet->setCellValue('A5', 'Semester: ' . $filter_semester);
$sheet->setCellValue('A6', 'Tahun Pelajaran: ' . $filter_tahun);

// Set header tabel data
$sheet->setCellValue('A8', 'ID Siswa');
$sheet->setCellValue('B8', 'NIS');
$sheet->setCellValue('C8', 'Nama Siswa');
$sheet->setCellValue('D8', 'Nilai (0-100)');
$sheet->getStyle('A8:D8')->getFont()->setBold(true);

// Isi data siswa
$row = 9;
foreach ($siswa_list as $siswa) {
    $sheet->setCellValue('A' . $row, $siswa['id_siswa']);
    $sheet->setCellValue('B' . $row, $siswa['nis']);
    $sheet->setCellValue('C' . $row, $siswa['nama_siswa']);
    $sheet->setCellValue('D' . $row, ''); // Kolom nilai kosong
    $row++;
}

// Set lebar kolom
$sheet->getColumnDimension('A')->setWidth(12);
$sheet->getColumnDimension('B')->setWidth(15);
$sheet->getColumnDimension('C')->setWidth(30);
$sheet->getColumnDimension('D')->setWidth(15);

// Download file
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="template_nilai_' . $kelas_name . '_' . $mapel_name . '.xlsx"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
?>