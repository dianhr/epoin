<?php
date_default_timezone_set('Asia/Jakarta');
session_start();
include '../../config/koneksi.php';
require_once __DIR__ . '/_init.php';

if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['guru', 'walas'], true) || empty($_SESSION['id_guru'])) {
    header('Location: ../../login.php');
    exit;
}

evaluasi_ensure_tables($conn);

$id_guru = (int)$_SESSION['id_guru'];
$id_quiz = (int)($_GET['id'] ?? 0);
$filter_kelas = (int)($_GET['id_kelas'] ?? 0);

$stmtQ = $conn->prepare("
    SELECT q.*, p.nama_paket, p.id_mapel, m.nama_mapel
    FROM evaluasi_quiz q
    LEFT JOIN paket_soal p ON p.id_paket = q.id_paket
    LEFT JOIN mapel m ON m.id_mapel = p.id_mapel
    WHERE q.id_quiz = ? AND q.id_guru = ?
    LIMIT 1
");
$stmtQ->bind_param('ii', $id_quiz, $id_guru);
$stmtQ->execute();
$quiz = $stmtQ->get_result()->fetch_assoc();
$stmtQ->close();

if (!$quiz) {
    header('Location: index.php');
    exit;
}

$flash = '';
$flash_type = 'success';
$flash_link_nh = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'reset_siswa') {
    $id_hasil = (int)($_POST['id_hasil'] ?? 0);
    if ($id_hasil > 0) {
        $del = $conn->prepare("DELETE FROM evaluasi_hasil WHERE id_hasil = ? AND id_quiz = ?");
        $del->bind_param('ii', $id_hasil, $id_quiz);
        if ($del->execute()) {
            $flash = 'Jawaban siswa berhasil direset. Siswa dapat mengerjakan ulang quiz ini.';
        }
        $del->close();
    }
}

