<?php
date_default_timezone_set('Asia/Jakarta');
include '../../config/koneksi.php';
require_once __DIR__ . '/_init.php';

tu_require_auth();
tu_ensure_tables($conn);

// Daftar kelas
$daftar_kelas = [];
$kelas_map = [];
if ($rK = @$conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas ASC")) {
    while ($rk = $rK->fetch_assoc()) {
        $daftar_kelas[] = $rk;
        $kelas_map[(int)$rk['id_kelas']] = $rk['nama_kelas'];
    }
}

// Filter Kelas & Periode Tanggal
$filter_kelas = isset($_GET['id_kelas']) ? (int)$_GET['id_kelas'] : 0;
$preset = isset($_GET['preset']) ? trim((string)$_GET['preset']) : '';

$default_mulai = date('Y-m-01');
$default_akhir = date('Y-m-t');
if ($preset === 'hari_ini') {
    $tgl_mulai = date('Y-m-d');
    $tgl_akhir = date('Y-m-d');
} elseif ($preset === 'bulan_ini') {
    $tgl_mulai = $default_mulai;
    $tgl_akhir = $default_akhir;
} elseif ($preset === 'semester_ini') {
    $bln = (int)date('n');
    $thn = (int)date('Y');
    if ($bln >= 7) {
        $tgl_mulai = "$thn-07-01";
        $tgl_akhir = "$thn-12-31";
    } else {
        $tgl_mulai = "$thn-01-01";
        $tgl_akhir = "$thn-06-30";
    }
} elseif ($preset === 'semua') {
    $tgl_mulai = '';
    $tgl_akhir = '';
} else {
    $tgl_mulai = isset($_GET['tgl_mulai']) ? trim((string)$_GET['tgl_mulai']) : $default_mulai;
    $tgl_akhir = isset($_GET['tgl_akhir']) ? trim((string)$_GET['tgl_akhir']) : $default_akhir;
}

if ($tgl_mulai !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_mulai)) $tgl_mulai = $default_mulai;
if ($tgl_akhir !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_akhir)) $tgl_akhir = $default_akhir;
if ($tgl_mulai !== '' && $tgl_akhir !== '' && $tgl_mulai > $tgl_akhir) {
    $tmp = $tgl_mulai;
    $tgl_mulai = $tgl_akhir;
    $tgl_akhir = $tmp;
}

$periode_label = 'Semua Waktu';
if ($tgl_mulai !== '' && $tgl_akhir !== '') {
    $periode_label = ($tgl_mulai === $tgl_akhir)
        ? tu_tgl_indo($tgl_mulai)
        : (tu_tgl_indo($tgl_mulai) . ' s.d. ' . tu_tgl_indo($tgl_akhir));
} elseif ($tgl_mulai !== '') {
    $periode_label = 'Mulai ' . tu_tgl_indo($tgl_mulai);
} elseif ($tgl_akhir !== '') {
    $periode_label = 'Sampai ' . tu_tgl_indo($tgl_akhir);
}

$nama_kelas_aktif = ($filter_kelas > 0 && isset($kelas_map[$filter_kelas])) ? $kelas_map[$filter_kelas] : 'Semua Kelas';

// Kondisi periode pada absensi
$absen_where = [];
if ($tgl_mulai !== '') {
    $absen_where[] = "a.tanggal >= '" . $conn->real_escape_string($tgl_mulai) . "'";
}
if ($tgl_akhir !== '') {
    $absen_where[] = "a.tanggal <= '" . $conn->real_escape_string($tgl_akhir) . "'";
}
$absen_where_sql = !empty($absen_where) ? ('WHERE ' . implode(' AND ', $absen_where)) : '';

$siswa_where_sql = $filter_kelas > 0 ? ("WHERE s.id_kelas = " . $filter_kelas) : '';

