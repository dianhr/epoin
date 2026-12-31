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

// Get mapel based on jurisdiction - urutkan berdasarkan kolom urutan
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

$siswa_result = $conn->query("
    SELECT s.id_siswa, s.nis, s.nama_siswa, k.nama_kelas 
    FROM tb_siswa s 
    LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
    $where_kelas
    ORDER BY k.nama_kelas, s.nama_siswa
");

$siswa_list = [];
while ($row = $siswa_result->fetch_assoc()) {
    $siswa_list[] = $row;
}

// Build nilai reguler lookup (all semesters, all tahun)
$semester_values = [1, 2, 3, 4, 5, 6];
$tahun_values    = ['2023/2024', '2024/2025', '2025/2026'];

$nilai_lookup = [];
foreach ($semester_values as $semester) {
    foreach ($tahun_values as $tahun) {
        $query = $conn->query("
            SELECT id_siswa, id_pelajaran, nilai 
            FROM tb_leger_nilai 
            WHERE semester = $semester AND tahun_pelajaran = '$tahun'
        ");
        while ($row = $query->fetch_assoc()) {
            $nilai_lookup[$row['id_siswa']][$row['id_pelajaran']][$semester][] = $row['nilai'];
        }
    }
}

// Calculate average reguler for each student & subject
$average_lookup = [];
foreach ($nilai_lookup as $id_siswa => $pelajaran_data) {
    foreach ($pelajaran_data as $id_pelajaran => $semester_data) {
        $all_values = [];
        foreach ($semester_data as $semester => $values) {
            $all_values = array_merge($all_values, $values);
        }
        if (count($all_values) > 0) {
            $average_lookup[$id_siswa][$id_pelajaran] = array_sum($all_values) / count($all_values);
        }
    }
}

// Build US lookup: $us_lookup[id_siswa][id_mapel] = nilai_us (filtered by filter_tahun)
$us_lookup = [];
$tahun_esc = $conn->real_escape_string($filter_tahun);
$us_query  = $conn->query("
    SELECT id_siswa, id_mapel, nilai_us 
    FROM tb_nilai_us 
    WHERE tahun_pelajaran = '$tahun_esc'
");
if ($us_query) {
    while ($row = $us_query->fetch_assoc()) {
        $us_lookup[$row['id_siswa']][$row['id_mapel']] = floatval($row['nilai_us']);
    }
}

// Build PKL lookup: $pkl_lookup[id_siswa] = nilai_pkl
$pkl_lookup = [];
$pkl_query  = $conn->query("SELECT id_siswa, nilai_pkl FROM data_pkl");
if ($pkl_query) {
    while ($row = $pkl_query->fetch_assoc()) {
        $pkl_lookup[$row['id_siswa']] = floatval($row['nilai_pkl']);
    }
}

// ─── Spreadsheet setup ────────────────────────────────────────────────────────
$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Rekap Leger Nilai');

// Title text
$title = 'REKAP LEGER NILAI (RATA-RATA SEMUA SEMESTER)';
if ($filter_kelas > 0) {
    $kelas_name = $conn->query("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = $filter_kelas")->fetch_assoc();
    $title .= ' - ' . $kelas_name['nama_kelas'];
} elseif (!empty($filter_tingkat)) {
    $title .= ' - Tingkat ' . $filter_tingkat;
}
if (!empty($filter_tahun)) {
    $title .= ' - TA ' . $filter_tahun;
}

// Column layout:
// 1=No, 2=NIS, 3=Nama, 4=Kelas,
// 5..4+2n = Mapel i / US Mapel i (pairs),
// 4+2n+1 = PKL,
// 4+2n+2 = Rata-rata
$num_mapel  = count($mapel_array);
$col_first_mapel  = 5;                          // E
$col_pkl          = $col_first_mapel + 2 * $num_mapel;      // after all mapel+US pairs
$col_rata         = $col_pkl + 1;               // Rata-rata
$total_cols       = $col_rata;

// Merge title across all columns
$title_end = Coordinate::stringFromColumnIndex($total_cols);
$sheet->mergeCells('A1:' . $title_end . '1');
$sheet->setCellValue('A1', $title);
$sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);
$sheet->getStyle('A1')->getAlignment()
    ->setHorizontal(Alignment::HORIZONTAL_CENTER)
    ->setVertical(Alignment::VERTICAL_CENTER);
$sheet->getRowDimension(1)->setRowHeight(20);

// ─── Styles ───────────────────────────────────────────────────────────────────
$headerStyle = [
    'font'      => ['bold' => true],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
    'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D9D9D9']],
    'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
];
$headerStyleUS = [
    'font'      => ['bold' => true],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
    'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'BDD7EE']], // light-blue for US
    'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
];
$headerStylePKL = [
    'font'      => ['bold' => true],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
    'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'C6EFCE']], // light-green for PKL
    'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
];
$dataStyle = [
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
    'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
];

// ─── Column widths ────────────────────────────────────────────────────────────
$sheet->getColumnDimension('A')->setWidth(6);   // No
$sheet->getColumnDimension('B')->setWidth(18);  // NIS
$sheet->getColumnDimension('C')->setWidth(28);  // Nama
$sheet->getColumnDimension('D')->setWidth(14);  // Kelas

for ($i = 0; $i < $num_mapel; $i++) {
    $colMapel = Coordinate::stringFromColumnIndex($col_first_mapel + 2 * $i);
    $colUS    = Coordinate::stringFromColumnIndex($col_first_mapel + 2 * $i + 1);
    $sheet->getColumnDimension($colMapel)->setWidth(13);
    $sheet->getColumnDimension($colUS)->setWidth(10);
}
$sheet->getColumnDimension(Coordinate::stringFromColumnIndex($col_pkl))->setWidth(10);
$sheet->getColumnDimension(Coordinate::stringFromColumnIndex($col_rata))->setWidth(12);

