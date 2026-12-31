<?php
date_default_timezone_set('Asia/Jakarta');
session_start();
include '../../config/koneksi.php';
require_once __DIR__ . '/_init.php';

if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['guru', 'walas'], true) || empty($_SESSION['id_guru'])) {
    header('Location: ../../login.php');
    exit;
}

lms_ensure_tables($conn);

$id_guru      = (int)$_SESSION['id_guru'];
$id_materi    = (int)($_GET['id'] ?? 0);
$filter_kelas = (int)($_GET['id_kelas'] ?? 0);
$filter_status = trim((string)($_GET['status'] ?? ''));

$stM = $conn->prepare("
    SELECT lm.*, m.nama_mapel
    FROM lms_materi lm
    LEFT JOIN mapel m ON m.id_mapel = lm.id_mapel
    WHERE lm.id_materi = ? AND lm.id_guru = ?
    LIMIT 1
");
$stM->bind_param('ii', $id_materi, $id_guru);
$stM->execute();
$materi = $stM->get_result()->fetch_assoc();
$stM->close();

if (!$materi) {
    header('Location: index.php');
    exit;
}

// Ambil kelas target materi
$kelas_target = [];
$kelas_target_ids = [];
$stKt = $conn->prepare("
    SELECT k.id_kelas, k.nama_kelas
    FROM lms_materi_kelas mk
    INNER JOIN tb_kelas k ON k.id_kelas = mk.id_kelas
    WHERE mk.id_materi = ?
    ORDER BY k.nama_kelas ASC
");
$stKt->bind_param('i', $id_materi);
$stKt->execute();
$rKt = $stKt->get_result();
while ($rk = $rKt->fetch_assoc()) {
    $kelas_target[] = $rk;
    $kelas_target_ids[] = (int)$rk['id_kelas'];
}
$stKt->close();

// Total pertanyaan interaktif pada materi ini (jika YouTube)
$total_pertanyaan = 0;
$rTp = @$conn->query("SELECT COUNT(*) AS c FROM lms_video_pertanyaan WHERE id_materi = $id_materi");
if ($rTp && ($rowTp = $rTp->fetch_assoc())) {
    $total_pertanyaan = (int)$rowTp['c'];
}

// Ambil seluruh siswa dari kelas target + data progres akses + skor pertanyaan interaktif
$rows = [];
if (!empty($kelas_target_ids)) {
    $targetIdsUse = ($filter_kelas > 0 && in_array($filter_kelas, $kelas_target_ids, true))
        ? [$filter_kelas]
        : $kelas_target_ids;
    $inKelas = implode(',', array_map('intval', $targetIdsUse));

    $sql = "
        SELECT
            s.id_siswa,
            s.nis,
            s.nama_siswa,
            k.id_kelas,
            k.nama_kelas,
            a.jumlah_buka,
            a.durasi_detik,
            a.persen_progres,
            a.status_tuntas,
            a.tuntas_at,
            a.terakhir_buka,
            (SELECT COUNT(*) FROM lms_video_jawaban vj WHERE vj.id_materi = $id_materi AND vj.id_siswa = s.id_siswa) AS jml_dijawab,
            (SELECT COALESCE(SUM(vj.is_benar), 0) FROM lms_video_jawaban vj WHERE vj.id_materi = $id_materi AND vj.id_siswa = s.id_siswa) AS jml_benar
        FROM tb_siswa s
        INNER JOIN tb_kelas k ON k.id_kelas = s.id_kelas
        LEFT JOIN lms_materi_akses a ON a.id_materi = $id_materi AND a.id_siswa = s.id_siswa
        WHERE s.id_kelas IN ($inKelas)
        ORDER BY k.nama_kelas ASC, s.nama_siswa ASC
    ";
    $res = @$conn->query($sql);
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $stTuntas = 'belum';
            if (!empty($r['terakhir_buka'])) {
                $stTuntas = ($r['status_tuntas'] === 'tuntas') ? 'tuntas' : 'proses';
            }
            $r['_status'] = $stTuntas;
            $rows[] = $r;
        }
    }
}