$rows = [];
$summary = ['siswa' => 0, 'hadir' => 0, 'izin' => 0, 'sakit' => 0, 'alfa' => 0, 'berpoin' => 0, 'total_poin' => 0];
$sql = "
    SELECT s.id_siswa, s.nis, s.nama_siswa, k.nama_kelas,
           COALESCE(ab.hadir, 0) AS hadir,
           COALESCE(ab.izin, 0) AS izin,
           COALESCE(ab.sakit, 0) AS sakit,
           COALESCE(ab.alfa, 0) AS alfa,
           COALESCE(pn.total_poin, 0) AS total_poin,
           COALESCE(pn.jml_pelanggaran, 0) AS jml_pelanggaran
    FROM tb_siswa s
    LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
    LEFT JOIN (
        SELECT a.id_siswa,
               SUM(CASE WHEN LOWER(a.status) = 'hadir' THEN 1 ELSE 0 END) AS hadir,
               SUM(CASE WHEN LOWER(a.status) = 'izin' THEN 1 ELSE 0 END) AS izin,
               SUM(CASE WHEN LOWER(a.status) = 'sakit' THEN 1 ELSE 0 END) AS sakit,
               SUM(CASE WHEN LOWER(a.status) IN ('alfa','alpa') THEN 1 ELSE 0 END) AS alfa
        FROM absensi a
        $absen_where_sql
        GROUP BY a.id_siswa
    ) ab ON ab.id_siswa = s.id_siswa
    LEFT JOIN (
        SELECT id_siswa, COALESCE(SUM(poin), 0) AS total_poin, COUNT(*) AS jml_pelanggaran
        FROM poin
        GROUP BY id_siswa
    ) pn ON pn.id_siswa = s.id_siswa
    $siswa_where_sql
    ORDER BY k.nama_kelas ASC, s.nama_siswa ASC
";
if ($res = @$conn->query($sql)) {
    while ($r = $res->fetch_assoc()) {
        $rows[] = $r;
        $summary['siswa']++;
        $summary['hadir'] += (int)$r['hadir'];
        $summary['izin'] += (int)$r['izin'];
        $summary['sakit'] += (int)$r['sakit'];
        $summary['alfa'] += (int)$r['alfa'];
        $pv = (int)$r['total_poin'];
        if ($pv > 0) $summary['berpoin']++;
        $summary['total_poin'] += $pv;
    }
}

