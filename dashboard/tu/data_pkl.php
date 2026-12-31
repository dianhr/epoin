<?php
date_default_timezone_set('Asia/Jakarta');
include '../../config/koneksi.php';
require_once __DIR__ . '/_init.php';

tu_require_auth();
tu_ensure_tables($conn);

$daftar_kelas = [];
$kelas_map = [];
if ($rK = @$conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas ASC")) {
    while ($rk = $rK->fetch_assoc()) {
        $daftar_kelas[] = $rk;
        $kelas_map[(int)$rk['id_kelas']] = $rk['nama_kelas'];
    }
}

$daftar_dudi = [];
if ($rD = @$conn->query("SELECT id_perusahaan, nama_perusahaan FROM perusahaan ORDER BY nama_perusahaan ASC")) {
    while ($rd = $rD->fetch_assoc()) {
        $daftar_dudi[] = $rd;
    }
}

$filter_kelas = isset($_GET['id_kelas']) ? (int)$_GET['id_kelas'] : 0;
$filter_dudi = isset($_GET['id_perusahaan']) ? (int)$_GET['id_perusahaan'] : 0;
$filter_status = isset($_GET['status_pkl']) && in_array($_GET['status_pkl'], ['semua', 'berlangsung', 'belum', 'selesai'], true)
    ? $_GET['status_pkl']
    : 'semua';

$today = date('Y-m-d');
$where = [];
if ($filter_kelas > 0) $where[] = "s.id_kelas = " . $filter_kelas;
if ($filter_dudi > 0) $where[] = "dp.id_perusahaan = " . $filter_dudi;
if ($filter_status === 'berlangsung') {
    $where[] = "dp.mulai <= '$today' AND dp.akhir >= '$today'";
} elseif ($filter_status === 'belum') {
    $where[] = "dp.mulai > '$today'";
} elseif ($filter_status === 'selesai') {
    $where[] = "dp.akhir < '$today'";
}
$where_sql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

$pkl_rows = [];
$stat_pkl = ['total' => 0, 'berlangsung' => 0, 'selesai' => 0, 'belum' => 0];
$dudi_unik = [];

$sql = "
    SELECT dp.id_pkl, dp.mulai, dp.akhir, dp.nilai_pkl, dp.pembimbing_industri,
           s.id_siswa, s.nis, s.nama_siswa,
           k.nama_kelas,
           p.id_perusahaan, p.nama_perusahaan, p.alamat AS alamat_dudi, p.pembimbing_industri AS pembimbing_dudi_default,
           g.nama_guru AS guru_pembimbing
    FROM data_pkl dp
    INNER JOIN tb_siswa s ON s.id_siswa = dp.id_siswa
    LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
    LEFT JOIN perusahaan p ON p.id_perusahaan = dp.id_perusahaan AND dp.id_perusahaan > 0
    LEFT JOIN guru g ON g.id_guru = dp.id_guru
    $where_sql
    ORDER BY dp.mulai DESC, k.nama_kelas ASC, s.nama_siswa ASC
";
if ($res = @$conn->query($sql)) {
    while ($r = $res->fetch_assoc()) {
        $st_lbl = 'Tidak Diketahui';
        $st_cls = 'bg-secondary-subtle text-secondary';
        if (!empty($r['mulai']) && !empty($r['akhir'])) {
            if ($today < $r['mulai']) {
                $st_lbl = 'Belum Mulai';
                $st_cls = 'bg-info-subtle text-info-emphasis';
                $stat_pkl['belum']++;
            } elseif ($today > $r['akhir']) {
                $st_lbl = 'Selesai';
                $st_cls = 'bg-success-subtle text-success';
                $stat_pkl['selesai']++;
            } else {
                $st_lbl = 'Berlangsung';
                $st_cls = 'bg-primary-subtle text-primary';
                $stat_pkl['berlangsung']++;
            }
        }
        $r['status_lbl'] = $st_lbl;
        $r['status_cls'] = $st_cls;
        $r['pembimbing_ind'] = !empty($r['pembimbing_industri']) ? $r['pembimbing_industri'] : ($r['pembimbing_dudi_default'] ?? '');
        if (!empty($r['id_perusahaan'])) $dudi_unik[(int)$r['id_perusahaan']] = true;
        $stat_pkl['total']++;
        $pkl_rows[] = $r;
    }
}