// ─── Header row ───────────────────────────────────────────────────────────────
$headerRow = 3;
$sheet->getRowDimension($headerRow)->setRowHeight(36);

$sheet->setCellValue('A' . $headerRow, 'No');           $sheet->getStyle('A' . $headerRow)->applyFromArray($headerStyle);
$sheet->setCellValue('B' . $headerRow, 'NIS');          $sheet->getStyle('B' . $headerRow)->applyFromArray($headerStyle);
$sheet->setCellValue('C' . $headerRow, 'Nama Siswa');   $sheet->getStyle('C' . $headerRow)->applyFromArray($headerStyle);
$sheet->setCellValue('D' . $headerRow, 'Kelas');        $sheet->getStyle('D' . $headerRow)->applyFromArray($headerStyle);

foreach ($mapel_array as $idx => $mapel) {
    $colM = Coordinate::stringFromColumnIndex($col_first_mapel + 2 * $idx);
    $colU = Coordinate::stringFromColumnIndex($col_first_mapel + 2 * $idx + 1);

    $sheet->setCellValue($colM . $headerRow, $mapel['nama_mapel']);
    $sheet->getStyle($colM . $headerRow)->applyFromArray($headerStyle);

    $sheet->setCellValue($colU . $headerRow, 'US ' . $mapel['nama_mapel']);
    $sheet->getStyle($colU . $headerRow)->applyFromArray($headerStyleUS);
}

$colPklLetter  = Coordinate::stringFromColumnIndex($col_pkl);
$colRataLetter = Coordinate::stringFromColumnIndex($col_rata);

$sheet->setCellValue($colPklLetter  . $headerRow, 'PKL');
$sheet->getStyle($colPklLetter . $headerRow)->applyFromArray($headerStylePKL);

$sheet->setCellValue($colRataLetter . $headerRow, 'Rata-rata');
$sheet->getStyle($colRataLetter . $headerRow)->applyFromArray($headerStyle);

// ─── Data rows ────────────────────────────────────────────────────────────────
$row_num = 4;
$no      = 1;

foreach ($siswa_list as $siswa) {
    $id_siswa = $siswa['id_siswa'];

    $sheet->setCellValue('A' . $row_num, $no);
    $sheet->setCellValue('B' . $row_num, $siswa['nis']);
    $sheet->setCellValue('C' . $row_num, $siswa['nama_siswa']);
    $sheet->setCellValue('D' . $row_num, $siswa['nama_kelas']);

    $total_nilai  = 0;
    $count_nilai  = 0;

    foreach ($mapel_array as $idx => $mapel) {
        $id_mapel = $mapel['id_mapel'];
        $colM = Coordinate::stringFromColumnIndex($col_first_mapel + 2 * $idx);
        $colU = Coordinate::stringFromColumnIndex($col_first_mapel + 2 * $idx + 1);

        // Reguler rata-rata
        $nilai_reg = $average_lookup[$id_siswa][$id_mapel] ?? null;
        if ($nilai_reg !== null) {
            $sheet->setCellValue($colM . $row_num, number_format($nilai_reg, 2));
            $total_nilai += $nilai_reg;
            $count_nilai++;
        } else {
            $sheet->setCellValue($colM . $row_num, '-');
        }
        $sheet->getStyle($colM . $row_num)->applyFromArray($dataStyle);

        // US nilai
        $nilai_us = $us_lookup[$id_siswa][$id_mapel] ?? null;
        if ($nilai_us !== null) {
            $sheet->setCellValue($colU . $row_num, number_format($nilai_us, 2));
        } else {
            $sheet->setCellValue($colU . $row_num, '-');
        }
        $sheet->getStyle($colU . $row_num)->applyFromArray($dataStyle);
        // Light blue fill for US data cells
        $sheet->getStyle($colU . $row_num)->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setRGB('EBF4FA');
    }

    // PKL
    $nilai_pkl = $pkl_lookup[$id_siswa] ?? null;
    if ($nilai_pkl !== null) {
        $sheet->setCellValue($colPklLetter . $row_num, number_format($nilai_pkl, 2));
    } else {
        $sheet->setCellValue($colPklLetter . $row_num, '-');
    }
    $sheet->getStyle($colPklLetter . $row_num)->applyFromArray($dataStyle);
    $sheet->getStyle($colPklLetter . $row_num)->getFill()
        ->setFillType(Fill::FILL_SOLID)
        ->getStartColor()->setRGB('EBF9EE');

    // Rata-rata (reguler only)
    if ($count_nilai > 0) {
        $rata_rata = $total_nilai / $count_nilai;
        $sheet->setCellValue($colRataLetter . $row_num, number_format($rata_rata, 2));
        $sheet->getStyle($colRataLetter . $row_num)->getFont()->setBold(true);
    } else {
        $sheet->setCellValue($colRataLetter . $row_num, '-');
    }
    $sheet->getStyle($colRataLetter . $row_num)->applyFromArray($dataStyle);

    // Style fixed columns
    $sheet->getStyle('A' . $row_num . ':D' . $row_num)->applyFromArray($dataStyle);

    $row_num++;
    $no++;
}

// ─── Freeze panes ─────────────────────────────────────────────────────────────
$sheet->freezePane('E4');

// ─── Output ───────────────────────────────────────────────────────────────────
$filename = 'rekap_leger_kelas_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $kelas_name_str) . '_ta_' . str_replace('/', '-', $filter_tahun) . '.xlsx';

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="' . $filename . '"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;