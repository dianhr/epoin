<?php
require_once '../vendor/autoload.php';
include '../config/koneksi.php';
session_start();

// Cek autentikasi admin atau kurikulum
require_once __DIR__ . '/../dashboard/kurikulum/_init.php';
if (!kurikulum_is_authorized()) {
    header("Location: ../login.php");
    exit;
}

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

// Buat spreadsheet baru
$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();

// Set judul
$sheet->setTitle('Format Import Leger Nilai');

// Header kolom
$headers = [
    'No',
    'NAMA_PESERTA_DIDIK',
    'NISN',
    'Pendidikan_Agama_Islam_dan_Budi_Pekerti',
    'Pendidikan_Pancasila',
    'Bahasa_Indonesia',
    'Pendidikan_Jasmani,_Olahraga,_dan_Kesehatan',
    'Sejarah',
    'Bahasa_Jepang',
    'Projek_Kreatif_dan_Kewirausahaan',
    'Matematika_Umum',
    'Bahasa_Inggris',
    'Analisis_Pengujian_Laboratorium',
    'Analisis_Mikrobiologi'
];

// Set header
foreach ($headers as $col => $header) {
    $sheet->setCellValueByColumnAndRow($col + 1, 1, $header);
}

// Style untuk header
$headerStyle = [
    'font' => [
        'bold' => true,
        'color' => ['rgb' => 'FFFFFF'],
    ],
    'fill' => [
        'fillType' => Fill::FILL_SOLID,
        'startColor' => ['rgb' => '4CAF50'],
    ],
    'alignment' => [
        'horizontal' => Alignment::HORIZONTAL_CENTER,
        'vertical' => Alignment::VERTICAL_CENTER,
    ],
    'borders' => [
        'allBorders' => [
            'borderStyle' => Border::BORDER_THIN,
        ],
    ],
];

$sheet->getStyle('A1:N1')->applyFromArray($headerStyle);

// Ambil data siswa untuk contoh
$siswaQuery = $conn->query("SELECT nama_siswa, nis FROM tb_siswa ORDER BY nama_siswa LIMIT 5");
$row = 2;
$no = 1;

while ($siswa = $siswaQuery->fetch_assoc()) {
    $sheet->setCellValueByColumnAndRow(1, $row, $no); // No
    $sheet->setCellValueByColumnAndRow(2, $row, $siswa['nama_siswa']); // NAMA_PESERTA_DIDIK
    $sheet->setCellValueByColumnAndRow(3, $row, $siswa['nis']); // NISN

    // Kosongkan kolom nilai (kolom D-N)
    for ($col = 4; $col <= 14; $col++) {
        $sheet->setCellValueByColumnAndRow($col, $row, '');
    }

    $row++;
    $no++;
}

// Style untuk data
$dataStyle = [
    'borders' => [
        'allBorders' => [
            'borderStyle' => Border::BORDER_THIN,
        ],
    ],
    'alignment' => [
        'horizontal' => Alignment::HORIZONTAL_LEFT,
    ],
];

$sheet->getStyle('A2:N' . ($row - 1))->applyFromArray($dataStyle);

// Set lebar kolom
$sheet->getColumnDimension('A')->setWidth(5); // No
$sheet->getColumnDimension('B')->setWidth(30); // NAMA_PESERTA_DIDIK
$sheet->getColumnDimension('C')->setWidth(15); // NISN
for ($col = 'D'; $col <= 'N'; $col++) {
    $sheet->getColumnDimension($col)->setWidth(20); // Kolom nilai
}

// Set tinggi baris header
$sheet->getRowDimension(1)->setRowHeight(25);

// Buat file Excel
$writer = new Xlsx($spreadsheet);

// Set header untuk download
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="format_import_leger_nilai.xlsx"');
header('Cache-Control: max-age=0');

// Output file
$writer->save('php://output');
exit;
?>
