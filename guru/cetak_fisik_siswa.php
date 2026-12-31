<?php
session_start();
require_once '../vendor/autoload.php';
include '../config/koneksi.php';

if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['guru', 'walas'], true)) {
    header('Location: ../login.php');
    exit;
}

$id_guru = (int)($_SESSION['id_guru'] ?? 0);
$access = $conn->prepare("SELECT 1 FROM guru_mapel gm JOIN mapel m ON gm.id_mapel = m.id_mapel
    WHERE gm.id_guru = ? AND (LOWER(m.nama_mapel) LIKE '%pjok%' OR LOWER(m.nama_mapel) LIKE '%jasmani%' OR LOWER(m.nama_mapel) LIKE '%olahraga%') LIMIT 1");
$access->bind_param('i', $id_guru);
$access->execute();
$access->store_result();
if ($access->num_rows === 0) {
    exit('Akses tidak tersedia.');
}
$access->close();

$id_siswa = (int)($_GET['id_siswa'] ?? 0);
if ($id_siswa <= 0) {
    exit('Siswa tidak valid.');
}

$student_stmt = $conn->prepare("SELECT s.id_siswa, s.nama_siswa, k.nama_kelas
    FROM tb_siswa s LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas WHERE s.id_siswa = ? LIMIT 1");
$student_stmt->bind_param('i', $id_siswa);
$student_stmt->execute();
$student = $student_stmt->get_result()->fetch_assoc();
$student_stmt->close();
if (!$student) {
    exit('Data siswa tidak ditemukan.');
}

$physical = [];
$physical_stmt = $conn->prepare("SELECT tempat_lahir, tanggal_lahir, umur, tinggi_badan, berat_badan, imt, kategori_imt, keterangan
    FROM fisik_siswa WHERE id_siswa = ? LIMIT 1");
$physical_stmt->bind_param('i', $id_siswa);
$physical_stmt->execute();
$physical = $physical_stmt->get_result()->fetch_assoc() ?: [];
$physical_stmt->close();

$tests = [
    'lari_sprint' => ['label' => 'Lari Sprint 60 Meter', 'value' => '-', 'unit' => 'detik'],
    'pull_up' => ['label' => 'Pull Up / Gantung Siku', 'value' => '-', 'unit' => 'kali'],
    'situp' => ['label' => 'Sit Up 60 Detik', 'value' => '-', 'unit' => 'kali'],
    'vertical_jump' => ['label' => 'Vertical Jump', 'value' => '-', 'unit' => 'cm'],
    'lari_jarak' => ['label' => 'Lari Jarak Jauh', 'value' => '-', 'unit' => 'detik']
];
$gender = '';
$scores_by_category = [];
$fitness_stmt = $conn->prepare("SELECT kategori_cek, jenis_kelamin, lari_sprint_detik, pull_up_putra_kali,
    gantung_siku_putri_kali, situp_kali, vertical_jump_cm, lari_1200m_detik, lari_1000m_detik
    FROM cek_fisik_siswa WHERE id_siswa = ? ORDER BY kategori_cek");
$fitness_stmt->bind_param('i', $id_siswa);
$fitness_stmt->execute();
$fitness_result = $fitness_stmt->get_result();
$scores = [];
while ($row = $fitness_result->fetch_assoc()) {
    $gender = $row['jenis_kelamin'] ?: $gender;
    switch ($row['kategori_cek']) {
        case 'lari_sprint':
            $tests['lari_sprint']['value'] = $row['lari_sprint_detik'];
            $value = (float)$row['lari_sprint_detik'];
            $scores_by_category['lari_sprint'] = $gender === 'L' ? ($value <= 7.2 ? 5 : ($value <= 8.3 ? 4 : ($value <= 9.6 ? 3 : ($value <= 11 ? 2 : 1)))) : ($value <= 8.4 ? 5 : ($value <= 9.8 ? 4 : ($value <= 11.4 ? 3 : ($value <= 13.4 ? 2 : 1))));
            break;
        case 'pull_up':
            $field = $gender === 'L' ? 'pull_up_putra_kali' : 'gantung_siku_putri_kali';
            $tests['pull_up']['value'] = $row[$field];
            $value = (int)$row[$field];
            $scores_by_category['pull_up'] = $gender === 'L' ? ($value > 19 ? 5 : ($value >= 14 ? 4 : ($value >= 9 ? 3 : ($value >= 5 ? 2 : 1)))) : ($value > 41 ? 5 : ($value >= 22 ? 4 : ($value >= 10 ? 3 : ($value >= 3 ? 2 : 1))));
            break;
        case 'situp':
            $tests['situp']['value'] = $row['situp_kali'];
            $value = (int)$row['situp_kali'];
            $scores_by_category['situp'] = $gender === 'L' ? ($value > 41 ? 5 : ($value >= 30 ? 4 : ($value >= 21 ? 3 : ($value >= 10 ? 2 : 1)))) : ($value > 28 ? 5 : ($value >= 20 ? 4 : ($value >= 10 ? 3 : ($value >= 3 ? 2 : 1))));
            break;
        case 'vertical_jump':
            $tests['vertical_jump']['value'] = $row['vertical_jump_cm'];
            $value = (int)$row['vertical_jump_cm'];
            $scores_by_category['vertical_jump'] = $gender === 'L' ? ($value > 73 ? 5 : ($value >= 60 ? 4 : ($value >= 50 ? 3 : ($value >= 39 ? 2 : 1)))) : ($value > 50 ? 5 : ($value >= 39 ? 4 : ($value >= 31 ? 3 : ($value >= 23 ? 2 : 1))));
            break;
        case 'lari_jarak':
            $field = $gender === 'L' ? 'lari_1200m_detik' : 'lari_1000m_detik';
            $tests['lari_jarak']['value'] = $row[$field];
            $value = (float)$row[$field];
            $scores_by_category['lari_jarak'] = $gender === 'L' ? ($value <= 3.14 ? 5 : ($value <= 3.25 ? 4 : ($value <= 5.12 ? 3 : ($value <= 6.33 ? 2 : 1)))) : ($value <= 3.52 ? 5 : ($value <= 4.56 ? 4 : ($value <= 5.58 ? 3 : ($value <= 7.23 ? 2 : 1))));
            break;
    }
}
$fitness_stmt->close();

$scores = array_values($scores_by_category);
$total_score = count($scores) === 5 ? array_sum($scores) : null;
$fitness_category = 'Belum lengkap';
if ($total_score !== null) {
    $fitness_category = $total_score >= 22 ? 'Sangat baik' : ($total_score >= 18 ? 'Baik' : ($total_score >= 14 ? 'Sedang' : ($total_score >= 10 ? 'Kurang' : 'Kurang sekali')));
}

$pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->SetCreator('E-Poin');
$pdf->SetTitle('Tes Kebugaran Jasmani Indonesi - SMKN 1 CIKAMPEK');
$pdf->SetMargins(15, 15, 15);
$pdf->SetAutoPageBreak(true, 15);
$pdf->AddPage();
$pdf->SetFont('helvetica', 'B', 16);
$pdf->Cell(0, 9, 'TES KEBUGARAN JASMANI INDONESI', 0, 1, 'C');
$pdf->SetFont('helvetica', 'B', 12);
$pdf->Cell(0, 8, 'SMKN 1 CIKAMPEK', 0, 1, 'C');
$pdf->Ln(5);

$pdf->SetFont('helvetica', 'B', 11);
$pdf->Cell(0, 7, 'IDENTITAS SISWA', 0, 1, 'L');
$pdf->SetFont('helvetica', '', 10);
$identity = [
    'Nama' => $student['nama_siswa'],
    'Kelas' => $student['nama_kelas'] ?? '-',
    'Umur' => !empty($physical['umur']) ? $physical['umur'] . ' tahun' : '-',
    'Hasil IMT' => !empty($physical['imt']) ? $physical['imt'] . ' (' . ($physical['kategori_imt'] ?? '-') . ')' : '-'
];
foreach ($identity as $label => $value) {
    $pdf->Cell(38, 7, $label, 1, 0, 'L');
    $pdf->Cell(0, 7, (string)$value, 1, 1, 'L');
}
$pdf->Ln(6);

$pdf->SetFont('helvetica', 'B', 11);
$pdf->Cell(0, 7, 'HASIL UJI FISIK TIAP KATEGORI', 0, 1, 'L');
$pdf->SetFont('helvetica', 'B', 9);
$pdf->SetFillColor(220, 230, 241);
$pdf->Cell(75, 9, 'Kategori', 1, 0, 'C', true);
$pdf->Cell(45, 9, 'Hasil', 1, 0, 'C', true);
$pdf->Cell(35, 9, 'Nilai', 1, 0, 'C', true);
$pdf->Cell(0, 9, 'Keterangan', 1, 1, 'C', true);
$pdf->SetFont('helvetica', '', 9);
foreach ($tests as $test_key => $test) {
    $item_score = '-';
    if (isset($scores_by_category[$test_key])) {
        $item_score = $scores_by_category[$test_key];
    }
    $description = $test_key === 'lari_jarak' ? ($gender === 'L' ? '1200 m' : '1000 m') : $test['unit'];
    $pdf->Cell(75, 9, $test['label'], 1, 0, 'L');
    $pdf->Cell(45, 9, (string)$test['value'], 1, 0, 'C');
    $pdf->Cell(35, 9, (string)$item_score, 1, 0, 'C');
    $pdf->Cell(0, 9, $description, 1, 1, 'L');
}
$pdf->Ln(6);

$pdf->SetFont('helvetica', 'B', 11);
$pdf->Cell(0, 7, 'REKAP UJI FISIK SEMUA KATEGORI', 0, 1, 'L');
$pdf->SetFont('helvetica', '', 10);
$pdf->Cell(70, 9, 'Total Nilai Kebugaran', 1, 0, 'L');
$pdf->Cell(0, 9, $total_score !== null ? $total_score . ' / 25' : 'Belum lengkap', 1, 1, 'L');
$pdf->Ln(4);
$pdf->SetFont('helvetica', 'B', 12);
$pdf->Cell(70, 11, 'NILAI AKHIR', 1, 0, 'L');
$pdf->Cell(0, 11, strtoupper($fitness_category), 1, 1, 'C');
$pdf->Ln(8);
$pdf->SetFont('helvetica', '', 9);
$pdf->MultiCell(0, 6, 'Keterangan: ' . ($physical['keterangan'] ?? '-'), 0, 'L');
$pdf->Ln(8);
$pdf->Cell(0, 6, 'Dicetak: ' . date('d-m-Y H:i'), 0, 1, 'R');
$pdf->Output('tes_kebugaran_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $student['nama_siswa']) . '.pdf', 'I');