$stat_total  = count($rows);
$stat_tuntas = 0;
$stat_proses = 0;
$stat_belum  = 0;
foreach ($rows as $rw) {
    if ($rw['_status'] === 'tuntas') $stat_tuntas++;
    elseif ($rw['_status'] === 'proses') $stat_proses++;
    else $stat_belum++;
}
$persen_tuntas_kelas = $stat_total > 0 ? round(($stat_tuntas / $stat_total) * 100, 1) : 0;

// Terapkan filter status jika dipilih
$filtered_rows = $rows;
if (in_array($filter_status, ['tuntas', 'proses', 'belum'], true)) {
    $filtered_rows = array_values(array_filter($rows, function ($r) use ($filter_status) {
        return $r['_status'] === $filter_status;
    }));
}

// Export Excel (.xlsx)
if (isset($_GET['export']) && $_GET['export'] === 'excel') {
    require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Progres LMS');

    $sheet->mergeCells('A1:I1');
    $sheet->setCellValue('A1', 'LAPORAN MONITORING PROGRES MATERI LMS — SMKN 1 CIKAMPEK');
    $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13)->getColor()->setRGB('065F46');

    $sheet->mergeCells('A2:I2');
    $sheet->setCellValue('A2', 'Materi: ' . $materi['judul'] . ' | Mapel: ' . ($materi['nama_mapel'] ?? '-') . ' | Tipe: ' . strtoupper((string)$materi['tipe_materi']));
    $sheet->getStyle('A2')->getFont()->setSize(10);

    $sheet->mergeCells('A3:I3');
    $sheet->setCellValue('A3', "Tuntas: $stat_tuntas / $stat_total ($persen_tuntas_kelas%) | Proses: $stat_proses | Belum Membuka: $stat_belum | Diekspor: " . date('d/m/Y H:i') . ' WIB');
    $sheet->getStyle('A3')->getFont()->setSize(9)->getColor()->setRGB('475569');

    $headers = ['No', 'NIS', 'Nama Siswa', 'Kelas', 'Status', 'Progres (%)', 'Durasi Aktif', 'Skor Pertanyaan', 'Terakhir Dibuka'];
    $col = 'A';
    foreach ($headers as $hd) {
        $sheet->setCellValue($col . '5', $hd);
        $col++;
    }
    $sheet->getStyle('A5:I5')->applyFromArray([
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
        'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '065F46']],
        'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
    ]);

    $rowNum = 6;
    $noE = 1;
    foreach ($filtered_rows as $r) {
        $stLabel = $r['_status'] === 'tuntas' ? 'Tuntas' : ($r['_status'] === 'proses' ? 'Sedang Proses' : 'Belum Membuka');
        $durStr  = lms_format_seconds_mmss((int)($r['durasi_detik'] ?? 0));
        $skorStr = $total_pertanyaan > 0 ? ((int)$r['jml_benar'] . ' / ' . $total_pertanyaan) : '-';
        $tglStr  = !empty($r['terakhir_buka']) ? date('d/m/Y H:i', strtotime($r['terakhir_buka'])) : '-';

        $sheet->setCellValue('A' . $rowNum, $noE++);
        $sheet->setCellValueExplicit('B' . $rowNum, (string)($r['nis'] ?? '-'), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValue('C' . $rowNum, (string)$r['nama_siswa']);
        $sheet->setCellValue('D' . $rowNum, (string)$r['nama_kelas']);
        $sheet->setCellValue('E' . $rowNum, $stLabel);
        $sheet->setCellValue('F' . $rowNum, (int)($r['persen_progres'] ?? 0));
        $sheet->setCellValue('G' . $rowNum, $durStr);
        $sheet->setCellValue('H' . $rowNum, $skorStr);
        $sheet->setCellValue('I' . $rowNum, $tglStr);
        $rowNum++;
    }

    foreach (range('A', 'I') as $colL) {
        $sheet->getColumnDimension($colL)->setAutoSize(true);
    }

    $safeTitle = preg_replace('/[^a-zA-Z0-9_-]+/', '_', (string)$materi['judul']);
    $filename = 'Monitoring_LMS_' . trim($safeTitle, '_') . '_' . date('Ymd_Hi') . '.xlsx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: max-age=0');
    $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

