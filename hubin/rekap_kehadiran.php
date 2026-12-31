<?php
date_default_timezone_set('Asia/Jakarta');
session_start();
include '../config/koneksi.php';
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_layout.php';

hubin_require_auth();

// Filter periode, jurusan, kelas, kategori, urutan
$default_start = date('n') >= 7 ? (date('Y') . '-07-01') : (date('Y') . '-01-01');
$default_end   = date('Y-m-d');

$tgl_mulai   = isset($_GET['tgl_mulai']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['tgl_mulai']) ? $_GET['tgl_mulai'] : $default_start;
$tgl_selesai = isset($_GET['tgl_selesai']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['tgl_selesai']) ? $_GET['tgl_selesai'] : $default_end;
$tingkat     = isset($_GET['tingkat']) ? strtoupper(trim((string)$_GET['tingkat'])) : 'XII';
if (!in_array($tingkat, ['X', 'XI', 'XII', 'ALL'], true)) {
    $tingkat = 'XII';
}
$id_jurusan  = isset($_GET['id_jurusan']) ? (int)$_GET['id_jurusan'] : 0;
$id_kelas    = isset($_GET['id_kelas']) ? (int)$_GET['id_kelas'] : 0;
$kategori    = isset($_GET['kategori']) ? trim((string)$_GET['kategori']) : '';
$urut        = isset($_GET['urut']) ? trim((string)$_GET['urut']) : 'indeks_desc';

function hubin_match_tingkat_kelas(string $nama_kelas, string $tingkat): bool
{
    if ($tingkat === 'ALL') return true;
    $clean = trim($nama_kelas);
    if ($clean !== '' && preg_match('/^(?:kelas\s+)?(XII|XI|X|12|11|10)(?:[\s\-_\.\/]|(?![IVX\d])|$)/i', $clean, $mt)) {
        $tg = strtoupper($mt[1]);
        if ($tg === '10') $tg = 'X';
        elseif ($tg === '11') $tg = 'XI';
        elseif ($tg === '12') $tg = 'XII';
        return ($tg === $tingkat);
    }
    return false;
}

// Daftar jurusan & kelas untuk filter
$jurusan_list = [];
if ($rj = @$conn->query("SELECT id_jurusan, nama_jurusan FROM jurusan ORDER BY nama_jurusan ASC")) {
    while ($r = $rj->fetch_assoc()) $jurusan_list[] = $r;
}
$kelas_list = [];
$valid_kelas_ids_tingkat = [];
$sqlK = "SELECT k.id_kelas, k.nama_kelas, k.id_jurusan FROM tb_kelas k"
    . ($id_jurusan > 0 ? " WHERE k.id_jurusan = " . (int)$id_jurusan : "")
    . " ORDER BY k.nama_kelas ASC";
if ($rk = @$conn->query($sqlK)) {
    while ($r = $rk->fetch_assoc()) {
        if (hubin_match_tingkat_kelas((string)$r['nama_kelas'], $tingkat)) {
            $kelas_list[] = $r;
            $valid_kelas_ids_tingkat[(int)$r['id_kelas']] = true;
        }
    }
}
// Reset id_kelas jika kelas yang dipilih sebelumnya tidak sesuai tingkat/jurusan aktif
if ($id_kelas > 0 && !isset($valid_kelas_ids_tingkat[$id_kelas])) {
    $id_kelas = 0;
}

// Query agregat rekap kehadiran (mengikuti standar guru/laporan_kehadiran.php) + status mapping PKL
$where_siswa = [];
$params = [$tgl_mulai, $tgl_selesai];
$types  = 'ss';

if ($id_kelas > 0) {
    $where_siswa[] = "s.id_kelas = ?";
    $params[] = $id_kelas;
    $types .= 'i';
} else {
    if ($id_jurusan > 0) {
        $where_siswa[] = "k.id_jurusan = ?";
        $params[] = $id_jurusan;
        $types .= 'i';
    }
    if ($tingkat !== 'ALL') {
        $kIds = array_keys($valid_kelas_ids_tingkat);
        if (!empty($kIds)) {
            $where_siswa[] = "s.id_kelas IN (" . implode(',', array_map('intval', $kIds)) . ")";
        } else {
            $where_siswa[] = "1 = 0";
        }
    }
}
$whereSql = !empty($where_siswa) ? ('WHERE ' . implode(' AND ', $where_siswa)) : '';