// Daftar kelas target quiz
$kelas_target = [];
$stmtKT = $conn->prepare("
    SELECT k.id_kelas, k.nama_kelas
    FROM evaluasi_quiz_kelas qk
    JOIN tb_kelas k ON k.id_kelas = qk.id_kelas
    WHERE qk.id_quiz = ?
    ORDER BY k.nama_kelas ASC
");
$stmtKT->bind_param('i', $id_quiz);
$stmtKT->execute();
$resKT = $stmtKT->get_result();
while ($rk = $resKT->fetch_assoc()) {
    $kelas_target[] = $rk;
}
$stmtKT->close();

// Ambil hasil peserta
$hasil_list = [];
$sqlH = "
    SELECT h.*, k.nama_kelas
    FROM evaluasi_hasil h
    LEFT JOIN tb_kelas k ON k.id_kelas = h.id_kelas
    WHERE h.id_quiz = ?
";
if ($filter_kelas > 0) {
    $sqlH .= " AND h.id_kelas = ?";
}
$sqlH .= " ORDER BY k.nama_kelas ASC, h.nama_siswa ASC";

$stmtH = $conn->prepare($sqlH);
if ($filter_kelas > 0) {
    $stmtH->bind_param('ii', $id_quiz, $filter_kelas);
} else {
    $stmtH->bind_param('i', $id_quiz);
}
$stmtH->execute();
$resH = $stmtH->get_result();
while ($rh = $resH->fetch_assoc()) {
    $hasil_list[] = $rh;
}
$stmtH->close();

// Proses kirim hasil quiz ke tabel nilai_harian (guru/input_nilai_harian.php)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'kirim_nilai_harian') {
    $nh_mapel = (int)($_POST['nh_id_mapel'] ?? ($quiz['id_mapel'] ?? 0));
    $nh_jenis = trim((string)($_POST['nh_jenis_nilai'] ?? 'Ulangan'));
    $nh_tgl   = trim((string)($_POST['nh_tanggal'] ?? date('Y-m-d')));
    $nh_ket   = trim((string)($_POST['nh_keterangan'] ?? ('Quiz: ' . ($quiz['judul_quiz'] ?? ''))));

    if (!in_array($nh_jenis, ['Ulangan', 'Tugas', 'Praktik'], true)) {
        $nh_jenis = 'Ulangan';
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $nh_tgl)) {
        $nh_tgl = date('Y-m-d');
    }
    if ($nh_ket === '') {
        $nh_ket = 'Quiz: ' . ($quiz['judul_quiz'] ?? 'Evaluasi');
    }

    if ($nh_mapel <= 0) {
        $flash_type = 'danger';
        $flash = 'Gagal mengirim: Mata pelajaran pada paket soal belum ditentukan.';
    } elseif (empty($hasil_list)) {
        $flash_type = 'warning';
        $flash = 'Belum ada data nilai siswa untuk dikirim ke Nilai Harian.';
    } else {
        $conn->begin_transaction();
        try {
            $stNh = $conn->prepare("
                INSERT INTO nilai_harian (id_siswa, id_mapel, id_guru, tanggal, jenis_nilai, keterangan, nilai)
                VALUES (?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    keterangan = VALUES(keterangan),
                    nilai = VALUES(nilai),
                    id_guru = VALUES(id_guru)
            ");
            if (!$stNh) {
                throw new Exception('Gagal menyiapkan penyimpanan ke nilai_harian: ' . $conn->error);
            }

            $sent_count = 0;
            $first_kelas_sent = 0;
            foreach ($hasil_list as $hItem) {
                $sid_nh = (int)($hItem['id_siswa'] ?? 0);
                if ($sid_nh <= 0) continue;
                $n_val = round(max(0.0, min(100.0, (float)($hItem['nilai'] ?? 0))), 2);
                $stNh->bind_param('iiisssd', $sid_nh, $nh_mapel, $id_guru, $nh_tgl, $nh_jenis, $nh_ket, $n_val);
                if (!$stNh->execute()) {
                    throw new Exception('Gagal menyimpan nilai siswa ID ' . $sid_nh . ': ' . $stNh->error);
                }
                $sent_count++;
                if ($first_kelas_sent === 0 && !empty($hItem['id_kelas'])) {
                    $first_kelas_sent = (int)$hItem['id_kelas'];
                }
            }
            $stNh->close();
            $conn->commit();

            $target_kls_link = $filter_kelas > 0 ? $filter_kelas : $first_kelas_sent;
            $flash_type = 'success';
            $flash = "Berhasil mengirim $sent_count nilai hasil quiz ke Nilai Harian (Jenis: $nh_jenis, Tanggal: " . date('d/m/Y', strtotime($nh_tgl)) . ").";
            $flash_link_nh = '../input_nilai_harian.php?' . http_build_query([
                'filter_kelas'   => $target_kls_link,
                'filter_mapel'   => $nh_mapel,
                'filter_tanggal' => $nh_tgl,
            ]);
        } catch (Throwable $e) {
            $conn->rollback();
            $flash_type = 'danger';
            $flash = 'Gagal mengirim ke Nilai Harian: ' . $e->getMessage();
        }
    }
}

// Default tanggal nilai harian dari tanggal mulai quiz atau hari ini
$default_nh_tanggal = !empty($quiz['waktu_mulai'])
    ? date('Y-m-d', strtotime($quiz['waktu_mulai']))
    : date('Y-m-d');

// Jika paket soal tidak punya id_mapel, siapkan opsi mapel yang diampu guru
$fallback_mapel_opts = [];
if (empty($quiz['id_mapel'])) {
    $stMpOpt = @$conn->prepare("
        SELECT DISTINCT m.id_mapel, m.nama_mapel
        FROM guru_mapel gm
        INNER JOIN mapel m ON m.id_mapel = gm.id_mapel
        WHERE gm.id_guru = ?
        ORDER BY m.nama_mapel ASC
    ");
    if ($stMpOpt) {
        $stMpOpt->bind_param('i', $id_guru);
        if ($stMpOpt->execute()) {
            $rMpOpt = $stMpOpt->get_result();
            while ($rmo = $rMpOpt->fetch_assoc()) {
                $fallback_mapel_opts[] = $rmo;
            }
        }
        $stMpOpt->close();
    }
}

// Export Excel (.xlsx via PhpSpreadsheet) jika diminta
if (isset($_GET['export']) && $_GET['export'] === 'excel') {
    require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Hasil Quiz');

    $nama_kelas_filter = 'Semua Kelas';
    if ($filter_kelas > 0) {
        foreach ($kelas_target as $kt) {
            if ((int)$kt['id_kelas'] === $filter_kelas) {
                $nama_kelas_filter = $kt['nama_kelas'];
                break;
            }
        }
    }

    // Judul & Info Quiz
    $sheet->mergeCells('A1:I1');
    $sheet->setCellValue('A1', 'REKAP NILAI QUIZ — SMKN 1 CIKAMPEK');
    $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13)->getColor()->setRGB('065F46');

    $sheet->mergeCells('A2:I2');
    $sheet->setCellValue('A2', 'Judul Quiz: ' . $quiz['judul_quiz'] . ' | Mapel: ' . ($quiz['nama_mapel'] ?? '-') . ' | Paket: ' . ($quiz['nama_paket'] ?? '-'));
    $sheet->getStyle('A2')->getFont()->setSize(10);

    $sheet->mergeCells('A3:I3');
    $sheet->setCellValue('A3', 'Kelas: ' . $nama_kelas_filter . ' | Diekspor: ' . date('d/m/Y H:i') . ' WIB');
    $sheet->getStyle('A3')->getFont()->setSize(9)->getColor()->setRGB('475569');

    // Header Tabel (Baris 5)
    $headers = ['No', 'NIS', 'Nama Siswa', 'Kelas', 'Benar', 'Salah', 'Total Soal', 'Nilai', 'Waktu Selesai'];
    $col = 'A';
    foreach ($headers as $hd) {
        $sheet->setCellValue($col . '5', $hd);
        $col++;
    }
    $sheet->getStyle('A5:I5')->applyFromArray([
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
        'fill' => [
            'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
            'startColor' => ['rgb' => '065F46'],
        ],
        'alignment' => [
            'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
            'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
        ],
        'borders' => [
            'allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
        ],
    ]);
    $sheet->getRowDimension(5)->setRowHeight(24);

    // Isi Data
    $rowNum = 6;
    $no = 1;
    $sumEx = 0.0;
    $maxEx = 0.0;
    $minEx = count($hasil_list) > 0 ? 100.0 : 0.0;
    foreach ($hasil_list as $h) {
        $nVal = round((float)$h['nilai'], 2);
        $sumEx += $nVal;
        if ($nVal > $maxEx) $maxEx = $nVal;
        if ($nVal < $minEx) $minEx = $nVal;

        $waktuStr = !empty($h['selesai_at'])
            ? date('d/m/Y H:i', strtotime($h['selesai_at']))
            : (!empty($h['created_at']) ? date('d/m/Y H:i', strtotime($h['created_at'])) : '-');

        $sheet->setCellValue('A' . $rowNum, $no++);
        $sheet->setCellValueExplicit('B' . $rowNum, (string)($h['nis'] ?? '-'), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValue('C' . $rowNum, $h['nama_siswa']);
        $sheet->setCellValue('D' . $rowNum, $h['nama_kelas'] ?? '-');
        $sheet->setCellValue('E' . $rowNum, (int)$h['jumlah_benar']);
        $sheet->setCellValue('F' . $rowNum, (int)$h['jumlah_salah']);
        $sheet->setCellValue('G' . $rowNum, (int)$h['total_soal']);
        $sheet->setCellValue('H' . $rowNum, $nVal);
        $sheet->setCellValue('I' . $rowNum, $waktuStr);

        $sheet->getStyle('H' . $rowNum)->getNumberFormat()->setFormatCode('0.0');
        $sheet->getStyle('H' . $rowNum)->getFont()->setBold(true);
        $rowNum++;
    }

    if (count($hasil_list) > 0) {
        $lastDataRow = $rowNum - 1;
        $sheet->getStyle('A6:I' . $lastDataRow)->applyFromArray([
            'borders' => [
                'allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
            ],
        ]);
        $sheet->getStyle('A6:B' . $lastDataRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('D6:I' . $lastDataRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

        // Baris Ringkasan Rata-Rata
        $sheet->mergeCells('A' . $rowNum . ':G' . $rowNum);
        $sheet->setCellValue('A' . $rowNum, 'Rata-Rata Nilai (' . count($hasil_list) . ' Peserta) | Tertinggi: ' . number_format($maxEx, 1) . ' | Terendah: ' . number_format($minEx, 1));
        $sheet->setCellValue('H' . $rowNum, round($sumEx / count($hasil_list), 1));
        $sheet->setCellValue('I' . $rowNum, '');
        $sheet->getStyle('A' . $rowNum . ':I' . $rowNum)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => '065F46']],
            'fill' => [
                'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'ECFDF5'],
            ],
            'borders' => [
                'allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => ['rgb' => '065F46']],
            ],
        ]);
        $sheet->getStyle('A' . $rowNum)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle('H' . $rowNum)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('H' . $rowNum)->getNumberFormat()->setFormatCode('0.0');
    }

    foreach (range('A', 'I') as $colL) {
        $sheet->getColumnDimension($colL)->setAutoSize(true);
    }

    $safeName = preg_replace('/[^a-zA-Z0-9_-]+/', '_', $quiz['judul_quiz']);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="hasil_quiz_' . $safeName . '.xlsx"');
    header('Cache-Control: max-age=0');
    $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

// Export CSV jika diminta
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $safeName = preg_replace('/[^a-zA-Z0-9_-]+/', '_', $quiz['judul_quiz']);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="hasil_quiz_' . $safeName . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($out, ['No', 'NIS', 'Nama Siswa', 'Kelas', 'Benar', 'Salah', 'Total Soal', 'Nilai', 'Waktu Selesai']);
    $no = 1;
    foreach ($hasil_list as $h) {
        fputcsv($out, [
            $no++,
            $h['nis'] ?? '-',
            $h['nama_siswa'],
            $h['nama_kelas'] ?? '-',
            $h['jumlah_benar'],
            $h['jumlah_salah'],
            $h['total_soal'],
            number_format((float)$h['nilai'], 2),
            $h['selesai_at'] ?? $h['created_at'],
        ]);
    }
    fclose($out);
    exit;
}

