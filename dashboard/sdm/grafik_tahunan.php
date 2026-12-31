<?php
session_start();
date_default_timezone_set('Asia/Jakarta');
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

sdm_require_auth();
sdm_ensure_role($conn);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// =========================================================================
// PILIHAN TAHUN AJARAN (JULI - JUNI)
// =========================================================================
$taInfo = sdm_get_tahun_ajaran_options($conn);
$taList = $taInfo['list'];
$selectedTa = trim((string)($_GET['ta'] ?? $taInfo['active']));
if (!preg_match('/^(\d{4})\/(\d{4})$/', $selectedTa, $mTa)) {
    $selectedTa = $taInfo['active'];
    preg_match('/^(\d{4})\/(\d{4})$/', $selectedTa, $mTa);
}
$startYear = (int)$mTa[1];
$endYear   = (int)$mTa[2];
if (!in_array($selectedTa, $taList, true)) {
    array_unshift($taList, $selectedTa);
}

$taStartDate = sprintf('%04d-07-01', $startYear);
$taEndDate   = sprintf('%04d-06-30', $endYear);

$namaBulan = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
];
$namaBulanShort = [
    1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
    5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
    9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
];

// Susun daftar 12 bulan Tahun Ajaran (Juli Tahun 1 s.d. Juni Tahun 2)
$monthsOrder = [];
for ($m = 7; $m <= 12; $m++) {
    $ym = sprintf('%04d-%02d', $startYear, $m);
    $monthsOrder[$ym] = [
        'ym'        => $ym,
        'year'      => $startYear,
        'month'     => $m,
        'label'     => $namaBulan[$m] . ' ' . $startYear,
        'short'     => $namaBulanShort[$m] . ' ' . substr((string)$startYear, 2),
        'semester'  => 'Ganjil',
        'tgl_mulai' => $ym . '-01',
        'tgl_akhir' => date('Y-m-t', strtotime($ym . '-01')),
    ];
}
for ($m = 1; $m <= 6; $m++) {
    $ym = sprintf('%04d-%02d', $endYear, $m);
    $monthsOrder[$ym] = [
        'ym'        => $ym,
        'year'      => $endYear,
        'month'     => $m,
        'label'     => $namaBulan[$m] . ' ' . $endYear,
        'short'     => $namaBulanShort[$m] . ' ' . substr((string)$endYear, 2),
        'semester'  => 'Genap',
        'tgl_mulai' => $ym . '-01',
        'tgl_akhir' => date('Y-m-t', strtotime($ym . '-01')),
    ];
}

// =========================================================================
// QUERY DATA MASTER GURU & AGREGASI BULANAN
// =========================================================================
$teachers = [];
if ($resG = @$conn->query("SELECT id_guru, nama_guru, jumlah_kelas FROM guru ORDER BY nama_guru ASC")) {
    while ($rg = $resG->fetch_assoc()) {
        $teachers[(int)$rg['id_guru']] = [
            'id_guru'      => (int)$rg['id_guru'],
            'nama_guru'    => (string)$rg['nama_guru'],
            'jumlah_kelas' => (float)($rg['jumlah_kelas'] ?? 0),
        ];
    }
}
$totalGuruTerdaftar = count($teachers);