$sql = "
    SELECT
        s.id_siswa,
        s.nis,
        s.nama_siswa,
        k.nama_kelas,
        j.nama_jurusan,
        COALESCE(ab.hadir, 0) AS hadir,
        COALESCE(ab.sakit, 0) AS sakit,
        COALESCE(ab.izin, 0)  AS izin,
        COALESCE(ab.alfa, 0)  AS alfa,
        (SELECT p.nama_perusahaan
         FROM data_pkl dp
         LEFT JOIN perusahaan p ON p.id_perusahaan = dp.id_perusahaan
         WHERE dp.id_siswa = s.id_siswa
         ORDER BY dp.id_pkl DESC
         LIMIT 1) AS pkl_perusahaan
    FROM tb_siswa s
    LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
    LEFT JOIN jurusan j ON j.id_jurusan = k.id_jurusan
    LEFT JOIN (
        SELECT id_siswa,
               SUM(CASE WHEN LOWER(TRIM(status)) = 'hadir' THEN 1 ELSE 0 END) AS hadir,
               SUM(CASE WHEN LOWER(TRIM(status)) = 'sakit' THEN 1 ELSE 0 END) AS sakit,
               SUM(CASE WHEN LOWER(TRIM(status)) = 'izin'  THEN 1 ELSE 0 END) AS izin,
               SUM(CASE WHEN LOWER(TRIM(status)) IN ('alfa','alpa') THEN 1 ELSE 0 END) AS alfa
        FROM absensi
        WHERE tanggal BETWEEN ? AND ?
        GROUP BY id_siswa
    ) ab ON ab.id_siswa = s.id_siswa
    $whereSql
";

$all_rows = [];
$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param($types, ...$params);
    if ($stmt->execute()) {
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $h = (int)$r['hadir'];
            $sk = (int)$r['sakit'];
            $iz = (int)$r['izin'];
            $al = (int)$r['alfa'];
            $tot = $h + $sk + $iz + $al;
            $indeks = $tot > 0 ? round(($h / $tot) * 100, 1) : 0.0;

            if ($tot === 0) {
                $kat_key = 'belum_data';
                $kat_lbl = 'Belum Ada Data';
                $kat_cls = 'bg-secondary-subtle text-secondary';
                $rek_lbl = 'Belum Terukur';
                $rek_cls = 'bg-light text-secondary border';
            } elseif ($indeks >= 95 && $al === 0) {
                $kat_key = 'sangat_baik';
                $kat_lbl = 'Sangat Baik';
                $kat_cls = 'bg-success';
                $rek_lbl = 'Prioritas DUDI Utama';
                $rek_cls = 'bg-success-subtle text-success border border-success-subtle';
            } elseif ($indeks >= 85 && $al <= 2) {
                $kat_key = 'baik';
                $kat_lbl = 'Baik';
                $kat_cls = 'bg-primary';
                $rek_lbl = 'Layak DUDI Mitra';
                $rek_cls = 'bg-primary-subtle text-primary border border-primary-subtle';
            } elseif ($indeks >= 75) {
                $kat_key = 'cukup';
                $kat_lbl = 'Cukup';
                $kat_cls = 'bg-warning text-dark';
                $rek_lbl = 'Pertimbangan / Pendampingan';
                $rek_cls = 'bg-warning-subtle text-warning-emphasis border border-warning-subtle';
            } else {
                $kat_key = 'pembinaan';
                $kat_lbl = 'Perlu Pembinaan';
                $kat_cls = 'bg-danger';
                $rek_lbl = 'Evaluasi Sebelum Mapping';
                $rek_cls = 'bg-danger-subtle text-danger border border-danger-subtle';
            }

            $r['total_hari'] = $tot;
            $r['indeks']     = $indeks;
            $r['kat_key']    = $kat_key;
            $r['kat_lbl']    = $kat_lbl;
            $r['kat_cls']    = $kat_cls;
            $r['rek_lbl']    = $rek_lbl;
            $r['rek_cls']    = $rek_cls;
            $all_rows[] = $r;
        }
    }
    $stmt->close();
}