$total_peserta = count($hasil_list);
$rata_nilai = 0;
$max_nilai = 0;
$min_nilai = $total_peserta > 0 ? 100 : 0;
if ($total_peserta > 0) {
    $sum = 0;
    foreach ($hasil_list as $h) {
        $n = (float)$h['nilai'];
        $sum += $n;
        if ($n > $max_nilai) $max_nilai = $n;
        if ($n < $min_nilai) $min_nilai = $n;
    }
    $rata_nilai = $sum / $total_peserta;
}

$shareUrl = evaluasi_build_share_url($quiz['share_token']);
evaluasi_render_layout_start($conn, 'Hasil Quiz - ' . $quiz['judul_quiz']);
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
    <div>
        <h4 class="fw-bold mb-0"><?= htmlspecialchars($quiz['judul_quiz'], ENT_QUOTES, 'UTF-8') ?></h4>
        <div class="small text-muted">
            Paket: <strong><?= htmlspecialchars($quiz['nama_paket'] ?? '-', ENT_QUOTES, 'UTF-8') ?></strong>
            &bull; Mapel: <?= htmlspecialchars($quiz['nama_mapel'] ?? '-', ENT_QUOTES, 'UTF-8') ?>
            &bull; Durasi: <?= (int)$quiz['durasi_menit'] ?> menit
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="index.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left me-1"></i>Kembali</a>
        <button type="button" class="btn btn-warning btn-sm text-dark fw-semibold" data-bs-toggle="modal" data-bs-target="#modalKirimNilaiHarian" <?= empty($hasil_list) ? 'disabled title="Belum ada nilai peserta"' : '' ?>>
            <i class="fas fa-paper-plane me-1"></i>Kirim ke Nilai Harian
        </button>
        <a href="?id=<?= $id_quiz ?>&id_kelas=<?= $filter_kelas ?>&export=excel" class="btn btn-success btn-sm"><i class="fas fa-file-excel me-1"></i>Export Excel</a>
        <a href="?id=<?= $id_quiz ?>&id_kelas=<?= $filter_kelas ?>&export=csv" class="btn btn-outline-success btn-sm"><i class="fas fa-file-csv me-1"></i>Export CSV</a>
        <button type="button" class="btn btn-primary btn-sm" onclick="window.print()"><i class="fas fa-print me-1"></i>Cetak</button>
    </div>
