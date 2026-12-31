<?php
require '../vendor/autoload.php';
include '../config/koneksi.php'; // Untuk koneksi db, ambil contoh siswa
require_once __DIR__ . '/_auth.php';
hubin_require_auth();

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Format Import PKL');

// Header
$headers = [
    'NIS',
    'Nama Siswa',
    'Kelas',
    'Nama Perusahaan',
    'Mulai PKL',
    'Akhir PKL',
    'Nama Guru Pembimbing',
    'Pembimbing Industri', // Optional
    'Nilai PKL' // Optional
];
$sheet->fromArray($headers, null, 'A1');

// Ambil contoh data siswa, perusahaan, dan guru
$sample_siswa_query = $conn->query("SELECT s.nis, s.nama_siswa, k.nama_kelas FROM tb_siswa s LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas LIMIT 3");
$sample_perusahaan_query = $conn->query("SELECT nama_perusahaan FROM perusahaan LIMIT 1");
$sample_guru_query = $conn->query("SELECT nama_guru FROM guru LIMIT 1");

$sample_perusahaan = $sample_perusahaan_query ? $sample_perusahaan_query->fetch_assoc()['nama_perusahaan'] : 'PT Contoh Jaya';
$sample_guru = $sample_guru_query ? $sample_guru_query->fetch_assoc()['nama_guru'] : 'Bpk. Pembimbing';

$row_num = 2;
if ($sample_siswa_query && $sample_siswa_query->num_rows > 0) {
    while ($siswa = $sample_siswa_query->fetch_assoc()) {
        $sheet->setCellValue('A' . $row_num, $siswa['nis']);
        $sheet->setCellValue('B' . $row_num, $siswa['nama_siswa']);
        $sheet->setCellValue('C' . $row_num, $siswa['nama_kelas'] ?? 'Belum Ada');
        $sheet->setCellValue('D' . $row_num, $sample_perusahaan);
        $sheet->setCellValue('E' . $row_num, '2024-07-01'); // Contoh tanggal
        $sheet->setCellValue('F' . $row_num, '2024-12-31'); // Contoh tanggal
        $sheet->setCellValue('G' . $row_num, $sample_guru);
        $sheet->setCellValue('H' . $row_num, ''); // Pembimbing Industri (kosongkan)
        $sheet->setCellValue('I' . $row_num, ''); // Nilai PKL (kosongkan)
        $row_num++;
    }
}

// Styling Header
$sheet->getStyle('A1:I1')->applyFromArray([
    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '4F81BD']],
    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]
]);

// Format kolom tanggal
$sheet->getStyle('E:F')->getNumberFormat()->setFormatCode('dd-mm-yyyy');

// Atur lebar kolom otomatis
foreach (range('A', 'I') as $col) {
    $sheet->getColumnDimension($col)->setAutoSize(true);
}

// Set nama file
$filename = "contoh_import_pkl.xlsx";

// Output ke browser
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header("Content-Disposition: attachment;filename=\"$filename\"");
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;