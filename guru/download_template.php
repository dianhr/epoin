<?php
// Dedicated clean download template - no HTML/PHP output before headers
session_start();
include '../config/koneksi.php';
require_once '../vendor/autoload.php';

if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'guru') {
    http_response_code(403);
    exit('Access denied');
}

// Get filters from GET
$filter_kelas = isset($_GET['filter_kelas']) ? intval($_GET['filter_kelas']) : 0;
$filter_mapel = isset($_GET['filter_mapel']) ? intval($_GET['filter_mapel']) : 0;
$filter_semester = isset($_GET['filter_semester']) ? intval($_GET['filter_semester']) : 1;
$filter_tahun = $_GET['filter_tahun'] ?? '2024/2025';

if ($filter_kelas <= 0 || $filter_mapel <= 0) {
    http_response_code(400);
    exit('Missing required filters');
}

// Clear all buffers
while (ob_get_level()) ob_end_clean();

// Load data SAFE
// Safe prepared queries
$stmt_siswa = $conn->prepare("SELECT nis FROM tb_siswa WHERE id_kelas = ? ORDER BY nama_siswa LIMIT 1");
$stmt_siswa->bind_param("i", $filter_kelas);
$stmt_siswa->execute();
$sample_result = $stmt_siswa->get_result();
$sample_nis = $sample_result->num_rows > 0 ? $sample_result->fetch_assoc()['nis'] : 'NIS001';

$stmt_kelas = $conn->prepare("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = ?");
$stmt_kelas->bind_param("i", $filter_kelas);
$stmt_kelas->execute();
$kelas_result = $stmt_kelas->get_result();
$kelas_name = $kelas_result->num_rows > 0 ? $kelas_result->fetch_assoc()['nama_kelas'] : 'Kelas';

$stmt_mapel = $conn->prepare("SELECT nama_mapel FROM mapel WHERE id_mapel = ?");
$stmt_mapel->bind_param("i", $filter_mapel);
$stmt_mapel->execute();
$mapel_result = $stmt_mapel->get_result();
$mapel_name = $mapel_result->num_rows > 0 ? $mapel_result->fetch_assoc()['nama_mapel'] : 'Mapel';

$stmt_items = $conn->prepare("SELECT items_json FROM mapel_items WHERE id_mapel = ?");
$stmt_items->bind_param("i", $filter_mapel);
$stmt_items->execute();
$items_result = $stmt_items->get_result();
$dynamic_items = $items_result->num_rows > 0 ? json_decode($items_result->fetch_assoc()['items_json'], true) ?: 
    ['Teknik Pelaksanaan', 'Keselamatan Kerja', 'Efisiensi Waktu', 'Kreativitas Solusi', 'Kualitas Hasil'] : 
    ['Teknik Pelaksanaan', 'Keselamatan Kerja', 'Efisiensi Waktu', 'Kreativitas Solusi', 'Kualitas Hasil'];

// Headers
$safe_filename = preg_replace('/[^a-z0-9_-]/i', '_', strtolower($mapel_name . '_' . $kelas_name . '_s' . $filter_semester . '_' . str_replace('/', '_', $filter_tahun)));

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="template_ujian_praktek_' . $safe_filename . '.xlsx"');
header('Cache-Control: max-age=0, no-cache, no-store');
header('Pragma: public');
header('Expires: 0');

// Create spreadsheet
$spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Ujian Praktek Template');

// Headers Row 1
$sheet->setCellValue('A1', 'NIS');
$col_num = 2;
$item_names = array_slice($dynamic_items, 0, 10); // max 10
foreach ($item_names as $item_name) {
    $sheet->setCellValueByColumnAndRow($col_num, 1, $item_name);
    $col_num++;
}
$sheet->setCellValueByColumnAndRow($col_num, 1, 'Catatan');

// Title merged Row 2
$last_col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col_num);
$sheet->mergeCells('A2:' . $last_col . '2');
$sheet->setCellValue('A2', "TEMPLATE NILAI UJIAN PRAKTEK\n$mapel_name - $kelas_name\nSemester $filter_semester $filter_tahun");
$sheet->getStyle('A2')->getFont()->setSize(14)->setBold(true);
$sheet->getStyle('A2')->getAlignment()->setWrapText(true)->setHorizontal('center');

// Instructions
$sheet->setCellValue('A4', 'PETUNJUK:');
$sheet->getStyle('A4')->getFont()->setBold(true);
$sheet->setCellValue('A5', '• Copy NIS dari tabel siswa di bawah');
$sheet->setCellValue('A6', '• Nilai 0-20.0 per kolom item');
$sheet->setCellValue('A7', '• Kosong = HAPUS data lama');
$sheet->setCellValue('A8', '• Save → Upload via IMPORT di halaman utama');

// Sample row Row 10
$sample_row = 10;
$sheet->setCellValue('A' . $sample_row, $sample_nis);
$sheet->setCellValue('B' . $sample_row, 17);
$sheet->setCellValue('C' . $sample_row, 15.5);
$sheet->setCellValueByColumnAndRow($col_num, $sample_row, 'Kerja sangat baik');

// Style sample
$sample_range = 'A10:' . $last_col . '10';
$sheet->getStyle($sample_range)->getFill()
    ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
    ->getStartColor()->setARGB('FFF0FFF0');

// Auto-size columns
foreach (range('A', $last_col) as $col) {
    $sheet->getColumnDimension($col)->setAutoSize(true);
}

// Write & exit
$writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
$writer->save('php://output');
exit('Download complete');
?>