lms_render_layout_start($conn, 'Monitoring Progres LMS — ' . $materi['judul']);
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
    <div>
        <h4 class="fw-bold mb-0">
            <i class="fas fa-chart-line text-success me-2"></i>Monitoring Progres Siswa
        </h4>
        <div class="small text-muted">
            Materi: <strong><?= htmlspecialchars($materi['judul'], ENT_QUOTES, 'UTF-8') ?></strong>
            &bull; Mapel: <?= htmlspecialchars($materi['nama_mapel'] ?? '-', ENT_QUOTES, 'UTF-8') ?>
            &bull; Tipe: <span class="text-uppercase fw-semibold"><?= htmlspecialchars((string)$materi['tipe_materi'], ENT_QUOTES, 'UTF-8') ?></span>
            <?php if (!empty($materi['cegah_skip']) && $materi['tipe_materi'] === 'youtube'): ?>
                &bull; <span class="text-danger fw-semibold">Anti-Skip Aktif</span>
            <?php endif; ?>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="index.php" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
            <i class="fas fa-arrow-left me-1"></i>Kembali ke LMS
        </a>
        <a href="?id=<?= $id_materi ?>&id_kelas=<?= $filter_kelas ?>&status=<?= urlencode($filter_status) ?>&export=excel" class="btn btn-success btn-sm rounded-pill px-3">
            <i class="fas fa-file-excel me-1"></i>Export Excel
        </a>
        <button type="button" onclick="window.print()" class="btn btn-primary btn-sm rounded-pill px-3">
            <i class="fas fa-print me-1"></i>Cetak
        </button>
    </div>
</div>

