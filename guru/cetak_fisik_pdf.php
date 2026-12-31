<?php
session_start();
require_once '../vendor/autoload.php';
include '../config/koneksi.php';

if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['guru', 'walas'], true)) {
    header('Location: ../login.php');
    exit;
}

$id_guru = (int)($_SESSION['id_guru'] ?? 0);
$pjok_check = $conn->prepare("SELECT 1 FROM guru_mapel gm
    JOIN mapel m ON gm.id_mapel = m.id_mapel
    WHERE gm.id_guru = ? AND (LOWER(m.nama_mapel) LIKE '%pjok%' OR LOWER(m.nama_mapel) LIKE '%jasmani%' OR LOWER(m.nama_mapel) LIKE '%olahraga%')
    LIMIT 1");
if (!$pjok_check) {
    exit('Akses tidak tersedia.');
}
$pjok_check->bind_param('i', $id_guru);
$pjok_check->execute();
$pjok_check->store_result();
if ($pjok_check->num_rows === 0) {
    exit('Akses tidak tersedia.');
}
$pjok_check->close();

$kelas_id = (int)($_GET['fisik_kelas'] ?? 0);
$kelas_where = $kelas_id > 0 ? " WHERE s.id_kelas = {$kelas_id}" : '';
$siswa_result = $conn->query("SELECT s.id_siswa, s.nama_siswa, k.nama_kelas
    FROM tb_siswa s LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
    {$kelas_where} ORDER BY k.nama_kelas, s.nama_siswa");
if (!$siswa_result) {
    exit('Data siswa tidak dapat diambil.');
}

function nilaiKebugaranPdf(string $kategori, array $data, string $gender): ?int
{
    if ($kategori === 'lari_sprint' && $data['lari_sprint_detik'] !== null) {
        $value = (float)$data['lari_sprint_detik'];
        if ($gender === 'L') return $value <= 7.2 ? 5 : ($value <= 8.3 ? 4 : ($value <= 9.6 ? 3 : ($value <= 11 ? 2 : 1)));
        if ($gender === 'P') return $value <= 8.4 ? 5 : ($value <= 9.8 ? 4 : ($value <= 11.4 ? 3 : ($value <= 13.4 ? 2 : 1)));
    }
    if ($kategori === 'pull_up') {
        $field = $gender === 'L' ? 'pull_up_putra_kali' : 'gantung_siku_putri_kali';
        if ($gender && $data[$field] !== null) {
            $value = (int)$data[$field];
            if ($gender === 'L') return $value > 19 ? 5 : ($value >= 14 ? 4 : ($value >= 9 ? 3 : ($value >= 5 ? 2 : 1)));
            return $value > 41 ? 5 : ($value >= 22 ? 4 : ($value >= 10 ? 3 : ($value >= 3 ? 2 : 1)));
        }
    }
    if ($kategori === 'situp' && $data['situp_kali'] !== null) {
        $value = (int)$data['situp_kali'];
        if ($gender === 'L') return $value > 41 ? 5 : ($value >= 30 ? 4 : ($value >= 21 ? 3 : ($value >= 10 ? 2 : 1)));
        if ($gender === 'P') return $value > 28 ? 5 : ($value >= 20 ? 4 : ($value >= 10 ? 3 : ($value >= 3 ? 2 : 1)));
    }
    if ($kategori === 'vertical_jump' && $data['vertical_jump_cm'] !== null) {
        $value = (int)$data['vertical_jump_cm'];
        if ($gender === 'L') return $value > 73 ? 5 : ($value >= 60 ? 4 : ($value >= 50 ? 3 : ($value >= 39 ? 2 : 1)));
        if ($gender === 'P') return $value > 50 ? 5 : ($value >= 39 ? 4 : ($value >= 31 ? 3 : ($value >= 23 ? 2 : 1)));
    }
    if ($kategori === 'lari_jarak') {
        $field = $gender === 'L' ? 'lari_1200m_detik' : 'lari_1000m_detik';
        if ($gender && $data[$field] !== null) {
            $value = (float)$data[$field];
            if ($gender === 'L') return $value <= 3.14 ? 5 : ($value <= 3.25 ? 4 : ($value <= 5.12 ? 3 : ($value <= 6.33 ? 2 : 1)));
            return $value <= 3.52 ? 5 : ($value <= 4.56 ? 4 : ($value <= 5.58 ? 3 : ($value <= 7.23 ? 2 : 1)));
        }
    }
    return null;
}

$fitness_by_student = [];
$fitness_result = $conn->query("SELECT id_siswa, kategori_cek, jenis_kelamin, lari_sprint_detik,
    pull_up_putra_kali, gantung_siku_putri_kali, situp_kali, vertical_jump_cm,
    lari_1200m_detik, lari_1000m_detik FROM cek_fisik_siswa");
if ($fitness_result) {
    while ($row = $fitness_result->fetch_assoc()) {
        $score = nilaiKebugaranPdf($row['kategori_cek'], $row, $row['jenis_kelamin'] ?? '');
        if ($score !== null) {
            $fitness_by_student[$row['id_siswa']][] = $score;
        }
    }
}

$physical_by_student = [];
$physical_result = $conn->query("SELECT f.id_siswa, f.tempat_lahir, f.tanggal_lahir, f.umur,
    f.tinggi_badan, f.berat_badan, f.imt, f.kategori_imt, f.keterangan
    FROM fisik_siswa f");
if ($physical_result) {
    while ($row = $physical_result->fetch_assoc()) {
        $physical_by_student[$row['id_siswa']] = $row;
    }
}

function kategoriKebugaranPdf(array $scores): string
{
    if (count($scores) !== 5) return 'Belum lengkap';
    $total = array_sum($scores);
    if ($total >= 22) return 'Sangat baik';
    if ($total >= 18) return 'Baik';
    if ($total >= 14) return 'Sedang';
    if ($total >= 10) return 'Kurang';
    return 'Kurang sekali';
}

$kelas_name = 'Semua Kelas';
if ($kelas_id > 0) {
    $kelas_row = $conn->query("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = {$kelas_id}")->fetch_assoc();
    $kelas_name = $kelas_row['nama_kelas'] ?? 'Kelas';
}

$pdf = new TCPDF('L', 'mm', 'A4', true, 'UTF-8', false);
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->SetCreator('E-Poin');
$pdf->SetAuthor('E-Poin');
$pdf->SetTitle('Tes Kebugaran Jasmani Indonesi - SMKN 1 CIKAMPEK');
$pdf->SetMargins(6, 6, 6);
$pdf->SetAutoPageBreak(true, 6);
$pdf->AddPage('L', 'A4');
$pdf->SetFont('helvetica', 'B', 14);
$pdf->Cell(0, 8, 'TES KEBUGARAN JASMANI INDONESI', 0, 1, 'C');
$pdf->SetFont('helvetica', 'B', 11);
$pdf->Cell(0, 7, 'SMKN 1 CIKAMPEK', 0, 1, 'C');
$pdf->SetFont('helvetica', '', 9);
$pdf->Cell(0, 6, 'Kelas: ' . $kelas_name . ' | Dicetak: ' . date('d-m-Y H:i'), 0, 1, 'C');
$pdf->Ln(3);

$headers = ['No', 'Nama Siswa', 'Kelas', 'Tempat, Tgl Lahir', 'Umur', 'Tinggi', 'Berat', 'IMT', 'Kategori IMT', 'Nilai Kebugaran', 'Kategori Kebugaran', 'Keterangan'];
$widths = [8, 38, 23, 36, 12, 14, 14, 14, 28, 25, 30, 45];
$pdf->SetFillColor(220, 230, 241);
$pdf->SetFont('helvetica', 'B', 7);
foreach ($headers as $i => $header) {
    $pdf->Cell($widths[$i], 10, $header, 1, 0, 'C', true);
}
$pdf->Ln();

$pdf->SetFont('helvetica', '', 7);
$no = 1;
while ($student = $siswa_result->fetch_assoc()) {
    $physical = $physical_by_student[$student['id_siswa']] ?? [];
    $scores = $fitness_by_student[$student['id_siswa']] ?? [];
    $total_score = count($scores) > 0 ? array_sum($scores) . '/25' : '-';
    $fitness_category = kategoriKebugaranPdf($scores);
    $birth = '-';
    if (!empty($physical['tempat_lahir']) || !empty($physical['tanggal_lahir'])) {
        $birth = trim(($physical['tempat_lahir'] ?? '') . (!empty($physical['tempat_lahir']) && !empty($physical['tanggal_lahir']) ? ', ' : '') . (!empty($physical['tanggal_lahir']) ? date('d-m-Y', strtotime($physical['tanggal_lahir'])) : ''));
    }
    $values = [
        $no++, $student['nama_siswa'], $student['nama_kelas'] ?? '-', $birth,
        !empty($physical['umur']) ? $physical['umur'] . ' th' : '-',
        $physical['tinggi_badan'] ?? '-', $physical['berat_badan'] ?? '-', $physical['imt'] ?? '-',
        $physical['kategori_imt'] ?? '-', $total_score, $fitness_category, $physical['keterangan'] ?? '-'
    ];
    foreach ($values as $i => $value) {
        $pdf->Cell($widths[$i], 8, substr((string)$value, 0, $i === 11 ? 35 : 24), 1, 0, $i === 0 ? 'C' : 'L');
    }
    $pdf->Ln();
}

$pdf->Output('tes_kebugaran_jasmani_indonesi.pdf', 'I');