</div>

<?php if ($flash !== ''): ?>
    <div class="alert alert-<?= htmlspecialchars($flash_type, ENT_QUOTES, 'UTF-8') ?> alert-dismissible fade show d-flex flex-wrap justify-content-between align-items-center gap-2 no-print">
        <div><?= htmlspecialchars($flash, ENT_QUOTES, 'UTF-8') ?></div>
        <?php if ($flash_link_nh !== ''): ?>
            <a href="<?= htmlspecialchars($flash_link_nh, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-sm btn-success fw-semibold">
                <i class="fas fa-external-link-alt me-1"></i>Lihat di Input Nilai Harian
            </a>
        <?php endif; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<div class="row g-3 mb-3">
    <div class="col-6 col-md-3">
        <div class="eval-stat">
            <div class="text-muted small">Peserta Selesai</div>
            <div class="fs-3 fw-bold text-primary"><?= $total_peserta ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="eval-stat">
            <div class="text-muted small">Rata-rata Nilai</div>
            <div class="fs-3 fw-bold text-dark"><?= number_format($rata_nilai, 1) ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="eval-stat">
            <div class="text-muted small">Nilai Tertinggi</div>
            <div class="fs-3 fw-bold text-success"><?= number_format($max_nilai, 1) ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="eval-stat">
            <div class="text-muted small">Nilai Terendah</div>
            <div class="fs-3 fw-bold text-danger"><?= number_format($min_nilai, 1) ?></div>
        </div>
    </div>
