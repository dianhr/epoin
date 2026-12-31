<?php
// Dedicated clean download template - no HTML/PHP output before headers
session_start();
include '../config/koneksi.php';
require_once '../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['admin', 'guru', 'walas'], true)) {
    http_response_code(403);
    exit('Access denied');
}

// Get filters from GET
$filter_kelas    = isset($_GET['filter_kelas']) ? intval($_GET['filter_kelas']) : 0;
$filter_mapel    = isset($_GET['filter_mapel']) ? intval($_GET['filter_mapel']) : 0;
$filter_semester = isset($_GET['filter_semester']) ? max(1, min(6, intval($_GET['filter_semester']))) : 1;
$filter_tahun    = isset($_GET['filter_tahun']) && trim($_GET['filter_tahun']) !== '' ? trim($_GET['filter_tahun']) : '2026/2027';

if ($filter_kelas <= 0 || $filter_mapel <= 0) {
    http_response_code(400);
    exit('Missing required filters');
}

// Clear all output buffers
while (ob_get_level()) ob_end_clean();

// 1. Ambil nama kelas
$kelas_name = 'Kelas';
$stmt_kelas = $conn->prepare("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = ? LIMIT 1");
if ($stmt_kelas) {
    $stmt_kelas->bind_param("i", $filter_kelas);
    $stmt_kelas->execute();
    if ($rk = $stmt_kelas->get_result()->fetch_assoc()) {
        $kelas_name = $rk['nama_kelas'];
    }
    $stmt_kelas->close();
}

// 2. Ambil nama mapel
$mapel_name = 'Mapel';
$stmt_mapel = $conn->prepare("SELECT nama_mapel FROM mapel WHERE id_mapel = ? LIMIT 1");
if ($stmt_mapel) {
    $stmt_mapel->bind_param("i", $filter_mapel);
    $stmt_mapel->execute();
    if ($rm = $stmt_mapel->get_result()->fetch_assoc()) {
        $mapel_name = $rm['nama_mapel'];
    }
    $stmt_mapel->close();
}

// 3. Ambil daftar item penilaian dinamis
$dynamic_items = ['Teknik Pelaksanaan', 'Keselamatan Kerja', 'Efisiensi Waktu', 'Kreativitas Solusi', 'Kualitas Hasil'];
$stmt_items = $conn->prepare("SELECT items_json FROM mapel_items WHERE id_mapel = ? LIMIT 1");
if ($stmt_items) {
    $stmt_items->bind_param("i", $filter_mapel);
    $stmt_items->execute();
    if ($ri = $stmt_items->get_result()->fetch_assoc()) {
        $decoded = json_decode($ri['items_json'], true);
        if (is_array($decoded) && !empty($decoded)) {
            $dynamic_items = $decoded;
        }
    }
    $stmt_items->close();
}
$item_names = array_slice($dynamic_items, 0, 10);
$item_count = count($item_names);

// 4. Ambil seluruh siswa pada kelas terpilih
$siswa_list = [];
$stmt_siswa = $conn->prepare("SELECT id_siswa, nis, nama_siswa FROM tb_siswa WHERE id_kelas = ? ORDER BY nama_siswa ASC");
if ($stmt_siswa) {
    $stmt_siswa->bind_param("i", $filter_kelas);
    $stmt_siswa->execute();
    $res_sw = $stmt_siswa->get_result();
    while ($rs = $res_sw->fetch_assoc()) {
        $siswa_list[] = $rs;
    }
    $stmt_siswa->close();
}

// 5. Ambil nilai existing (jika sudah pernah diisi)
$existing_by_siswa = [];
$stmt_val = $conn->prepare("SELECT * FROM tb_ujian_praktek WHERE id_mapel = ? AND semester = ? AND tahun_pelajaran = ?");
if ($stmt_val) {
    $stmt_val->bind_param("iis", $filter_mapel, $filter_semester, $filter_tahun);
    $stmt_val->execute();
    $res_v = $stmt_val->get_result();
    while ($rv = $res_v->fetch_assoc()) {
        $existing_by_siswa[(int)$rv['id_siswa']] = $rv;
    }
    $stmt_val->close();
}

// Buat Spreadsheet
$spreadsheet = new Spreadsheet();
$spreadsheet->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11);

// =========================================================
// SHEET 1: NILAI UJIAN PRAKTEK (BERSIH & SIAP ISI)
// =========================================================
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Nilai Ujian Praktek');