// Statistik ringkasan sebelum filter kategori
$stat_total = count($all_rows);
$stat_sb    = 0;
$stat_baik  = 0;
$stat_bina  = 0;
foreach ($all_rows as $rw) {
    if ($rw['kat_key'] === 'sangat_baik') $stat_sb++;
    elseif ($rw['kat_key'] === 'baik') $stat_baik++;
    elseif ($rw['kat_key'] === 'cukup' || $rw['kat_key'] === 'pembinaan') $stat_bina++;
}

// Filter kategori
$rows = $all_rows;
if (in_array($kategori, ['sangat_baik', 'baik', 'cukup', 'pembinaan', 'belum_data'], true)) {
    $rows = array_values(array_filter($all_rows, function ($r) use ($kategori) {
        return $r['kat_key'] === $kategori;
    }));
}

// Pengurutan
usort($rows, function ($a, $b) use ($urut) {
    if ($urut === 'alfa_desc') {
        $c = $b['alfa'] <=> $a['alfa'];
        return $c !== 0 ? $c : ($a['indeks'] <=> $b['indeks']);
    }
    if ($urut === 'nama_asc') {
        return strcmp($a['nama_siswa'], $b['nama_siswa']);
    }
    // Default: indeks kehadiran tertinggi -> alfa tersedikit -> hadir terbanyak
    $c = $b['indeks'] <=> $a['indeks'];
    if ($c !== 0) return $c;
    $c2 = $a['alfa'] <=> $b['alfa'];
    if ($c2 !== 0) return $c2;
    return $b['hadir'] <=> $a['hadir'];
});

