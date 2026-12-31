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
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

// Get filter values
$filter_tingkat = isset($_GET['filter_tingkat']) ? $_GET['filter_tingkat'] : '';
$filter_kelas   = isset($_GET['filter_kelas'])   ? intval($_GET['filter_kelas']) : 0;
$filter_tahun   = isset($_GET['filter_tahun'])   ? $_GET['filter_tahun'] : '2024/2025';

// Get class name for filename
$kelas_name_str = 'Semua';
if ($filter_kelas > 0) {
    $kelas_name_query = $conn->query("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = $filter_kelas");
    if ($kelas_name_row = $kelas_name_query->fetch_assoc()) {
        $kelas_name_str = $kelas_name_row['nama_kelas'];
    }
} elseif (!empty($filter_tingkat)) {
    $kelas_name_str = 'Tingkat_' . $filter_tingkat;
}

// Get id_jurusan from selected class
$id_jurusan_kelas = NULL;
if ($filter_kelas > 0) {
    $kelas_query = $conn->query("SELECT id_jurusan FROM tb_kelas WHERE id_kelas = $filter_kelas");
    if ($kelas_row = $kelas_query->fetch_assoc()) {
        $id_jurusan_kelas = $kelas_row['id_jurusan'];
    }
} elseif (!empty($filter_tingkat)) {
    $kelas_query = $conn->query("SELECT k.id_jurusan FROM tb_kelas k WHERE k.nama_kelas LIKE '$filter_tingkat%' LIMIT 1");
    if ($kelas_row = $kelas_query->fetch_assoc()) {
        $id_jurusan_kelas = $kelas_row['id_jurusan'];
    }
}

// Get mapel based on jurisdiction
if ($id_jurusan_kelas) {
    $mapel_query = "SELECT * FROM mapel WHERE id_jurusan IS NULL OR id_jurusan = $id_jurusan_kelas ORDER BY COALESCE(urutan, 999), id_jurusan, nama_mapel";
} else {
    $mapel_query = "SELECT * FROM mapel ORDER BY COALESCE(urutan, 999), id_jurusan, nama_mapel";
}
$mapel_result = $conn->query($mapel_query);
$mapel_array = [];
while ($row = $mapel_result->fetch_assoc()) {
    $mapel_array[] = $row;
}

// Get students
$where_kelas = "";
if (!empty($filter_tingkat)) {
    $where_kelas = " WHERE k.nama_kelas LIKE '" . $conn->real_escape_string($filter_tingkat) . "%'";
}
if ($filter_kelas > 0) {
    $where_kelas = " WHERE s.id_kelas = " . intval($filter_kelas);
}
$siswa_result = $conn->query("SELECT s.id_siswa, s.nis, s.nama_siswa, k.nama_kelas FROM tb_siswa s LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas $where_kelas ORDER BY k.nama_kelas, s.nama_siswa");
$siswa_list = [];
while ($row = $siswa_result->fetch_assoc()) {
    $siswa_list[] = $row;
}

// Build nilai reguler lookup (all semesters, all years)
$nilai_lookup = [];
$query = $conn->query("SELECT id_siswa, id_pelajaran, nilai FROM tb_leger_nilai WHERE nilai IS NOT NULL");
while ($row = $query->fetch_assoc()) {
    $nilai_lookup[$row['id_siswa']][$row['id_pelajaran']][] = $row['nilai'];
}

// Calculate average reguler for each student & subject
$average_lookup = [];
foreach ($nilai_lookup as $id_siswa => $pelajaran_data) {
    foreach ($pelajaran_data as $id_pelajaran => $values) {
        if (count($values) > 0) {
            $average_lookup[$id_siswa][$id_pelajaran] = array_sum($values) / count($values);
        }
    }
}

// Build US lookup (filtered by filter_tahun)
$us_lookup = [];
$tahun_esc = $conn->real_escape_string($filter_tahun);
$us_query  = $conn->query("SELECT id_siswa, id_mapel, nilai_us FROM tb_nilai_us WHERE tahun_pelajaran = '$tahun_esc'");
if ($us_query) {
    while ($row = $us_query->fetch_assoc()) {
        $us_lookup[$row['id_siswa']][$row['id_mapel']] = floatval($row['nilai_us']);
    }
}

// ─── Spreadsheet setup ────────────────────────────────────────────────────────
$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Rekap Nilai Jadi');

// Title
$title = 'REKAP TOTAL NILAI JADI';
if ($filter_kelas > 0) {
    $kelas_name = $conn->query("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = $filter_kelas")->fetch_assoc();
    $title .= ' - ' . $kelas_name['nama_kelas'];
} elseif (!empty($filter_tingkat)) {
    $title .= ' - Tingkat ' . $filter_tingkat;
}
$title .= ' - TA ' . $filter_tahun;

// Column layout
$num_mapel  = count($mapel_array);
$col_first_mapel = 5; // E
$col_rata_total  = $col_first_mapel + $num_mapel;
$total_cols      = $col_rata_total;

