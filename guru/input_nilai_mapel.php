<?php
date_default_timezone_set('Asia/Jakarta');
session_start();
include '../config/koneksi.php';
require_once __DIR__ . '/../includes/siswa_status_helper.php';
require_once __DIR__ . '/../includes/kunci_nilai_guru_helper.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;

if (file_exists('../config/app_config.php')) {
    include '../config/app_config.php';
}

// Proteksi: admin, guru, atau walas
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['admin', 'guru', 'walas'], true)) {
    header('Location: ../login.php');
    exit;
}

$currentPage = 'input_nilai_mapel.php';
$is_admin    = (($_SESSION['level'] ?? '') === 'admin');
$id_guru     = (int)($_SESSION['id_guru'] ?? 0);

// Cek status kunci pengiriman nilai guru dari Bidang Kurikulum (admin tetap dikecualikan)
$guru_nilai_lock = (!$is_admin && $id_guru > 0)
    ? kunci_nilai_guru_status($conn, $id_guru)
    : ['is_locked' => false, 'alasan' => ''];
$inm_is_locked   = !empty($guru_nilai_lock['is_locked']);
$inm_lock_alasan = trim((string)($guru_nilai_lock['alasan'] ?? ''));
$inm_lock_msg    = 'Pengiriman dan perubahan nilai mata pelajaran saat ini sedang DIKUNCI oleh Bidang Kurikulum.'
                 . ($inm_lock_alasan !== '' ? ' Catatan: ' . $inm_lock_alasan : ' Hubungi Bidang Kurikulum jika perlu membuka kunci.');