// Export Excel (.xlsx)
if (isset($_GET['export']) && $_GET['export'] === 'excel') {
    require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Rekap Absensi & Poin');

    $sheet->mergeCells('A1:K1');
    $sheet->setCellValue('A1', 'REKAP KEHADIRAN & POIN SISWA — SMKN 1 CIKAMPEK');
    $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13)->getColor()->setRGB('065F46');

    $sheet->mergeCells('A2:K2');
    $sheet->setCellValue('A2', 'Kelas: ' . $nama_kelas_aktif . ' | Periode: ' . $periode_label . ' | Diekspor: ' . date('d/m/Y H:i') . ' WIB');
    $sheet->getStyle('A2')->getFont()->setSize(10)->getColor()->setRGB('475569');

    $headers = ['No', 'NIS', 'Nama Siswa', 'Kelas', 'Hadir', 'Izin', 'Sakit', 'Alfa', '% Hadir', 'Total Poin', 'Jml Catatan'];
    $col = 'A';
    foreach ($headers as $hd) {
        $sheet->setCellValue($col . '4', $hd);
        $col++;
    }
    $sheet->getStyle('A4:K4')->applyFromArray([
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
        'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '065F46']],
        'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER, 'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER],
        'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
    ]);
    $sheet->getRowDimension(4)->setRowHeight(24);

    $rowN = 5;
    $noE = 1;
    foreach ($rows as $r) {
        $h = (int)$r['hadir'];
        $i = (int)$r['izin'];
        $s_a = (int)$r['sakit'];
        $a = (int)$r['alfa'];
        $tot = $h + $i + $s_a + $a;
        $pct = $tot > 0 ? round(($h / $tot) * 100, 1) . '%' : '-';

        $sheet->setCellValue('A' . $rowN, $noE++);
        $sheet->setCellValueExplicit('B' . $rowN, (string)($r['nis'] ?: '-'), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValue('C' . $rowN, $r['nama_siswa']);
        $sheet->setCellValue('D' . $rowN, $r['nama_kelas'] ?: '-');
        $sheet->setCellValue('E' . $rowN, $h);
        $sheet->setCellValue('F' . $rowN, $i);
        $sheet->setCellValue('G' . $rowN, $s_a);
        $sheet->setCellValue('H' . $rowN, $a);
        $sheet->setCellValue('I' . $rowN, $pct);
        $sheet->setCellValue('J' . $rowN, (int)$r['total_poin']);
        $sheet->setCellValue('K' . $rowN, (int)$r['jml_pelanggaran']);
        $rowN++;
    }

    if ($rowN > 5) {
        $lastR = $rowN - 1;
        $sheet->getStyle('A5:K' . $lastR)->applyFromArray([
            'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
        ]);
        $sheet->getStyle('A5:B' . $lastR)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('D5:K' . $lastR)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
    }

    foreach (range('A', 'K') as $cL) {
        $sheet->getColumnDimension($cL)->setAutoSize(true);
    }

    $safeKls = preg_replace('/[^a-zA-Z0-9_-]+/', '_', $nama_kelas_aktif);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="Rekap-Absensi-Poin-' . $safeKls . '-' . date('Ymd') . '.xlsx"');
    header('Cache-Control: max-age=0');
    $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

$extraHead = <<<'HTML'
<style>
.tu-print-kop { display: none; }
@media print {
    @page { size: A4 portrait; margin: 12mm; }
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
    .tu-print-kop p { margin: 2px 0 0; font-size: 10.5pt; }
    #tabelAbsensiTu tr { display: table-row !important; }
    #tabelAbsensiTu th, #tabelAbsensiTu td { border: 1px solid #334155 !important; padding: 4px 6px !important; font-size: 10pt !important; }
}
</style>
HTML;

tu_render_layout_start('Rekap Absensi & Poin Siswa', 'rekap_absensi', $extraHead);
?>

<div class="tu-hero d-flex flex-wrap justify-content-between align-items-center gap-3 no-print">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-calendar2-check-fill me-2"></i>Rekap Absensi &amp; Poin Siswa</h4>
        <p class="mb-0 small opacity-75">Pantau, cetak, dan ekspor kehadiran (H/I/S/A) serta poin pelanggaran siswa berdasarkan periode tanggal.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="?<?= tu_h(http_build_query(['id_kelas' => $filter_kelas, 'tgl_mulai' => $tgl_mulai, 'tgl_akhir' => $tgl_akhir, 'export' => 'excel'])) ?>" class="btn btn-warning text-dark fw-bold rounded-3 px-3">
            <i class="bi bi-file-earmark-excel-fill me-1"></i> Export Excel
        </a>
        <button type="button" class="btn btn-light text-success fw-bold rounded-3 px-3" onclick="window.print()">
            <i class="bi bi-printer-fill me-1"></i> Cetak Rekap
        </button>
    </div>
</div>

<!-- Kop Khusus Cetak -->
<div class="tu-print-kop">
    <h4>SMK NEGERI 1 CIKAMPEK</h4>
    <p><strong>LAPORAN REKAP KEHADIRAN &amp; POIN SISWA</strong></p>
    <p>Kelas: <?= tu_h($nama_kelas_aktif) ?> &bull; Periode: <?= tu_h($periode_label) ?> &bull; Dicetak: <?= date('d/m/Y H:i') ?> WIB</p>
</div>

<!-- Filter Periode & Kelas -->
<div class="tu-card p-3 mb-4 no-print">
    <form method="GET" class="row g-2 align-items-end">
        <div class="col-md-3">
            <label class="form-label small fw-bold mb-1">Kelas</label>
            <select name="id_kelas" class="form-select form-select-sm">
                <option value="0" <?= $filter_kelas === 0 ? 'selected' : '' ?>>Semua Kelas (<?= count($daftar_kelas) ?>)</option>
                <?php foreach ($daftar_kelas as $kl): ?>
                    <option value="<?= (int)$kl['id_kelas'] ?>" <?= $filter_kelas === (int)$kl['id_kelas'] ? 'selected' : '' ?>>
                        <?= tu_h($kl['nama_kelas']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small fw-bold mb-1">Dari Tanggal</label>
            <input type="date" name="tgl_mulai" class="form-control form-control-sm" value="<?= tu_h($tgl_mulai) ?>">
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small fw-bold mb-1">Sampai Tanggal</label>
            <input type="date" name="tgl_akhir" class="form-control form-control-sm" value="<?= tu_h($tgl_akhir) ?>">
        </div>
        <div class="col-md-5 d-flex flex-wrap gap-1 align-items-center">
            <button type="submit" class="btn btn-success btn-sm fw-bold px-3"><i class="bi bi-funnel-fill me-1"></i>Terapkan</button>
            <a href="?id_kelas=<?= $filter_kelas ?>&preset=hari_ini" class="btn btn-outline-secondary btn-sm">Hari Ini</a>
            <a href="?id_kelas=<?= $filter_kelas ?>&preset=bulan_ini" class="btn btn-outline-secondary btn-sm">Bulan Ini</a>
            <a href="?id_kelas=<?= $filter_kelas ?>&preset=semester_ini" class="btn btn-outline-secondary btn-sm">Semester Ini</a>
            <a href="?id_kelas=<?= $filter_kelas ?>&preset=semua" class="btn btn-outline-secondary btn-sm">Semua</a>
        </div>
    </form>
</div>

<!-- 4 KPI Ringkasan -->
<div class="row g-3 mb-4 no-print">
    <div class="col-6 col-xl-3">
        <div class="tu-stat-card" style="border-top:3px solid #2563eb;">
            <div>
                <div class="small text-muted fw-semibold">Total Siswa</div>
                <div class="fs-3 fw-bold text-dark"><?= number_format($summary['siswa']) ?></div>
                <div class="small text-muted"><?= tu_h($nama_kelas_aktif) ?></div>
            </div>
            <div class="tu-stat-icon" style="background:#eff6ff; color:#2563eb;"><i class="bi bi-people-fill"></i></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="tu-stat-card" style="border-top:3px solid #059669;">
            <div>
                <div class="small text-muted fw-semibold">Total Hadir</div>
                <div class="fs-3 fw-bold text-success"><?= number_format($summary['hadir']) ?></div>
                <div class="small text-muted"><?= tu_h($periode_label) ?></div>
            </div>
            <div class="tu-stat-icon" style="background:#ecfdf5; color:#059669;"><i class="bi bi-check-circle-fill"></i></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="tu-stat-card" style="border-top:3px solid #d97706;">
            <div>
                <div class="small text-muted fw-semibold">Izin / Sakit / Alfa</div>
                <div class="fs-4 fw-bold text-warning"><?= $summary['izin'] ?> / <?= $summary['sakit'] ?> / <span class="text-danger"><?= $summary['alfa'] ?></span></div>
                <div class="small text-muted">Akumulasi ketidakhadiran</div>
            </div>
            <div class="tu-stat-icon" style="background:#fffbeb; color:#d97706;"><i class="bi bi-exclamation-circle-fill"></i></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="tu-stat-card" style="border-top:3px solid #dc2626;">
            <div>
                <div class="small text-muted fw-semibold">Siswa Berpoin</div>
                <div class="fs-3 fw-bold text-danger"><?= number_format($summary['berpoin']) ?></div>
                <div class="small text-muted">Total <?= number_format($summary['total_poin']) ?> poin</div>
            </div>
            <div class="tu-stat-icon" style="background:#fef2f2; color:#dc2626;"><i class="bi bi-shield-exclamation"></i></div>
        </div>
    </div>
</div>

<!-- Tabel Rekap -->
<div class="tu-card">
    <div class="tu-card-header flex-wrap gap-2 no-print">
        <div>
            <h6 class="mb-0 fw-bold"><i class="bi bi-table text-success me-2"></i>Daftar Kehadiran &amp; Poin Siswa</h6>
            <small class="text-muted">Periode: <strong><?= tu_h($periode_label) ?></strong> &bull; Kelas: <strong><?= tu_h($nama_kelas_aktif) ?></strong></small>
        </div>
        <input type="search" id="cariAbsensiTu" class="form-control form-control-sm" style="max-width:260px;" placeholder="Cari nama siswa / NIS / kelas..." oninput="filterAbsensiTu(true)">
    </div>
    <div class="table-responsive">
        <table class="table tu-table table-hover align-middle mb-0" id="tabelAbsensiTu">
            <thead>
                <tr>
                    <th class="text-center" style="width:48px;">No</th>
                    <th>NIS</th>
                    <th>Nama Siswa</th>
                    <th>Kelas</th>
                    <th class="text-center">Hadir</th>
                    <th class="text-center">Izin</th>
                    <th class="text-center">Sakit</th>
                    <th class="text-center">Alfa</th>
                    <th class="text-center">% Hadir</th>
                    <th class="text-center">Total Poin</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="10" class="text-center text-muted py-4">Tidak ada data siswa.</td></tr>
                <?php else: $no = 1; foreach ($rows as $r):
                    $h = (int)$r['hadir'];
                    $i = (int)$r['izin'];
                    $s_a = (int)$r['sakit'];
                    $a = (int)$r['alfa'];
                    $tot = $h + $i + $s_a + $a;
                    $pct = $tot > 0 ? round(($h / $tot) * 100) . '%' : '-';
                    $pv = (int)$r['total_poin'];
                    $pCls = $pv === 0 ? 'bg-success-subtle text-success' : ($pv < 50 ? 'bg-warning-subtle text-warning-emphasis' : 'bg-danger text-white');
                ?>
                    <tr>
                        <td class="text-center small text-muted"><?= $no++ ?></td>
                        <td class="small text-muted"><?= tu_h($r['nis'] ?: '-') ?></td>
                        <td class="fw-semibold text-dark"><?= tu_h($r['nama_siswa']) ?></td>
                        <td><span class="badge bg-light text-dark border"><?= tu_h($r['nama_kelas'] ?: '-') ?></span></td>
                        <td class="text-center fw-semibold text-success"><?= $h ?></td>
                        <td class="text-center text-info-emphasis"><?= $i ?></td>
                        <td class="text-center text-warning-emphasis"><?= $s_a ?></td>
                        <td class="text-center fw-semibold text-danger"><?= $a ?></td>
                        <td class="text-center small fw-semibold"><?= $pct ?></td>
                        <td class="text-center text-nowrap">
                            <span class="badge <?= $pCls ?> rounded-pill px-3"><?= $pv ?> poin</span>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <?php if (!empty($rows)): ?>
    <div id="absTuPagingBar" class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 py-2 border-top bg-light no-print">
        <div class="d-flex align-items-center gap-2 small text-muted">
            <span id="absTuPageInfo">Menampilkan 0 data</span>
            <select id="absTuPerPage" class="form-select form-select-sm" style="width:auto;" onchange="absTuState.perPage=parseInt(this.value,10)||20; filterAbsensiTu(true);">
                <option value="20" selected>20 / hal</option>
                <option value="50">50 / hal</option>
                <option value="100">100 / hal</option>
                <option value="9999">Semua</option>
            </select>
        </div>
        <nav aria-label="Pagination Absensi TU">
            <ul class="pagination pagination-sm mb-0" id="absTuPagingList"></ul>
        </nav>
    </div>
    <?php endif; ?>
</div>

<script>
const absTuState = { page: 1, perPage: 20 };
function filterAbsensiTu(resetPage = true) {
    if (resetPage) absTuState.page = 1;
    const tbl = document.getElementById('tabelAbsensiTu');
    if (!tbl) return;
    const q = (document.getElementById('cariAbsensiTu')?.value || '').trim().toLowerCase();
    const rows = Array.from(tbl.querySelectorAll('tbody tr'));
    const matched = [];
    rows.forEach(tr => {
        if (tr.children.length < 2) return;
        const ok = !q || tr.textContent.toLowerCase().includes(q);
        if (ok) matched.push(tr);
        tr.classList.add('d-none');
    });
    const total = matched.length;
    const totalPages = Math.max(1, Math.ceil(total / absTuState.perPage));
    if (absTuState.page > totalPages) absTuState.page = totalPages;
    const start = (absTuState.page - 1) * absTuState.perPage;
    matched.slice(start, start + absTuState.perPage).forEach(tr => tr.classList.remove('d-none'));

    const info = document.getElementById('absTuPageInfo');
    const list = document.getElementById('absTuPagingList');
    if (!info || !list) return;
    if (total === 0) { info.textContent = 'Tidak ada data cocok'; list.innerHTML = ''; return; }
    info.textContent = `Menampilkan ${start + 1}–${Math.min(total, start + absTuState.perPage)} dari ${total} siswa`;
    list.innerHTML = '';
    const mk = (lbl, pg, dis, act) => {
        const li = document.createElement('li');
        li.className = 'page-item' + (dis ? ' disabled' : '') + (act ? ' active' : '');
        const b = document.createElement('button');
        b.type = 'button'; b.className = 'page-link'; b.innerHTML = lbl;
        if (!dis && !act && pg !== null) b.onclick = () => { absTuState.page = pg; filterAbsensiTu(false); };
        li.appendChild(b); return li;
    };
    list.appendChild(mk('&laquo;', absTuState.page - 1, absTuState.page <= 1, false));
    const pages = [];
    for (let p = 1; p <= totalPages; p++) {
        if (p === 1 || p === totalPages || (p >= absTuState.page - 1 && p <= absTuState.page + 1)) pages.push(p);
        else if (pages[pages.length - 1] !== '...') pages.push('...');
    }
    pages.forEach(p => list.appendChild(p === '...' ? mk('&hellip;', null, true, false) : mk(String(p), p, false, p === absTuState.page)));
    list.appendChild(mk('&raquo;', absTuState.page + 1, absTuState.page >= totalPages, false));
}
document.addEventListener('DOMContentLoaded', () => filterAbsensiTu(true));
</script>

<?php tu_render_layout_end(); ?>
