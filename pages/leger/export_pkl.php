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

// Get filter values
$filter_tingkat = isset($_GET['filter_tingkat']) ? $_GET['filter_tingkat'] : '';
$filter_kelas = isset($_GET['filter_kelas']) ? intval($_GET['filter_kelas']) : 0;
$filter_tahun = isset($_GET['filter_tahun']) ? $_GET['filter_tahun'] : date('Y') . '/' . (date('Y') + 1);

// Build query
$sql = "SELECT 
            s.nis, 
            s.nama_siswa, 
            k.nama_kelas,
            dp.nama_instansi,
            dp.alamat_instansi,
            dp.nilai_pkl,
            dp.predikat
        FROM tb_siswa s
        LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
        LEFT JOIN data_pkl dp ON s.id_siswa = dp.id_siswa";

$where_conditions = [];
if ($filter_kelas > 0) {
    $where_conditions[] = "s.id_kelas = " . $filter_kelas;
} elseif (!empty($filter_tingkat)) {
    $where_conditions[] = "k.nama_kelas LIKE '" . $conn->real_escape_string($filter_tingkat) . "%'";
}

if (!empty($where_conditions)) {
    $sql .= " WHERE " . implode(' AND ', $where_conditions);
}

$sql .= " ORDER BY k.nama_kelas, s.nama_siswa";

$result = $conn->query($sql);

// Create new Spreadsheet object
$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Data PKL');

// Set Header
$sheet->setCellValue('A1', 'NIS');
$sheet->setCellValue('B1', 'Nama Siswa');
$sheet->setCellValue('C1', 'Kelas');
$sheet->setCellValue('D1', 'Nama Instansi');
$sheet->setCellValue('E1', 'Alamat Instansi');
$sheet->setCellValue('F1', 'Nilai PKL');
$sheet->setCellValue('G1', 'Predikat');

// Set data
$row_num = 2;
if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $sheet->setCellValue('A' . $row_num, $row['nis']);
        $sheet->setCellValue('B' . $row_num, $row['nama_siswa']);
        $sheet->setCellValue('C' . $row_num, $row['nama_kelas']);
        $sheet->setCellValue('D' . $row_num, $row['nama_instansi']);
        $sheet->setCellValue('E' . $row_num, $row['alamat_instansi']);
        $sheet->setCellValue('F' . $row_num, $row['nilai_pkl']);
        $sheet->setCellValue('G' . $row_num, $row['predikat']);
        $row_num++;
    }
}

// Auto-size columns
foreach (range('A', 'G') as $columnID) {
    $sheet->getColumnDimension($columnID)->setAutoSize(true);
}

// Set filename and send headers
$kelas_name_str = 'Semua';
if ($filter_kelas > 0) {
    $kelas_name_query = $conn->query("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = $filter_kelas");
    if ($kelas_name_row = $kelas_name_query->fetch_assoc()) {
        $kelas_name_str = $kelas_name_row['nama_kelas'];
    }
} elseif (!empty($filter_tingkat)) {
    $kelas_name_str = 'Tingkat_' . $filter_tingkat;
}
$filename = 'data_pkl_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $kelas_name_str) . '_ta_' . str_replace('/', '-', $filter_tahun) . '.xlsx';

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="' . $filename . '"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');

$conn->close();
exit;
?>