function inm_h($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

// Ambil nama guru
$nama_guru_nav = (string)($_SESSION['nama_user'] ?? 'Guru');
if ($id_guru > 0 && ($stG = $conn->prepare("SELECT nama_guru FROM guru WHERE id_guru = ? LIMIT 1"))) {
    $stG->bind_param('i', $id_guru);
    $stG->execute();
    $rg = $stG->get_result()->fetch_assoc();
    if (!empty($rg['nama_guru'])) $nama_guru_nav = $rg['nama_guru'];
    $stG->close();
}

// Tahun pelajaran dari tb_tahun_ajaran
$tahun_options = [];
$active_tahun_pelajaran = '';
if ($resT = @$conn->query("SELECT tahun_ajaran, is_active FROM tb_tahun_ajaran ORDER BY tahun_ajaran DESC")) {
    while ($rt = $resT->fetch_assoc()) {
        $tahun_options[] = (string)$rt['tahun_ajaran'];
        if ((int)$rt['is_active'] === 1 && $active_tahun_pelajaran === '') {
            $active_tahun_pelajaran = (string)$rt['tahun_ajaran'];
        }
    }
}
$tahun_sekarang = (int)date('Y');
for ($i = $tahun_sekarang - 2; $i <= $tahun_sekarang + 1; $i++) {
    $tp = $i . '/' . ($i + 1);
    if (!in_array($tp, $tahun_options, true)) $tahun_options[] = $tp;
}
if ($active_tahun_pelajaran === '') {
    $active_tahun_pelajaran = $tahun_options[0] ?? ($tahun_sekarang . '/' . ($tahun_sekarang + 1));
}

// Ambil daftar kelas yang diampu guru (admin melihat semua kelas)
$kelas_list = [];
$valid_kelas_ids = [];
if ($is_admin) {
    if ($rk = @$conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas ASC")) {
        while ($row = $rk->fetch_assoc()) {
            $kelas_list[] = $row;
            $valid_kelas_ids[(int)$row['id_kelas']] = $row['nama_kelas'];
        }
    }
} elseif ($id_guru > 0) {
    $stK = $conn->prepare("
        SELECT DISTINCT k.id_kelas, k.nama_kelas
        FROM guru_mapel_kelas gm
        JOIN tb_kelas k ON gm.id_kelas = k.id_kelas
        WHERE gm.id_guru = ?
        ORDER BY k.nama_kelas ASC
    ");
    if ($stK) {
        $stK->bind_param('i', $id_guru);
        $stK->execute();
        $resK = $stK->get_result();
        while ($row = $resK->fetch_assoc()) {
            $kelas_list[] = $row;
            $valid_kelas_ids[(int)$row['id_kelas']] = $row['nama_kelas'];
        }
        $stK->close();
    }
}

// Parameter aktif
$semester_list = ['1', '2', '3', '4', '5', '6'];

$mode = $_POST['mode'] ?? $_GET['mode'] ?? 'per_mapel';
if (!in_array($mode, ['per_mapel', 'per_siswa', 'matriks'], true)) {
    $mode = 'per_mapel';
}

$selected_kelas = (int)($_POST['id_kelas'] ?? $_GET['kelas'] ?? $_GET['filter_kelas'] ?? 0);
if ($selected_kelas <= 0 || !isset($valid_kelas_ids[$selected_kelas])) {
    $selected_kelas = !empty($kelas_list) ? (int)$kelas_list[0]['id_kelas'] : 0;
}
$nama_kelas = $valid_kelas_ids[$selected_kelas] ?? '';

// Default semester berdasarkan tingkatan kelas (X -> 1, XI -> 3, XII -> 5) jika belum dipilih
$default_sem = '1';
if ($nama_kelas !== '' && preg_match('/^(XII|XI|X)\b/i', trim($nama_kelas), $mt)) {
    $tg = strtoupper($mt[1]);
    if ($tg === 'XI') $default_sem = '3';
    elseif ($tg === 'XII') $default_sem = '5';
}
$selected_semester = (string)($_POST['semester'] ?? $_GET['semester'] ?? $_GET['filter_semester'] ?? $default_sem);
if (!in_array($selected_semester, $semester_list, true)) {
    $selected_semester = $default_sem;
}

$selected_tahun = (string)($_POST['tahun_pelajaran'] ?? $_GET['tahun_pelajaran'] ?? $_GET['filter_tahun'] ?? $active_tahun_pelajaran);
if (!in_array($selected_tahun, $tahun_options, true)) {
    $selected_tahun = $active_tahun_pelajaran;
}

// Ambil daftar mapel yang diampu guru pada kelas terpilih (admin: semua mapel kelas/sistem)
$mapel_list = [];
$valid_mapel_ids = [];
if ($selected_kelas > 0) {
    if ($is_admin) {
        $stM = @$conn->prepare("
            SELECT DISTINCT m.id_mapel, m.nama_mapel
            FROM guru_mapel_kelas gm
            JOIN mapel m ON m.id_mapel = gm.id_mapel
            WHERE gm.id_kelas = ?
            ORDER BY m.nama_mapel ASC
        ");
        if ($stM) {
            $stM->bind_param('i', $selected_kelas);
            $stM->execute();
            $resM = $stM->get_result();
            while ($row = $resM->fetch_assoc()) {
                $mapel_list[] = $row;
                $valid_mapel_ids[(int)$row['id_mapel']] = $row['nama_mapel'];
            }
            $stM->close();
        }
        if (empty($mapel_list) && ($resMAll = @$conn->query("SELECT id_mapel, nama_mapel FROM mapel ORDER BY nama_mapel ASC"))) {
            while ($row = $resMAll->fetch_assoc()) {
                $mapel_list[] = $row;
                $valid_mapel_ids[(int)$row['id_mapel']] = $row['nama_mapel'];
            }
        }
    } elseif ($id_guru > 0) {
        $stM = $conn->prepare("
            SELECT DISTINCT m.id_mapel, m.nama_mapel
            FROM guru_mapel_kelas gm
            JOIN mapel m ON m.id_mapel = gm.id_mapel
            WHERE gm.id_guru = ? AND gm.id_kelas = ?
            ORDER BY m.nama_mapel ASC
        ");
        if ($stM) {
            $stM->bind_param('ii', $id_guru, $selected_kelas);
            $stM->execute();
            $resM = $stM->get_result();
            while ($row = $resM->fetch_assoc()) {
                $mapel_list[] = $row;
                $valid_mapel_ids[(int)$row['id_mapel']] = $row['nama_mapel'];
            }
            $stM->close();
        }
        // Fallback ke guru_mapel jika guru_mapel_kelas belum spesifik
        if (empty($mapel_list) && ($stM2 = @$conn->prepare("SELECT DISTINCT m.id_mapel, m.nama_mapel FROM guru_mapel gm JOIN mapel m ON m.id_mapel = gm.id_mapel WHERE gm.id_guru = ? ORDER BY m.nama_mapel ASC"))) {
            $stM2->bind_param('i', $id_guru);
            $stM2->execute();
            $resM2 = $stM2->get_result();
            while ($row = $resM2->fetch_assoc()) {
                $mapel_list[] = $row;
                $valid_mapel_ids[(int)$row['id_mapel']] = $row['nama_mapel'];
            }
            $stM2->close();
        }
    }
}

$selected_mapel = (int)($_POST['id_mapel'] ?? $_GET['mapel'] ?? $_GET['filter_mapel'] ?? 0);
if ($selected_mapel <= 0 || !isset($valid_mapel_ids[$selected_mapel])) {
    $selected_mapel = !empty($mapel_list) ? (int)$mapel_list[0]['id_mapel'] : 0;
}

// Ambil daftar siswa pada kelas terpilih
$siswa_list = [];
$valid_siswa_ids = [];
if ($selected_kelas > 0) {
    $stS = $conn->prepare("SELECT id_siswa, nis, nama_siswa FROM tb_siswa WHERE id_kelas = ? ORDER BY nama_siswa ASC");
    $stS->bind_param('i', $selected_kelas);
    $stS->execute();
    $resS = $stS->get_result();
    while ($row = $resS->fetch_assoc()) {
        $siswa_list[] = $row;
        $valid_siswa_ids[(int)$row['id_siswa']] = $row['nama_siswa'];
    }
    $stS->close();
}

$selected_siswa = (int)($_POST['id_siswa'] ?? $_GET['siswa'] ?? 0);
if ($selected_siswa <= 0 || !isset($valid_siswa_ids[$selected_siswa])) {
    $selected_siswa = !empty($siswa_list) ? (int)$siswa_list[0]['id_siswa'] : 0;
}

// Pastikan tabel detail nilai per guru (untuk mapel yang diampu tim / > 1 guru) tersedia
@$conn->query("
    CREATE TABLE IF NOT EXISTS tb_nilai_guru_mapel (
        id INT AUTO_INCREMENT PRIMARY KEY,
        id_guru INT NOT NULL,
        id_siswa INT NOT NULL,
        id_pelajaran INT NOT NULL,
        semester TINYINT NOT NULL,
        tahun_pelajaran VARCHAR(20) NOT NULL,
        nilai INT NOT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_guru_nilai (id_guru, id_siswa, id_pelajaran, semester, tahun_pelajaran),
        KEY idx_siswa_mapel (id_siswa, id_pelajaran, semester, tahun_pelajaran)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// Ambil daftar seluruh guru pengampu per mapel pada kelas terpilih (untuk deteksi Team Teaching > 1 guru)
$team_pengampu_map = [];
if ($selected_kelas > 0) {
    if ($stTm = @$conn->prepare("
        SELECT DISTINCT gm.id_mapel, gm.id_guru, g.nama_guru
        FROM guru_mapel_kelas gm
        JOIN guru g ON g.id_guru = gm.id_guru
        WHERE gm.id_kelas = ?
        ORDER BY g.nama_guru ASC
    ")) {
        $stTm->bind_param('i', $selected_kelas);
        if ($stTm->execute()) {
            $resTm = $stTm->get_result();
            while ($rtm = $resTm->fetch_assoc()) {
                $team_pengampu_map[(int)$rtm['id_mapel']][(int)$rtm['id_guru']] = (string)$rtm['nama_guru'];
            }
        }
        $stTm->close();
    }
}

function inm_is_team_mapel(array $teamMap, int $id_mapel, bool $is_admin, int $id_guru): bool
{
    return (!$is_admin && $id_guru > 0 && isset($teamMap[$id_mapel]) && count($teamMap[$id_mapel]) > 1);
}

// Helper simpan batch ke tb_leger_nilai (mendukung rata-rata otomatis untuk mapel tim pengampu)
function inm_upsert_nilai(
    mysqli $conn,
    int $id_siswa,
    int $id_mapel,
    int $semester,
    string $tahun,
    int $nilai,
    int $id_guru = 0,
    bool $is_team_mapel = false
): void {
    $final_leger_nilai = $nilai;

    // Simpan ke tabel per-guru jika id_guru valid
    if ($id_guru > 0) {
        $stG = $conn->prepare("
            INSERT INTO tb_nilai_guru_mapel (id_guru, id_siswa, id_pelajaran, semester, tahun_pelajaran, nilai)
            VALUES (?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE nilai = VALUES(nilai), updated_at = CURRENT_TIMESTAMP
        ");
        if ($stG) {
            $stG->bind_param('iiiisi', $id_guru, $id_siswa, $id_mapel, $semester, $tahun, $nilai);
            if (!$stG->execute()) {
                $err = $stG->error;
                $stG->close();
                throw new RuntimeException($err);
            }
            $stG->close();
        }

        // Jika mapel diampu tim (> 1 guru), hitung rata-rata dari semua guru yang sudah menginput
        if ($is_team_mapel) {
            $stAvg = $conn->prepare("
                SELECT AVG(nilai) AS avg_nilai
                FROM tb_nilai_guru_mapel
                WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ?
            ");
            if ($stAvg) {
                $stAvg->bind_param('iiis', $id_siswa, $id_mapel, $semester, $tahun);
                if ($stAvg->execute() && ($rAvg = $stAvg->get_result()->fetch_assoc()) && $rAvg['avg_nilai'] !== null) {
                    $final_leger_nilai = (int)round((float)$rAvg['avg_nilai']);
                }
                $stAvg->close();
            }
        }
    }

    $cek = $conn->prepare("SELECT id_leger FROM tb_leger_nilai WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ? LIMIT 1");
    $cek->bind_param('iiis', $id_siswa, $id_mapel, $semester, $tahun);
    $cek->execute();
    $cek->store_result();
    $exists = $cek->num_rows > 0;
    $cek->close();

    if ($exists) {
        $upd = $conn->prepare("UPDATE tb_leger_nilai SET nilai = ? WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ?");
        $upd->bind_param('iiiis', $final_leger_nilai, $id_siswa, $id_mapel, $semester, $tahun);
        if (!$upd->execute()) {
            $err = $upd->error;
            $upd->close();
            throw new RuntimeException($err);
        }
        $upd->close();
    } else {
        $ins = $conn->prepare("INSERT INTO tb_leger_nilai (id_siswa, id_pelajaran, semester, tahun_pelajaran, nilai) VALUES (?, ?, ?, ?, ?)");
        $ins->bind_param('iiisi', $id_siswa, $id_mapel, $semester, $tahun, $final_leger_nilai);
        if (!$ins->execute()) {
            $err = $ins->error;
            $ins->close();
            throw new RuntimeException($err);
        }
        $ins->close();
    }
}

function inm_load_team_nilai(mysqli $conn, int $id_kelas, string $tahun): array
{
    $data = [];
    if ($id_kelas <= 0) return $data;
    $st = @$conn->prepare("
        SELECT ng.id_siswa, ng.id_pelajaran, ng.semester, ng.id_guru, ng.nilai, g.nama_guru
        FROM tb_nilai_guru_mapel ng
        INNER JOIN tb_siswa s ON s.id_siswa = ng.id_siswa
        LEFT JOIN guru g ON g.id_guru = ng.id_guru
        WHERE s.id_kelas = ? AND ng.tahun_pelajaran = ?
    ");
    if ($st) {
        $st->bind_param('is', $id_kelas, $tahun);
        if ($st->execute()) {
            $res = $st->get_result();
            while ($r = $res->fetch_assoc()) {
                $data[(int)$r['id_siswa']][(int)$r['id_pelajaran']][(string)$r['semester']][(int)$r['id_guru']] = [
                    'nilai'     => (int)$r['nilai'],
                    'nama_guru' => (string)($r['nama_guru'] ?? ('Guru #' . (int)$r['id_guru'])),
                ];
            }
        }
        $st->close();
    }
    return $data;
}

function inm_load_existing(mysqli $conn, int $id_kelas, string $tahun): array
{
    $data = [];
    if ($id_kelas <= 0) return $data;
    $stEx = $conn->prepare("
        SELECT ln.id_siswa, ln.id_pelajaran, ln.semester, ln.nilai
        FROM tb_leger_nilai ln
        INNER JOIN tb_siswa s ON s.id_siswa = ln.id_siswa
        WHERE s.id_kelas = ? AND ln.tahun_pelajaran = ?
    ");
    if ($stEx) {
        $stEx->bind_param('is', $id_kelas, $tahun);
        $stEx->execute();
        $resEx = $stEx->get_result();
        while ($r = $resEx->fetch_assoc()) {
            $data[(int)$r['id_siswa']][(int)$r['id_pelajaran']][(string)$r['semester']] = $r['nilai'];
        }
        $stEx->close();
    }
    return $data;
}

$flash_ok  = '';
$flash_err = '';

// =====================
// UNDUH TEMPLATE EXCEL (.xlsx) UNTUK MASING-MASING MODE
// =====================
if (isset($_GET['download_template']) && $_GET['download_template'] === '1' && $selected_kelas > 0) {
    $existing_tpl = inm_load_existing($conn, $selected_kelas, $selected_tahun);
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();

    $safeKelas = preg_replace('/[^A-Za-z0-9_-]+/', '_', $nama_kelas);
    $safeTp    = preg_replace('/[^A-Za-z0-9_-]+/', '_', $selected_tahun);

    $headStyle = [
        'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
        'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1D4ED8']],
        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
    ];
    $cellBorder = [
        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
    ];

    if ($mode === 'per_mapel') {
        $namaMapel = $valid_mapel_ids[$selected_mapel] ?? 'Mapel';
        $sheet->setTitle('Nilai Per Mapel');
        $sheet->setCellValue('A1', 'TEMPLATE INPUT NILAI PER MAPEL - KELAS ' . $nama_kelas);
        $sheet->setCellValue('A2', 'Mata Pelajaran: ' . $namaMapel . ' | Semester: ' . $selected_semester . ' | Tahun Pelajaran: ' . $selected_tahun);
        $sheet->mergeCells('A1:E1');
        $sheet->mergeCells('A2:E2');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);
        $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(10);

        $sheet->fromArray(['ID_SISWA', 'NO', 'NIS', 'NAMA_SISWA', 'NILAI'], null, 'A4');
        $sheet->getStyle('A4:E4')->applyFromArray($headStyle);

        $r = 5;
        $no = 1;
        foreach ($siswa_list as $sw) {
            $sid = (int)$sw['id_siswa'];
            $val = $existing_tpl[$sid][$selected_mapel][$selected_semester] ?? '';
            $sheet->setCellValue('A' . $r, $sid);
            $sheet->setCellValue('B' . $r, $no++);
            $sheet->setCellValueExplicit('C' . $r, (string)($sw['nis'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue('D' . $r, $sw['nama_siswa']);
            if ($val !== '' && $val !== null) {
                $sheet->setCellValue('E' . $r, (int)$val);
            }
            $r++;
        }
        if ($r > 5) {
            $sheet->getStyle('A4:E' . ($r - 1))->applyFromArray($cellBorder);
            $sheet->getStyle('A5:C' . ($r - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('E5:E' . ($r - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }
        $sheet->getColumnDimension('A')->setWidth(12);
        $sheet->getColumnDimension('B')->setWidth(6);
        $sheet->getColumnDimension('C')->setWidth(16);
        $sheet->getColumnDimension('D')->setWidth(34);
        $sheet->getColumnDimension('E')->setWidth(12);

        $safeMapel = preg_replace('/[^A-Za-z0-9_-]+/', '_', $namaMapel);
        $filename = "Template_Nilai_Mapel_{$safeKelas}_{$safeMapel}_Sem{$selected_semester}.xlsx";
    } elseif ($mode === 'per_siswa') {
        $namaSiswa = $valid_siswa_ids[$selected_siswa] ?? 'Siswa';
        $sheet->setTitle('Nilai Per Siswa');
        $sheet->setCellValue('A1', 'TEMPLATE INPUT NILAI PER SISWA - KELAS ' . $nama_kelas);
        $sheet->setCellValue('A2', 'Nama Siswa: ' . $namaSiswa . ' | Semester: ' . $selected_semester . ' | Tahun Pelajaran: ' . $selected_tahun);
        $sheet->mergeCells('A1:D1');
        $sheet->mergeCells('A2:D2');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);
        $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(10);

        $sheet->fromArray(['ID_MAPEL', 'NO', 'NAMA_MAPEL', 'NILAI'], null, 'A4');
        $sheet->getStyle('A4:D4')->applyFromArray($headStyle);

        $r = 5;
        $no = 1;
        foreach ($mapel_list as $mp) {
            $mid = (int)$mp['id_mapel'];
            $val = $existing_tpl[$selected_siswa][$mid][$selected_semester] ?? '';
            $sheet->setCellValue('A' . $r, $mid);
            $sheet->setCellValue('B' . $r, $no++);
            $sheet->setCellValue('C' . $r, $mp['nama_mapel']);
            if ($val !== '' && $val !== null) {
                $sheet->setCellValue('D' . $r, (int)$val);
            }
            $r++;
        }
        if ($r > 5) {
            $sheet->getStyle('A4:D' . ($r - 1))->applyFromArray($cellBorder);
            $sheet->getStyle('A5:B' . ($r - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('D5:D' . ($r - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }
        $sheet->getColumnDimension('A')->setWidth(12);
        $sheet->getColumnDimension('B')->setWidth(6);
        $sheet->getColumnDimension('C')->setWidth(42);
        $sheet->getColumnDimension('D')->setWidth(12);

        $safeSiswa = preg_replace('/[^A-Za-z0-9_-]+/', '_', $namaSiswa);
        $filename = "Template_Nilai_PerSiswa_{$safeKelas}_{$safeSiswa}_Sem{$selected_semester}.xlsx";
    } else {
        $sheet->setTitle('Matriks Nilai Sem 1-6');
        $totalCols = 4 + (count($mapel_list) * 6);
        $lastColStr = Coordinate::stringFromColumnIndex(max(4, $totalCols));

        $sheet->setCellValue('A1', 'TEMPLATE MATRIKS NILAI MAPEL (SEMESTER 1-6) - KELAS ' . $nama_kelas);
        $sheet->setCellValue('A2', 'Tahun Pelajaran: ' . $selected_tahun . ' | Jangan mengubah kode [ID] pada header mapel maupun ID_SISWA.');
        $sheet->mergeCells('A1:' . $lastColStr . '1');
        $sheet->mergeCells('A2:' . $lastColStr . '2');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);
        $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(10);

        $sheet->setCellValue('A4', 'ID_SISWA');
        $sheet->setCellValue('B4', 'NO');
        $sheet->setCellValue('C4', 'NIS');
        $sheet->setCellValue('D4', 'NAMA_SISWA');
        $sheet->mergeCells('A4:A5');
        $sheet->mergeCells('B4:B5');
        $sheet->mergeCells('C4:C5');
        $sheet->mergeCells('D4:D5');
        $sheet->getStyle('A4:D5')->applyFromArray($headStyle);

        $colIdx = 5;
        foreach ($mapel_list as $mIdx => $mp) {
            $startC = Coordinate::stringFromColumnIndex($colIdx);
            $endC   = Coordinate::stringFromColumnIndex($colIdx + 5);
            $sheet->setCellValue($startC . '4', '[' . (int)$mp['id_mapel'] . '] ' . $mp['nama_mapel']);
            $sheet->mergeCells($startC . '4:' . $endC . '4');

            $bgHex = ($mIdx % 2 === 0) ? '1E40AF' : '047857';
            $sheet->getStyle($startC . '4:' . $endC . '4')->applyFromArray([
                'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $bgHex]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
            ]);

            foreach ($semester_list as $sOffset => $sm) {
                $cStr = Coordinate::stringFromColumnIndex($colIdx + $sOffset);
                $sheet->setCellValue($cStr . '5', 'S' . $sm);
                $sheet->getColumnDimension($cStr)->setWidth(6.5);
            }
            $sheet->getStyle($startC . '5:' . $endC . '5')->applyFromArray([
                'font'      => ['bold' => true, 'size' => 9],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F1F5F9']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
            ]);
            $colIdx += 6;
        }

        $r = 6;
        $no = 1;
        foreach ($siswa_list as $sw) {
            $sid = (int)$sw['id_siswa'];
            $sheet->setCellValue('A' . $r, $sid);
            $sheet->setCellValue('B' . $r, $no++);
            $sheet->setCellValueExplicit('C' . $r, (string)($sw['nis'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue('D' . $r, $sw['nama_siswa']);

            $cIdx = 5;
            foreach ($mapel_list as $mp) {
                $mid = (int)$mp['id_mapel'];
                foreach ($semester_list as $sm) {
                    $v = $existing_tpl[$sid][$mid][$sm] ?? '';
                    if ($v !== '' && $v !== null) {
                        $sheet->setCellValue(Coordinate::stringFromColumnIndex($cIdx) . $r, (int)$v);
                    }
                    $cIdx++;
                }
            }
            $r++;
        }

        if ($r > 6) {
            $sheet->getStyle('A6:' . $lastColStr . ($r - 1))->applyFromArray($cellBorder);
            $sheet->getStyle('A6:C' . ($r - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            if ($totalCols >= 5) {
                $sheet->getStyle('E6:' . $lastColStr . ($r - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            }
        }
        $sheet->getColumnDimension('A')->setWidth(11);
        $sheet->getColumnDimension('B')->setWidth(5);
        $sheet->getColumnDimension('C')->setWidth(15);
        $sheet->getColumnDimension('D')->setWidth(30);
        $sheet->freezePane('E6');

        $filename = "Template_Nilai_Matriks_{$safeKelas}_{$safeTp}.xlsx";
    }

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: max-age=0');
    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

// =====================
// PROSES IMPORT NILAI DARI EXCEL (.xlsx / .xls / .csv)
// =====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_excel']) && $selected_kelas > 0) {
    if ($inm_is_locked) {
        $flash_err = $inm_lock_msg;
    } elseif (empty($_FILES['file_excel']['name']) || ($_FILES['file_excel']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $flash_err = 'Pilih file Excel (.xlsx / .xls / .csv) terlebih dahulu.';
    } else {
        $ext = strtolower(pathinfo($_FILES['file_excel']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['xlsx', 'xls', 'csv'], true)) {
            $flash_err = 'Format file tidak didukung. Gunakan file .xlsx, .xls, atau .csv sesuai template.';
        } else {
            try {
                $spreadsheet = IOFactory::load($_FILES['file_excel']['tmp_name']);
                $sheet = $spreadsheet->getActiveSheet();
                $rows = $sheet->toArray(null, true, true, false);

                $siswaByNis = [];
                $siswaByNama = [];
                foreach ($siswa_list as $sw) {
                    $sid = (int)$sw['id_siswa'];
                    if (!empty($sw['nis'])) $siswaByNis[trim((string)$sw['nis'])] = $sid;
                    $siswaByNama[strtolower(trim((string)$sw['nama_siswa']))] = $sid;
                }
                $mapelByNama = [];
                foreach ($mapel_list as $mp) {
                    $mapelByNama[strtolower(trim((string)$mp['nama_mapel']))] = (int)$mp['id_mapel'];
                }

                $toSave = [];
                $skipped = 0;
                $semInt = (int)$selected_semester;

                if ($mode === 'per_mapel') {
                    $startRow = 4;
                    foreach ($rows as $ri => $rv) {
                        if (strtoupper(trim((string)($rv[0] ?? ''))) === 'ID_SISWA') {
                            $startRow = $ri + 1;
                            break;
                        }
                    }
                    for ($ri = $startRow; $ri < count($rows); $ri++) {
                        $rv = $rows[$ri];
                        $sid = (int)trim((string)($rv[0] ?? ''));
                        if ($sid <= 0 || !isset($valid_siswa_ids[$sid])) {
                            $nisKey = trim((string)($rv[2] ?? ''));
                            $nmKey  = strtolower(trim((string)($rv[3] ?? '')));
                            if ($nisKey !== '' && isset($siswaByNis[$nisKey])) $sid = $siswaByNis[$nisKey];
                            elseif ($nmKey !== '' && isset($siswaByNama[$nmKey])) $sid = $siswaByNama[$nmKey];
                            else continue;
                        }
                        $rawVal = trim((string)($rv[4] ?? ''));
                        if ($rawVal === '') continue;
                        $numVal = str_replace(',', '.', $rawVal);
                        if (!is_numeric($numVal)) { $skipped++; continue; }
                        $valInt = (int)round((float)$numVal);
                        if ($valInt < 0 || $valInt > 100) { $skipped++; continue; }
                        $toSave[] = [$sid, $selected_mapel, $semInt, $valInt];
                    }
                } elseif ($mode === 'per_siswa') {
                    $startRow = 4;
                    foreach ($rows as $ri => $rv) {
                        if (strtoupper(trim((string)($rv[0] ?? ''))) === 'ID_MAPEL') {
                            $startRow = $ri + 1;
                            break;
                        }
                    }
                    for ($ri = $startRow; $ri < count($rows); $ri++) {
                        $rv = $rows[$ri];
                        $mid = (int)trim((string)($rv[0] ?? ''));
                        if ($mid <= 0 || !isset($valid_mapel_ids[$mid])) {
                            $nmKey = strtolower(trim((string)($rv[2] ?? '')));
                            if ($nmKey !== '' && isset($mapelByNama[$nmKey])) $mid = $mapelByNama[$nmKey];
                            else continue;
                        }
                        $rawVal = trim((string)($rv[3] ?? ''));
                        if ($rawVal === '') continue;
                        $numVal = str_replace(',', '.', $rawVal);
                        if (!is_numeric($numVal)) { $skipped++; continue; }
                        $valInt = (int)round((float)$numVal);
                        if ($valInt < 0 || $valInt > 100) { $skipped++; continue; }
                        $toSave[] = [$selected_siswa, $mid, $semInt, $valInt];
                    }
                } else {
                    $headerRowIdx = 3;
                    foreach ($rows as $ri => $rv) {
                        if (strtoupper(trim((string)($rv[0] ?? ''))) === 'ID_SISWA') {
                            $headerRowIdx = $ri;
                            break;
                        }
                    }
                    $mapelRow = $rows[$headerRowIdx] ?? [];
                    $semRow   = $rows[$headerRowIdx + 1] ?? [];
                    $colMap   = [];
                    $curMapelId = 0;

                    $maxCol = max(count($mapelRow), count($semRow));
                    for ($c = 4; $c < $maxCol; $c++) {
                        $mCell = trim((string)($mapelRow[$c] ?? ''));
                        if ($mCell !== '') {
                            if (preg_match('/^\[(\d+)\]/', $mCell, $mm) && isset($valid_mapel_ids[(int)$mm[1]])) {
                                $curMapelId = (int)$mm[1];
                            } else {
                                $mClean = strtolower(trim(preg_replace('/^\[\d+\]\s*/', '', $mCell)));
                                $curMapelId = $mapelByNama[$mClean] ?? 0;
                            }
                        }
                        $sCell = strtoupper(trim((string)($semRow[$c] ?? '')));
                        if ($curMapelId > 0 && preg_match('/^S?([1-6])$/', $sCell, $ms)) {
                            $colMap[$c] = [$curMapelId, (int)$ms[1]];
                        }
                    }

                    if (empty($colMap)) {
                        $flash_err = 'Struktur header Matriks tidak dikenali. Pastikan menggunakan template Matriks dari halaman ini.';
                    } else {
                        for ($ri = $headerRowIdx + 2; $ri < count($rows); $ri++) {
                            $rv = $rows[$ri];
                            $sid = (int)trim((string)($rv[0] ?? ''));
                            if ($sid <= 0 || !isset($valid_siswa_ids[$sid])) {
                                $nisKey = trim((string)($rv[2] ?? ''));
                                $nmKey  = strtolower(trim((string)($rv[3] ?? '')));
                                if ($nisKey !== '' && isset($siswaByNis[$nisKey])) $sid = $siswaByNis[$nisKey];
                                elseif ($nmKey !== '' && isset($siswaByNama[$nmKey])) $sid = $siswaByNama[$nmKey];
                                else continue;
                            }
                            foreach ($colMap as $c => $meta) {
                                $rawVal = trim((string)($rv[$c] ?? ''));
                                if ($rawVal === '') continue;
                                $numVal = str_replace(',', '.', $rawVal);
                                if (!is_numeric($numVal)) { $skipped++; continue; }
                                $valInt = (int)round((float)$numVal);
                                if ($valInt < 0 || $valInt > 100) { $skipped++; continue; }
                                $toSave[] = [$sid, $meta[0], $meta[1], $valInt];
                            }
                        }
                    }
                }

                if ($flash_err === '') {
                    if (empty($toSave)) {
                        $flash_err = 'Tidak ditemukan nilai valid (0–100) di dalam file Excel yang diunggah.';
                    } else {
                        $conn->begin_transaction();
                        try {
                            foreach ($toSave as $it) {
                                $isTm = inm_is_team_mapel($team_pengampu_map, (int)$it[1], $is_admin, $id_guru);
                                inm_upsert_nilai($conn, $it[0], $it[1], $it[2], $selected_tahun, $it[3], $id_guru, $isTm);
                            }
                            $conn->commit();
                            $flash_ok = 'Import Excel berhasil! ' . count($toSave) . ' entri nilai tersimpan ke leger (Kelas ' . $nama_kelas . ', TP ' . $selected_tahun . ').' . ($skipped > 0 ? ' (' . $skipped . ' sel tidak valid dilewati).' : '');
                        } catch (Throwable $e) {
                            $conn->rollback();
                            $flash_err = 'Gagal menyimpan hasil import Excel: ' . $e->getMessage();
                        }
                    }
                }
            } catch (Throwable $e) {
                $flash_err = 'Gagal membaca file Excel: ' . $e->getMessage();
            }
        }
    }
}

// =====================
// PROSES SIMPAN NILAI FORM MANUAL
// =====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_nilai']) && $selected_kelas > 0) {
    if ($inm_is_locked) {
        $flash_err = $inm_lock_msg;
    } else {
    $semInt = (int)$selected_semester;
    $nilai_post = $_POST['nilai'] ?? [];
    if (!is_array($nilai_post)) $nilai_post = [];

    if ($mode === 'per_mapel') {
        if ($selected_mapel <= 0 || !isset($valid_mapel_ids[$selected_mapel])) {
            $flash_err = 'Mata pelajaran tidak valid.';
        } else {
            $toSave = [];
            foreach ($siswa_list as $sw) {
                $sid = (int)$sw['id_siswa'];
                $raw = trim((string)($nilai_post[$sid] ?? ''));
                if ($raw === '') continue;
                $val = filter_var($raw, FILTER_VALIDATE_INT);
                if ($val === false || $val < 0 || $val > 100) {
                    $flash_err = 'Nilai untuk ' . $sw['nama_siswa'] . ' harus bilangan bulat 0 sampai 100.';
                    break;
                }
                $toSave[$sid] = (int)$val;
            }
            if ($flash_err === '' && empty($toSave)) {
                $flash_err = 'Masukkan minimal satu nilai siswa untuk disimpan.';
            } elseif ($flash_err === '') {
                $conn->begin_transaction();
                try {
                    $isTmSel = inm_is_team_mapel($team_pengampu_map, $selected_mapel, $is_admin, $id_guru);
                    foreach ($toSave as $sid => $val) {
                        inm_upsert_nilai($conn, $sid, $selected_mapel, $semInt, $selected_tahun, $val, $id_guru, $isTmSel);
                    }
                    $conn->commit();
                    $flash_ok = 'Berhasil menyimpan nilai ' . count($toSave) . ' siswa pada mapel ' . $valid_mapel_ids[$selected_mapel] . ' (Kelas ' . $nama_kelas . ', Sem ' . $selected_semester . ')' . ($isTmSel ? ' — Nilai Akhir Leger otomatis dihitung dari rata-rata tim pengampu.' : '.');
                } catch (Throwable $e) {
                    $conn->rollback();
                    $flash_err = 'Gagal menyimpan nilai: ' . $e->getMessage();
                }
            }
        }
    } elseif ($mode === 'per_siswa') {
        if ($selected_siswa <= 0 || !isset($valid_siswa_ids[$selected_siswa])) {
            $flash_err = 'Siswa tidak valid untuk kelas ini.';
        } else {
            $toSave = [];
            foreach ($mapel_list as $mp) {
                $mid = (int)$mp['id_mapel'];
                $raw = trim((string)($nilai_post[$mid] ?? ''));
                if ($raw === '') continue;
                $val = filter_var($raw, FILTER_VALIDATE_INT);
                if ($val === false || $val < 0 || $val > 100) {
                    $flash_err = 'Nilai untuk mapel ' . $mp['nama_mapel'] . ' harus bilangan bulat 0 sampai 100.';
                    break;
                }
                $toSave[$mid] = (int)$val;
            }
            if ($flash_err === '' && empty($toSave)) {
                $flash_err = 'Masukkan minimal satu nilai mata pelajaran untuk disimpan.';
            } elseif ($flash_err === '') {
                $conn->begin_transaction();
                try {
                    foreach ($toSave as $mid => $val) {
                        $isTmM = inm_is_team_mapel($team_pengampu_map, (int)$mid, $is_admin, $id_guru);
                        inm_upsert_nilai($conn, $selected_siswa, $mid, $semInt, $selected_tahun, $val, $id_guru, $isTmM);
                    }
                    $conn->commit();
                    $savedNama = $valid_siswa_ids[$selected_siswa];
                    $flash_ok = 'Berhasil menyimpan nilai ' . count($toSave) . ' mapel untuk ' . $savedNama . ' (Sem ' . $selected_semester . ').';

                    if (isset($_POST['simpan_lanjut'])) {
                        foreach ($siswa_list as $idx => $sw) {
                            if ((int)$sw['id_siswa'] === $selected_siswa && isset($siswa_list[$idx + 1])) {
                                $selected_siswa = (int)$siswa_list[$idx + 1]['id_siswa'];
                                break;
                            }
                        }
                    }
                } catch (Throwable $e) {
                    $conn->rollback();
                    $flash_err = 'Gagal menyimpan nilai: ' . $e->getMessage();
                }
            }
        }
    } elseif ($mode === 'matriks') {
        $entries = json_decode((string)($_POST['matrix_json'] ?? '[]'), true);
        if (!is_array($entries) || empty($entries)) {
            $flash_err = 'Tidak ada perubahan nilai pada matriks untuk disimpan.';
        } else {
            $toSave = [];
            foreach ($entries as $ent) {
                if (!is_array($ent)) continue;
                $sid = (int)($ent['s'] ?? 0);
                $mid = (int)($ent['m'] ?? 0);
                $sm  = (string)($ent['sm'] ?? '');
                $raw = trim((string)($ent['v'] ?? ''));
                if ($raw === '') continue;
                if (!isset($valid_siswa_ids[$sid]) || !isset($valid_mapel_ids[$mid]) || !in_array($sm, $semester_list, true)) continue;
                $val = filter_var($raw, FILTER_VALIDATE_INT);
                if ($val === false || $val < 0 || $val > 100) {
                    $flash_err = 'Nilai untuk ' . $valid_siswa_ids[$sid] . ' (' . $valid_mapel_ids[$mid] . ' Sem ' . $sm . ') harus 0 sampai 100.';
                    break;
                }
                $toSave[] = [$sid, $mid, (int)$sm, (int)$val];
            }
            if ($flash_err === '' && empty($toSave)) {
                $flash_err = 'Tidak ada nilai valid yang perlu disimpan.';
            } elseif ($flash_err === '') {
                $conn->begin_transaction();
                try {
                    foreach ($toSave as $item) {
                        $isTmI = inm_is_team_mapel($team_pengampu_map, (int)$item[1], $is_admin, $id_guru);
                        inm_upsert_nilai($conn, $item[0], $item[1], $item[2], $selected_tahun, $item[3], $id_guru, $isTmI);
                    }
                    $conn->commit();
                    $flash_ok = 'Berhasil menyimpan ' . count($toSave) . ' entri nilai pada Matriks Kelas ' . $nama_kelas . ' (TP ' . $selected_tahun . ').';
                } catch (Throwable $e) {
                    $conn->rollback();
                    $flash_err = 'Gagal menyimpan nilai matriks: ' . $e->getMessage();
                }
            }
        }
    }
    }
}

$existing_nilai = inm_load_existing($conn, $selected_kelas, $selected_tahun);
$team_nilai     = inm_load_team_nilai($conn, $selected_kelas, $selected_tahun);
$is_selected_mapel_team = inm_is_team_mapel($team_pengampu_map, $selected_mapel, $is_admin, $id_guru);
$selected_mapel_team_gurus = $team_pengampu_map[$selected_mapel] ?? [];

// Navigasi prev/next siswa
$prev_siswa_id = 0;
$next_siswa_id = 0;
foreach ($siswa_list as $idx => $sw) {
    if ((int)$sw['id_siswa'] === $selected_siswa) {
        if ($idx > 0) $prev_siswa_id = (int)$siswa_list[$idx - 1]['id_siswa'];
        if (isset($siswa_list[$idx + 1])) $next_siswa_id = (int)$siswa_list[$idx + 1]['id_siswa'];
        break;
    }
}

// Statistik singkat
$stat_terisi = 0;
$stat_total = 0;
$stat_sum = 0;
if ($mode === 'per_mapel') {
    $stat_total = count($siswa_list);
    foreach ($siswa_list as $sw) {
        $v = $existing_nilai[(int)$sw['id_siswa']][$selected_mapel][$selected_semester] ?? null;
        if ($v !== null && $v !== '') { $stat_terisi++; $stat_sum += (float)$v; }
    }
} elseif ($mode === 'per_siswa') {
    $stat_total = count($mapel_list);
    foreach ($mapel_list as $mp) {
        $v = $existing_nilai[$selected_siswa][(int)$mp['id_mapel']][$selected_semester] ?? null;
        if ($v !== null && $v !== '') { $stat_terisi++; $stat_sum += (float)$v; }
    }
} else {
    $stat_total = count($siswa_list) * count($mapel_list) * count($semester_list);
    foreach ($siswa_list as $sw) {
        $sid = (int)$sw['id_siswa'];
        foreach ($mapel_list as $mp) {
            $mid = (int)$mp['id_mapel'];
            foreach ($semester_list as $sm) {
                $v = $existing_nilai[$sid][$mid][$sm] ?? null;
                if ($v !== null && $v !== '') { $stat_terisi++; $stat_sum += (float)$v; }
            }
        }
    }
}
$stat_avg = $stat_terisi > 0 ? round($stat_sum / $stat_terisi, 1) : 0;

$baseQuery = [
    'kelas'           => $selected_kelas,
    'semester'        => $selected_semester,
    'tahun_pelajaran' => $selected_tahun,
];

$styleVer = @filemtime(__DIR__ . '/../assets/css/style-guru.css') ?: time();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Input Nilai Mapel - Portal Guru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style-guru.css?v=<?= $styleVer ?>" rel="stylesheet">
    <style>
        .inm-hero {
            background: linear-gradient(120deg, #0b1528 0%, #1d4ed8 60%, #0ea5e9 100%);
            color: #fff;
            border-radius: 16px;
            padding: 20px 24px;
            margin-bottom: 18px;
            box-shadow: 0 10px 24px rgba(15, 23, 42, .14);
        }
        .inm-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            box-shadow: 0 2px 10px rgba(15, 23, 42, .04);
            overflow: hidden;
        }
        .inm-table th {
            background: #f8fafc !important;
            color: #475569;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            border-bottom: 2px solid #e2e8f0 !important;
            padding: 11px 14px;
        }
        .inm-table td {
            padding: 9px 14px;
            vertical-align: middle;
            font-size: 13.5px;
        }
        .nilai-input {
            max-width: 110px;
            text-align: center;
            font-weight: 700;
            font-size: 14px;
        }
        .nilai-input.is-low { border-color: #f87171; background: #fef2f2; color: #b91c1c; }
        .nilai-input.is-ok  { border-color: #4ade80; background: #f0fdf4; color: #166534; }

        .matriks-wrap { max-height: 70vh; overflow: auto; position: relative; }
        .matriks-table { border-collapse: separate; border-spacing: 0; width: max-content; min-width: 100%; }
        .matriks-table th, .matriks-table td { border-right: 1px solid #e2e8f0; border-bottom: 1px solid #e2e8f0; padding: 5px 6px; vertical-align: middle; font-size: 12.5px; }
        .matriks-table thead tr:first-child th { position: sticky; top: 0; z-index: 4; border-top: 1px solid #e2e8f0; }
        .matriks-table thead tr:nth-child(2) th { position: sticky; top: 34px; z-index: 4; font-size: 11px; text-align: center; background: #f8fafc !important; }
        .matriks-table .col-sticky-no { position: sticky; left: 0; width: 44px; min-width: 44px; background: #fff; z-index: 2; text-align: center; }
        .matriks-table .col-sticky-nama { position: sticky; left: 44px; width: 210px; min-width: 210px; max-width: 210px; background: #fff; z-index: 2; box-shadow: 2px 0 6px rgba(15, 23, 42, .06); }
        .matriks-table thead .col-sticky-no, .matriks-table thead .col-sticky-nama { z-index: 6 !important; background: #f1f5f9 !important; }
        .mapel-head-a { background: #eff6ff !important; color: #1e40af !important; }
        .mapel-head-b { background: #f0fdf4 !important; color: #166534 !important; }
        .mapel-sep { border-right: 2px solid #94a3b8 !important; }
        .mx-input { width: 48px; padding: 3px 2px; text-align: center; font-size: 12.5px; font-weight: 700; border: 1px solid #cbd5e1; border-radius: 6px; background: #fff; outline: none; -moz-appearance: textfield; }
        .mx-input::-webkit-outer-spin-button, .mx-input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
        .mx-input:focus { border-color: #2563eb; box-shadow: 0 0 0 2px rgba(37, 99, 235, .2); }
        .mx-input.is-low { border-color: #f87171; background: #fef2f2; color: #b91c1c; }
        .mx-input.is-ok  { border-color: #4ade80; background: #f0fdf4; color: #166534; }
        .mx-input.is-dirty { border-color: #f59e0b !important; background: #fffbeb !important; color: #92400e !important; }
    </style>
</head>
<body class="guru-dashboard-page">
    <nav class="navbar-fb d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center flex-grow-1">
            <button class="mobile-menu-btn me-2" id="sidebarToggleButton" type="button" aria-label="Buka menu navigasi" aria-controls="sidebar" aria-expanded="false" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <div class="welcome-text">
                <i class="fas fa-calculator me-2 text-primary"></i>
                <?= inm_h($nama_guru_nav) ?>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a href="../logout.php" class="nav-logout-btn" title="Keluar" onclick="return confirm('Yakin ingin keluar dari E-Poin?')">
                <span class="nav-logout-icon"><i class="fas fa-sign-out-alt"></i></span>
                <span class="nav-logout-text">Keluar</span>
            </a>
        </div>
    </nav>

    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

    <div class="container-fb">
        <div class="sidebar" id="sidebar">
            <?php include __DIR__ . '/_sidebar.php'; ?>
        </div>

        <div class="flex-grow-1" style="min-width: 0;">
            <!-- Hero -->
            <div class="inm-hero d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <div class="small text-uppercase fw-semibold opacity-75 mb-1">
                        <i class="fas fa-book-open text-warning me-1"></i> Akademik &amp; Penilaian Guru
                    </div>
                    <h4 class="mb-1 fw-bold">Input Nilai Mapel <?= $nama_kelas !== '' ? '&mdash; Kelas ' . inm_h($nama_kelas) : '' ?></h4>
                    <p class="mb-0 small opacity-75">
                        Mendukung mode <strong>Per Mapel</strong>, <strong>Per Siswa</strong>, <strong>Matriks Semester 1&ndash;6</strong>, serta <strong>Unduh Template &amp; Import Excel</strong>.
                    </p>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a href="mapel_kelas_diampu.php" class="btn btn-outline-light btn-sm rounded-pill px-3 fw-semibold">
                        <i class="fas fa-chalkboard-teacher me-1"></i> Kelas Diampu
                    </a>
                </div>
            </div>

            <?php if (empty($kelas_list)): ?>
                <div class="alert alert-warning rounded-4 p-4 text-center">
                    <i class="fas fa-exclamation-triangle fa-2x mb-2 d-block"></i>
                    <strong>Belum ada mapping kelas &amp; mata pelajaran yang diampu.</strong><br>
                    <span class="small">Hubungi admin / kurikulum untuk mengatur mapping pengampu pada menu Data Pelajaran.</span>
                </div>
            <?php else: ?>

            <?php if ($inm_is_locked): ?>
                <div class="alert alert-danger border-danger rounded-3 shadow-sm d-flex align-items-start gap-2">
                    <i class="fas fa-lock fs-5 mt-1 flex-shrink-0"></i>
                    <div>
                        <div class="fw-bold">Pengiriman &amp; Edit Nilai Mata Pelajaran Sedang Dikunci</div>
                        <div class="small">
                            Input/import nilai guru saat ini dikunci oleh Bidang Kurikulum. Anda tetap dapat melihat nilai yang sudah tersimpan.
                            <?php if ($inm_lock_alasan !== ''): ?>
                                <div class="mt-1"><strong>Catatan Kurikulum:</strong> <?= inm_h($inm_lock_alasan) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($flash_ok !== ''): ?>
                <div class="alert alert-success alert-dismissible fade show rounded-3 shadow-sm">
                    <i class="fas fa-check-circle me-2"></i><?= inm_h($flash_ok) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            <?php if ($flash_err !== ''): ?>
                <div class="alert alert-danger alert-dismissible fade show rounded-3 shadow-sm">
                    <i class="fas fa-exclamation-triangle me-2"></i><?= inm_h($flash_err) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- Switcher 3 Mode Input -->
            <ul class="nav nav-pills gap-2 mb-3">
                <li class="nav-item">
                    <a class="nav-link rounded-pill px-4 fw-semibold <?= $mode === 'per_mapel' ? 'active' : 'bg-white border text-dark' ?>"
                       href="input_nilai_mapel.php?<?= inm_h(http_build_query(array_merge($baseQuery, ['mode' => 'per_mapel', 'mapel' => $selected_mapel]))) ?>">
                        <i class="fas fa-book me-1"></i> 1. Per Mapel (Semua Siswa)
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link rounded-pill px-4 fw-semibold <?= $mode === 'per_siswa' ? 'active' : 'bg-white border text-dark' ?>"
                       href="input_nilai_mapel.php?<?= inm_h(http_build_query(array_merge($baseQuery, ['mode' => 'per_siswa', 'siswa' => $selected_siswa]))) ?>">
                        <i class="fas fa-user-graduate me-1"></i> 2. Per Siswa (Banyak Mapel)
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link rounded-pill px-4 fw-semibold <?= $mode === 'matriks' ? 'active' : 'bg-white border text-dark' ?>"
                       href="input_nilai_mapel.php?<?= inm_h(http_build_query(array_merge($baseQuery, ['mode' => 'matriks']))) ?>">
                        <i class="fas fa-th me-1"></i> 3. Matriks Semua Siswa &amp; Mapel (Sem 1&ndash;6)
                    </a>
                </li>
            </ul>

            <!-- Filter Bar -->
            <div class="inm-card mb-3 p-3">
                <?php if ($mode === 'matriks'): ?>
                <div class="row g-2 align-items-end">
                    <div class="col-6 col-md-3">
                        <form method="get" action="input_nilai_mapel.php">
                            <input type="hidden" name="mode" value="matriks">
                            <input type="hidden" name="tahun_pelajaran" value="<?= inm_h($selected_tahun) ?>">
                            <label class="form-label small fw-semibold mb-1">Kelas Diampu</label>
                            <select name="kelas" class="form-select form-select-sm" onchange="this.form.submit()">
                                <?php foreach ($kelas_list as $kl): ?>
                                    <option value="<?= (int)$kl['id_kelas'] ?>" <?= $selected_kelas === (int)$kl['id_kelas'] ? 'selected' : '' ?>>
                                        <?= inm_h($kl['nama_kelas']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </form>
                    </div>
                    <div class="col-6 col-md-2">
                        <form method="get" action="input_nilai_mapel.php">
                            <input type="hidden" name="mode" value="matriks">
                            <input type="hidden" name="kelas" value="<?= $selected_kelas ?>">
                            <label class="form-label small fw-semibold mb-1">Tahun Pelajaran</label>
                            <select name="tahun_pelajaran" class="form-select form-select-sm" onchange="this.form.submit()">
                                <?php foreach ($tahun_options as $tp): ?>
                                    <option value="<?= inm_h($tp) ?>" <?= $selected_tahun === $tp ? 'selected' : '' ?>><?= inm_h($tp) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </form>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label small fw-semibold mb-1">Tampilkan Semester</label>
                        <div class="d-flex flex-wrap gap-2">
                            <?php foreach ($semester_list as $sem): ?>
                            <div class="form-check form-check-inline mb-0">
                                <input class="form-check-input sem-toggle" type="checkbox" id="semChk<?= $sem ?>" value="<?= $sem ?>" checked onchange="toggleMatrixSemesters()">
                                <label class="form-check-label small fw-semibold" for="semChk<?= $sem ?>">S<?= $sem ?></label>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label small fw-semibold mb-1">Cari Siswa</label>
                        <input type="text" id="mxSearchSiswa" class="form-control form-control-sm" placeholder="Nama / NIS..." oninput="filterMatrixSiswa()">
                    </div>
                </div>
                <?php else: ?>
                <form method="get" action="input_nilai_mapel.php" class="row g-2 align-items-end">
                    <input type="hidden" name="mode" value="<?= inm_h($mode) ?>">
                    <div class="col-6 col-md-2">
                        <label class="form-label small fw-semibold mb-1">Kelas Diampu</label>
                        <select name="kelas" class="form-select form-select-sm" onchange="this.form.submit()">
                            <?php foreach ($kelas_list as $kl): ?>
                                <option value="<?= (int)$kl['id_kelas'] ?>" <?= $selected_kelas === (int)$kl['id_kelas'] ? 'selected' : '' ?>>
                                    <?= inm_h($kl['nama_kelas']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small fw-semibold mb-1">Semester</label>
                        <select name="semester" class="form-select form-select-sm" onchange="this.form.submit()">
                            <?php foreach ($semester_list as $sem): ?>
                                <option value="<?= $sem ?>" <?= $selected_semester === $sem ? 'selected' : '' ?>>Semester <?= $sem ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small fw-semibold mb-1">Tahun Pelajaran</label>
                        <select name="tahun_pelajaran" class="form-select form-select-sm" onchange="this.form.submit()">
                            <?php foreach ($tahun_options as $tp): ?>
                                <option value="<?= inm_h($tp) ?>" <?= $selected_tahun === $tp ? 'selected' : '' ?>><?= inm_h($tp) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if ($mode === 'per_mapel'): ?>
                    <div class="col-12 col-md-4">
                        <label class="form-label small fw-semibold mb-1">Mata Pelajaran Diampu</label>
                        <select name="mapel" class="form-select form-select-sm" onchange="this.form.submit()">
                            <?php foreach ($mapel_list as $mp): ?>
                                <option value="<?= (int)$mp['id_mapel'] ?>" <?= $selected_mapel === (int)$mp['id_mapel'] ? 'selected' : '' ?>>
                                    <?= inm_h($mp['nama_mapel']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php else: ?>
                    <div class="col-12 col-md-4">
                        <label class="form-label small fw-semibold mb-1">Pilih Siswa</label>
                        <div class="input-group input-group-sm">
                            <a href="<?= $prev_siswa_id > 0 ? 'input_nilai_mapel.php?' . inm_h(http_build_query(array_merge($baseQuery, ['mode' => 'per_siswa', 'siswa' => $prev_siswa_id]))) : '#' ?>"
                               class="btn btn-outline-secondary <?= $prev_siswa_id <= 0 ? 'disabled' : '' ?>" title="Siswa Sebelumnya">
                                <i class="fas fa-chevron-left"></i>
                            </a>
                            <?php $inm_inactive_map = siswa_status_inactive_by_kelas($conn, $selected_kelas); ?>
                            <select name="siswa" class="form-select form-select-sm" onchange="this.form.submit()">
                                <?php foreach ($siswa_list as $sw):
                                    $inm_inact = $inm_inactive_map[(int)$sw['id_siswa']] ?? null;
                                ?>
                                    <option value="<?= (int)$sw['id_siswa'] ?>" <?= $selected_siswa === (int)$sw['id_siswa'] ? 'selected' : '' ?>>
                                        <?= inm_h($sw['nama_siswa']) ?> <?= !empty($sw['nis']) ? '(' . inm_h($sw['nis']) . ')' : '' ?><?= $inm_inact ? ' [TIDAK AKTIF]' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <a href="<?= $next_siswa_id > 0 ? 'input_nilai_mapel.php?' . inm_h(http_build_query(array_merge($baseQuery, ['mode' => 'per_siswa', 'siswa' => $next_siswa_id]))) : '#' ?>"
                               class="btn btn-outline-secondary <?= $next_siswa_id <= 0 ? 'disabled' : '' ?>" title="Siswa Berikutnya">
                                <i class="fas fa-chevron-right"></i>
                            </a>
                        </div>
                    </div>
                    <?php endif; ?>
                    <div class="col-6 col-md-2">
                        <button type="submit" class="btn btn-primary btn-sm w-100 fw-semibold">
                            <i class="fas fa-sync-alt me-1"></i> Tampilkan
                        </button>
                    </div>
                </form>
                <?php endif; ?>
            </div>

            <!-- Panel Import & Unduh Template Excel -->
            <?php
            $tplParams = array_merge($baseQuery, ['download_template' => '1', 'mode' => $mode]);
            if ($mode === 'per_mapel') $tplParams['mapel'] = $selected_mapel;
            elseif ($mode === 'per_siswa') $tplParams['siswa'] = $selected_siswa;
            $tplUrl = 'input_nilai_mapel.php?' . http_build_query($tplParams);

            $actionParams = array_merge($baseQuery, ['mode' => $mode]);
            if ($mode === 'per_mapel') $actionParams['mapel'] = $selected_mapel;
            elseif ($mode === 'per_siswa') $actionParams['siswa'] = $selected_siswa;
            $actionUrl = 'input_nilai_mapel.php?' . http_build_query($actionParams);

            $modeLabelExcel = $mode === 'per_mapel'
                ? 'Per Mapel (' . ($valid_mapel_ids[$selected_mapel] ?? '-') . ', Sem ' . $selected_semester . ')'
                : ($mode === 'per_siswa'
                    ? 'Per Siswa (' . ($valid_siswa_ids[$selected_siswa] ?? '-') . ', Sem ' . $selected_semester . ')'
                    : 'Matriks Semua Siswa & Mapel Diampu (Sem 1–6)');
            ?>
            <div class="inm-card mb-3 p-3" style="border-left: 4px solid #16a34a;">
                <form method="post" action="<?= inm_h($actionUrl) ?>" enctype="multipart/form-data" class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <input type="hidden" name="mode" value="<?= inm_h($mode) ?>">
                    <input type="hidden" name="id_kelas" value="<?= $selected_kelas ?>">
                    <input type="hidden" name="semester" value="<?= inm_h($selected_semester) ?>">
                    <input type="hidden" name="tahun_pelajaran" value="<?= inm_h($selected_tahun) ?>">
                    <?php if ($mode === 'per_mapel'): ?>
                        <input type="hidden" name="id_mapel" value="<?= $selected_mapel ?>">
                    <?php elseif ($mode === 'per_siswa'): ?>
                        <input type="hidden" name="id_siswa" value="<?= $selected_siswa ?>">
                    <?php endif; ?>

                    <div>
                        <div class="fw-bold small text-success">
                            <i class="fas fa-file-excel me-1"></i> Import Nilai dari Excel &mdash; <?= inm_h($modeLabelExcel) ?>
                        </div>
                        <div class="small text-muted">Unduh template Excel (sudah berisi daftar siswa/mapel &amp; nilai tersimpan), isi nilainya, lalu unggah kembali.</div>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <a href="<?= inm_h($tplUrl) ?>" class="btn btn-outline-success btn-sm rounded-pill px-3 fw-semibold">
                            <i class="fas fa-download me-1"></i> Unduh Template Excel
                        </a>
                        <input type="file" name="file_excel" class="form-control form-control-sm" style="max-width:230px;" accept=".xlsx,.xls,.csv" required>
                        <button type="submit" name="import_excel" value="1" class="btn btn-success btn-sm rounded-pill px-3 fw-semibold">
                            <i class="fas fa-upload me-1"></i> Import Excel
                        </button>
                    </div>
                </form>
            </div>

            <!-- Ringkasan Progres Live -->
            <div class="row g-2 mb-3">
                <div class="col-4">
                    <div class="bg-white border rounded-3 p-2 px-3 d-flex justify-content-between align-items-center">
                        <span class="small text-muted">Terisi</span>
                        <strong class="text-success" id="liveFilled"><?= $stat_terisi ?> / <?= $stat_total ?></strong>
                    </div>
                </div>
                <div class="col-4">
                    <div class="bg-white border rounded-3 p-2 px-3 d-flex justify-content-between align-items-center">
                        <span class="small text-muted">Rata-rata</span>
                        <strong class="text-primary" id="liveAvg"><?= number_format($stat_avg, 1) ?></strong>
                    </div>
                </div>
                <div class="col-4">
                    <div class="bg-white border rounded-3 p-2 px-3 d-flex justify-content-between align-items-center">
                        <span class="small text-muted">Semester</span>
                        <strong class="text-dark"><?= $mode === 'matriks' ? 'Sem 1&ndash;6' : 'Sem ' . inm_h($selected_semester) ?></strong>
                    </div>
                </div>
            </div>

            <!-- FORM INPUT NILAI -->
            <?php if ($mode === 'matriks'): ?>
            <form method="post" action="<?= inm_h($actionUrl) ?>" id="matrixForm" onsubmit="return prepareMatrixSubmit()">
                <input type="hidden" name="mode" value="matriks">
                <input type="hidden" name="id_kelas" value="<?= $selected_kelas ?>">
                <input type="hidden" name="tahun_pelajaran" value="<?= inm_h($selected_tahun) ?>">
                <input type="hidden" name="matrix_json" id="matrixJson" value="[]">

                <div class="inm-card">
                    <div class="p-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2 bg-light">
                        <div>
                            <h6 class="mb-0 fw-bold text-dark">
                                <i class="fas fa-th text-primary me-2"></i>Matriks Nilai Mapel &mdash; Kelas <?= inm_h($nama_kelas) ?> (TP <?= inm_h($selected_tahun) ?>)
                            </h6>
                            <div class="small text-muted">
                                <?= count($siswa_list) ?> siswa &times; <?= count($mapel_list) ?> mapel diampu &times; 6 semester.
                            </div>
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill px-3 py-2" id="dirtyBadge">
                                0 perubahan
                            </span>
                            <button type="submit" name="simpan_nilai" value="1" class="btn btn-primary btn-sm fw-bold px-4">
                                <i class="fas fa-save me-1"></i> Simpan Perubahan Matriks
                            </button>
                        </div>
                    </div>

                    <div class="matriks-wrap">
                        <?php if (empty($siswa_list) || empty($mapel_list)): ?>
                            <div class="text-center text-muted py-5">Data siswa atau mata pelajaran belum tersedia untuk kelas ini.</div>
                        <?php else: ?>
                        <table class="matriks-table" id="matrixTable">
                            <thead>
                                <tr>
                                    <th rowspan="2" class="col-sticky-no">No</th>
                                    <th rowspan="2" class="col-sticky-nama">Nama Siswa</th>
                                    <?php foreach ($mapel_list as $mIdx => $mp):
                                        $mhCls = ($mIdx % 2 === 0) ? 'mapel-head-a' : 'mapel-head-b';
                                    ?>
                                    <th colspan="6" class="text-center mapel-group-th mapel-sep <?= $mhCls ?>" data-mid="<?= (int)$mp['id_mapel'] ?>">
                                        <?= inm_h($mp['nama_mapel']) ?>
                                    </th>
                                    <?php endforeach; ?>
                                </tr>
                                <tr>
                                    <?php foreach ($mapel_list as $mp): ?>
                                        <?php foreach ($semester_list as $sm): ?>
                                        <th class="sem-col sem-col-<?= $sm ?> <?= $sm === '6' ? 'mapel-sep' : '' ?>">S<?= $sm ?></th>
                                        <?php endforeach; ?>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $no = 1; foreach ($siswa_list as $sw):
                                    $sid = (int)$sw['id_siswa'];
                                    $hay = strtolower(($sw['nama_siswa'] ?? '') . ' ' . ($sw['nis'] ?? ''));
                                ?>
                                <tr class="mx-siswa-row" data-search="<?= inm_h($hay) ?>">
                                    <td class="col-sticky-no text-muted"><?= $no++ ?></td>
                                    <td class="col-sticky-nama">
                                        <div class="fw-semibold text-truncate" title="<?= inm_h($sw['nama_siswa']) ?>"><?= inm_h($sw['nama_siswa']) ?></div>
                                        <div style="font-size:11px;" class="text-muted"><?= inm_h($sw['nis'] ?: '-') ?></div>
                                    </td>
                                    <?php foreach ($mapel_list as $mp):
                                        $mid = (int)$mp['id_mapel'];
                                        foreach ($semester_list as $sm):
                                            $v = $existing_nilai[$sid][$mid][$sm] ?? '';
                                            $hasV = ($v !== '' && $v !== null);
                                            $cls = $hasV ? ((int)$v < 75 ? 'is-low' : 'is-ok') : '';
                                    ?>
                                    <td class="text-center sem-col sem-col-<?= $sm ?> <?= $sm === '6' ? 'mapel-sep' : '' ?>">
                                        <input type="number"
                                               class="mx-input <?= $cls ?>"
                                               min="0" max="100" step="1"
                                               data-s="<?= $sid ?>"
                                               data-m="<?= $mid ?>"
                                               data-sm="<?= $sm ?>"
                                               data-orig="<?= $hasV ? (int)$v : '' ?>"
                                               value="<?= $hasV ? (int)$v : '' ?>">
                                    </td>
                                    <?php endforeach; endforeach; ?>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <?php endif; ?>
                    </div>

                    <div class="p-3 bg-light border-top d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div class="small text-muted">
                            <i class="fas fa-keyboard me-1"></i> Tekan <strong>Enter</strong> untuk turun ke siswa berikutnya di kolom mapel &amp; semester yang sama.
                        </div>
                        <button type="submit" name="simpan_nilai" value="1" class="btn btn-primary fw-bold px-4">
                            <i class="fas fa-save me-1"></i> Simpan Perubahan Matriks
                        </button>
                    </div>
                </div>
            </form>
            <?php else: ?>
            <form method="post" action="<?= inm_h($actionUrl) ?>">
                <input type="hidden" name="mode" value="<?= inm_h($mode) ?>">
                <input type="hidden" name="id_kelas" value="<?= $selected_kelas ?>">
                <input type="hidden" name="semester" value="<?= inm_h($selected_semester) ?>">
                <input type="hidden" name="tahun_pelajaran" value="<?= inm_h($selected_tahun) ?>">
                <?php if ($mode === 'per_mapel'): ?>
                    <input type="hidden" name="id_mapel" value="<?= $selected_mapel ?>">
                <?php else: ?>
                    <input type="hidden" name="id_siswa" value="<?= $selected_siswa ?>">
                <?php endif; ?>

                <div class="inm-card">
                    <div class="p-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2 bg-light">
                        <div>
                            <?php if ($mode === 'per_mapel'): ?>
                                <h6 class="mb-0 fw-bold text-dark">
                                    <i class="fas fa-book text-primary me-2"></i><?= inm_h($valid_mapel_ids[$selected_mapel] ?? '-') ?>
                                </h6>
                                <div class="small text-muted">Kelas <?= inm_h($nama_kelas) ?> &bull; Semester <?= inm_h($selected_semester) ?> (<?= inm_h($selected_tahun) ?>)</div>
                            <?php else: ?>
                                <h6 class="mb-0 fw-bold text-dark">
                                    <i class="fas fa-user-graduate text-primary me-2"></i><?= inm_h($valid_siswa_ids[$selected_siswa] ?? '-') ?>
                                </h6>
                                <div class="small text-muted">Kelas <?= inm_h($nama_kelas) ?> &bull; Semester <?= inm_h($selected_semester) ?> (<?= inm_h($selected_tahun) ?>)</div>
                            <?php endif; ?>
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <div class="input-group input-group-sm" style="width:205px;">
                                <input type="number" id="massFillVal" class="form-control" min="0" max="100" placeholder="Isi kosong dgn...">
                                <button type="button" class="btn btn-outline-secondary" onclick="fillEmptyInputs()">Isi Kosong</button>
                            </div>
                            <button type="submit" name="simpan_nilai" value="1" class="btn btn-primary btn-sm fw-bold px-3">
                                <i class="fas fa-save me-1"></i> Simpan Nilai
                            </button>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <?php if ($mode === 'per_mapel'): ?>
                        <?php if ($is_selected_mapel_team): ?>
                        <div class="px-3 py-2 bg-primary-subtle border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2 small">
                            <div>
                                <i class="fas fa-users text-primary me-1"></i>
                                <strong>Mode Tim Pengampu (<?= count($selected_mapel_team_gurus) ?> Guru):</strong>
                                <?php
                                $lblGurus = [];
                                foreach ($selected_mapel_team_gurus as $tgId => $tgNama) {
                                    $lblGurus[] = inm_h($tgNama) . ($tgId === $id_guru ? ' <span class="badge bg-primary">Anda</span>' : '');
                                }
                                echo implode(' &bull; ', $lblGurus);
                                ?>
                            </div>
                            <span class="text-primary-emphasis">Nilai Anda disimpan terpisah &bull; <strong>Nilai Akhir Leger</strong> otomatis rata-rata tim.</span>
                        </div>
                        <?php endif; ?>
                        <table class="table table-hover inm-table mb-0">
                            <thead>
                                <tr>
                                    <th style="width:55px;">No</th>
                                    <th style="width:130px;">NIS</th>
                                    <th>Nama Siswa</th>
                                    <?php if ($is_selected_mapel_team): ?>
                                        <th class="text-center" style="width:140px;">Nilai Anda<div class="fw-normal text-muted" style="font-size:0.7rem;">(Input Sem <?= inm_h($selected_semester) ?>)</div></th>
                                        <th style="min-width:210px;">Nilai Rekan Tim<div class="fw-normal text-muted" style="font-size:0.7rem;">(Read-Only)</div></th>
                                        <th class="text-center" style="width:135px;">Nilai Akhir Leger<div class="fw-normal text-muted" style="font-size:0.7rem;">(Rata-Rata Tim)</div></th>
                                    <?php else: ?>
                                        <th class="text-center" style="width:150px;">Nilai Sem <?= inm_h($selected_semester) ?></th>
                                        <th class="text-center" style="width:120px;">Status</th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                            <?php if (empty($siswa_list)): ?>
                                <tr><td colspan="<?= $is_selected_mapel_team ? 6 : 5 ?>" class="text-center text-muted py-4">Belum ada siswa terdaftar pada kelas ini.</td></tr>
                            <?php else: ?>
                                <?php $no = 1; foreach ($siswa_list as $sw):
                                    $sid = (int)$sw['id_siswa'];
                                    $legerVal = $existing_nilai[$sid][$selected_mapel][$selected_semester] ?? '';
                                    $hasLeger = ($legerVal !== '' && $legerVal !== null);

                                    if ($is_selected_mapel_team) {
                                        $teamEntries = $team_nilai[$sid][$selected_mapel][$selected_semester] ?? [];
                                        $myEntry     = $teamEntries[$id_guru] ?? null;
                                        $val         = $myEntry !== null ? $myEntry['nilai'] : '';
                                        $hasVal      = ($val !== '' && $val !== null);
                                        $cls         = $hasVal ? ((int)$val < 75 ? 'is-low' : 'is-ok') : '';
                                    } else {
                                        $val    = $legerVal;
                                        $hasVal = $hasLeger;
                                        $cls    = $hasVal ? ((int)$val < 75 ? 'is-low' : 'is-ok') : '';
                                    }
                                    if (!isset($inm_inactive_map)) $inm_inactive_map = siswa_status_inactive_by_kelas($conn, $selected_kelas);
                                    $inactInfo = $inm_inactive_map[$sid] ?? null;
                                ?>
                                <tr class="<?= $inactInfo ? 'table-danger bg-opacity-10' : '' ?>">
                                    <td class="text-muted"><?= $no++ ?></td>
                                    <td class="small text-muted"><?= inm_h($sw['nis'] ?: '-') ?></td>
                                    <td class="fw-semibold">
                                        <?= inm_h($sw['nama_siswa']) ?>
                                        <?php if ($inactInfo): ?>
                                            <div><?= siswa_status_badge_html($inactInfo['keterangan']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <input type="number"
                                               name="nilai[<?= $sid ?>]"
                                               class="form-control form-control-sm mx-auto nilai-input <?= $cls ?>"
                                               min="0" max="100" step="1"
                                               placeholder="-"
                                               value="<?= $hasVal ? (int)$val : '' ?>">
                                    </td>
                                    <?php if ($is_selected_mapel_team): ?>
                                    <td>
                                        <div class="d-flex flex-wrap gap-1">
                                            <?php
                                            $rekanCount = 0;
                                            foreach ($selected_mapel_team_gurus as $tgId => $tgNama):
                                                if ($tgId === $id_guru) continue;
                                                $rekanCount++;
                                                $shortName = explode(',', $tgNama)[0];
                                                $rEntry = $teamEntries[$tgId] ?? null;
                                            ?>
                                                <?php if ($rEntry !== null): ?>
                                                    <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle px-2 py-1" title="<?= inm_h($tgNama) ?>">
                                                        <?= inm_h($shortName) ?>: <strong><?= (int)$rEntry['nilai'] ?></strong>
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge bg-light text-muted border px-2 py-1" title="<?= inm_h($tgNama) ?> belum mengisi">
                                                        <?= inm_h($shortName) ?>: -
                                                    </span>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($hasLeger):
                                            $cntInput = count($teamEntries);
                                            $lgInt = (int)round((float)$legerVal);
                                            $lgCls = $lgInt < 75 ? 'bg-danger-subtle text-danger' : 'bg-success-subtle text-success';
                                        ?>
                                            <span class="badge <?= $lgCls ?> rounded-pill px-3 py-1 fs-6 fw-bold"><?= $lgInt ?></span>
                                            <?php if ($cntInput > 0): ?>
                                                <div class="text-muted" style="font-size:0.68rem;">rata-rata <?= $cntInput ?> guru</div>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="badge bg-light text-muted border rounded-pill px-2">Kosong</span>
                                        <?php endif; ?>
                                    </td>
                                    <?php else: ?>
                                    <td class="text-center">
                                        <?php if ($hasVal): ?>
                                            <span class="badge bg-success-subtle text-success rounded-pill px-2">Tersimpan</span>
                                        <?php else: ?>
                                            <span class="badge bg-light text-muted border rounded-pill px-2">Kosong</span>
                                        <?php endif; ?>
                                    </td>
                                    <?php endif; ?>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            </tbody>
                        </table>
                        <?php else: ?>
                        <table class="table table-hover inm-table mb-0">
                            <thead>
                                <tr>
                                    <th style="width:55px;">No</th>
                                    <th>Mata Pelajaran Diampu</th>
                                    <th class="text-center" style="width:150px;">Nilai Sem <?= inm_h($selected_semester) ?></th>
                                    <th class="text-center d-none d-md-table-cell">Nilai Semester Lain</th>
                                    <th class="text-center" style="width:120px;">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php if (empty($mapel_list)): ?>
                                <tr><td colspan="5" class="text-center text-muted py-4">Belum ada mata pelajaran yang diampu pada kelas ini.</td></tr>
                            <?php else: ?>
                                <?php $no = 1; foreach ($mapel_list as $mp):
                                    $mid = (int)$mp['id_mapel'];
                                    $isTmRow  = inm_is_team_mapel($team_pengampu_map, $mid, $is_admin, $id_guru);
                                    $legerVal = $existing_nilai[$selected_siswa][$mid][$selected_semester] ?? '';
                                    if ($isTmRow) {
                                        $tmEntriesRow = $team_nilai[$selected_siswa][$mid][$selected_semester] ?? [];
                                        $val = isset($tmEntriesRow[$id_guru]) ? $tmEntriesRow[$id_guru]['nilai'] : '';
                                    } else {
                                        $val = $legerVal;
                                    }
                                    $hasVal = ($val !== '' && $val !== null);
                                    $cls = $hasVal ? ((int)$val < 75 ? 'is-low' : 'is-ok') : '';

                                    $otherSems = [];
                                    foreach ($semester_list as $sm) {
                                        if ($sm === $selected_semester) continue;
                                        $ov = $existing_nilai[$selected_siswa][$mid][$sm] ?? null;
                                        if ($ov !== null && $ov !== '') $otherSems[] = 'S' . $sm . ':' . (int)$ov;
                                    }
                                ?>
                                <tr>
                                    <td class="text-muted"><?= $no++ ?></td>
                                    <td class="fw-semibold">
                                        <?= inm_h($mp['nama_mapel']) ?>
                                        <?php if ($isTmRow): ?>
                                            <span class="badge bg-primary-subtle text-primary ms-1" style="font-size:0.68rem;">Tim <?= count($team_pengampu_map[$mid]) ?> Guru</span>
                                            <?php if ($legerVal !== '' && $legerVal !== null): ?>
                                                <div class="small text-muted fw-normal">Nilai Akhir Leger (rata-rata): <strong class="text-success"><?= (int)round((float)$legerVal) ?></strong></div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <input type="number"
                                               name="nilai[<?= $mid ?>]"
                                               class="form-control form-control-sm mx-auto nilai-input <?= $cls ?>"
                                               min="0" max="100" step="1"
                                               placeholder="-"
                                               value="<?= $hasVal ? (int)$val : '' ?>">
                                    </td>
                                    <td class="text-center small text-muted d-none d-md-table-cell">
                                        <?= !empty($otherSems) ? inm_h(implode(' | ', $otherSems)) : '-' ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($hasVal): ?>
                                            <span class="badge bg-success-subtle text-success rounded-pill px-2">Tersimpan</span>
                                        <?php else: ?>
                                            <span class="badge bg-light text-muted border rounded-pill px-2">Kosong</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            </tbody>
                        </table>
                        <?php endif; ?>
                    </div>

                    <div class="p-3 bg-light border-top d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div class="small text-muted">
                            <i class="fas fa-info-circle me-1"></i> Nilai valid: <strong>0 &ndash; 100</strong>. Kolom kosong tidak akan menimpa nilai tersimpan.
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="submit" name="simpan_nilai" value="1" class="btn btn-primary fw-bold px-4">
                                <i class="fas fa-save me-1"></i> Simpan Semua Nilai
                            </button>
                            <?php if ($mode === 'per_siswa' && $next_siswa_id > 0): ?>
                            <button type="submit" name="simpan_nilai" value="1" onclick="this.form.insertAdjacentHTML('beforeend','<input type=hidden name=simpan_lanjut value=1>')" class="btn btn-success fw-bold px-4">
                                <i class="fas fa-forward me-1"></i> Simpan &amp; Siswa Berikutnya
                            </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </form>
            <?php endif; ?>

            <?php endif; ?>
        </div>
    </div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
const inputs = Array.from(document.querySelectorAll('.nilai-input'));

function updateLiveStats() {
    let filled = 0, sum = 0;
    inputs.forEach(inp => {
        const raw = inp.value.trim();
        inp.classList.remove('is-low', 'is-ok');
        if (raw !== '') {
            const v = parseInt(raw, 10);
            if (!isNaN(v) && v >= 0 && v <= 100) {
                filled++;
                sum += v;
                inp.classList.add(v < 75 ? 'is-low' : 'is-ok');
            }
        }
    });
    const elF = document.getElementById('liveFilled');
    const elA = document.getElementById('liveAvg');
    if (elF) elF.textContent = filled + ' / ' + inputs.length;
    if (elA) elA.textContent = filled > 0 ? (sum / filled).toFixed(1) : '0.0';
}

function fillEmptyInputs() {
    const raw = (document.getElementById('massFillVal')?.value || '').trim();
    const v = parseInt(raw, 10);
    if (raw === '' || isNaN(v) || v < 0 || v > 100) {
        alert('Masukkan angka 0 sampai 100 terlebih dahulu.');
        return;
    }
    inputs.forEach(inp => {
        if (inp.value.trim() === '') inp.value = String(v);
    });
    updateLiveStats();
}

inputs.forEach((inp, idx) => {
    inp.addEventListener('input', updateLiveStats);
    inp.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            if (inputs[idx + 1]) {
                inputs[idx + 1].focus();
                inputs[idx + 1].select();
            }
        }
    });
});

// Mode 3: Matriks
const mxInputs = Array.from(document.querySelectorAll('.mx-input'));
const dirtyMap = new Map();

function updateDirtyBadge() {
    const badge = document.getElementById('dirtyBadge');
    if (badge) {
        badge.textContent = dirtyMap.size + ' perubahan';
        badge.className = dirtyMap.size > 0
            ? 'badge bg-warning text-dark rounded-pill px-3 py-2 fw-bold'
            : 'badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill px-3 py-2';
    }
}

mxInputs.forEach(inp => {
    inp.addEventListener('input', function () {
        const raw = inp.value.trim();
        const orig = inp.dataset.orig ?? '';
        const key = `${inp.dataset.s}_${inp.dataset.m}_${inp.dataset.sm}`;
        inp.classList.remove('is-low', 'is-ok', 'is-dirty');
        if (raw !== '' && raw !== orig) {
            const v = parseInt(raw, 10);
            if (!isNaN(v) && v >= 0 && v <= 100) {
                inp.classList.add('is-dirty');
                dirtyMap.set(key, { s: inp.dataset.s, m: inp.dataset.m, sm: inp.dataset.sm, v: v });
            }
        } else {
            dirtyMap.delete(key);
            if (raw !== '') {
                const v = parseInt(raw, 10);
                if (!isNaN(v)) inp.classList.add(v < 75 ? 'is-low' : 'is-ok');
            }
        }
        updateDirtyBadge();
    });
    inp.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            const m = inp.dataset.m;
            const sm = inp.dataset.sm;
            const colInputs = mxInputs.filter(el => el.dataset.m === m && el.dataset.sm === sm && el.closest('tr').style.display !== 'none');
            const curPos = colInputs.indexOf(inp);
            if (curPos >= 0 && colInputs[curPos + 1]) {
                colInputs[curPos + 1].focus();
                colInputs[curPos + 1].select();
            }
        }
    });
});

function prepareMatrixSubmit() {
    if (dirtyMap.size === 0) {
        alert('Belum ada perubahan nilai yang diinput pada matriks.');
        return false;
    }
    const hidden = document.getElementById('matrixJson');
    if (hidden) hidden.value = JSON.stringify(Array.from(dirtyMap.values()));
    return true;
}

function toggleMatrixSemesters() {
    const activeSems = new Set();
    document.querySelectorAll('.sem-toggle:checked').forEach(cb => activeSems.add(cb.value));
    if (activeSems.size === 0) {
        alert('Minimal 1 semester harus ditampilkan.');
        document.getElementById('semChk1').checked = true;
        activeSems.add('1');
    }
    ['1','2','3','4','5','6'].forEach(sm => {
        const show = activeSems.has(sm);
        document.querySelectorAll('.sem-col-' + sm).forEach(el => {
            el.style.display = show ? '' : 'none';
        });
    });
    document.querySelectorAll('.mapel-group-th').forEach(th => {
        th.colSpan = activeSems.size;
    });
}

function filterMatrixSiswa() {
    const q = (document.getElementById('mxSearchSiswa')?.value || '').trim().toLowerCase();
    document.querySelectorAll('.mx-siswa-row').forEach(tr => {
        const hay = tr.getAttribute('data-search') || '';
        tr.style.display = (q === '' || hay.includes(q)) ? '' : 'none';
    });
}
<?php if ($inm_is_locked): ?>
(function lockGuruNilaiInputs() {
    document.querySelectorAll('button[name="simpan_nilai"], button[name="import_excel"], input[name="file_excel"], #massFillVal').forEach(el => {
        el.disabled = true;
    });
    document.querySelectorAll('form[method="post"] input[type="number"], form[method="post"] input.mx-input, form[method="post"] input.nilai-input').forEach(el => {
        el.readOnly = true;
        el.style.backgroundColor = '#f1f5f9';
    });
})();
<?php endif; ?>
</script>
</body>
</html>