// Total kolom: No (1), NIS (2), Nama Siswa (3), Item 1..N, Catatan
$total_cols = 3 + $item_count + 1;
$last_col   = Coordinate::stringFromColumnIndex($total_cols);

// Baris 1-3: Header Judul (tidak terpotong)
$sheet->mergeCells("A1:{$last_col}1");
$sheet->setCellValue('A1', 'TEMPLATE NILAI UJIAN PRAKTEK');
$sheet->getRowDimension(1)->setRowHeight(26);

$sheet->mergeCells("A2:{$last_col}2");
$sheet->setCellValue('A2', $mapel_name . ' — Kelas ' . $kelas_name);
$sheet->getRowDimension(2)->setRowHeight(20);

$sheet->mergeCells("A3:{$last_col}3");
$sheet->setCellValue('A3', 'Semester ' . $filter_semester . '  |  Tahun Pelajaran ' . $filter_tahun);
$sheet->getRowDimension(3)->setRowHeight(19);

$sheet->getStyle("A1:{$last_col}3")->applyFromArray([
    'fill' => [
        'fillType'   => Fill::FILL_SOLID,
        'startColor' => ['ARGB' => 'FF065F46'],
    ],
    'font' => [
        'color' => ['ARGB' => 'FFFFFFFF'],
    ],
    'alignment' => [
        'horizontal' => Alignment::HORIZONTAL_CENTER,
        'vertical'   => Alignment::VERTICAL_CENTER,
    ],
]);
$sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
$sheet->getStyle('A2')->getFont()->setBold(true)->setSize(11);
$sheet->getStyle('A3')->getFont()->setSize(10);

// Baris 4: Spasi kosong
$sheet->getRowDimension(4)->setRowHeight(8);

// Baris 5: Header Tabel
$header_row = 5;
$sheet->getRowDimension($header_row)->setRowHeight(26);

$headers = array_merge(['No', 'NIS', 'Nama Siswa'], $item_names, ['Catatan']);
foreach ($headers as $idx => $label) {
    $col_letter = Coordinate::stringFromColumnIndex($idx + 1);
    $sheet->setCellValue($col_letter . $header_row, $label);
}

$sheet->getStyle("A{$header_row}:{$last_col}{$header_row}")->applyFromArray([
    'fill' => [
        'fillType'   => Fill::FILL_SOLID,
        'startColor' => ['ARGB' => 'FF1E3A8A'],
    ],
    'font' => [
        'bold'  => true,
        'color' => ['ARGB' => 'FFFFFFFF'],
        'size'  => 10,
    ],
    'alignment' => [
        'horizontal' => Alignment::HORIZONTAL_CENTER,
        'vertical'   => Alignment::VERTICAL_CENTER,
        'wrapText'   => true,
    ],
    'borders' => [
        'allBorders' => [
            'borderStyle' => Border::BORDER_THIN,
            'color'       => ['ARGB' => 'FFCBD5E1'],
        ],
    ],
]);

// Baris 6+: Data seluruh siswa kelas terpilih
$data_start_row = 6;
$row_num = $data_start_row;

if (empty($siswa_list)) {
    $siswa_list[] = ['id_siswa' => 0, 'nis' => 'NIS001', 'nama_siswa' => 'Contoh Nama Siswa'];
}

foreach ($siswa_list as $idx => $sw) {
    $sid = (int)$sw['id_siswa'];
    $ex  = $existing_by_siswa[$sid] ?? [];

    $sheet->setCellValue('A' . $row_num, $idx + 1);
    $sheet->setCellValueExplicit('B' . $row_num, (string)$sw['nis'], DataType::TYPE_STRING);
    $sheet->setCellValue('C' . $row_num, (string)$sw['nama_siswa']);

    for ($i = 1; $i <= $item_count; $i++) {
        $col_letter = Coordinate::stringFromColumnIndex(3 + $i);
        $col_key    = "item{$i}_score";
        if (isset($ex[$col_key]) && $ex[$col_key] !== null && $ex[$col_key] !== '') {
            $sheet->setCellValue($col_letter . $row_num, (float)$ex[$col_key]);
        }
    }

    $catatan_val = isset($ex['catatan']) ? (string)$ex['catatan'] : '';
    if ($catatan_val !== '') {
        $sheet->setCellValue($last_col . $row_num, $catatan_val);
    }

    $sheet->getRowDimension($row_num)->setRowHeight(21);
    $row_num++;
}
$data_end_row = $row_num - 1;

