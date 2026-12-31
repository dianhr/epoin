<?php
require '../../vendor/autoload.php';
include '../../config/koneksi.php';
session_start();

// Cek autentikasi admin
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Get filter values
$filter_tingkat = isset($_GET['tingkat']) ? $_GET['tingkat'] : '';
$filter_kelas = isset($_GET['kelas']) ? intval($_GET['kelas']) : 0;
$filter_semester = isset($_GET['semester']) ? intval($_GET['semester']) : 1;
$filter_tahun = isset($_GET['tahun']) ? $_GET['tahun'] : '2024/2025';
$filter_jurusan = isset($_GET['id_jurusan']) ? intval($_GET['id_jurusan']) : null;

// If filter_kelas is set, get the Jurusan from kelas
if ($filter_kelas) {
    $kelas_info = $conn->query("SELECT id_jurusan FROM tb_kelas WHERE id_kelas = " . intval($filter_kelas))->fetch_assoc();
    $filter_jurusan = $kelas_info['id_jurusan'] ?? null;
}

// Get mapel based on Jurusan filter (mapel umum + mapel Jurusan)
$mapel_array = [];
if ($filter_jurusan) {
    // Get mapel umum
    $mapel_umum_result = $conn->query("SELECT id_mapel, nama_mapel, id_jurusan FROM mapel WHERE id_jurusan IS NULL ORDER BY nama_mapel");
    while ($row = $mapel_umum_result->fetch_assoc()) {
        $mapel_array[] = $row;
    }
    // Get mapel for specific Jurusan
    $mapel_jurusan_result = $conn->query("
        SELECT m.id_mapel, m.nama_mapel, m.id_jurusan, j.nama_jurusan 
        FROM mapel m 
        INNER JOIN jurusan j ON m.id_jurusan = j.id_jurusan
        WHERE m.id_jurusan = " . intval($filter_jurusan) . "
        ORDER BY m.nama_mapel
    ");
    while ($row = $mapel_jurusan_result->fetch_assoc()) {
        $mapel_array[] = $row;
    }
} else {
    // Get all mapel
    $mapel_result = $conn->query("SELECT * FROM mapel ORDER BY nama_mapel");
    while ($row = $mapel_result->fetch_assoc()) {
        $mapel_array[] = $row;
    }
}

// Get students with optional class or tingkat filter
$where_conditions = [];
if ($filter_kelas > 0) {
    $where_conditions[] = "s.id_kelas = " . intval($filter_kelas);
} elseif (!empty($filter_tingkat)) {
    $tingkat_safe = $conn->real_escape_string($filter_tingkat);
    $where_conditions[] = "k.nama_kelas LIKE '$tingkat_safe%'";
}

$where_clause = !empty($where_conditions) ? "WHERE " . implode(' AND ', $where_conditions) : "";

$siswa_result = $conn->query("SELECT s.*, k.nama_kelas 
    FROM tb_siswa s 
    LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas 
    $where_clause
    ORDER BY k.nama_kelas, s.nama_siswa");

// Get nilai for current semester and tahun pelajaran
$nilai_by_siswa_pelajaran = [];
$semester_safe = intval($filter_semester);
$tahun_safe = $conn->real_escape_string($filter_tahun);
$nilai_query = $conn->query("SELECT * FROM tb_leger_nilai WHERE semester = $semester_safe AND tahun_pelajaran = '$tahun_safe'");
while ($row = $nilai_query->fetch_assoc()) {
    $nilai_by_siswa_pelajaran[$row['id_siswa']][$row['id_pelajaran']] = $row['nilai'];
}

// Get kelas name for title
$kelas_name = 'Semua Kelas';
$jurusan_name = '';
if ($filter_kelas > 0) {
    $kelas_data = $conn->query("SELECT k.nama_kelas, j.nama_jurusan FROM tb_kelas k LEFT JOIN jurusan j ON k.id_jurusan = j.id_jurusan WHERE k.id_kelas = $filter_kelas")->fetch_assoc();
    if ($kelas_data) {
        $kelas_name = $kelas_data['nama_kelas'];
        $jurusan_name = $kelas_data['nama_jurusan'] ?? '';
    }
} elseif (!empty($filter_tingkat)) {
    $kelas_name = 'Tingkat ' . $filter_tingkat;
} elseif ($filter_jurusan) {
    $jurusan_data = $conn->query("SELECT nama_jurusan FROM jurusan WHERE id_jurusan = " . intval($filter_jurusan))->fetch_assoc();
    $jurusan_name = $jurusan_data['nama_jurusan'] ?? '';
}

// Create PDF
$pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);

// Set document information
$pdf->SetCreator('E-Poin');
$pdf->SetAuthor('Admin');
$pdf->SetTitle("Leger Nilai Semester $filter_semester - Tahun Pelajaran $filter_tahun");

// Remove default header/footer
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);

// Set margins
$pdf->SetMargins(5, 5, 5);

// Set auto page breaks
$pdf->SetAutoPageBreak(true, 5);

// Add a page
$pdf->AddPage('L', 'A4');

// Watermark logo sekolah (sama seperti dashboard/rapor/cetak.php)
$wm_path = dirname(__DIR__, 2) . '/assets/logosmknrapor.jpg';
if (is_file($wm_path)) {
    $bMargin = $pdf->getBreakMargin();
    $auto_page_break = $pdf->getAutoPageBreak();
    $pdf->SetAutoPageBreak(false, 0);
    $pdf->SetAlpha(0.14);
    // A4 Landscape: 297mm x 210mm -> letakkan logo 105mm tepat di tengah halaman
    $pdf->Image($wm_path, 96, 52, 105, 0, '', '', '', false, 300, '', false, false, 0);
    $pdf->SetAlpha(1);
    $pdf->SetAutoPageBreak($auto_page_break, $bMargin);
    $pdf->setPageMark();
}