<!-- 4 KPI Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="lms-stat">
            <div class="small text-muted fw-semibold">Total Siswa Target</div>
            <div class="fs-3 fw-bold text-dark"><?= $stat_total ?></div>
            <div class="small text-muted"><?= count($kelas_target) ?> kelas dibagikan</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="lms-stat">
            <div class="small text-muted fw-semibold">Sudah Tuntas</div>
            <div class="fs-3 fw-bold text-success"><?= $stat_tuntas ?> <small class="fs-6 fw-semibold">(<?= $persen_tuntas_kelas ?>%)</small></div>
            <div class="small text-muted">Memenuhi syarat baca/tonton</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="lms-stat">
            <div class="small text-muted fw-semibold">Sedang Proses</div>
            <div class="fs-3 fw-bold text-warning"><?= $stat_proses ?></div>
            <div class="small text-muted">Sudah membuka, belum tuntas</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="lms-stat">
            <div class="small text-muted fw-semibold">Belum Membuka</div>
            <div class="fs-3 fw-bold text-danger"><?= $stat_belum ?></div>
            <div class="small text-muted">Belum mengakses materi</div>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm rounded-4 overflow-hidden">
    <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h6 class="fw-bold mb-0"><i class="fas fa-users text-success me-2"></i>Daftar Progres Siswa (<?= count($filtered_rows) ?>)</h6>
        <form method="GET" class="d-flex flex-wrap align-items-center gap-2 no-print">
            <input type="hidden" name="id" value="<?= $id_materi ?>">
            <select name="id_kelas" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                <option value="0">Semua Kelas Target (<?= count($kelas_target) ?>)</option>
                <?php foreach ($kelas_target as $kt): ?>
                    <option value="<?= (int)$kt['id_kelas'] ?>" <?= $filter_kelas === (int)$kt['id_kelas'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($kt['nama_kelas'], ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="status" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                <option value="">Semua Status</option>
                <option value="tuntas" <?= $filter_status === 'tuntas' ? 'selected' : '' ?>>Tuntas (<?= $stat_tuntas ?>)</option>
                <option value="proses" <?= $filter_status === 'proses' ? 'selected' : '' ?>>Sedang Proses (<?= $stat_proses ?>)</option>
                <option value="belum" <?= $filter_status === 'belum' ? 'selected' : '' ?>>Belum Membuka (<?= $stat_belum ?>)</option>
            </select>
            <input type="search" id="cariSiswaMon" class="form-control form-control-sm" style="width:200px;" placeholder="Cari nama / NIS...">
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" id="tabelMonLms">
            <thead class="table-light small text-uppercase">
                <tr>
                    <th style="width:50px;" class="text-center">No</th>
                    <th>Nama Siswa</th>
                    <th>Kelas</th>
                    <th class="text-center">Status</th>
                    <th style="width:160px;">Progres</th>
                    <th class="text-center">Durasi Aktif</th>
                    <?php if ($total_pertanyaan > 0): ?>
                        <th class="text-center">Pertanyaan Interaktif</th>
                    <?php endif; ?>
                    <th>Terakhir Dibuka</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($filtered_rows)): ?>
                    <tr>
                        <td colspan="<?= $total_pertanyaan > 0 ? 8 : 7 ?>" class="text-center text-muted py-4">
                            Tidak ada data siswa untuk filter yang dipilih.
                        </td>
                    </tr>
                <?php else: $no = 1; foreach ($filtered_rows as $r):
                    $st = $r['_status'];
                    $pct = (int)($r['persen_progres'] ?? 0);
                    $barCls = $st === 'tuntas' ? 'bg-success' : ($st === 'proses' ? 'bg-warning' : 'bg-secondary');
                ?>
                <tr>
                    <td class="text-center small"><?= $no++ ?></td>
                    <td class="small">
                        <strong><?= htmlspecialchars($r['nama_siswa'], ENT_QUOTES, 'UTF-8') ?></strong>
                        <div class="text-muted" style="font-size:0.75rem;">NIS: <?= htmlspecialchars($r['nis'] ?? '-', ENT_QUOTES, 'UTF-8') ?></div>
                    </td>
                    <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($r['nama_kelas'], ENT_QUOTES, 'UTF-8') ?></span></td>
                    <td class="text-center">
                        <?php if ($st === 'tuntas'): ?>
                            <span class="badge bg-success rounded-pill px-3"><i class="fas fa-check-circle me-1"></i>Tuntas</span>
                        <?php elseif ($st === 'proses'): ?>
                            <span class="badge bg-warning text-dark rounded-pill px-3"><i class="fas fa-hourglass-half me-1"></i>Proses</span>
                        <?php else: ?>
                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-3">Belum</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="d-flex justify-content-between small mb-1">
                            <span class="fw-semibold"><?= $pct ?>%</span>
                            <span class="text-muted" style="font-size:0.73rem;"><?= (int)($r['jumlah_buka'] ?? 0) ?>x buka</span>
                        </div>
                        <div class="progress rounded-pill" style="height:6px;">
                            <div class="progress-bar <?= $barCls ?>" style="width:<?= min(100, $pct) ?>%;"></div>
                        </div>
                    </td>
                    <td class="text-center small fw-semibold text-nowrap">
                        <?= $st !== 'belum' ? lms_format_seconds_mmss((int)($r['durasi_detik'] ?? 0)) : '-' ?>
                    </td>
                    <?php if ($total_pertanyaan > 0): ?>
                    <td class="text-center small text-nowrap">
                        <?php if ((int)$r['jml_dijawab'] > 0): ?>
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                                Benar <?= (int)$r['jml_benar'] ?> / <?= $total_pertanyaan ?>
                            </span>
                        <?php else: ?>
                            <span class="text-muted">-</span>
                        <?php endif; ?>
                    </td>
                    <?php endif; ?>
                    <td class="small text-muted text-nowrap">
                        <?= !empty($r['terakhir_buka']) ? date('d/m/Y H:i', strtotime($r['terakhir_buka'])) : '<em class="text-muted">Belum pernah</em>' ?>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
(function () {
    const inp = document.getElementById('cariSiswaMon');
    if (!inp) return;
    inp.addEventListener('input', function () {
        const q = this.value.trim().toLowerCase();
        document.querySelectorAll('#tabelMonLms tbody tr').forEach(tr => {
            tr.classList.toggle('d-none', q !== '' && !tr.textContent.toLowerCase().includes(q));
        });
    });
})();
</script>

<?php lms_render_layout_end(); ?>
