<?php
/**
 * Hubin — Resume Kehadiran Murid PKL (Data GPS Lokasi Industri & Foto Selfie Siswa)
 */
date_default_timezone_set('Asia/Jakarta');
session_start();
include '../config/koneksi.php';
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/../includes/pkl_monitoring_db.php';

hubin_require_auth();
pkl_monitoring_ensure_tables($conn);

$today        = date('Y-m-d');
$defaultStart = date('Y-m-01');

$tgl_mulai     = (isset($_GET['tgl_mulai']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['tgl_mulai'])) ? $_GET['tgl_mulai'] : $defaultStart;
$tgl_selesai   = (isset($_GET['tgl_selesai']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['tgl_selesai'])) ? $_GET['tgl_selesai'] : $today;
$id_perusahaan = isset($_GET['id_perusahaan']) ? (int)$_GET['id_perusahaan'] : 0;
$id_kelas      = isset($_GET['id_kelas']) ? (int)$_GET['id_kelas'] : 0;
$id_guru       = isset($_GET['id_guru']) ? (int)$_GET['id_guru'] : 0;
$status_absen  = isset($_GET['status']) && in_array($_GET['status'], ['hadir', 'izin', 'sakit'], true) ? $_GET['status'] : '';
$status_val    = isset($_GET['validasi']) && in_array($_GET['validasi'], ['menunggu', 'disetujui', 'ditolak'], true) ? $_GET['validasi'] : '';
$cari          = trim((string)($_GET['cari'] ?? ''));
$view_mode     = (isset($_GET['view']) && $_GET['view'] === 'rekap') ? 'rekap' : 'log';

// Helper buat URL Google Maps dari teks lokasi/koordinat GPS
function hubin_maps_url(?string $lokasi): string
{
    $loc = trim((string)$lokasi);
    if ($loc === '') return '';
    if (preg_match('/(-?\d{1,3}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)/', $loc, $m)) {
        return 'https://www.google.com/maps?q=' . rawurlencode($m[1] . ',' . $m[2]);
    }
    return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($loc);
}