// Export Excel (.xlsx)
if (isset($_GET['export']) && $_GET['export'] === 'excel') {
    require_once dirname(__DIR__) . '/vendor/autoload.php';
    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Rekap Kehadiran PKL');

    $sheet->mergeCells('A1:K1');
    $sheet->setCellValue('A1', 'REKAP KEHADIRAN SISWA — ACUAN MAPPING PKL & DUDI (SMKN 1 CIKAMPEK)');
    $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13)->getColor()->setRGB('065F46');

    $sheet->mergeCells('A2:K2');
    $tingkatLblExcel = ($tingkat === 'ALL') ? 'Semua Tingkat' : ('Tingkat ' . $tingkat);
    $sheet->setCellValue('A2', $tingkatLblExcel . ' | Periode: ' . hubin_tgl_indo($tgl_mulai) . ' s/d ' . hubin_tgl_indo($tgl_selesai) . ' | Total Siswa: ' . count($rows));
    $sheet->getStyle('A2')->getFont()->setSize(10);

    $headers = ['No', 'NIS', 'Nama Siswa', 'Kelas', 'Jurusan', 'Hadir', 'Sakit', 'Izin', 'Alfa', 'Indeks (%)', 'Rekomendasi Mapping'];
    $col = 'A';
    foreach ($headers as $hd) {
        $sheet->setCellValue($col . '4', $hd);
        $col++;
    }
    $sheet->getStyle('A4:K4')->applyFromArray([
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
        'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '065F46']],
        'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
    ]);

    $rNum = 5;
    $noE = 1;
    foreach ($rows as $r) {
        $sheet->setCellValue('A' . $rNum, $noE++);
        $sheet->setCellValueExplicit('B' . $rNum, (string)($r['nis'] ?? '-'), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValue('C' . $rNum, (string)$r['nama_siswa']);
        $sheet->setCellValue('D' . $rNum, (string)($r['nama_kelas'] ?? '-'));
        $sheet->setCellValue('E' . $rNum, (string)($r['nama_jurusan'] ?? '-'));
        $sheet->setCellValue('F' . $rNum, (int)$r['hadir']);
        $sheet->setCellValue('G' . $rNum, (int)$r['sakit']);
        $sheet->setCellValue('H' . $rNum, (int)$r['izin']);
        $sheet->setCellValue('I' . $rNum, (int)$r['alfa']);
        $sheet->setCellValue('J' . $rNum, $r['total_hari'] > 0 ? $r['indeks'] : 0);
        $sheet->setCellValue('K' . $rNum, (string)$r['rek_lbl']);
        $rNum++;
    }
    foreach (range('A', 'K') as $cl) {
        $sheet->getColumnDimension($cl)->setAutoSize(true);
    }

    $fname = 'Rekap_Kehadiran_Acuan_PKL_' . date('Ymd_Hi') . '.xlsx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $fname . '"');
    header('Cache-Control: max-age=0');
    $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

$exportUrl = 'rekap_kehadiran.php?' . http_build_query([
    'tgl_mulai'   => $tgl_mulai,
    'tgl_selesai' => $tgl_selesai,
    'tingkat'     => $tingkat,
    'id_jurusan'  => $id_jurusan,
    'id_kelas'    => $id_kelas,
    'kategori'    => $kategori,
    'urut'        => $urut,
    'export'      => 'excel',
]);

hubin_render_layout_start('Mapping PKL — Rekap Kehadiran Siswa', 'rekap_kehadiran.php');
?>

<?php if (!empty($_SESSION['success_message'])): ?>
    <div class="alert alert-success alert-dismissible fade show mb-3" role="alert">
        <i class="bi bi-check-circle-fill me-2"></i><?= hubin_h($_SESSION['success_message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
    <?php unset($_SESSION['success_message']); ?>
<?php endif; ?>

<div class="hubin-hero mb-4">
    <div class="hubin-hero-inner">
        <div>
            <div class="pw-eyebrow"><i class="bi bi-calendar2-check-fill"></i> Manajemen PKL &amp; DUDI &bull; Seleksi Kedisiplinan</div>
            <h3 class="fw-bold mb-1">Rekap Kehadiran Siswa (Acuan Mapping PKL)</h3>
            <div class="small opacity-75">
                Gunakan indeks kehadiran dan catatan alfa sebagai acuan objektif untuk menempatkan siswa berdisiplin tinggi ke perusahaan DUDI prioritas.
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= hubin_h($exportUrl) ?>" class="btn btn-pw-gold btn-sm rounded-pill px-3 fw-bold">
                <i class="bi bi-file-earmark-excel-fill me-1"></i>Export Excel
            </a>
            <button type="button" onclick="window.print()" class="btn btn-outline-light btn-sm rounded-pill px-3">
                <i class="bi bi-printer-fill me-1"></i>Cetak
            </button>
        </div>
    </div>
</div>

<!-- 4 KPI Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="hubin-kpi">
            <div>
                <div class="small text-muted fw-bold text-uppercase" style="font-size:0.7rem;">Total Siswa</div>
                <div class="fs-3 fw-bold text-dark mt-1"><?= number_format($stat_total) ?></div>
                <div class="small text-muted">Sesuai filter aktif</div>
            </div>
            <div class="hubin-kpi-ico" style="background:#f1f5f9;color:#334155;"><i class="bi bi-people-fill"></i></div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="hubin-kpi">
            <div>
                <div class="small text-muted fw-bold text-uppercase" style="font-size:0.7rem;">Sangat Baik (&ge;95%, 0 Alfa)</div>
                <div class="fs-3 fw-bold text-success mt-1"><?= number_format($stat_sb) ?></div>
                <div class="small text-muted">Prioritas DUDI utama</div>
            </div>
            <div class="hubin-kpi-ico" style="background:#ecfdf5;color:#059669;"><i class="bi bi-trophy-fill"></i></div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="hubin-kpi kpi-cyan">
            <div>
                <div class="small text-muted fw-bold text-uppercase" style="font-size:0.7rem;">Baik (85–94%)</div>
                <div class="fs-3 fw-bold text-primary mt-1"><?= number_format($stat_baik) ?></div>
                <div class="small text-muted">Layak DUDI mitra</div>
            </div>
            <div class="hubin-kpi-ico" style="background:#e0f2fe;color:#0284c7;"><i class="bi bi-hand-thumbs-up-fill"></i></div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="hubin-kpi kpi-gold">
            <div>
                <div class="small text-muted fw-bold text-uppercase" style="font-size:0.7rem;">Cukup / Pembinaan</div>
                <div class="fs-3 fw-bold text-warning mt-1"><?= number_format($stat_bina) ?></div>
                <div class="small text-muted">Perlu evaluasi sebelum PKL</div>
            </div>
            <div class="hubin-kpi-ico" style="background:#fef3c7;color:#d97706;"><i class="bi bi-exclamation-triangle-fill"></i></div>
        </div>
    </div>
</div>

<!-- Filter Panel -->
<div class="hubin-panel mb-4">
    <div class="p-3">
        <form method="GET" class="d-flex flex-wrap align-items-end gap-2">
            <div style="flex: 0 1 138px; min-width: 128px;">
                <label class="form-label small fw-bold mb-1" style="font-size:0.76rem;">Dari Tanggal</label>
                <input type="date" name="tgl_mulai" class="form-control form-control-sm" value="<?= hubin_h($tgl_mulai) ?>">
            </div>
            <div style="flex: 0 1 138px; min-width: 128px;">
                <label class="form-label small fw-bold mb-1" style="font-size:0.76rem;">Sampai Tanggal</label>
                <input type="date" name="tgl_selesai" class="form-control form-control-sm" value="<?= hubin_h($tgl_selesai) ?>">
            </div>
            <div style="flex: 0 1 115px; min-width: 105px;">
                <label class="form-label small fw-bold mb-1" style="font-size:0.76rem;">Tingkat</label>
                <select name="tingkat" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="XII" <?= $tingkat === 'XII' ? 'selected' : '' ?>>Kelas XII</option>
                    <option value="XI" <?= $tingkat === 'XI' ? 'selected' : '' ?>>Kelas XI</option>
                    <option value="X" <?= $tingkat === 'X' ? 'selected' : '' ?>>Kelas X</option>
                    <option value="ALL" <?= $tingkat === 'ALL' ? 'selected' : '' ?>>Semua</option>
                </select>
            </div>
            <div style="flex: 1 1 155px; min-width: 140px; max-width: 210px;">
                <label class="form-label small fw-bold mb-1" style="font-size:0.76rem;">Jurusan</label>
                <select name="id_jurusan" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="0">Semua Jurusan</option>
                    <?php foreach ($jurusan_list as $jr): ?>
                        <option value="<?= (int)$jr['id_jurusan'] ?>" <?= $id_jurusan === (int)$jr['id_jurusan'] ? 'selected' : '' ?>><?= hubin_h($jr['nama_jurusan']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="flex: 0 1 140px; min-width: 125px;">
                <label class="form-label small fw-bold mb-1" style="font-size:0.76rem;">Kelas</label>
                <select name="id_kelas" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="0">Semua Kelas</option>
                    <?php foreach ($kelas_list as $kl): ?>
                        <option value="<?= (int)$kl['id_kelas'] ?>" <?= $id_kelas === (int)$kl['id_kelas'] ? 'selected' : '' ?>><?= hubin_h($kl['nama_kelas']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="flex: 1 1 165px; min-width: 150px; max-width: 215px;">
                <label class="form-label small fw-bold mb-1" style="font-size:0.76rem;">Kategori Indeks</label>
                <div class="d-flex gap-1">
                    <select name="kategori" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">Semua Kategori</option>
                        <option value="sangat_baik" <?= $kategori === 'sangat_baik' ? 'selected' : '' ?>>Sangat Baik (&ge;95%)</option>
                        <option value="baik" <?= $kategori === 'baik' ? 'selected' : '' ?>>Baik (85–94%)</option>
                        <option value="cukup" <?= $kategori === 'cukup' ? 'selected' : '' ?>>Cukup (75–84%)</option>
                        <option value="pembinaan" <?= $kategori === 'pembinaan' ? 'selected' : '' ?>>Perlu Pembinaan (&lt;75%)</option>
                    </select>
                    <button type="submit" class="btn btn-success btn-sm px-2" title="Terapkan Filter"><i class="bi bi-search"></i></button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Tabel Rekap Kehadiran -->
<div class="hubin-panel">
    <div class="hubin-panel-head">
        <h5 class="mb-0"><i class="bi bi-table text-success me-2"></i>Daftar Indeks Kehadiran Siswa (<?= count($rows) ?>)</h5>
        <input type="search" id="cariSiswaKehadiran" class="form-control form-control-sm" style="width:240px;" placeholder="Cari nama / NIS / kelas...">
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0 hubin-table" id="tabelRekapKehadiranHubin">
            <thead>
                <tr>
                    <th class="text-center" style="width:45px;">No</th>
                    <th>Siswa &amp; NIS</th>
                    <th>Kelas / Jurusan</th>
                    <th class="text-center">H</th>
                    <th class="text-center">S</th>
                    <th class="text-center">I</th>
                    <th class="text-center">A</th>
                    <th style="width:145px;">Indeks Kehadiran</th>
                    <th>Rekomendasi Mapping</th>
                    <th>Status PKL</th>
                    <th class="text-center">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="11" class="text-center text-muted py-4">Tidak ada data siswa untuk filter yang dipilih.</td></tr>
                <?php else: $no = 1; foreach ($rows as $r):
                    $barCls = $r['indeks'] >= 95 ? 'bg-success' : ($r['indeks'] >= 85 ? 'bg-primary' : ($r['indeks'] >= 75 ? 'bg-warning' : 'bg-danger'));
                ?>
                <tr>
                    <td class="text-center small"><?= $no++ ?></td>
                    <td class="small">
                        <div class="fw-bold text-dark"><?= hubin_h($r['nama_siswa']) ?></div>
                        <div class="text-muted" style="font-size:0.75rem;">NIS: <?= hubin_h($r['nis'] ?: '-') ?></div>
                    </td>
                    <td class="small">
                        <span class="badge bg-light text-dark border"><?= hubin_h($r['nama_kelas'] ?: '-') ?></span>
                        <div class="text-muted" style="font-size:0.72rem;"><?= hubin_h($r['nama_jurusan'] ?: '-') ?></div>
                    </td>
                    <td class="text-center small fw-bold text-success"><?= (int)$r['hadir'] ?></td>
                    <td class="text-center small"><?= (int)$r['sakit'] ?></td>
                    <td class="text-center small"><?= (int)$r['izin'] ?></td>
                    <td class="text-center small fw-bold <?= (int)$r['alfa'] > 0 ? 'text-danger' : 'text-muted' ?>"><?= (int)$r['alfa'] ?></td>
                    <td>
                        <?php if ($r['total_hari'] > 0): ?>
                            <div class="d-flex justify-content-between small mb-1">
                                <strong class="text-dark"><?= number_format($r['indeks'], 1) ?>%</strong>
                                <span class="text-muted" style="font-size:0.72rem;"><?= (int)$r['total_hari'] ?> hr</span>
                            </div>
                            <div class="progress rounded-pill" style="height:6px;">
                                <div class="progress-bar <?= $barCls ?>" style="width:<?= min(100, $r['indeks']) ?>%;"></div>
                            </div>
                        <?php else: ?>
                            <span class="text-muted small fst-italic">Belum ada absen</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="badge rounded-pill <?= $r['rek_cls'] ?>" style="font-size:0.72rem;"><?= hubin_h($r['rek_lbl']) ?></span>
                    </td>
                    <td class="small">
                        <?php if (!empty($r['pkl_perusahaan'])): ?>
                            <span class="badge bg-success-subtle text-success border border-success-subtle"><i class="bi bi-building-check me-1"></i><?= hubin_h($r['pkl_perusahaan']) ?></span>
                        <?php else: ?>
                            <span class="text-muted fst-italic">Belum Mapping</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-center text-nowrap">
                        <a href="tambahPKL.php?id_siswa=<?= (int)$r['id_siswa'] ?>&from=rekap_kehadiran" class="btn btn-sm btn-outline-success rounded-pill px-2" title="Mapping siswa ke perusahaan PKL">
                            <i class="bi bi-briefcase-fill"></i> Mapping
                        </a>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
(function () {
    const inp = document.getElementById('cariSiswaKehadiran');
    if (!inp) return;
    inp.addEventListener('input', function () {
        const q = this.value.trim().toLowerCase();
        document.querySelectorAll('#tabelRekapKehadiranHubin tbody tr').forEach(tr => {
            tr.classList.toggle('d-none', q !== '' && !tr.textContent.toLowerCase().includes(q));
        });
    });
})();
</script>

<?php hubin_render_layout_end(); ?>
