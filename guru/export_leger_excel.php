<?php
session_start();
include '../config/koneksi.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;

if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'walas') {
    die('Akses ditolak');
}

$tahun_pelajaran = $_GET['tahun_pelajaran'] ?? '';
$id_kelas = $_SESSION['id_kelas'];

if (empty($tahun_pelajaran)) {
    die('Tahun pelajaran tidak valid');
}

require '../vendor/autoload.php';

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Leger Nilai');

$headerTextStyle = [
    'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFF']],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => '4e73df']]
];

$query_kelas = "SELECT nama_kelas FROM tb_kelas WHERE id_kelas = ?";
$stmt_kelas = $conn->prepare($query_kelas);
$stmt_kelas->bind_param("i", $id_kelas);
$stmt_kelas->execute();
$result_kelas = $stmt_kelas->get_result();
$nama_kelas = $result_kelas->fetch_assoc()['nama_kelas'];

$mapel_list = [];
$group_key = '';
if (preg_match('/^(XII|XI|X)[^A-Za-z]*([A-Za-z]+)/i', trim($nama_kelas), $matches)) {
    $group_key = strtoupper($matches[1]) . '-' . strtoupper($matches[2]);
}
if ($group_key !== '') {
    $stmt_mapel = $conn->prepare("
        SELECT m.id_mapel, m.nama_mapel
        FROM mapel_tingkat_jurusan mtj
        INNER JOIN mapel m ON m.id_mapel = mtj.id_mapel
        WHERE mtj.group_key = ?
        ORDER BY mtj.urutan ASC, m.nama_mapel ASC
    ");
    if ($stmt_mapel) {
        $stmt_mapel->bind_param("s", $group_key);
        if ($stmt_mapel->execute()) {
            $res_mapel = $stmt_mapel->get_result();
            while ($row = $res_mapel->fetch_assoc()) {
                $mapel_list[] = $row;
            }
        }
        $stmt_mapel->close();
    }
}

$semester_list = ['1', '2', '3', '4', '5', '6'];
$jml_semester = count($semester_list);
$jml_mapel = count($mapel_list);

$total_cols = 3 + $jml_mapel * ($jml_semester + 1) + 2;
$sheet->setCellValue('A1', 'Leger Nilai Kelas ' . $nama_kelas . ' - Tahun Pelajaran ' . $tahun_pelajaran);
$sheet->mergeCells('A1:' . getColumnLetter($total_cols) . '1');
$sheet->getStyle('A1')->applyFromArray(['font' => ['bold' => true, 'size' => 14], 'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]]);

$row_num = 3;
$col = 1;

$sheet->setCellValue(getColumnLetter($col) . $row_num, 'No');
$sheet->mergeCells(getColumnLetter($col) . $row_num . ':' . getColumnLetter($col) . ($row_num + 1));
$col++;

$sheet->setCellValue(getColumnLetter($col) . $row_num, 'NIS');
$sheet->mergeCells(getColumnLetter($col) . $row_num . ':' . getColumnLetter($col) . ($row_num + 1));
$col++;

$sheet->setCellValue(getColumnLetter($col) . $row_num, 'Nama Siswa');
$sheet->mergeCells(getColumnLetter($col) . $row_num . ':' . getColumnLetter($col) . ($row_num + 1));
$col++;

foreach ($mapel_list as $mapel) {
    $start_col = $col;
    $end_col = $col + $jml_semester;
    $sheet->setCellValue(getColumnLetter($start_col) . $row_num, $mapel['nama_mapel']);
    $sheet->mergeCells(getColumnLetter($start_col) . $row_num . ':' . getColumnLetter($end_col) . $row_num);
    $col = $end_col + 1;
}

$rata_col = $col;
$sheet->setCellValue(getColumnLetter($rata_col) . $row_num, 'Rata-rata');
$sheet->mergeCells(getColumnLetter($rata_col) . $row_num . ':' . getColumnLetter($rata_col) . ($row_num + 1));
$col++;

$peringkat_col = $col;
$sheet->setCellValue(getColumnLetter($peringkat_col) . $row_num, 'Peringkat');
$sheet->mergeCells(getColumnLetter($peringkat_col) . $row_num . ':' . getColumnLetter($peringkat_col) . ($row_num + 1));

$row_num++;
$col = 4;

foreach ($mapel_list as $mapel) {
    foreach ($semester_list as $sem) {
        $sheet->setCellValue(getColumnLetter($col) . $row_num, 'S' . $sem);
        $col++;
    }
    $sheet->setCellValue(getColumnLetter($col) . $row_num, 'R');
    $col++;
}

$headerRange = 'A' . ($row_num - 2) . ':' . getColumnLetter($col - 1) . $row_num;
$sheet->getStyle($headerRange)->applyFromArray($headerTextStyle);

$row_num++;

$siswa_list = [];
$res_siswa = $conn->query("SELECT id_siswa, nis, nama_siswa FROM tb_siswa WHERE id_kelas = $id_kelas ORDER BY nama_siswa");
while ($row = $res_siswa->fetch_assoc()) {
    $siswa_list[] = $row;
}

$leger_data = [];
foreach ($siswa_list as $siswa) {
    $leger_data[$siswa['id_siswa']] = [
        'nis' => $siswa['nis'],
        'nama_siswa' => $siswa['nama_siswa'],
        'nilai' => []
    ];
    foreach ($mapel_list as $mapel) {
        foreach ($semester_list as $sem) {
            $leger_data[$siswa['id_siswa']]['nilai'][$mapel['id_mapel']][$sem] = null;
        }
    }
}

if (!empty($siswa_list) && !empty($mapel_list)) {
    $id_siswa_list = array_column($siswa_list, 'id_siswa');
    $id_mapel_list = array_column($mapel_list, 'id_mapel');
    
    $id_siswa_str = implode(',', array_map('intval', $id_siswa_list));
    $id_mapel_str = implode(',', array_map('intval', $id_mapel_list));
    
    $query_leger = "SELECT ln.id_siswa, ln.id_pelajaran, ln.semester, ln.nilai 
                    FROM tb_leger_nilai ln 
                    WHERE ln.id_siswa IN ($id_siswa_str) 
                    AND ln.id_pelajaran IN ($id_mapel_str) 
                    AND ln.tahun_pelajaran = ?";
    $stmt_leger = $conn->prepare($query_leger);
    $stmt_leger->bind_param("s", $tahun_pelajaran);
    $stmt_leger->execute();
    $result_leger = $stmt_leger->get_result();
    
    while ($row = $result_leger->fetch_assoc()) {
        $leger_data[$row['id_siswa']]['nilai'][$row['id_pelajaran']][$row['semester']] = $row['nilai'];
    }
    $stmt_leger->close();
}

$siswa_ranking = [];
foreach ($leger_data as $id_siswa => $data) {
    $total_nilai = 0;
    $jumlah_nilai = 0;
    foreach ($mapel_list as $mapel) {
        foreach ($semester_list as $sem) {
            $nilai = $data['nilai'][$mapel['id_mapel']][$sem] ?? null;
            if ($nilai !== null && is_numeric($nilai) && floatval($nilai) > 0) {
                $total_nilai += floatval($nilai);
                $jumlah_nilai++;
            }
        }
    }
    if ($jumlah_nilai > 0) {
        $rata_rata = $total_nilai / $jumlah_nilai;
        $siswa_ranking[] = [
            'id_siswa' => $id_siswa,
            'rata_rata' => $rata_rata
        ];
    }
}

usort($siswa_ranking, function($a, $b) {
    return $b['rata_rata'] <=> $a['rata_rata'];
});

$peringkat_map = [];
$current_rank = 1;
foreach ($siswa_ranking as $rank_data) {
    $peringkat_map[$rank_data['id_siswa']] = $current_rank;
    $current_rank++;
}

$no = 1;
foreach ($leger_data as $id_siswa => $data) {
    $col = 1;
    
    $sheet->setCellValue(getColumnLetter($col) . $row_num, $no);
    $col++;
    
    $sheet->setCellValue(getColumnLetter($col) . $row_num, $data['nis']);
    $col++;
    
    $sheet->setCellValue(getColumnLetter($col) . $row_num, $data['nama_siswa']);
    $col++;
    
    $total_keseluruhan = 0;
    $jumlah_nilai_valid = 0;
    
    foreach ($mapel_list as $mapel) {
        $total_mapel = 0;
        $jumlah_mapel = 0;
        
        foreach ($semester_list as $sem) {
            $nilai = $data['nilai'][$mapel['id_mapel']][$sem] ?? null;
            $tampil_nilai = ($nilai !== null && is_numeric($nilai)) ? $nilai : '-';
            $sheet->setCellValue(getColumnLetter($col) . $row_num, $tampil_nilai);
            if ($nilai !== null && is_numeric($nilai) && floatval($nilai) > 0) {
                $total_mapel += floatval($nilai);
                $jumlah_mapel++;
            }
            $col++;
        }
        
        $rata_mapel = '-';
        if ($jumlah_mapel > 0) {
            $rata_mapel = $total_mapel / $jumlah_mapel;
            $total_keseluruhan += $rata_mapel;
            $jumlah_nilai_valid++;
            $sheet->setCellValue(getColumnLetter($col) . $row_num, number_format($rata_mapel, 2));
        } else {
            $sheet->setCellValue(getColumnLetter($col) . $row_num, '-');
        }
        $col++;
    }
    
    $rata_keseluruhan = '-';
    if ($jumlah_nilai_valid > 0) {
        $rata_keseluruhan = $total_keseluruhan / $jumlah_nilai_valid;
        $sheet->setCellValue(getColumnLetter($col) . $row_num, number_format($rata_keseluruhan, 2));
    } else {
        $sheet->setCellValue(getColumnLetter($col) . $row_num, '-');
    }
    $col++;
    
    $sheet->setCellValue(getColumnLetter($col) . $row_num, isset($peringkat_map[$id_siswa]) ? $peringkat_map[$id_siswa] : '-');
    
    $row_num++;
    $no++;
}

foreach (range(1, $total_cols) as $columnIndex) {
    $sheet->getColumnDimension(getColumnLetter($columnIndex))->setAutoSize(true);
}

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="Leger_Nilai_Kelas_' . $nama_kelas . '_' . $tahun_pelajaran . '.xlsx"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;

function getColumnLetter($index) {
    $letter = '';
    while ($index >= 1) {
        $remainder = ($index - 1) % 26;
        $letter = chr(65 + $remainder) . $letter;
        $index = intval(($index - $remainder) / 26);
    }
    return $letter;
}