// Daftar filter dropdown
$perusahaan_list = [];
if ($rp = @$conn->query("SELECT id_perusahaan, nama_perusahaan FROM perusahaan ORDER BY nama_perusahaan ASC")) {
    while ($r = $rp->fetch_assoc()) $perusahaan_list[] = $r;
}
$kelas_list = [];
if ($rk = @$conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas ASC")) {
    while ($r = $rk->fetch_assoc()) $kelas_list[] = $r;
}
$guru_list = [];
if ($rg = @$conn->query("
    SELECT DISTINCT g.id_guru, g.nama_guru
    FROM data_pkl dp
    INNER JOIN guru g ON g.id_guru = dp.id_guru
    ORDER BY g.nama_guru ASC
")) {
    while ($r = $rg->fetch_assoc()) $guru_list[] = $r;
}

// Query Log Kehadiran PKL (Selfie & GPS)
$where = ["pa.tanggal BETWEEN ? AND ?"];
$params = [$tgl_mulai, $tgl_selesai];
$types = 'ss';

if ($id_perusahaan > 0) {
    $where[] = "dp.id_perusahaan = ?";
    $params[] = $id_perusahaan;
    $types .= 'i';
}
if ($id_kelas > 0) {
    $where[] = "s.id_kelas = ?";
    $params[] = $id_kelas;
    $types .= 'i';
}
if ($id_guru > 0) {
    $where[] = "dp.id_guru = ?";
    $params[] = $id_guru;
    $types .= 'i';
}
if ($status_absen !== '') {
    $where[] = "pa.status = ?";
    $params[] = $status_absen;
    $types .= 's';
}
if ($status_val !== '') {
    $where[] = "pa.status_validasi = ?";
    $params[] = $status_val;
    $types .= 's';
}
if ($cari !== '') {
    $where[] = "(s.nama_siswa LIKE ? OR s.nis LIKE ? OR p.nama_perusahaan LIKE ? OR pa.lokasi LIKE ?)";
    $like = '%' . $cari . '%';
    $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $like;
    $types .= 'ssss';
}

$sqlLog = "
    SELECT pa.id_absen, pa.id_pkl, pa.id_siswa, pa.tanggal, pa.waktu_absen, pa.status,
           pa.foto_selfie, pa.keterangan, pa.lokasi, pa.catatan_pembimbing, pa.status_validasi,
           s.nama_siswa, s.nis, k.nama_kelas,
           p.nama_perusahaan, p.alamat AS alamat_perusahaan,
           g.nama_guru AS nama_pembimbing
    FROM pkl_absensi pa
    LEFT JOIN tb_siswa s ON s.id_siswa = pa.id_siswa
    LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
    LEFT JOIN data_pkl dp ON dp.id_pkl = (
        CASE WHEN pa.id_pkl > 0 THEN pa.id_pkl
             ELSE (SELECT d2.id_pkl FROM data_pkl d2 WHERE d2.id_siswa = pa.id_siswa ORDER BY d2.mulai DESC LIMIT 1)
        END
    )
    LEFT JOIN perusahaan p ON p.id_perusahaan = dp.id_perusahaan AND dp.id_perusahaan > 0
    LEFT JOIN guru g ON g.id_guru = dp.id_guru
    WHERE " . implode(' AND ', $where) . "
    ORDER BY pa.tanggal DESC, pa.waktu_absen DESC
    LIMIT 600
";

$absensi_rows = [];
if ($st = $conn->prepare($sqlLog)) {
    $st->bind_param($types, ...$params);
    if ($st->execute()) {
        $res = $st->get_result();
        while ($row = $res->fetch_assoc()) {
            $absensi_rows[] = $row;
        }
    }
    $st->close();
}

// Hitung KPI & Rekap per Murid
$kpi_total     = count($absensi_rows);
$kpi_hadir     = 0;
$kpi_izin      = 0;
$kpi_sakit     = 0;
$kpi_gps       = 0;
$kpi_selfie    = 0;
$kpi_disetujui = 0;
$rekap_siswa   = [];

foreach ($absensi_rows as $r) {
    $stA = strtolower((string)($r['status'] ?? ''));
    if ($stA === 'hadir') $kpi_hadir++;
    elseif ($stA === 'izin') $kpi_izin++;
    elseif ($stA === 'sakit') $kpi_sakit++;

    if (!empty(trim((string)($r['lokasi'] ?? '')))) $kpi_gps++;
    if (!empty(trim((string)($r['foto_selfie'] ?? '')))) $kpi_selfie++;
    if (($r['status_validasi'] ?? '') === 'disetujui') $kpi_disetujui++;

    $sid = (int)$r['id_siswa'];
    if (!isset($rekap_siswa[$sid])) {
        $rekap_siswa[$sid] = [
            'id_siswa'        => $sid,
            'nama_siswa'      => $r['nama_siswa'] ?? '-',
            'nis'             => $r['nis'] ?? '-',
            'nama_kelas'      => $r['nama_kelas'] ?? '-',
            'nama_perusahaan' => $r['nama_perusahaan'] ?? '-',
            'nama_pembimbing' => $r['nama_pembimbing'] ?? '-',
            'hadir'           => 0,
            'izin'            => 0,
            'sakit'           => 0,
            'total'           => 0,
            'last_tanggal'    => $r['tanggal'] ?? '',
            'last_waktu'      => $r['waktu_absen'] ?? '',
            'last_lokasi'     => $r['lokasi'] ?? '',
            'last_foto'       => $r['foto_selfie'] ?? '',
        ];
    }
    $rekap_siswa[$sid]['total']++;
    if ($stA === 'hadir') $rekap_siswa[$sid]['hadir']++;
    elseif ($stA === 'izin') $rekap_siswa[$sid]['izin']++;
    elseif ($stA === 'sakit') $rekap_siswa[$sid]['sakit']++;
    if ($rekap_siswa[$sid]['last_foto'] === '' && !empty($r['foto_selfie'])) {
        $rekap_siswa[$sid]['last_foto'] = $r['foto_selfie'];
    }
    if ($rekap_siswa[$sid]['last_lokasi'] === '' && !empty($r['lokasi'])) {
        $rekap_siswa[$sid]['last_lokasi'] = $r['lokasi'];
    }
}
usort($rekap_siswa, fn($a, $b) => strcmp($a['nama_kelas'] . $a['nama_siswa'], $b['nama_kelas'] . $b['nama_siswa']));

// Export CSV
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="resume_kehadiran_pkl_' . $tgl_mulai . '_sd_' . $tgl_selesai . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($out, ['No', 'Tanggal', 'Jam Absen', 'NIS', 'Nama Siswa', 'Kelas', 'Perusahaan / DUDI', 'Guru Pembimbing', 'Status', 'Lokasi GPS', 'Link Maps', 'Foto Selfie', 'Status Validasi', 'Catatan Pembimbing']);
    $no = 1;
    foreach ($absensi_rows as $r) {
        fputcsv($out, [
            $no++,
            $r['tanggal'] ?? '',
            $r['waktu_absen'] ? date('H:i', strtotime($r['waktu_absen'])) : '-',
            $r['nis'] ?? '-',
            $r['nama_siswa'] ?? '-',
            $r['nama_kelas'] ?? '-',
            $r['nama_perusahaan'] ?? '-',
            $r['nama_pembimbing'] ?? '-',
            strtoupper((string)($r['status'] ?? '-')),
            $r['lokasi'] ?: '-',
            hubin_maps_url($r['lokasi'] ?? ''),
            $r['foto_selfie'] ?: '-',
            strtoupper((string)($r['status_validasi'] ?? 'menunggu')),
            $r['catatan_pembimbing'] ?: '-',
        ]);
    }
    fclose($out);
    exit;
}