// 1. Hari kerja aktif (Senin-Jumat) per bulan
$hariKerjaPerBulan = [];
if ($stHk = $conn->prepare("
    SELECT DATE_FORMAT(tanggal, '%Y-%m') AS ym,
           COUNT(DISTINCT DATE(tanggal)) AS hari_kerja
    FROM tugas_guru
    WHERE DATE(tanggal) BETWEEN ? AND ?
      AND DAYOFWEEK(tanggal) BETWEEN 2 AND 6
    GROUP BY DATE_FORMAT(tanggal, '%Y-%m')
")) {
    $stHk->bind_param('ss', $taStartDate, $taEndDate);
    $stHk->execute();
    $resHk = $stHk->get_result();
    while ($rhk = $resHk->fetch_assoc()) {
        $hariKerjaPerBulan[$rhk['ym']] = (int)$rhk['hari_kerja'];
    }
    $stHk->close();
}

// 2. Realisasi kehadiran per (bulan, guru) mengikuti rumus baku rekap.php
$realisasiPerBulanGuru = [];
if ($stRg = $conn->prepare("
    SELECT ym, id_guru, SUM(jml_kehadiran_harian) AS total_kehadiran
    FROM (
        SELECT DATE_FORMAT(tanggal, '%Y-%m') AS ym,
               id_guru,
               DATE(tanggal) AS tgl,
               COUNT(DISTINCT CASE WHEN status_tugas IN ('Tidak Ada', 'Diberikan') THEN id_kelas END) AS jml_kehadiran_harian
        FROM tugas_guru
        WHERE DATE(tanggal) BETWEEN ? AND ?
          AND ruangan IS NOT NULL AND ruangan != ''
          AND DAYOFWEEK(tanggal) BETWEEN 2 AND 6
        GROUP BY DATE_FORMAT(tanggal, '%Y-%m'), id_guru, DATE(tanggal)
    ) sub
    GROUP BY ym, id_guru
")) {
    $stRg->bind_param('ss', $taStartDate, $taEndDate);
    $stRg->execute();
    $resRg = $stRg->get_result();
    while ($rrg = $resRg->fetch_assoc()) {
        $realisasiPerBulanGuru[$rrg['ym']][(int)$rrg['id_guru']] = (int)$rrg['total_kehadiran'];
    }
    $stRg->close();
}

// =========================================================================
// HITUNG METRIK RESUME PER BULAN
// =========================================================================
$monthlyStats = [];
$prevActivePct = null;

foreach ($monthsOrder as $ym => $meta) {
    $hk = $hariKerjaPerBulan[$ym] ?? 0;
    $mingguPenuh = (int)floor($hk / 5);
    $sisaHari = $hk % 5;

    $guruAktif = 0;
    $totalRealisasi = 0;
    $totalTarget = 0.0;
    $sumPctAktif = 0.0;

    $cTeladan = 0;
    $cMonitoring = 0;
    $cRisiko = 0;
    $cPrioritas = 0;

    if ($hk > 0) {
        foreach ($teachers as $gid => $t) {
            $realisasi = $realisasiPerBulanGuru[$ym][$gid] ?? 0;
            $target = ($t['jumlah_kelas'] * $mingguPenuh) + ($sisaHari * ($t['jumlah_kelas'] / 5));

            $totalRealisasi += $realisasi;
            $totalTarget += $target;

            $pct = ($target > 0) ? round(($realisasi / $target) * 100, 2) : 0.0;
            if ($realisasi > 0) {
                $guruAktif++;
                $sumPctAktif += $pct;
            }
            if ($target > 0 || $realisasi > 0) {
                if ($pct >= 85) {
                    $cTeladan++;
                } elseif ($pct >= 65) {
                    $cMonitoring++;
                } elseif ($pct >= 45) {
                    $cRisiko++;
                } else {
                    $cPrioritas++;
                }
            }
        }
    }

    $pctAgregat = ($totalTarget > 0) ? round(($totalRealisasi / $totalTarget) * 100, 2) : 0.0;
    $pctRataGuru = ($guruAktif > 0) ? round($sumPctAktif / $guruAktif, 2) : 0.0;

    $momDelta = null;
    if ($hk > 0) {
        if ($prevActivePct !== null) {
            $momDelta = round($pctAgregat - $prevActivePct, 2);
        }
        $prevActivePct = $pctAgregat;
    }

    $monthlyStats[] = [
        'ym'             => $ym,
        'label'          => $meta['label'],
        'short'          => $meta['short'],
        'semester'       => $meta['semester'],
        'tgl_mulai'      => $meta['tgl_mulai'],
        'tgl_akhir'      => $meta['tgl_akhir'],
        'hari_kerja'     => $hk,
        'guru_aktif'     => $guruAktif,
        'total_realisasi'=> $totalRealisasi,
        'total_target'   => round($totalTarget, 1),
        'pct_agregat'    => $pctAgregat,
        'pct_rata_guru'  => $pctRataGuru,
        'mom_delta'      => $momDelta,
        'teladan'        => $cTeladan,
        'monitoring'     => $cMonitoring,
        'risiko'         => $cRisiko,
        'prioritas'      => $cPrioritas,
    ];
}

// =========================================================================
// EXPORT EXCEL (.xlsx) — RESUME TAHUN AJARAN
// =========================================================================
if (isset($_GET['export']) && $_GET['export'] === 'excel') {
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();

    $sheet->setCellValue('A1', 'Resume Analisis Perkembangan Kehadiran Guru — Tahun Ajaran ' . $selectedTa);
    $sheet->mergeCells('A1:L1');
    $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
    $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

    $headers = [
        'Bulan', 'Semester', 'Hari Kerja', 'Guru Aktif', 'Realisasi (Kelas)',
        'Target (Kelas)', '% Agregat Sekolah', '% Rata-Rata Guru Aktif', 'Perubahan MoM (%)',
        'Teladan (>=85%)', 'Monitoring (65-84%)', 'Risiko (45-64%)', 'Prioritas (<45%)'
    ];
    $sheet->fromArray($headers, null, 'A3');
    $sheet->getStyle('A3:M3')->getFont()->setBold(true);

    $r = 4;
    foreach ($monthlyStats as $ms) {
        $sheet->setCellValue('A' . $r, $ms['label']);
        $sheet->setCellValue('B' . $r, $ms['semester']);
        $sheet->setCellValue('C' . $r, $ms['hari_kerja']);
        $sheet->setCellValue('D' . $r, $ms['guru_aktif']);
        $sheet->setCellValue('E' . $r, $ms['total_realisasi']);
        $sheet->setCellValue('F' . $r, $ms['total_target']);
        $sheet->setCellValue('G' . $r, $ms['hari_kerja'] > 0 ? ($ms['pct_agregat'] . '%') : '-');
        $sheet->setCellValue('H' . $r, $ms['hari_kerja'] > 0 ? ($ms['pct_rata_guru'] . '%') : '-');
        $sheet->setCellValue('I' . $r, $ms['mom_delta'] !== null ? (($ms['mom_delta'] >= 0 ? '+' : '') . $ms['mom_delta'] . '%') : '-');
        $sheet->setCellValue('J' . $r, $ms['teladan']);
        $sheet->setCellValue('K' . $r, $ms['monitoring']);
        $sheet->setCellValue('L' . $r, $ms['risiko']);
        $sheet->setCellValue('M' . $r, $ms['prioritas']);
        $r++;
    }

    foreach (range('A', 'M') as $col) {
        $sheet->getColumnDimension($col)->setAutoSize(true);
    }

    $safeTa = str_replace('/', '-', $selectedTa);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="resume_tahun_ajaran_' . $safeTa . '.xlsx"');
    header('Cache-Control: max-age=0');
    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

// =========================================================================
// RINGKASAN ANALISIS TAHUN AJARAN (REGRESI LINEAR, GANJIL vs GENAP, ANOMALI)
// =========================================================================
$activeMonths = array_values(array_filter($monthlyStats, fn($m) => $m['hari_kerja'] > 0));
$jmlBulanAktif = count($activeMonths);

$totalRealisasiTA = array_sum(array_map(fn($m) => $m['total_realisasi'], $activeMonths));
$totalTargetTA    = array_sum(array_map(fn($m) => $m['total_target'], $activeMonths));
$totalHariKerjaTA = array_sum(array_map(fn($m) => $m['hari_kerja'], $activeMonths));
$avgAgregatTA     = ($totalTargetTA > 0) ? round(($totalRealisasiTA / $totalTargetTA) * 100, 2) : 0.0;

$bestMonth = null;
$worstMonth = null;
foreach ($activeMonths as $am) {
    if ($bestMonth === null || $am['pct_agregat'] > $bestMonth['pct_agregat']) {
        $bestMonth = $am;
    }
    if ($worstMonth === null || $am['pct_agregat'] < $worstMonth['pct_agregat']) {
        $worstMonth = $am;
    }
}

// Regresi Linear % Kehadiran Agregat bulanan
$slope = 0.0;
if ($jmlBulanAktif >= 2) {
    $sx = 0; $sy = 0; $sxy = 0; $sxx = 0;
    foreach ($activeMonths as $idx => $am) {
        $x = $idx + 1;
        $y = $am['pct_agregat'];
        $sx += $x; $sy += $y; $sxy += $x * $y; $sxx += $x * $x;
    }
    $den = ($jmlBulanAktif * $sxx) - ($sx * $sx);
    if ($den != 0) {
        $slope = ($jmlBulanAktif * $sxy - $sx * $sy) / $den;
    }
}

if ($jmlBulanAktif < 2) {
    $trendLabel = 'Data Belum Cukup';
    $trendColor = '#64748b';
    $trendBadge = 'secondary';
} elseif ($slope > 0.8) {
    $trendLabel = 'Meningkat (+' . number_format($slope, 1) . '%/bln)';
    $trendColor = '#059669';
    $trendBadge = 'success';
} elseif ($slope < -0.8) {
    $trendLabel = 'Menurun (' . number_format($slope, 1) . '%/bln)';
    $trendColor = '#dc2626';
    $trendBadge = 'danger';
} else {
    $trendLabel = 'Stabil (' . ($slope >= 0 ? '+' : '') . number_format($slope, 1) . '%/bln)';
    $trendColor = '#0284c7';
    $trendBadge = 'info';
}

// Perbandingan Semester Ganjil vs Genap
$ganjilMonths = array_filter($activeMonths, fn($m) => $m['semester'] === 'Ganjil');
$genapMonths  = array_filter($activeMonths, fn($m) => $m['semester'] === 'Genap');
$ganjilReal   = array_sum(array_map(fn($m) => $m['total_realisasi'], $ganjilMonths));
$ganjilTarget = array_sum(array_map(fn($m) => $m['total_target'], $ganjilMonths));
$genapReal    = array_sum(array_map(fn($m) => $m['total_realisasi'], $genapMonths));
$genapTarget  = array_sum(array_map(fn($m) => $m['total_target'], $genapMonths));
$pctGanjil    = $ganjilTarget > 0 ? round(($ganjilReal / $ganjilTarget) * 100, 1) : null;
$pctGenap     = $genapTarget > 0 ? round(($genapReal / $genapTarget) * 100, 1) : null;

// Susun narasi analisis otomatis
$resumeNotes = [];
if ($jmlBulanAktif === 0) {
    $resumeNotes[] = "Belum ada data kehadiran guru yang tercatat pada Tahun Ajaran <strong>{$selectedTa}</strong>.";
} else {
    $resumeNotes[] = "Selama Tahun Ajaran <strong>{$selectedTa}</strong> ({$jmlBulanAktif} bulan aktif, {$totalHariKerjaTA} hari kerja), capaian agregat kehadiran mengajar guru mencapai <strong>{$avgAgregatTA}%</strong> (" . number_format($totalRealisasiTA) . " dari " . number_format(round($totalTargetTA)) . " target kelas).";
    $resumeNotes[] = "Berdasarkan regresi linear bulanan, arah perkembangan kinerja bersifat <strong style=\"color:{$trendColor};\">{$trendLabel}</strong>.";
    if ($bestMonth && $worstMonth && $bestMonth['ym'] !== $worstMonth['ym']) {
        $resumeNotes[] = "Capaian tertinggi terjadi pada <strong>{$bestMonth['label']}</strong> (<strong>{$bestMonth['pct_agregat']}%</strong>), sedangkan capaian terendah pada <strong>{$worstMonth['label']}</strong> (<strong>{$worstMonth['pct_agregat']}%</strong>).";
    }
    if ($pctGanjil !== null && $pctGenap !== null) {
        $diffSem = round($pctGenap - $pctGanjil, 1);
        $arahSem = $diffSem >= 0 ? "meningkat +{$diffSem}%" : "menurun {$diffSem}%";
        $resumeNotes[] = "Perbandingan semester: <strong>Semester Ganjil {$pctGanjil}%</strong> vs <strong>Semester Genap {$pctGenap}%</strong> ({$arahSem}).";
    }
    if ($jmlBulanAktif >= 2) {
        $firstM = $activeMonths[0];
        $lastM  = $activeMonths[$jmlBulanAktif - 1];
        $diffPrio = $lastM['prioritas'] - $firstM['prioritas'];
        if ($diffPrio < 0) {
            $resumeNotes[] = "Jumlah guru pada klaster <strong>Prioritas Pembinaan (&lt;45%)</strong> berhasil <strong>berkurang " . abs($diffPrio) . " guru</strong> (dari {$firstM['prioritas']} guru di {$firstM['short']} menjadi {$lastM['prioritas']} guru di {$lastM['short']}).";
        } elseif ($diffPrio > 0) {
            $resumeNotes[] = "<strong>Perhatian SDM:</strong> Jumlah guru pada klaster <strong>Prioritas Pembinaan (&lt;45%)</strong> meningkat <strong>+{$diffPrio} guru</strong> (dari {$firstM['prioritas']} di {$firstM['short']} menjadi {$lastM['prioritas']} di {$lastM['short']}). Disarankan evaluasi beban ajar dan pembinaan berkala.";
        }
    }
    // Cek penurunan tajam MoM (>= 10%)
    $dropMonths = array_filter($activeMonths, fn($m) => $m['mom_delta'] !== null && $m['mom_delta'] <= -10);
    if (!empty($dropMonths)) {
        $dropLabels = array_map(fn($m) => $m['label'] . ' (' . $m['mom_delta'] . '%)', $dropMonths);
        $resumeNotes[] = "<strong>Deteksi Penurunan Tajam (MoM &le; -10%):</strong> " . implode(', ', $dropLabels) . ". Perlu verifikasi kalender akademik (ujian/libur/kegiatan sekolah) atau kedisiplinan input piket.";
    }
}

$signatories = sdm_get_signatories($conn);

$extraHead = <<<'HTML'
<style>
    .stat-card {
        border: 1px solid rgba(6, 95, 70, 0.1);
        border-radius: 18px;
        background: linear-gradient(135deg, #ffffff 0%, #f4fbf8 100%);
        box-shadow: 0 8px 20px rgba(15, 23, 42, 0.06);
        min-height: 138px;
    }
    .stat-card .card-body {
        display: flex;
        flex-direction: column;
        justify-content: center;
        padding: 1.1rem 1.25rem;
    }
    .stat-card .top-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
        margin-bottom: 0.55rem;
    }
    .stat-card .label { font-size: 0.78rem; color: #64748b; font-weight: 700; }
    .stat-card .icon-wrap {
        width: 42px; height: 42px; border-radius: 12px;
        display: flex; align-items: center; justify-content: center;
        font-size: 1.05rem; flex-shrink: 0;
    }
    .stat-card .value { font-size: clamp(1.35rem, 1.8vw, 1.95rem); font-weight: 800; margin: 0; color: #0f172a; line-height: 1.15; }
    .stat-card .meta { font-size: 0.76rem; color: #64748b; margin-top: 0.3rem; font-weight: 600; }
    .chart-box { position: relative; height: 320px; width: 100%; }
    .cluster-pill {
        display: inline-block;
        padding: 2px 7px;
        border-radius: 999px;
        font-size: 0.72rem;
        font-weight: 700;
        margin: 1px;
    }
</style>
HTML;

sdm_render_layout_start('Grafik Resume Analisis Tahun Ajaran', 'grafik', $extraHead);
?>

<div class="sdm-hero d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
        <div class="sdm-emblem-bar">
            <?php if (file_exists(__DIR__ . '/../../assets/jabar.png')): ?>
                <img src="../../assets/jabar.png" alt="Jawa Barat">
            <?php endif; ?>
            <?php if (file_exists(__DIR__ . '/../../assets/logo.png')): ?>
                <img src="../../assets/logo.png" alt="SMKN 1 Cikampek">
            <?php endif; ?>
            <span>Gapura Pancawaluya &bull; Analisis Tahunan SDM</span>
        </div>
        <h3 class="fw-bold mb-1">Grafik Resume Analisis &mdash; Tahun Ajaran <?= sdm_h($selectedTa) ?></h3>
        <p class="mb-0 small opacity-75">Pantau tren perkembangan kehadiran dan klaster kinerja guru tiap bulan (Juli <?= $startYear ?> &ndash; Juni <?= $endYear ?>).</p>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <form method="GET" action="grafik_tahunan.php" class="d-flex align-items-center gap-2">
            <select name="ta" class="form-select form-select-sm fw-bold rounded-3" style="min-width:165px;" onchange="this.form.submit()">
                <?php foreach ($taList as $taOpt): ?>
                    <option value="<?= sdm_h($taOpt) ?>" <?= $taOpt === $selectedTa ? 'selected' : '' ?>>TA <?= sdm_h($taOpt) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
        <button type="button" class="btn btn-warning btn-sm fw-bold text-dark rounded-3 px-3 py-2" onclick="printAnnualReport()">
            <i class="fas fa-print me-1"></i> Cetak Resume (F4)
        </button>
        <a href="?ta=<?= urlencode($selectedTa) ?>&export=excel" class="btn btn-light btn-sm text-success fw-bold rounded-3 px-3 py-2">
            <i class="fas fa-file-excel me-1"></i> Export Excel
        </a>
    </div>
</div>

<!-- 4 Kartu KPI Tahun Ajaran -->
<div class="row g-3 mb-4">
    <div class="col-md-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body">
                <div class="top-row">
                    <span class="label">Capaian Agregat TA <?= sdm_h($selectedTa) ?></span>
                    <div class="icon-wrap bg-success bg-opacity-10 text-success"><i class="fas fa-chart-pie"></i></div>
                </div>
                <p class="value text-success"><?= number_format($avgAgregatTA, 1) ?>%</p>
                <div class="meta"><?= number_format($totalRealisasiTA) ?> / <?= number_format(round($totalTargetTA)) ?> kelas (<?= $jmlBulanAktif ?> bln aktif)</div>
            </div>
        </div>
    </div>
    <div class="col-md-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body">
                <div class="top-row">
                    <span class="label">Arah Tren Bulanan</span>
                    <div class="icon-wrap bg-primary bg-opacity-10 text-primary"><i class="fas fa-chart-line"></i></div>
                </div>
                <p class="value" style="font-size:1.2rem; color:<?= $trendColor ?>;"><?= sdm_h($trendLabel) ?></p>
                <div class="meta">Regresi linear dari <?= $jmlBulanAktif ?> bulan terdata</div>
            </div>
        </div>
    </div>
    <div class="col-md-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body">
                <div class="top-row">
                    <span class="label">Bulan Tertinggi</span>
                    <div class="icon-wrap bg-info bg-opacity-10 text-info"><i class="fas fa-trophy"></i></div>
                </div>
                <p class="value"><?= $bestMonth ? ($bestMonth['pct_agregat'] . '%') : '-' ?></p>
                <div class="meta"><?= $bestMonth ? sdm_h($bestMonth['label']) : 'Belum ada data' ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body">
                <div class="top-row">
                    <span class="label">Bulan Terendah</span>
                    <div class="icon-wrap bg-danger bg-opacity-10 text-danger"><i class="fas fa-exclamation-triangle"></i></div>
                </div>
                <p class="value text-danger"><?= $worstMonth ? ($worstMonth['pct_agregat'] . '%') : '-' ?></p>
                <div class="meta"><?= $worstMonth ? sdm_h($worstMonth['label']) : 'Belum ada data' ?></div>
            </div>
        </div>
    </div>
</div>

<!-- Grafik Perkembangan Bulanan -->
<div class="row g-3 mb-4">
    <div class="col-12 col-xl-7">
        <div class="sdm-card h-100">
            <div class="sdm-card-header">
                <div>
                    <h6 class="mb-0 fw-bold"><i class="bi bi-graph-up-arrow text-success me-2"></i>Perkembangan % Kehadiran &amp; Realisasi Kelas per Bulan</h6>
                    <div class="small text-muted">Garis: % Kehadiran Agregat &amp; Rata-Rata Guru Aktif &bull; Batang: Total Realisasi Kelas</div>
                </div>
            </div>
            <div class="p-3">
                <div class="chart-box">
                    <canvas id="chartTrenTahunan"></canvas>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12 col-xl-5">
        <div class="sdm-card h-100">
            <div class="sdm-card-header">
                <div>
                    <h6 class="mb-0 fw-bold"><i class="bi bi-bar-chart-steps text-primary me-2"></i>Perkembangan Klaster Kinerja Guru</h6>
                    <div class="small text-muted">Distribusi guru tiap bulan (Teladan, Monitoring, Risiko, Prioritas)</div>
                </div>
            </div>
            <div class="p-3">
                <div class="chart-box">
                    <canvas id="chartKlasterBulanan"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Resume Analisis Otomatis -->
<div class="sdm-card mb-4">
    <div class="sdm-card-header" style="background:linear-gradient(125deg,#043326 0%,#065f46 100%); color:#fff;">
        <div class="d-flex align-items-center gap-2">
            <i class="fas fa-brain text-warning"></i>
            <div>
                <div class="fw-bold" style="font-size:0.95rem;">Resume Analisis Perkembangan Bulanan &mdash; TA <?= sdm_h($selectedTa) ?></div>
                <div style="font-size:0.74rem; opacity:0.85;">Ringkasan otomatis untuk bahan evaluasi Tim SDM &amp; Kepala Sekolah</div>
            </div>
        </div>
        <span class="badge bg-warning text-dark rounded-pill px-3"><?= $totalGuruTerdaftar ?> Guru Terdaftar</span>
    </div>
    <div class="p-3 p-md-4 bg-light">
        <ul class="mb-0 ps-3 small text-dark" style="line-height:1.7;">
            <?php foreach ($resumeNotes as $note): ?>
                <li class="mb-1"><?= $note ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>

<!-- Tabel Resume 12 Bulan -->
<div class="sdm-card">
    <div class="sdm-card-header">
        <div>
            <h6 class="mb-0 fw-bold"><i class="bi bi-table text-success me-2"></i>Rincian Resume per Bulan (Juli <?= $startYear ?> &ndash; Juni <?= $endYear ?>)</h6>
            <div class="small text-muted">Klik tombol "Buka Rekap" pada bulan tertentu untuk melihat detail per guru &amp; analisis ML bulan tersebut.</div>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-bordered table-hover align-middle mb-0 text-center">
            <thead class="table-dark">
                <tr>
                    <th class="text-start">Bulan</th>
                    <th>Sem.</th>
                    <th>Hari Kerja</th>
                    <th>Guru Aktif</th>
                    <th>Realisasi / Target</th>
                    <th>% Agregat</th>
                    <th>Tren (MoM)</th>
                    <th>Klaster (T / M / R / P)</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($monthlyStats as $ms):
                    $hasData = $ms['hari_kerja'] > 0;
                    $pctColor = $ms['pct_agregat'] >= 80 ? 'text-success' : ($ms['pct_agregat'] >= 60 ? 'text-warning' : 'text-danger');
                ?>
                <tr class="<?= !$hasData ? 'table-light text-muted' : '' ?>">
                    <td class="text-start fw-semibold"><?= sdm_h($ms['label']) ?></td>
                    <td>
                        <span class="badge <?= $ms['semester'] === 'Ganjil' ? 'bg-primary-subtle text-primary' : 'bg-info-subtle text-info' ?> rounded-pill">
                            <?= sdm_h($ms['semester']) ?>
                        </span>
                    </td>
                    <td><?= $hasData ? ($ms['hari_kerja'] . ' hr') : '-' ?></td>
                    <td><?= $hasData ? ($ms['guru_aktif'] . ' / ' . $totalGuruTerdaftar) : '-' ?></td>
                    <td><?= $hasData ? (number_format($ms['total_realisasi']) . ' / ' . number_format(round($ms['total_target']))) : '-' ?></td>
                    <td>
                        <?php if ($hasData): ?>
                            <strong class="<?= $pctColor ?>"><?= number_format($ms['pct_agregat'], 1) ?>%</strong>
                        <?php else: ?>
                            <span>-</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($ms['mom_delta'] !== null): ?>
                            <span class="badge rounded-pill <?= $ms['mom_delta'] > 0 ? 'bg-success-subtle text-success' : ($ms['mom_delta'] < 0 ? 'bg-danger-subtle text-danger' : 'bg-secondary-subtle text-secondary') ?>">
                                <?= ($ms['mom_delta'] > 0 ? '+' : '') . number_format($ms['mom_delta'], 1) ?>%
                            </span>
                        <?php else: ?>
                            <span class="text-muted small">-</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($hasData): ?>
                            <span class="cluster-pill" style="background:#ecfdf5;color:#059669;" title="Teladan (>=85%)"><?= $ms['teladan'] ?></span>
                            <span class="cluster-pill" style="background:#f0f9ff;color:#0284c7;" title="Monitoring (65-84%)"><?= $ms['monitoring'] ?></span>
                            <span class="cluster-pill" style="background:#fffbeb;color:#d97706;" title="Risiko (45-64%)"><?= $ms['risiko'] ?></span>
                            <span class="cluster-pill" style="background:#fef2f2;color:#dc2626;" title="Prioritas (<45%)"><?= $ms['prioritas'] ?></span>
                        <?php else: ?>
                            <span class="text-muted small">-</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <a href="rekap.php?tanggal_mulai=<?= urlencode($ms['tgl_mulai']) ?>&tanggal_akhir=<?= urlencode($ms['tgl_akhir']) ?>" class="btn btn-outline-success btn-sm rounded-pill px-2 py-0" style="font-size:0.75rem;">
                            <i class="bi bi-box-arrow-up-right me-1"></i>Buka Rekap
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="px-3 py-2 bg-light border-top small text-muted">
        Keterangan Klaster:
        <span class="cluster-pill" style="background:#ecfdf5;color:#059669;">T = Teladan (&ge;85%)</span>
        <span class="cluster-pill" style="background:#f0f9ff;color:#0284c7;">M = Monitoring (65&ndash;84%)</span>
        <span class="cluster-pill" style="background:#fffbeb;color:#d97706;">R = Risiko (45&ndash;64%)</span>
        <span class="cluster-pill" style="background:#fef2f2;color:#dc2626;">P = Prioritas (&lt;45%)</span>
    </div>
</div>

<?php
$annualPayload = [
    'ta'              => $selectedTa,
    'avgAgregatTA'    => $avgAgregatTA,
    'totalRealisasi'  => $totalRealisasiTA,
    'totalTarget'     => round($totalTargetTA),
    'totalHariKerja'  => $totalHariKerjaTA,
    'jmlBulanAktif'   => $jmlBulanAktif,
    'trendLabel'      => $trendLabel,
    'trendColor'      => $trendColor,
    'bestMonth'       => $bestMonth,
    'worstMonth'      => $worstMonth,
    'monthlyStats'    => $monthlyStats,
    'resumeNotes'     => $resumeNotes,
    'signatories'     => $signatories,
    'tanggalCetak'    => date('j') . ' ' . ($namaBulan[(int)date('n')] ?? date('F')) . ' ' . date('Y'),
];
$annualJson = json_encode($annualPayload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);

$extraScripts = <<<HTML
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script type="application/json" id="sdmAnnualPayload">{$annualJson}</script>
<script>
(function() {
    const rawEl = document.getElementById('sdmAnnualPayload');
    if (!rawEl) return;
    const data = JSON.parse(rawEl.textContent || '{}');
    const rows = data.monthlyStats || [];

    const labels = rows.map(r => r.short);
    const pctAgregat = rows.map(r => r.hari_kerja > 0 ? r.pct_agregat : null);
    const pctRataGuru = rows.map(r => r.hari_kerja > 0 ? r.pct_rata_guru : null);
    const realisasi = rows.map(r => r.total_realisasi);

    const ctx1 = document.getElementById('chartTrenTahunan');
    if (ctx1 && typeof Chart !== 'undefined') {
        new Chart(ctx1, {
            data: {
                labels,
                datasets: [
                    {
                        type: 'line',
                        label: '% Kehadiran Agregat',
                        data: pctAgregat,
                        borderColor: '#059669',
                        backgroundColor: 'rgba(5, 150, 105, 0.14)',
                        borderWidth: 3,
                        pointRadius: 4,
                        pointBackgroundColor: '#059669',
                        tension: 0.25,
                        spanGaps: true,
                        yAxisID: 'yPct',
                        order: 1
                    },
                    {
                        type: 'line',
                        label: '% Rata-Rata Guru Aktif',
                        data: pctRataGuru,
                        borderColor: '#0284c7',
                        borderDash: [5, 4],
                        borderWidth: 2,
                        pointRadius: 3,
                        pointBackgroundColor: '#0284c7',
                        tension: 0.25,
                        spanGaps: true,
                        yAxisID: 'yPct',
                        order: 2
                    },
                    {
                        type: 'bar',
                        label: 'Total Realisasi (Kelas)',
                        data: realisasi,
                        backgroundColor: 'rgba(16, 185, 129, 0.24)',
                        borderColor: 'rgba(16, 185, 129, 0.6)',
                        borderWidth: 1,
                        borderRadius: 6,
                        yAxisID: 'yKelas',
                        order: 3
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } }
                },
                scales: {
                    yPct: {
                        type: 'linear',
                        position: 'left',
                        min: 0,
                        max: 110,
                        ticks: { callback: v => v + '%' },
                        title: { display: true, text: '% Kehadiran', font: { size: 11, weight: 'bold' } }
                    },
                    yKelas: {
                        type: 'linear',
                        position: 'right',
                        beginAtZero: true,
                        grid: { drawOnChartArea: false },
                        title: { display: true, text: 'Realisasi Kelas', font: { size: 11, weight: 'bold' } }
                    }
                }
            }
        });
    }

    const ctx2 = document.getElementById('chartKlasterBulanan');
    if (ctx2 && typeof Chart !== 'undefined') {
        new Chart(ctx2, {
            type: 'bar',
            data: {
                labels,
                datasets: [
                    { label: 'Teladan (>=85%)', data: rows.map(r => r.teladan), backgroundColor: '#10b981', borderRadius: 3 },
                    { label: 'Monitoring (65-84%)', data: rows.map(r => r.monitoring), backgroundColor: '#38bdf8', borderRadius: 3 },
                    { label: 'Risiko (45-64%)', data: rows.map(r => r.risiko), backgroundColor: '#f59e0b', borderRadius: 3 },
                    { label: 'Prioritas (<45%)', data: rows.map(r => r.prioritas), backgroundColor: '#ef4444', borderRadius: 3 }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom', labels: { boxWidth: 11, font: { size: 11 } } }
                },
                scales: {
                    x: { stacked: true },
                    y: { stacked: true, beginAtZero: true, title: { display: true, text: 'Jumlah Guru', font: { size: 11, weight: 'bold' } } }
                }
            }
        });
    }

    function esc(s) {
        return String(s || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    window.printAnnualReport = function() {
        const c1 = document.getElementById('chartTrenTahunan');
        const c2 = document.getElementById('chartKlasterBulanan');
        const img1 = c1 ? c1.toDataURL('image/png') : '';
        const img2 = c2 ? c2.toDataURL('image/png') : '';
        const sig = data.signatories || {};

        const tbody = rows.map(r => {
            const has = r.hari_kerja > 0;
            const mom = r.mom_delta !== null ? ((r.mom_delta > 0 ? '+' : '') + r.mom_delta.toFixed(1) + '%') : '-';
            return `<tr>
                <td style="text-align:left;"><strong>\${esc(r.label)}</strong></td>
                <td>\${esc(r.semester)}</td>
                <td>\${has ? r.hari_kerja : '-'}</td>
                <td>\${has ? r.guru_aktif : '-'}</td>
                <td>\${has ? (r.total_realisasi + ' / ' + Math.round(r.total_target)) : '-'}</td>
                <td style="font-weight:bold;">\${has ? (r.pct_agregat.toFixed(1) + '%') : '-'}</td>
                <td>\${mom}</td>
                <td>\${has ? (r.teladan + ' / ' + r.monitoring + ' / ' + r.risiko + ' / ' + r.prioritas) : '-'}</td>
            </tr>`;
        }).join('');

        const notesHtml = (data.resumeNotes || []).map(n => `<li>\${n}</li>`).join('');

        const win = window.open('', '_blank', 'width=940,height=800');
        if (!win) { alert('Izinkan popup browser untuk mencetak laporan.'); return; }
        win.document.write(`<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Resume Analisis Tahun Ajaran \${esc(data.ta)}</title>
<style>
  @page { size: 215mm 330mm; margin: 10mm 13mm; }
  body { font-family: "Times New Roman", serif; color:#000; margin:0; padding:10px; background:#fff; font-size:9.8pt; -webkit-print-color-adjust:exact; print-color-adjust:exact; }
  .kop { text-align:center; border-bottom:3px double #000; padding-bottom:6px; margin-bottom:10px; }
  .kop h3 { margin:0; font-size:14pt; text-transform:uppercase; }
  .kop p { margin:2px 0 0; font-size:9pt; }
  .judul { text-align:center; margin-bottom:10px; }
  .judul h4 { margin:0; font-size:11.5pt; text-decoration:underline; text-transform:uppercase; }
  .kpi-grid { display:grid; grid-template-columns:repeat(4,1fr); gap:8px; margin-bottom:10px; }
  .kpi { border:1px solid #000; padding:5px 7px; text-align:center; background:#f8fafc; }
  .kpi .lbl { font-size:7.8pt; text-transform:uppercase; color:#475569; font-family:Arial,sans-serif; }
  .kpi .val { font-size:11pt; font-weight:bold; margin-top:2px; }
  .sec-title { font-weight:bold; font-size:10pt; margin:8px 0 4px; border-left:4px solid #065f46; padding-left:7px; }
  .charts { display:grid; grid-template-columns:1.25fr 1fr; gap:10px; margin-bottom:8px; }
  .chart-card { border:1px solid #000; padding:6px; text-align:center; }
  .chart-card img { width:100%; height:auto; max-height:175px; object-fit:contain; }
  .box { border:1px solid #000; padding:6px 10px; margin-bottom:8px; background:#fafafa; font-size:9.2pt; }
  .box ul { margin:0; padding-left:16px; }
  table.tbl { width:100%; border-collapse:collapse; font-size:8.8pt; margin-bottom:10px; }
  table.tbl th, table.tbl td { border:1px solid #000; padding:3px 5px; text-align:center; }
  table.tbl th { background:#f1f5f9; }
  .ttd { width:100%; margin-top:12px; font-size:10pt; }
  .ttd td { width:50%; text-align:center; vertical-align:top; }
  .ttd-sp { height:46px; }
</style>
</head>
<body>
  <div class="kop">
    <h3>SMK NEGERI 1 CIKAMPEK</h3>
    <p>Laporan Resume Analisis Perkembangan Kehadiran &amp; Kinerja Guru per Bulan</p>
  </div>
  <div class="judul">
    <h4>GRAFIK RESUME ANALISIS TAHUN AJARAN \${esc(data.ta)}</h4>
  </div>
  <div class="kpi-grid">
    <div class="kpi"><div class="lbl">Capaian Agregat</div><div class="val" style="color:#059669;">\${Number(data.avgAgregatTA || 0).toFixed(1)}%</div></div>
    <div class="kpi"><div class="lbl">Realisasi / Target</div><div class="val">\${data.totalRealisasi} / \${data.totalTarget}</div></div>
    <div class="kpi"><div class="lbl">Arah Tren</div><div class="val" style="color:\${data.trendColor};font-size:9.5pt;">\${esc(data.trendLabel)}</div></div>
    <div class="kpi"><div class="lbl">Bulan Aktif</div><div class="val">\${data.jmlBulanAktif} Bulan (\${data.totalHariKerja} hr)</div></div>
  </div>
  <div class="sec-title">1. Grafik Perkembangan Kehadiran &amp; Klaster Kinerja Bulanan</div>
  <div class="charts">
    <div class="chart-card"><div style="font-size:8.5pt;font-weight:bold;margin-bottom:3px;">Tren % Kehadiran &amp; Realisasi Kelas</div>\${img1 ? `<img src="\${img1}">` : ''}</div>
    <div class="chart-card"><div style="font-size:8.5pt;font-weight:bold;margin-bottom:3px;">Komposisi Klaster Kinerja Guru</div>\${img2 ? `<img src="\${img2}">` : ''}</div>
  </div>
  <div class="sec-title">2. Ringkasan Analisis Perkembangan</div>
  <div class="box"><ul>\${notesHtml}</ul></div>
  <div class="sec-title">3. Tabel Resume Bulanan (Juli &ndash; Juni)</div>
  <table class="tbl">
    <thead>
      <tr>
        <th style="text-align:left;">Bulan</th>
        <th>Sem.</th>
        <th>Hr Kerja</th>
        <th>Guru Aktif</th>
        <th>Realisasi / Target</th>
        <th>% Agregat</th>
        <th>MoM</th>
        <th>Klaster (T/M/R/P)</th>
      </tr>
    </thead>
    <tbody>\${tbody}</tbody>
  </table>
  <table class="ttd">
    <tr>
      <td>Mengetahui,<br>Kepala SMK Negeri 1 Cikampek<div class="ttd-sp"></div><strong><u>\${esc(sig.kepsek_nama || '........................................')}</u></strong>\${sig.kepsek_nip ? `<br><span style="font-size:9pt;">NIP. \${esc(sig.kepsek_nip)}</span>` : ''}</td>
      <td>Cikampek, \${esc(data.tanggalCetak || '')}<br>\${esc(sig.pelapor_jabatan || 'Tim SDM')}<div class="ttd-sp"></div><strong><u>\${esc(sig.pelapor_nama || '........................................')}</u></strong>\${sig.pelapor_nip ? `<br><span style="font-size:9pt;">NIP. \${esc(sig.pelapor_nip)}</span>` : ''}</td>
    </tr>
  </table>
  <script>window.onload = function(){ window.print(); };<\/script>
</body>
</html>`);
        win.document.close();
    };
})();
</script>
HTML;

sdm_render_layout_end($extraScripts);