// Styling area data
$sheet->getStyle("A{$data_start_row}:{$last_col}{$data_end_row}")->applyFromArray([
    'borders' => [
        'allBorders' => [
            'borderStyle' => Border::BORDER_THIN,
            'color'       => ['ARGB' => 'FFCBD5E1'],
        ],
    ],
    'alignment' => [
        'vertical' => Alignment::VERTICAL_CENTER,
    ],
]);

// Kolom identitas (No, NIS, Nama) diberi warna abu lembut agar mudah dibedakan dari kolom input
$sheet->getStyle("A{$data_start_row}:C{$data_end_row}")->getFill()
    ->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFF8FAFC');
$sheet->getStyle("A{$data_start_row}:B{$data_end_row}")->getAlignment()
    ->setHorizontal(Alignment::HORIZONTAL_CENTER);

// Kolom nilai rata tengah
if ($item_count > 0) {
    $first_item_col = Coordinate::stringFromColumnIndex(4);
    $last_item_col  = Coordinate::stringFromColumnIndex(3 + $item_count);
    $sheet->getStyle("{$first_item_col}{$data_start_row}:{$last_item_col}{$data_end_row}")
        ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
}

// Lebar kolom proporsional
$sheet->getColumnDimension('A')->setWidth(6);
$sheet->getColumnDimension('B')->setWidth(15);
$sheet->getColumnDimension('C')->setWidth(30);
for ($i = 1; $i <= $item_count; $i++) {
    $col_letter = Coordinate::stringFromColumnIndex(3 + $i);
    $w = max(14, min(26, strlen($item_names[$i - 1]) + 4));
    $sheet->getColumnDimension($col_letter)->setWidth($w);
}
$sheet->getColumnDimension($last_col)->setWidth(28);

// Freeze header & kolom identitas
$sheet->freezePane('D6');

// =========================================================
// SHEET 2: PETUNJUK PENGISIAN (TERPISAH AGAR SHEET 1 BERSIH)
// =========================================================
$guide = $spreadsheet->createSheet();
$guide->setTitle('Petunjuk');
$guide->setCellValue('A1', 'PETUNJUK PENGISIAN TEMPLATE NILAI UJIAN PRAKTEK');
$guide->getStyle('A1')->getFont()->setBold(true)->setSize(12);
$guide->setCellValue('A3', '1. Jangan mengubah nama kolom header pada baris 5 di sheet "Nilai Ujian Praktek".');
$guide->setCellValue('A4', '2. Jangan mengubah kolom NIS agar data siswa cocok saat di-import.');
$guide->setCellValue('A5', '3. Isi nilai pada masing-masing kolom item ujian sesuai skala penilaian mapel (desimal diperbolehkan, misal 16.5 atau 85).');
$guide->setCellValue('A6', '4. Jika semua kolom nilai dan catatan pada satu baris dikosongkan, data lama siswa tersebut akan dihapus saat disimpan.');
$guide->setCellValue('A7', '5. Simpan file dalam format .xlsx lalu upload melalui menu Import Nilai dari Excel di halaman Input Ujian Praktek.');
$guide->getColumnDimension('A')->setWidth(95);

// Pastikan Sheet 1 aktif saat file dibuka
$spreadsheet->setActiveSheetIndex(0);

// Output file Excel: pakai .xlsx jika ZipArchive aktif, otomatis fallback ke .xls (tanpa ext-zip) jika tidak aktif
$safe_filename = preg_replace('/[^a-z0-9_-]/i', '_', strtolower($mapel_name . '_' . $kelas_name . '_s' . $filter_semester . '_' . str_replace('/', '_', $filter_tahun)));
$use_xlsx = class_exists('ZipArchive');

if ($use_xlsx) {
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="template_ujian_praktek_' . $safe_filename . '.xlsx"');
    header('Cache-Control: max-age=0, no-cache, no-store');
    header('Pragma: public');
    header('Expires: 0');
    $writer = new Xlsx($spreadsheet);
} else {
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="template_ujian_praktek_' . $safe_filename . '.xls"');
    header('Cache-Control: max-age=0, no-cache, no-store');
    header('Pragma: public');
    header('Expires: 0');
    $writer = new Xls($spreadsheet);
}

$writer->save('php://output');
exit;