$extraHead = <<<'HTML'
<style>
    .pkl-selfie-thumb {
        width: 56px;
        height: 56px;
        object-fit: cover;
        border-radius: 12px;
        border: 2px solid #e2e8f0;
        cursor: zoom-in;
        transition: transform .18s ease, box-shadow .18s ease;
    }
    .pkl-selfie-thumb:hover {
        transform: scale(1.08);
        box-shadow: 0 6px 16px rgba(6, 95, 70, .25);
        border-color: #059669;
    }
    .gps-chip {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        background: #ecfdf5;
        color: #065f46;
        border: 1px solid #a7f3d0;
        border-radius: 999px;
        padding: 3px 10px;
        font-size: 0.74rem;
        font-weight: 600;
        text-decoration: none;
    }
    .gps-chip:hover { background: #065f46; color: #fff; }
</style>
HTML;

hubin_render_layout_start('Resume Kehadiran Murid PKL (GPS & Selfie)', 'laporan_kehadiran_pkl.php', $extraHead);
?>

<div class="hubin-card mb-4">
    <div class="hubin-card-head flex-wrap gap-2" style="background: linear-gradient(125deg, #043326 0%, #065f46 60%, #0f766e 100%); color:#fff;">
        <div>
            <h5 class="fw-bold mb-1"><i class="bi bi-geo-alt-fill text-warning me-2"></i>Resume Kehadiran Murid PKL (GPS Lokasi Industri &amp; Foto Selfie)</h5>
            <div class="small opacity-75">Periode <?= hubin_tgl_indo($tgl_mulai) ?> s.d. <?= hubin_tgl_indo($tgl_selesai) ?> &bull; Monitoring kehadiran seluruh peserta PKL beserta bukti foto selfie &amp; titik GPS.</div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="laporan_jurnal_pkl.php" class="btn btn-light text-success btn-sm rounded-3 fw-bold px-3">
                <i class="bi bi-journal-richtext me-1"></i> Jurnal &amp; Laporan PKL
            </a>
            <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'csv'])) ?>" class="btn btn-warning text-dark btn-sm rounded-3 fw-bold px-3">
                <i class="bi bi-file-earmark-spreadsheet me-1"></i> Export CSV
            </a>
        </div>
    </div>

    <!-- Filter -->
    <div class="p-3 border-bottom bg-light">
        <form method="GET" action="laporan_kehadiran_pkl.php" class="row g-2 align-items-end">
            <input type="hidden" name="view" value="<?= hubin_h($view_mode) ?>">
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Tgl Mulai</label>
                <input type="date" name="tgl_mulai" class="form-control form-control-sm" value="<?= hubin_h($tgl_mulai) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Tgl Selesai</label>
                <input type="date" name="tgl_selesai" class="form-control form-control-sm" value="<?= hubin_h($tgl_selesai) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Perusahaan / DUDI</label>
                <select name="id_perusahaan" class="form-select form-select-sm">
                    <option value="0">Semua DUDI</option>
                    <?php foreach ($perusahaan_list as $p): ?>
                        <option value="<?= (int)$p['id_perusahaan'] ?>" <?= $id_perusahaan === (int)$p['id_perusahaan'] ? 'selected' : '' ?>><?= hubin_h($p['nama_perusahaan']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Kelas</label>
                <select name="id_kelas" class="form-select form-select-sm">
                    <option value="0">Semua Kelas</option>
                    <?php foreach ($kelas_list as $k): ?>
                        <option value="<?= (int)$k['id_kelas'] ?>" <?= $id_kelas === (int)$k['id_kelas'] ? 'selected' : '' ?>><?= hubin_h($k['nama_kelas']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Pembimbing</label>
                <select name="id_guru" class="form-select form-select-sm">
                    <option value="0">Semua Pembimbing</option>
                    <?php foreach ($guru_list as $g): ?>
                        <option value="<?= (int)$g['id_guru'] ?>" <?= $id_guru === (int)$g['id_guru'] ? 'selected' : '' ?>><?= hubin_h($g['nama_guru']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">Semua Status</option>
                    <option value="hadir" <?= $status_absen === 'hadir' ? 'selected' : '' ?>>Hadir</option>
                    <option value="izin" <?= $status_absen === 'izin' ? 'selected' : '' ?>>Izin</option>
                    <option value="sakit" <?= $status_absen === 'sakit' ? 'selected' : '' ?>>Sakit</option>
                </select>
            </div>
            <div class="col-12 col-md-4">
                <input type="search" name="cari" class="form-control form-control-sm" value="<?= hubin_h($cari) ?>" placeholder="Cari nama siswa / NIS / DUDI / titik GPS...">
            </div>
            <div class="col-6 col-md-2">
                <select name="validasi" class="form-select form-select-sm">
                    <option value="">Semua Validasi</option>
                    <option value="menunggu" <?= $status_val === 'menunggu' ? 'selected' : '' ?>>Menunggu</option>
                    <option value="disetujui" <?= $status_val === 'disetujui' ? 'selected' : '' ?>>Disetujui</option>
                    <option value="ditolak" <?= $status_val === 'ditolak' ? 'selected' : '' ?>>Ditolak</option>
                </select>
            </div>
            <div class="col-6 col-md-auto">
                <button type="submit" class="btn btn-success btn-sm px-3 fw-semibold"><i class="bi bi-funnel-fill me-1"></i>Filter</button>
                <a href="laporan_kehadiran_pkl.php" class="btn btn-outline-secondary btn-sm px-3">Reset</a>
            </div>
        </form>
    </div>

    <!-- 4 KPI -->
    <div class="p-3">
        <div class="row g-3">
            <div class="col-6 col-lg-3">
                <div class="border rounded-4 p-3 bg-white h-100">
                    <div class="small text-muted fw-bold text-uppercase" style="font-size:0.7rem;">Total Catatan Absen</div>
                    <div class="fs-3 fw-bold text-dark mt-1"><?= number_format($kpi_total) ?></div>
                    <div class="small text-muted"><?= count($rekap_siswa) ?> murid tercatat</div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="border border-success-subtle rounded-4 p-3 bg-white h-100">
                    <div class="small text-success fw-bold text-uppercase" style="font-size:0.7rem;">Hadir di DUDI</div>
                    <div class="fs-3 fw-bold text-success mt-1"><?= number_format($kpi_hadir) ?></div>
                    <div class="small text-muted">Izin: <?= $kpi_izin ?> &bull; Sakit: <?= $kpi_sakit ?></div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="border border-primary-subtle rounded-4 p-3 bg-white h-100">
                    <div class="small text-primary fw-bold text-uppercase" style="font-size:0.7rem;">Terlampir GPS &amp; Selfie</div>
                    <div class="fs-3 fw-bold text-primary mt-1"><?= number_format($kpi_gps) ?> <span class="fs-6 text-muted">GPS</span></div>
                    <div class="small text-muted"><?= number_format($kpi_selfie) ?> foto selfie terunggah</div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="border border-warning-subtle rounded-4 p-3 bg-white h-100">
                    <div class="small text-warning-emphasis fw-bold text-uppercase" style="font-size:0.7rem;">Validasi Pembimbing</div>
                    <div class="fs-3 fw-bold text-warning mt-1"><?= number_format($kpi_disetujui) ?></div>
                    <div class="small text-muted">Disetujui dari <?= number_format($kpi_total) ?> absen</div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Switcher Mode Tampilan -->
<ul class="nav nav-pills mb-3 gap-2">
    <li class="nav-item">
        <a class="nav-link rounded-pill fw-semibold <?= $view_mode === 'log' ? 'active bg-success' : 'bg-white border text-dark' ?>" href="?<?= http_build_query(array_merge($_GET, ['view' => 'log'])) ?>">
            <i class="bi bi-camera-fill me-1"></i> Log Kehadiran (GPS &amp; Foto Selfie) <span class="badge bg-light text-dark ms-1"><?= count($absensi_rows) ?></span>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link rounded-pill fw-semibold <?= $view_mode === 'rekap' ? 'active bg-success' : 'bg-white border text-dark' ?>" href="?<?= http_build_query(array_merge($_GET, ['view' => 'rekap'])) ?>">
            <i class="bi bi-people-fill me-1"></i> Rekap per Murid PKL <span class="badge bg-light text-dark ms-1"><?= count($rekap_siswa) ?></span>
        </a>
    </li>
</ul>

<?php if ($view_mode === 'log'): ?>
<div class="hubin-card">
    <div class="table-responsive">
        <table class="table hubin-table table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr>
                    <th style="width:45px;" class="text-center">No</th>
                    <th>Tanggal &amp; Jam</th>
                    <th>Murid &amp; Kelas</th>
                    <th>Lokasi Industri (DUDI) &amp; GPS</th>
                    <th class="text-center">Foto Selfie</th>
                    <th class="text-center">Status</th>
                    <th class="text-center">Validasi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($absensi_rows)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-5">Belum ada data kehadiran PKL pada periode dan filter yang dipilih.</td></tr>
                <?php else: ?>
                    <?php $no = 1; foreach ($absensi_rows as $r):
                        $stA = strtolower((string)($r['status'] ?? 'hadir'));
                        $stCls = $stA === 'hadir' ? 'bg-success' : ($stA === 'izin' ? 'bg-warning text-dark' : 'bg-info text-dark');
                        $valSt = strtolower((string)($r['status_validasi'] ?? 'menunggu'));
                        $valCls = $valSt === 'disetujui' ? 'bg-success-subtle text-success' : ($valSt === 'ditolak' ? 'bg-danger-subtle text-danger' : 'bg-warning-subtle text-warning-emphasis');
                        $fotoRel = ltrim((string)($r['foto_selfie'] ?? ''), '/');
                        $fotoSrc = $fotoRel !== '' ? ('../' . $fotoRel) : '';
                        $mapsUrl = hubin_maps_url($r['lokasi'] ?? '');
                        $jamAbs = !empty($r['waktu_absen']) ? date('H:i', strtotime($r['waktu_absen'])) : '-';
                    ?>
                    <tr>
                        <td class="text-center text-muted"><?= $no++ ?></td>
                        <td class="text-nowrap">
                            <div class="fw-bold text-dark"><?= hubin_tgl_indo($r['tanggal'] ?? '') ?></div>
                            <div class="text-muted" style="font-size:0.75rem;"><i class="bi bi-clock me-1"></i><?= hubin_h($jamAbs) ?> WIB</div>
                        </td>
                        <td>
                            <div class="fw-bold text-dark"><?= hubin_h($r['nama_siswa'] ?? '-') ?></div>
                            <div class="text-muted" style="font-size:0.75rem;">
                                <?= hubin_h($r['nama_kelas'] ?? '-') ?>
                                <?php if (!empty($r['nis'])): ?> &bull; NIS: <?= hubin_h($r['nis']) ?><?php endif; ?>
                            </div>
                            <?php if (!empty($r['nama_pembimbing'])): ?>
                                <div class="text-muted" style="font-size:0.72rem;">Pembimbing: <strong><?= hubin_h($r['nama_pembimbing']) ?></strong></div>
                            <?php endif; ?>
                        </td>
                        <td style="max-width:290px;">
                            <div class="fw-semibold text-dark"><i class="bi bi-building text-success me-1"></i><?= hubin_h($r['nama_perusahaan'] ?: '-') ?></div>
                            <?php if (!empty($r['lokasi'])): ?>
                                <div class="text-muted mt-1" style="font-size:0.74rem; word-break:break-word;">
                                    <i class="bi bi-geo-alt-fill text-danger me-1"></i><?= hubin_h($r['lokasi']) ?>
                                </div>
                                <?php if ($mapsUrl !== ''): ?>
                                    <a href="<?= hubin_h($mapsUrl) ?>" target="_blank" rel="noopener" class="gps-chip mt-1">
                                        <i class="bi bi-map-fill"></i> Buka Google Maps
                                    </a>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="text-muted" style="font-size:0.74rem;">Koordinat GPS tidak tercatat</span>
                            <?php endif; ?>
                            <?php if (!empty($r['keterangan'])): ?>
                                <div class="text-secondary fst-italic mt-1" style="font-size:0.73rem;">Ket: <?= hubin_h($r['keterangan']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <?php if ($fotoSrc !== ''): ?>
                                <img src="<?= hubin_h($fotoSrc) ?>" alt="Selfie <?= hubin_h($r['nama_siswa'] ?? '') ?>" class="pkl-selfie-thumb" loading="lazy"
                                     onclick="openSelfiePreview(this.src, <?= hubin_h(json_encode(($r['nama_siswa'] ?? '-') . ' (' . ($r['nama_kelas'] ?? '-') . ')')) ?>, <?= hubin_h(json_encode(hubin_tgl_indo($r['tanggal'] ?? '') . ' • ' . $jamAbs . ' WIB • ' . ($r['nama_perusahaan'] ?? '-'))) ?>, <?= hubin_h(json_encode($r['lokasi'] ?? '')) ?>, <?= hubin_h(json_encode($mapsUrl)) ?>)">
                            <?php else: ?>
                                <span class="badge bg-light text-muted border">Tanpa Foto</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <span class="badge rounded-pill <?= $stCls ?> px-3"><?= strtoupper(hubin_h($stA)) ?></span>
                        </td>
                        <td class="text-center">
                            <span class="badge rounded-pill <?= $valCls ?> px-3"><?= ucfirst(hubin_h($valSt)) ?></span>
                            <?php if (!empty($r['catatan_pembimbing'])): ?>
                                <div class="text-muted mt-1" style="font-size:0.72rem; max-width:170px; margin:auto;"><?= hubin_h($r['catatan_pembimbing']) ?></div>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php else: ?>
<div class="hubin-card">
    <div class="table-responsive">
        <table class="table hubin-table table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr>
                    <th style="width:45px;" class="text-center">No</th>
                    <th>Murid &amp; Kelas</th>
                    <th>Perusahaan / DUDI &amp; Pembimbing</th>
                    <th class="text-center">Hadir</th>
                    <th class="text-center">Izin</th>
                    <th class="text-center">Sakit</th>
                    <th>GPS Terakhir</th>
                    <th class="text-center">Selfie Terakhir</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rekap_siswa)): ?>
                    <tr><td colspan="8" class="text-center text-muted py-5">Belum ada data rekap murid PKL pada periode ini.</td></tr>
                <?php else: ?>
                    <?php $no = 1; foreach ($rekap_siswa as $rs):
                        $fotoRel = ltrim((string)($rs['last_foto'] ?? ''), '/');
                        $fotoSrc = $fotoRel !== '' ? ('../' . $fotoRel) : '';
                        $mapsUrl = hubin_maps_url($rs['last_lokasi'] ?? '');
                    ?>
                    <tr>
                        <td class="text-center text-muted"><?= $no++ ?></td>
                        <td>
                            <div class="fw-bold text-dark"><?= hubin_h($rs['nama_siswa']) ?></div>
                            <div class="text-muted" style="font-size:0.75rem;"><?= hubin_h($rs['nama_kelas']) ?> &bull; NIS: <?= hubin_h($rs['nis']) ?></div>
                        </td>
                        <td>
                            <div class="fw-semibold text-dark"><?= hubin_h($rs['nama_perusahaan']) ?></div>
                            <div class="text-muted" style="font-size:0.74rem;">Pembimbing: <?= hubin_h($rs['nama_pembimbing']) ?></div>
                        </td>
                        <td class="text-center"><span class="badge bg-success-subtle text-success rounded-pill px-3 fw-bold"><?= (int)$rs['hadir'] ?></span></td>
                        <td class="text-center"><span class="badge bg-warning-subtle text-warning-emphasis rounded-pill px-3"><?= (int)$rs['izin'] ?></span></td>
                        <td class="text-center"><span class="badge bg-info-subtle text-info-emphasis rounded-pill px-3"><?= (int)$rs['sakit'] ?></span></td>
                        <td style="max-width:240px;">
                            <?php if (!empty($rs['last_lokasi'])): ?>
                                <div class="text-muted" style="font-size:0.73rem;"><?= hubin_h($rs['last_lokasi']) ?></div>
                                <?php if ($mapsUrl !== ''): ?>
                                    <a href="<?= hubin_h($mapsUrl) ?>" target="_blank" rel="noopener" class="gps-chip mt-1"><i class="bi bi-map-fill"></i> Maps</a>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="text-muted small">-</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <?php if ($fotoSrc !== ''): ?>
                                <img src="<?= hubin_h($fotoSrc) ?>" alt="Selfie" class="pkl-selfie-thumb" loading="lazy"
                                     onclick="openSelfiePreview(this.src, <?= hubin_h(json_encode($rs['nama_siswa'] . ' (' . $rs['nama_kelas'] . ')')) ?>, <?= hubin_h(json_encode(hubin_tgl_indo($rs['last_tanggal']) . ' • ' . $rs['nama_perusahaan'])) ?>, <?= hubin_h(json_encode($rs['last_lokasi'])) ?>, <?= hubin_h(json_encode($mapsUrl)) ?>)">
                            <?php else: ?>
                                <span class="text-muted small">-</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- Modal Preview Foto Selfie & GPS -->
<div class="modal fade" id="modalSelfiePreview" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content rounded-4 overflow-hidden">
            <div class="modal-header bg-dark text-white">
                <div>
                    <h6 class="modal-title fw-bold mb-0" id="selfieModalTitle">Foto Selfie Kehadiran PKL</h6>
                    <div class="small opacity-75" id="selfieModalSub"></div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-center bg-light p-3">
                <img id="selfieModalImg" src="" alt="Preview Foto Selfie" class="img-fluid rounded-3 shadow-sm" style="max-height:68vh; object-fit:contain;">
                <div class="mt-3 small text-muted" id="selfieModalGps"></div>
            </div>
        </div>
    </div>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
function openSelfiePreview(src, title, sub, lokasi, mapsUrl) {
    document.getElementById('selfieModalImg').src = src;
    document.getElementById('selfieModalTitle').textContent = title || 'Foto Selfie Kehadiran PKL';
    document.getElementById('selfieModalSub').textContent = sub || '';
    const gpsEl = document.getElementById('selfieModalGps');
    if (lokasi) {
        gpsEl.innerHTML = '<i class="bi bi-geo-alt-fill text-danger me-1"></i>' + lokasi.replace(/</g, '&lt;') +
            (mapsUrl ? ' &nbsp;<a href="' + mapsUrl + '" target="_blank" rel="noopener" class="btn btn-sm btn-success rounded-pill px-3 ms-1"><i class="bi bi-map-fill me-1"></i>Buka Google Maps</a>' : '');
    } else {
        gpsEl.textContent = 'Koordinat GPS tidak tercatat.';
    }
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalSelfiePreview')).show();
}
</script>
HTML;

hubin_render_layout_end($extraScripts);