</div>

<div class="card shadow-sm border-0 rounded-4 overflow-hidden">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h6 class="mb-0 fw-bold"><i class="fas fa-award text-warning me-2"></i>Rekap Nilai Peserta</h6>
        <form method="GET" class="d-flex align-items-center gap-2 no-print">
            <input type="hidden" name="id" value="<?= $id_quiz ?>">
            <select name="id_kelas" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="0">Semua Kelas (<?= count($kelas_target) ?>)</option>
                <?php foreach ($kelas_target as $kt): ?>
                    <option value="<?= (int)$kt['id_kelas'] ?>" <?= ($filter_kelas === (int)$kt['id_kelas']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($kt['nama_kelas'], ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th style="width:50px">No</th>
                    <th>NIS</th>
                    <th>Nama Siswa</th>
                    <th>Kelas</th>
                    <th class="text-center">Benar / Salah</th>
                    <th class="text-center">Nilai</th>
                    <th>Waktu Selesai</th>
                    <th class="no-print" style="width:100px">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($hasil_list)): ?>
                <tr>
                    <td colspan="8" class="text-center text-muted py-4">
                        Belum ada siswa yang mengumpulkan jawaban. Bagikan link: <code><?= htmlspecialchars($shareUrl, ENT_QUOTES, 'UTF-8') ?></code>
                    </td>
                </tr>
            <?php else: ?>
                <?php $no = 1; foreach ($hasil_list as $h):
                    $nilaiVal = (float)$h['nilai'];
                    $badgeCls = $nilaiVal >= 75 ? 'bg-success' : ($nilaiVal >= 60 ? 'bg-warning text-dark' : 'bg-danger');
                ?>
                <tr>
                    <td><?= $no++ ?></td>
                    <td class="text-muted"><?= htmlspecialchars($h['nis'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                    <td class="fw-semibold"><?= htmlspecialchars($h['nama_siswa'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><span class="badge bg-secondary-subtle text-dark border"><?= htmlspecialchars($h['nama_kelas'] ?? '-', ENT_QUOTES, 'UTF-8') ?></span></td>
                    <td class="text-center">
                        <span class="text-success fw-bold"><?= (int)$h['jumlah_benar'] ?></span> /
                        <span class="text-danger fw-bold"><?= (int)$h['jumlah_salah'] ?></span>
                        <span class="text-muted small">(<?= (int)$h['total_soal'] ?>)</span>
                    </td>
                    <td class="text-center">
                        <span class="badge <?= $badgeCls ?> fs-6 px-3 rounded-pill"><?= number_format($nilaiVal, 1) ?></span>
                    </td>
                    <td class="small text-muted"><?= !empty($h['selesai_at']) ? date('d/m/Y H:i', strtotime($h['selesai_at'])) : '-' ?></td>
                    <td class="no-print">
                        <form method="POST" onsubmit="return confirm('Reset jawaban siswa ini agar bisa mengerjakan ulang?')">
                            <input type="hidden" name="aksi" value="reset_siswa">
                            <input type="hidden" name="id_hasil" value="<?= (int)$h['id_hasil'] ?>">
                            <button type="submit" class="btn btn-outline-danger btn-sm" title="Reset / Remedial">
                                <i class="fas fa-redo"></i> Reset
                            </button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Kirim Hasil Quiz ke Nilai Harian -->
<div class="modal fade no-print" id="modalKirimNilaiHarian" tabindex="-1" aria-labelledby="modalKirimNilaiHarianLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="POST">
                <input type="hidden" name="aksi" value="kirim_nilai_harian">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title fw-bold" id="modalKirimNilaiHarianLabel">
                        <i class="fas fa-paper-plane me-2"></i>Kirim Hasil Quiz ke Nilai Harian
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-info small py-2 mb-3">
                        <i class="fas fa-info-circle me-1"></i>
                        Sebanyak <strong><?= count($hasil_list) ?> siswa</strong> (sesuai filter kelas aktif) akan dikirim ke tabel <strong>Nilai Harian</strong> (<code>guru/input_nilai_harian.php</code>). Jika pada tanggal &amp; jenis yang sama sudah ada nilai, nilainya akan diperbarui otomatis.
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Mata Pelajaran</label>
                        <?php if (!empty($quiz['id_mapel'])): ?>
                            <input type="hidden" name="nh_id_mapel" value="<?= (int)$quiz['id_mapel'] ?>">
                            <input type="text" class="form-control form-control-sm bg-light" value="<?= htmlspecialchars($quiz['nama_mapel'] ?? '-', ENT_QUOTES, 'UTF-8') ?>" readonly>
                        <?php else: ?>
                            <select name="nh_id_mapel" class="form-select form-select-sm" required>
                                <option value="">-- Pilih Mata Pelajaran --</option>
                                <?php foreach ($fallback_mapel_opts as $mo): ?>
                                    <option value="<?= (int)$mo['id_mapel'] ?>"><?= htmlspecialchars($mo['nama_mapel'], ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label for="nh_jenis_nilai" class="form-label fw-semibold small">Masuk ke Kolom Nilai</label>
                            <select name="nh_jenis_nilai" id="nh_jenis_nilai" class="form-select form-select-sm" required>
                                <option value="Ulangan" selected>Ulangan / Nilai Harian</option>
                                <option value="Tugas">Tugas</option>
                                <option value="Praktik">Praktik</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="nh_tanggal" class="form-label fw-semibold small">Tanggal Nilai Harian</label>
                            <input type="date" name="nh_tanggal" id="nh_tanggal" class="form-control form-control-sm" value="<?= htmlspecialchars($default_nh_tanggal, ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>
                    </div>

                    <div class="mb-1">
                        <label for="nh_keterangan" class="form-label fw-semibold small">Keterangan</label>
                        <input type="text" name="nh_keterangan" id="nh_keterangan" class="form-control form-control-sm" maxlength="180" value="<?= htmlspecialchars('Quiz: ' . ($quiz['judul_quiz'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="Contoh: Quiz Bab 1">
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success btn-sm fw-semibold">
                        <i class="fas fa-check me-1"></i>Kirim <?= count($hasil_list) ?> Nilai Sekarang
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php evaluasi_render_layout_end(); ?>