// Merge title
$title_end = Coordinate::stringFromColumnIndex($total_cols);
$sheet->mergeCells('A1:' . $title_end . '1');
$sheet->setCellValue('A1', $title);
$sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);
$sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
$sheet->getRowDimension(1)->setRowHeight(20);

// Styles
$headerStyle = ['font' => ['bold' => true], 'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D9D9D9']], 'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]];
$dataStyle = ['alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER], 'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]];

// Column widths
$sheet->getColumnDimension('A')->setWidth(6);
$sheet->getColumnDimension('B')->setWidth(18);
$sheet->getColumnDimension('C')->setWidth(28);
$sheet->getColumnDimension('D')->setWidth(14);
for ($i = 0; $i < $num_mapel; $i++) {
    $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($col_first_mapel + $i))->setWidth(13);
}
$sheet->getColumnDimension(Coordinate::stringFromColumnIndex($col_rata_total))->setWidth(15);

// Header row
$headerRow = 3;
$sheet->getRowDimension($headerRow)->setRowHeight(36);
$sheet->setCellValue('A' . $headerRow, 'No')->getStyle('A' . $headerRow)->applyFromArray($headerStyle);
$sheet->setCellValue('B' . $headerRow, 'NIS')->getStyle('B' . $headerRow)->applyFromArray($headerStyle);
$sheet->setCellValue('C' . $headerRow, 'Nama Siswa')->getStyle('C' . $headerRow)->applyFromArray($headerStyle);
$sheet->setCellValue('D' . $headerRow, 'Kelas')->getStyle('D' . $headerRow)->applyFromArray($headerStyle);

foreach ($mapel_array as $idx => $mapel) {
    $col = Coordinate::stringFromColumnIndex($col_first_mapel + $idx);
    $sheet->setCellValue($col . $headerRow, $mapel['nama_mapel'])->getStyle($col . $headerRow)->applyFromArray($headerStyle);
}
$sheet->setCellValue(Coordinate::stringFromColumnIndex($col_rata_total) . $headerRow, 'Rata-rata Nilai Jadi')->getStyle(Coordinate::stringFromColumnIndex($col_rata_total) . $headerRow)->applyFromArray($headerStyle);

// Data rows
$row_num = 4;
$no = 1;
foreach ($siswa_list as $siswa) {
    $id_siswa = $siswa['id_siswa'];
    $sheet->setCellValue('A' . $row_num, $no);
    $sheet->setCellValue('B' . $row_num, $siswa['nis']);
    $sheet->setCellValue('C' . $row_num, $siswa['nama_siswa']);
    $sheet->setCellValue('D' . $row_num, $siswa['nama_kelas']);

    $total_nilai_jadi = 0;
    $count_nilai_jadi = 0;

    foreach ($mapel_array as $idx => $mapel) {
        $id_mapel = $mapel['id_mapel'];
        $col = Coordinate::stringFromColumnIndex($col_first_mapel + $idx);

        $nilai_semester = $average_lookup[$id_siswa][$id_mapel] ?? null;
        $nilai_us = $us_lookup[$id_siswa][$id_mapel] ?? null;
        $nilai_jadi = null;

        if ($nilai_semester !== null && $nilai_us !== null) {
            $nilai_jadi = (0.6 * $nilai_semester) + (0.4 * $nilai_us);
        } elseif ($nilai_semester !== null) {
            $nilai_jadi = $nilai_semester;
        } elseif ($nilai_us !== null) {
            $nilai_jadi = $nilai_us;
        }

        if ($nilai_jadi !== null) {
            $sheet->setCellValue($col . $row_num, number_format($nilai_jadi, 2));
            $total_nilai_jadi += $nilai_jadi;
            $count_nilai_jadi++;
        } else {
            $sheet->setCellValue($col . $row_num, '-');
        }
        $sheet->getStyle($col . $row_num)->applyFromArray($dataStyle);
    }

    // Rata-rata total nilai jadi
    $col_rata_letter = Coordinate::stringFromColumnIndex($col_rata_total);
    if ($count_nilai_jadi > 0) {
        $rata_rata_total = $total_nilai_jadi / $count_nilai_jadi;
        $sheet->setCellValue($col_rata_letter . $row_num, number_format($rata_rata_total, 2));
        $sheet->getStyle($col_rata_letter . $row_num)->getFont()->setBold(true);
    } else {
        $sheet->setCellValue($col_rata_letter . $row_num, '-');
    }
    $sheet->getStyle($col_rata_letter . $row_num)->applyFromArray($dataStyle);

    $sheet->getStyle('A' . $row_num . ':D' . $row_num)->applyFromArray($dataStyle);
    $row_num++;
    $no++;
}

// Freeze panes
$sheet->freezePane('E4');

// Output
$filename = 'rekap_nilai_jadi_kelas_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $kelas_name_str) . '_ta_' . str_replace('/', '-', $filter_tahun) . '.xlsx';
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="' . $filename . '"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;