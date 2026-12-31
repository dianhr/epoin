<?php
require '../vendor/autoload.php';
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Template Import Siswa');

// Header (5 kolom lengkap: nis, nisn, nama_siswa, nama_kelas, agama)
$headers = ['nis', 'nisn', 'nama_siswa', 'nama_kelas', 'agama'];
$sheet->fromArray($headers, NULL, 'A1');

// Contoh data (format teks untuk NIS & NISN agar leading zero tidak hilang)
$sheet->setCellValueExplicit('A2', '120260001', DataType::TYPE_STRING);
$sheet->setCellValueExplicit('B2', '0107110664', DataType::TYPE_STRING);
$sheet->setCellValue('C2', 'Contoh Nama Siswa');
$sheet->setCellValue('D2', 'X-TM1');
$sheet->setCellValue('E2', 'islam');

// Styling Header
$styleArray = [
    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
    'fill' => [
        'fillType' => Fill::FILL_SOLID,
        'startColor' => ['rgb' => '1E3A8A']
    ],
    'borders' => [
        'allBorders' => ['borderStyle' => Border::BORDER_THIN]
    ]
];
$sheet->getStyle('A1:E1')->applyFromArray($styleArray);
$sheet->getStyle('A2:E2')->applyFromArray([
    'borders' => [
        'allBorders' => ['borderStyle' => Border::BORDER_THIN]
    ]
]);

// Autosize columns
foreach (range('A', 'E') as $col) {
    $sheet->getColumnDimension($col)->setAutoSize(true);
}

$filename = "contoh_import_siswa.xlsx";
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header("Content-Disposition: attachment;filename=\"$filename\"");
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