// Set font
$pdf->SetFont('helvetica', '', 8);

// Title
$pdf->SetFont('helvetica', 'B', 12);
$pdf->Cell(0, 10, "LEGER NILAI SEMESTER $filter_semester", 0, true, 'C');
$pdf->SetFont('helvetica', '', 10);
$pdf->Cell(0, 8, "Tahun Pelajaran: $filter_tahun", 0, true, 'C');
$pdf->Cell(0, 8, "Kelas: $kelas_name" . ($jurusan_name ? " ($jurusan_name)" : ""), 0, true, 'C');
$pdf->Ln(5);

// Calculate column widths
$total_mapel = count($mapel_array);
$nis_width = 25;
$name_width = 45;
$kelas_width = 30;
$action_width = 20;
$available_width = 287 - ($nis_width + $name_width + $kelas_width + $action_width);
$mapel_width = floor($available_width / max($total_mapel, 1));
if ($mapel_width < 15) $mapel_width = 15;
if ($mapel_width > 40) $mapel_width = 40;

// Header
$pdf->SetFillColor(220, 220, 220);
$pdf->SetFont('helvetica', 'B', 7);
$pdf->Cell(8, 25, 'No', 1, 0, 'C', true);
$pdf->Cell($nis_width, 25, 'NIS', 1, 0, 'C', true);
$pdf->Cell($name_width, 25, 'Nama Siswa', 1, 0, 'C', true);
$pdf->Cell($kelas_width, 25, 'Kelas', 1, 0, 'C', true);

foreach ($mapel_array as $mapel) {
    $mapel_name = $mapel['nama_mapel'];
    // Add jurusan suffix for jurusan-specific mapel
    if (!empty($mapel['id_jurusan'])) {
        $jur = $conn->query("SELECT nama_jurusan FROM jurusan WHERE id_jurusan = " . intval($mapel['id_jurusan']))->fetch_assoc();
        if ($jur) {
            $mapel_name .= ' (' . substr($jur['nama_jurusan'], 0, 3) . ')';
        }
    }
    $pdf->Cell($mapel_width, 25, substr($mapel_name, 0, 15), 1, 0, 'C', true);
}
$pdf->Cell(15, 25, 'Rata2', 1, 1, 'C', true);

// Data rows
$pdf->SetFont('helvetica', '', 7);
$no = 1;
while ($siswa = $siswa_result->fetch_assoc()) {
    $pdf->Cell(8, 8, $no++, 1, 0, 'C');
    $pdf->Cell($nis_width, 8, $siswa['nis'], 1, 0, 'L');
    $pdf->Cell($name_width, 8, substr($siswa['nama_siswa'], 0, 20), 1, 0, 'L');
    $pdf->Cell($kelas_width, 8, substr($siswa['nama_kelas'] ?? '-', 0, 12), 1, 0, 'L');
    
    $total_nilai = 0;
    $count_nilai = 0;
    
    foreach ($mapel_array as $mapel) {
        $nilai = $nilai_by_siswa_pelajaran[$siswa['id_siswa']][$mapel['id_mapel']] ?? '-';
        if (is_numeric($nilai)) {
            $total_nilai += floatval($nilai);
            $count_nilai++;
            $nilai = number_format($nilai, 0);
        }
        $pdf->Cell($mapel_width, 8, $nilai, 1, 0, 'C');
    }
    
    $rata = $count_nilai > 0 ? number_format($total_nilai / $count_nilai, 1) : '-';
    $pdf->Cell(15, 8, $rata, 1, 1, 'C');
    
    // Add new page if needed
    if ($no > 25) {
        $pdf->AddPage('L', 'A4');
        
        // Repeat header on new page
        $pdf->SetFillColor(220, 220, 220);
        $pdf->SetFont('helvetica', 'B', 7);
        $pdf->Cell(8, 25, 'No', 1, 0, 'C', true);
        $pdf->Cell($nis_width, 25, 'NIS', 1, 0, 'C', true);
        $pdf->Cell($name_width, 25, 'Nama Siswa', 1, 0, 'C', true);
        $pdf->Cell($kelas_width, 25, 'Kelas', 1, 0, 'C', true);
        
        foreach ($mapel_array as $mapel) {
            $mapel_name = $mapel['nama_mapel'];
            if (!empty($mapel['id_jurusan'])) {
                $jur = $conn->query("SELECT nama_jurusan FROM jurusan WHERE id_jurusan = " . intval($mapel['id_jurusan']))->fetch_assoc();
                if ($jur) {
                    $mapel_name .= ' (' . substr($jur['nama_jurusan'], 0, 3) . ')';
                }
            }
            $pdf->Cell($mapel_width, 25, substr($mapel_name, 0, 15), 1, 0, 'C', true);
        }
        $pdf->Cell(15, 25, 'Rata2', 1, 1, 'C', true);
        
        $pdf->SetFont('helvetica', '', 7);
        $no = 1;
    }
}

// Footer
$pdf->Ln(10);
$pdf->SetFont('helvetica', 'I', 8);
$pdf->Cell(0, 5, 'Dicetak pada: ' . date('d-m-Y H:i:s'), 0, true, 'L');

// Output PDF
$filename = "leger_nilai_semester_{$filter_semester}";
if (!empty($filter_tingkat)) {
    $filename .= "_tingkat_{$filter_tingkat}";
}
$filename .= "_{$filter_tahun}.pdf";

$pdf->Output($filename, 'I');
?>