$nama_kelas_aktif = ($filter_kelas > 0 && isset($kelas_map[$filter_kelas])) ? $kelas_map[$filter_kelas] : 'Semua Kelas';

// Export Excel (.xlsx) Data PKL Siswa
if (isset($_GET['export']) && $_GET['export'] === 'excel') {
    require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Data PKL Siswa');

    $sheet->mergeCells('A1:L1');
    $sheet->setCellValue('A1', 'DATA PRAKTIK KERJA LAPANGAN (PKL) SISWA — SMKN 1 CIKAMPEK');
    $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13)->getColor()->setRGB('065F46');

    $sheet->mergeCells('A2:L2');
    $sheet->setCellValue('A2', 'Kelas: ' . $nama_kelas_aktif . ' | Status: ' . ucfirst($filter_status) . ' | Diekspor: ' . date('d/m/Y H:i') . ' WIB');
    $sheet->getStyle('A2')->getFont()->setSize(10)->getColor()->setRGB('475569');

    $headers = [
        'No', 'NIS', 'Nama Siswa', 'Kelas', 'Tempat PKL / DUDI', 'Alamat DUDI',
        'Tanggal Mulai', 'Tanggal Akhir', 'Status PKL', 'Guru Pembimbing', 'Pembimbing Industri', 'Nilai PKL'
    ];
    $col = 'A';
    foreach ($headers as $hd) {
        $sheet->setCellValue($col . '4', $hd);
        $col++;
    }
    $sheet->getStyle('A4:L4')->applyFromArray([
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
        'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '065F46']],
        'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER, 'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER],
        'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
    ]);
    $sheet->getRowDimension(4)->setRowHeight(24);

    $rowN = 5;
    $noE = 1;
    foreach ($pkl_rows as $r) {
        $sheet->setCellValue('A' . $rowN, $noE++);
        $sheet->setCellValueExplicit('B' . $rowN, (string)($r['nis'] ?: '-'), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValue('C' . $rowN, $r['nama_siswa']);
        $sheet->setCellValue('D' . $rowN, $r['nama_kelas'] ?: '-');
        $sheet->setCellValue('E' . $rowN, $r['nama_perusahaan'] ?: '-');
        $sheet->setCellValue('F' . $rowN, $r['alamat_dudi'] ?: '-');
        $sheet->setCellValue('G' . $rowN, !empty($r['mulai']) ? date('d/m/Y', strtotime($r['mulai'])) : '-');
        $sheet->setCellValue('H' . $rowN, !empty($r['akhir']) ? date('d/m/Y', strtotime($r['akhir'])) : '-');
        $sheet->setCellValue('I' . $rowN, $r['status_lbl']);
        $sheet->setCellValue('J' . $rowN, $r['guru_pembimbing'] ?: '-');
        $sheet->setCellValue('K' . $rowN, $r['pembimbing_ind'] ?: '-');
        $sheet->setCellValue('L' . $rowN, ($r['nilai_pkl'] !== null && $r['nilai_pkl'] !== '') ? $r['nilai_pkl'] : '-');
        $rowN++;
    }

    if ($rowN > 5) {
        $lastR = $rowN - 1;
        $sheet->getStyle('A5:L' . $lastR)->applyFromArray([
            'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
        ]);
        $sheet->getStyle('A5:B' . $lastR)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('D5:D' . $lastR)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('G5:I' . $lastR)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('L5:L' . $lastR)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
    }

    foreach (range('A', 'L') as $cL) {
        $sheet->getColumnDimension($cL)->setAutoSize(true);
    }

    $safeKls = preg_replace('/[^a-zA-Z0-9_-]+/', '_', $nama_kelas_aktif);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="Data-PKL-Siswa-' . $safeKls . '-' . date('Ymd') . '.xlsx"');
    header('Cache-Control: max-age=0');
    $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

$extraHead = <<<'HTML'
<style>
.tu-print-kop { display: none; }
@media print {
    @page { size: A4 landscape; margin: 10mm; }
    .tu-sidebar, .tu-topbar, .tu-hero, .no-print { display: none !important; }
    .tu-shell, .tu-main, .tu-content { display: block !important; margin: 0 !important; padding: 0 !important; width: 100% !important; }
    .tu-card { border: 0 !important; box-shadow: none !important; }
    .tu-print-kop {
        display: block !important;
        text-align: center;
        border-bottom: 3px solid #000;
        padding-bottom: 8px;
        margin-bottom: 12px;
    }
    .tu-print-kop h4 { margin: 0; font-size: 15pt; font-weight: bold; }
    .tu-print-kop p { margin: 2px 0 0; font-size: 10pt; }
    #tabelPklTu tr { display: table-row !important; }
    #tabelPklTu th, #tabelPklTu td { border: 1px solid #334155 !important; padding: 4px 6px !important; font-size: 9.5pt !important; }
}
</style>
HTML;

tu_render_layout_start('Data PKL Siswa', 'data_pkl', $extraHead);
?>

<div class="tu-hero d-flex flex-wrap justify-content-between align-items-center gap-3 no-print">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-briefcase-fill me-2"></i>Data PKL Siswa</h4>
        <p class="mb-0 small opacity-75">Informasi penempatan perusahaan/DUDI, periode pelaksanaan, pembimbing, dan status PKL siswa.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="?<?= tu_h(http_build_query(['id_kelas' => $filter_kelas, 'id_perusahaan' => $filter_dudi, 'status_pkl' => $filter_status, 'export' => 'excel'])) ?>" class="btn btn-warning text-dark fw-bold rounded-3 px-3">
            <i class="bi bi-file-earmark-excel-fill me-1"></i> Export Excel
        </a>
        <button type="button" class="btn btn-light text-success fw-bold rounded-3 px-3" onclick="window.print()">
            <i class="bi bi-printer-fill me-1"></i> Cetak Data PKL
        </button>
    </div>
</div>

<!-- Kop Khusus Cetak -->
<div class="tu-print-kop">
    <h4>SMK NEGERI 1 CIKAMPEK</h4>
    <p><strong>DATA PRAKTIK KERJA LAPANGAN (PKL) SISWA</strong></p>
    <p>Kelas: <?= tu_h($nama_kelas_aktif) ?> &bull; Status: <?= tu_h(ucfirst($filter_status)) ?> &bull; Dicetak: <?= date('d/m/Y H:i') ?> WIB</p>
</div>

<!-- Filter PKL -->
<div class="tu-card p-3 mb-4 no-print">
    <form method="GET" class="row g-2 align-items-end">
        <div class="col-md-3">
            <label class="form-label small fw-bold mb-1">Kelas</label>
            <select name="id_kelas" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="0" <?= $filter_kelas === 0 ? 'selected' : '' ?>>Semua Kelas</option>
                <?php foreach ($daftar_kelas as $kl): ?>
                    <option value="<?= (int)$kl['id_kelas'] ?>" <?= $filter_kelas === (int)$kl['id_kelas'] ? 'selected' : '' ?>>
                        <?= tu_h($kl['nama_kelas']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label small fw-bold mb-1">Perusahaan / DUDI</label>
            <select name="id_perusahaan" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="0" <?= $filter_dudi === 0 ? 'selected' : '' ?>>Semua Perusahaan (<?= count($daftar_dudi) ?>)</option>
                <?php foreach ($daftar_dudi as $dd): ?>
                    <option value="<?= (int)$dd['id_perusahaan'] ?>" <?= $filter_dudi === (int)$dd['id_perusahaan'] ? 'selected' : '' ?>>
                        <?= tu_h($dd['nama_perusahaan']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label small fw-bold mb-1">Status PKL</label>
            <select name="status_pkl" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="semua" <?= $filter_status === 'semua' ? 'selected' : '' ?>>Semua Status</option>
                <option value="berlangsung" <?= $filter_status === 'berlangsung' ? 'selected' : '' ?>>Sedang Berlangsung</option>
                <option value="belum" <?= $filter_status === 'belum' ? 'selected' : '' ?>>Belum Mulai</option>
                <option value="selesai" <?= $filter_status === 'selesai' ? 'selected' : '' ?>>Selesai</option>
            </select>
        </div>
        <div class="col-md-2">
            <a href="data_pkl.php" class="btn btn-outline-secondary btn-sm w-100">Reset Filter</a>
        </div>
    </form>
</div>

<!-- 4 KPI PKL -->
<div class="row g-3 mb-4 no-print">
    <div class="col-6 col-xl-3">
        <div class="tu-stat-card" style="border-top:3px solid #2563eb;">
            <div>
                <div class="small text-muted fw-semibold">Total Peserta PKL</div>
                <div class="fs-3 fw-bold text-dark"><?= number_format($stat_pkl['total']) ?></div>
                <div class="small text-muted"><?= tu_h($nama_kelas_aktif) ?></div>
            </div>
            <div class="tu-stat-icon" style="background:#eff6ff; color:#2563eb;"><i class="bi bi-people-fill"></i></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="tu-stat-card" style="border-top:3px solid #059669;">
            <div>
                <div class="small text-muted fw-semibold">Sedang Berlangsung</div>
                <div class="fs-3 fw-bold text-success"><?= number_format($stat_pkl['berlangsung']) ?></div>
                <div class="small text-muted">Aktif di DUDI hari ini</div>
            </div>
            <div class="tu-stat-icon" style="background:#ecfdf5; color:#059669;"><i class="bi bi-building-check"></i></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="tu-stat-card" style="border-top:3px solid #0d9488;">
            <div>
                <div class="small text-muted fw-semibold">Selesai PKL</div>
                <div class="fs-3 fw-bold" style="color:#0f766e;"><?= number_format($stat_pkl['selesai']) ?></div>
                <div class="small text-muted">Telah menyelesaikan periode</div>
            </div>
            <div class="tu-stat-icon" style="background:#f0fdfa; color:#0d9488;"><i class="bi bi-patch-check-fill"></i></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="tu-stat-card" style="border-top:3px solid #d97706;">
            <div>
                <div class="small text-muted fw-semibold">Mitra DUDI Terlibat</div>
                <div class="fs-3 fw-bold text-warning"><?= number_format(count($dudi_unik)) ?></div>
                <div class="small text-muted">Perusahaan / instansi</div>
            </div>
            <div class="tu-stat-icon" style="background:#fffbeb; color:#d97706;"><i class="bi bi-buildings-fill"></i></div>
        </div>
    </div>
</div>

<!-- Tabel Data PKL -->
<div class="tu-card">
    <div class="tu-card-header flex-wrap gap-2 no-print">
        <div>
            <h6 class="mb-0 fw-bold"><i class="bi bi-table text-primary me-2"></i>Daftar Penempatan &amp; Periode PKL Siswa</h6>
            <small class="text-muted">Menampilkan <?= count($pkl_rows) ?> data PKL siswa.</small>
        </div>
        <input type="search" id="cariPklTu" class="form-control form-control-sm" style="max-width:260px;" placeholder="Cari siswa / DUDI / pembimbing..." oninput="filterPklTu(true)">
    </div>
    <div class="table-responsive">
        <table class="table tu-table table-hover align-middle mb-0" id="tabelPklTu">
            <thead>
                <tr>
                    <th class="text-center" style="width:46px;">No</th>
                    <th>Siswa &amp; Kelas</th>
                    <th>Tempat PKL / DUDI</th>
                    <th>Periode PKL</th>
                    <th class="text-center">Status</th>
                    <th>Pembimbing</th>
                    <th class="text-center">Nilai</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($pkl_rows)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">Belum ada data PKL siswa untuk filter ini.</td></tr>
                <?php else: $no = 1; foreach ($pkl_rows as $r): ?>
                    <tr>
                        <td class="text-center small text-muted"><?= $no++ ?></td>
                        <td>
                            <div class="fw-semibold text-dark"><?= tu_h($r['nama_siswa']) ?></div>
                            <div class="small text-muted">
                                NIS <?= tu_h($r['nis'] ?: '-') ?>
                                <span class="badge bg-light text-dark border ms-1"><?= tu_h($r['nama_kelas'] ?: '-') ?></span>
                            </div>
                        </td>
                        <td>
                            <div class="fw-semibold text-dark"><?= tu_h($r['nama_perusahaan'] ?: '-') ?></div>
                            <?php if (!empty($r['alamat_dudi'])): ?>
                                <div class="small text-muted" style="font-size:0.76rem;"><?= tu_h($r['alamat_dudi']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="small text-nowrap">
                            <div><strong><?= !empty($r['mulai']) ? date('d M Y', strtotime($r['mulai'])) : '-' ?></strong></div>
                            <div class="text-muted">s.d. <?= !empty($r['akhir']) ? date('d M Y', strtotime($r['akhir'])) : '-' ?></div>
                        </td>
                        <td class="text-center text-nowrap">
                            <span class="badge <?= $r['status_cls'] ?> rounded-pill px-3"><?= tu_h($r['status_lbl']) ?></span>
                        </td>
                        <td class="small">
                            <div><strong>Sekolah:</strong> <?= tu_h($r['guru_pembimbing'] ?: '-') ?></div>
                            <?php if (!empty($r['pembimbing_ind'])): ?>
                                <div class="text-muted"><strong>Industri:</strong> <?= tu_h($r['pembimbing_ind']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="text-center fw-bold text-success">
                            <?= ($r['nilai_pkl'] !== null && $r['nilai_pkl'] !== '') ? tu_h($r['nilai_pkl']) : '-' ?>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <?php if (!empty($pkl_rows)): ?>
    <div id="pklTuPagingBar" class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 py-2 border-top bg-light no-print">
        <div class="d-flex align-items-center gap-2 small text-muted">
            <span id="pklTuPageInfo">Menampilkan 0 data</span>
            <select id="pklTuPerPage" class="form-select form-select-sm" style="width:auto;" onchange="pklTuState.perPage=parseInt(this.value,10)||20; filterPklTu(true);">
                <option value="20" selected>20 / hal</option>
                <option value="50">50 / hal</option>
                <option value="100">100 / hal</option>
                <option value="9999">Semua</option>
            </select>
        </div>
        <nav aria-label="Pagination Data PKL TU">
            <ul class="pagination pagination-sm mb-0" id="pklTuPagingList"></ul>
        </nav>
    </div>
    <?php endif; ?>
</div>

<script>
const pklTuState = { page: 1, perPage: 20 };
function filterPklTu(resetPage = true) {
    if (resetPage) pklTuState.page = 1;
    const tbl = document.getElementById('tabelPklTu');
    if (!tbl) return;
    const q = (document.getElementById('cariPklTu')?.value || '').trim().toLowerCase();
    const rows = Array.from(tbl.querySelectorAll('tbody tr'));
    const matched = [];
    rows.forEach(tr => {
        if (tr.children.length < 2) return;
        const ok = !q || tr.textContent.toLowerCase().includes(q);
        if (ok) matched.push(tr);
        tr.classList.add('d-none');
    });
    const total = matched.length;
    const totalPages = Math.max(1, Math.ceil(total / pklTuState.perPage));
    if (pklTuState.page > totalPages) pklTuState.page = totalPages;
    const start = (pklTuState.page - 1) * pklTuState.perPage;
    matched.slice(start, start + pklTuState.perPage).forEach(tr => tr.classList.remove('d-none'));

    const info = document.getElementById('pklTuPageInfo');
    const list = document.getElementById('pklTuPagingList');
    if (!info || !list) return;
    if (total === 0) { info.textContent = 'Tidak ada data cocok'; list.innerHTML = ''; return; }
    info.textContent = `Menampilkan ${start + 1}–${Math.min(total, start + pklTuState.perPage)} dari ${total} data PKL`;
    list.innerHTML = '';
    const mk = (lbl, pg, dis, act) => {
        const li = document.createElement('li');
        li.className = 'page-item' + (dis ? ' disabled' : '') + (act ? ' active' : '');
        const b = document.createElement('button');
        b.type = 'button'; b.className = 'page-link'; b.innerHTML = lbl;
        if (!dis && !act && pg !== null) b.onclick = () => { pklTuState.page = pg; filterPklTu(false); };
        li.appendChild(b); return li;
    };
    list.appendChild(mk('&laquo;', pklTuState.page - 1, pklTuState.page <= 1, false));
    const pages = [];
    for (let p = 1; p <= totalPages; p++) {
        if (p === 1 || p === totalPages || (p >= pklTuState.page - 1 && p <= pklTuState.page + 1)) pages.push(p);
        else if (pages[pages.length - 1] !== '...') pages.push('...');
    }
    pages.forEach(p => list.appendChild(p === '...' ? mk('&hellip;', null, true, false) : mk(String(p), p, false, p === pklTuState.page)));
    list.appendChild(mk('&raquo;', pklTuState.page + 1, pklTuState.page >= totalPages, false));
}
document.addEventListener('DOMContentLoaded', () => filterPklTu(true));
</script>

<?php tu_render_layout_end(); ?>
