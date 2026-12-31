<?php
/**
 * Hubin — Resume Pengiriman Jurnal, Foto Kegiatan, dan Laporan PKL Siswa
 * (Menampilkan seluruh jurnal harian, dokumentasi foto kegiatan, dan file laporan PKL se-sekolah
 *  seperti yang ada pada menu Guru Pembimbing PKL).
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

$tab           = (isset($_GET['tab']) && $_GET['tab'] === 'laporan') ? 'laporan' : 'jurnal';
$tgl_mulai     = (isset($_GET['tgl_mulai']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['tgl_mulai'])) ? $_GET['tgl_mulai'] : $defaultStart;
$tgl_selesai   = (isset($_GET['tgl_selesai']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['tgl_selesai'])) ? $_GET['tgl_selesai'] : $today;
$id_perusahaan = isset($_GET['id_perusahaan']) ? (int)$_GET['id_perusahaan'] : 0;
$id_kelas      = isset($_GET['id_kelas']) ? (int)$_GET['id_kelas'] : 0;
$id_guru       = isset($_GET['id_guru']) ? (int)$_GET['id_guru'] : 0;
$status_val    = isset($_GET['validasi']) && in_array($_GET['validasi'], ['menunggu', 'disetujui', 'revisi'], true) ? $_GET['validasi'] : '';
$cari          = trim((string)($_GET['cari'] ?? ''));

// Dropdown filter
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

// =========================================================================
// 1. QUERY JURNAL HARIAN & FOTO KEGIATAN (pkl_jurnal)
// =========================================================================
$wJ = ["pj.tanggal BETWEEN ? AND ?"];
$pJ = [$tgl_mulai, $tgl_selesai];
$tJ = 'ss';

if ($id_perusahaan > 0) { $wJ[] = "dp.id_perusahaan = ?"; $pJ[] = $id_perusahaan; $tJ .= 'i'; }
if ($id_kelas > 0)      { $wJ[] = "s.id_kelas = ?";       $pJ[] = $id_kelas;      $tJ .= 'i'; }
if ($id_guru > 0)       { $wJ[] = "dp.id_guru = ?";       $pJ[] = $id_guru;       $tJ .= 'i'; }
if ($status_val !== '') { $wJ[] = "pj.status_validasi = ?"; $pJ[] = $status_val;  $tJ .= 's'; }
if ($cari !== '') {
    $wJ[] = "(s.nama_siswa LIKE ? OR s.nis LIKE ? OR p.nama_perusahaan LIKE ? OR pj.judul_kegiatan LIKE ? OR pj.kegiatan_harian LIKE ?)";
    $lk = '%' . $cari . '%';
    array_push($pJ, $lk, $lk, $lk, $lk, $lk);
    $tJ .= 'sssss';
}

$sqlJurnal = "
    SELECT pj.id_jurnal, pj.id_pkl, pj.id_siswa, pj.tanggal, pj.judul_kegiatan, pj.kegiatan_harian,
           pj.foto_kegiatan, pj.catatan_pembimbing, pj.status_validasi, pj.created_at,
           s.nama_siswa, s.nis, k.nama_kelas,
           p.nama_perusahaan, g.nama_guru AS nama_pembimbing
    FROM pkl_jurnal pj
    LEFT JOIN tb_siswa s ON s.id_siswa = pj.id_siswa
    LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
    LEFT JOIN data_pkl dp ON dp.id_pkl = (
        CASE WHEN pj.id_pkl > 0 THEN pj.id_pkl
             ELSE (SELECT d2.id_pkl FROM data_pkl d2 WHERE d2.id_siswa = pj.id_siswa ORDER BY d2.mulai DESC LIMIT 1)
        END
    )
    LEFT JOIN perusahaan p ON p.id_perusahaan = dp.id_perusahaan AND dp.id_perusahaan > 0
    LEFT JOIN guru g ON g.id_guru = dp.id_guru
    WHERE " . implode(' AND ', $wJ) . "
    ORDER BY pj.tanggal DESC, pj.id_jurnal DESC
    LIMIT 600
";

$jurnal_rows = [];
if ($stJ = $conn->prepare($sqlJurnal)) {
    $stJ->bind_param($tJ, ...$pJ);
    if ($stJ->execute()) {
        $resJ = $stJ->get_result();
        while ($row = $resJ->fetch_assoc()) $jurnal_rows[] = $row;
    }
    $stJ->close();
}

$kpi_jurnal_total = count($jurnal_rows);
$kpi_jurnal_foto  = 0;
$kpi_jurnal_ok    = 0;
foreach ($jurnal_rows as $jr) {
    if (!empty(trim((string)($jr['foto_kegiatan'] ?? '')))) $kpi_jurnal_foto++;
    if (($jr['status_validasi'] ?? '') === 'disetujui') $kpi_jurnal_ok++;
}

// =========================================================================
// 2. QUERY PENGIRIMAN LAPORAN PKL (pkl_laporan)
// =========================================================================
$wL = ["1=1"];
$pL = [];
$tL = '';

if ($id_perusahaan > 0) { $wL[] = "dp.id_perusahaan = ?";   $pL[] = $id_perusahaan; $tL .= 'i'; }
if ($id_kelas > 0)      { $wL[] = "s.id_kelas = ?";         $pL[] = $id_kelas;      $tL .= 'i'; }
if ($id_guru > 0)       { $wL[] = "dp.id_guru = ?";         $pL[] = $id_guru;       $tL .= 'i'; }
if ($status_val !== '') { $wL[] = "pl.status_validasi = ?"; $pL[] = $status_val;    $tL .= 's'; }
if ($cari !== '') {
    $wL[] = "(s.nama_siswa LIKE ? OR s.nis LIKE ? OR p.nama_perusahaan LIKE ? OR pl.judul_laporan LIKE ? OR pl.file_name LIKE ?)";
    $lk = '%' . $cari . '%';
    array_push($pL, $lk, $lk, $lk, $lk, $lk);
    $tL .= 'sssss';
}

$sqlLaporan = "
    SELECT pl.id_laporan, pl.id_pkl, pl.id_siswa, pl.judul_laporan, pl.keterangan,
           pl.file_path, pl.file_name, pl.file_size, pl.file_ext,
           pl.catatan_pembimbing, pl.status_validasi, pl.plagiarisme_skor, pl.created_at,
           s.nama_siswa, s.nis, k.nama_kelas,
           p.nama_perusahaan, g.nama_guru AS nama_pembimbing
    FROM pkl_laporan pl
    LEFT JOIN tb_siswa s ON s.id_siswa = pl.id_siswa
    LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
    LEFT JOIN data_pkl dp ON dp.id_pkl = (
        CASE WHEN pl.id_pkl > 0 THEN pl.id_pkl
             ELSE (SELECT d2.id_pkl FROM data_pkl d2 WHERE d2.id_siswa = pl.id_siswa ORDER BY d2.mulai DESC LIMIT 1)
        END
    )
    LEFT JOIN perusahaan p ON p.id_perusahaan = dp.id_perusahaan AND dp.id_perusahaan > 0
    LEFT JOIN guru g ON g.id_guru = dp.id_guru
    WHERE " . implode(' AND ', $wL) . "
    ORDER BY pl.created_at DESC, pl.id_laporan DESC
    LIMIT 400
";

$laporan_rows = [];
if ($stL = $conn->prepare($sqlLaporan)) {
    if ($tL !== '') {
        $stL->bind_param($tL, ...$pL);
    }
    if ($stL->execute()) {
        $resL = $stL->get_result();
        while ($row = $resL->fetch_assoc()) $laporan_rows[] = $row;
    }
    $stL->close();
}

$kpi_lap_total = count($laporan_rows);
$kpi_lap_ok    = 0;
$kpi_lap_rev   = 0;
foreach ($laporan_rows as $lr) {
    $vs = strtolower((string)($lr['status_validasi'] ?? 'menunggu'));
    if ($vs === 'disetujui') $kpi_lap_ok++;
    elseif ($vs === 'revisi') $kpi_lap_rev++;
}

// Export CSV sesuai tab aktif
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
    if ($tab === 'laporan') {
        header('Content-Disposition: attachment; filename="resume_laporan_pkl_' . date('Y-m-d') . '.csv"');
        fputcsv($out, ['No', 'Tanggal Unggah', 'NIS', 'Nama Siswa', 'Kelas', 'Perusahaan / DUDI', 'Guru Pembimbing', 'Judul Laporan', 'Nama File', 'Skor Plagiarisme (%)', 'Status Validasi', 'Catatan Pembimbing']);
        $no = 1;
        foreach ($laporan_rows as $r) {
            fputcsv($out, [
                $no++,
                $r['created_at'] ?? '-',
                $r['nis'] ?? '-',
                $r['nama_siswa'] ?? '-',
                $r['nama_kelas'] ?? '-',
                $r['nama_perusahaan'] ?? '-',
                $r['nama_pembimbing'] ?? '-',
                $r['judul_laporan'] ?? '-',
                $r['file_name'] ?? '-',
                $r['plagiarisme_skor'] !== null ? $r['plagiarisme_skor'] : '-',
                strtoupper((string)($r['status_validasi'] ?? 'menunggu')),
                $r['catatan_pembimbing'] ?: '-',
            ]);
        }
    } else {
        header('Content-Disposition: attachment; filename="resume_jurnal_pkl_' . $tgl_mulai . '_sd_' . $tgl_selesai . '.csv"');
        fputcsv($out, ['No', 'Tanggal', 'NIS', 'Nama Siswa', 'Kelas', 'Perusahaan / DUDI', 'Guru Pembimbing', 'Judul Kegiatan', 'Uraian Kegiatan', 'Foto Kegiatan', 'Status Validasi', 'Catatan Pembimbing']);
        $no = 1;
        foreach ($jurnal_rows as $r) {
            fputcsv($out, [
                $no++,
                $r['tanggal'] ?? '-',
                $r['nis'] ?? '-',
                $r['nama_siswa'] ?? '-',
                $r['nama_kelas'] ?? '-',
                $r['nama_perusahaan'] ?? '-',
                $r['nama_pembimbing'] ?? '-',
                $r['judul_kegiatan'] ?: '-',
                $r['kegiatan_harian'] ?: '-',
                $r['foto_kegiatan'] ?: '-',
                strtoupper((string)($r['status_validasi'] ?? 'menunggu')),
                $r['catatan_pembimbing'] ?: '-',
            ]);
        }
    }
    fclose($out);
    exit;
}

function hubin_fmt_bytes(int $bytes): string
{
    if ($bytes >= 1048576) return round($bytes / 1048576, 2) . ' MB';
    if ($bytes >= 1024) return round($bytes / 1024, 1) . ' KB';
    return $bytes . ' B';
}

$extraHead = <<<'HTML'
<style>
    .pkl-keg-thumb {
        width: 64px;
        height: 48px;
        object-fit: cover;
        border-radius: 10px;
        border: 2px solid #e2e8f0;
        cursor: zoom-in;
        transition: transform .18s ease, box-shadow .18s ease;
    }
    .pkl-keg-thumb:hover {
        transform: scale(1.08);
        box-shadow: 0 6px 16px rgba(6, 95, 70, .25);
        border-color: #059669;
    }
</style>
HTML;

hubin_render_layout_start('Resume Jurnal, Foto Kegiatan & Laporan PKL', 'laporan_jurnal_pkl.php', $extraHead);
?>

<div class="hubin-card mb-4">
    <div class="hubin-card-head flex-wrap gap-2" style="background: linear-gradient(125deg, #043326 0%, #065f46 60%, #0f766e 100%); color:#fff;">
        <div>
            <h5 class="fw-bold mb-1"><i class="bi bi-journal-richtext text-warning me-2"></i>Resume Pengiriman Jurnal, Foto Kegiatan &amp; Laporan PKL</h5>
            <div class="small opacity-75">Monitoring pengiriman jurnal harian, dokumentasi foto kegiatan, dan file laporan PKL seluruh peserta PKL.</div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="laporan_kehadiran_pkl.php" class="btn btn-light text-success btn-sm rounded-3 fw-bold px-3">
                <i class="bi bi-geo-alt-fill me-1"></i> Kehadiran (GPS &amp; Selfie)
            </a>
            <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'csv'])) ?>" class="btn btn-warning text-dark btn-sm rounded-3 fw-bold px-3">
                <i class="bi bi-file-earmark-spreadsheet me-1"></i> Export CSV
            </a>
        </div>
    </div>

    <!-- Filter -->
    <div class="p-3 border-bottom bg-light">
        <form method="GET" action="laporan_jurnal_pkl.php" class="row g-2 align-items-end">
            <input type="hidden" name="tab" value="<?= hubin_h($tab) ?>">
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Tgl Mulai (Jurnal)</label>
                <input type="date" name="tgl_mulai" class="form-control form-control-sm" value="<?= hubin_h($tgl_mulai) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Tgl Selesai (Jurnal)</label>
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
                <label class="form-label small fw-semibold mb-1">Validasi</label>
                <select name="validasi" class="form-select form-select-sm">
                    <option value="">Semua Validasi</option>
                    <option value="menunggu" <?= $status_val === 'menunggu' ? 'selected' : '' ?>>Menunggu</option>
                    <option value="disetujui" <?= $status_val === 'disetujui' ? 'selected' : '' ?>>Disetujui</option>
                    <option value="revisi" <?= $status_val === 'revisi' ? 'selected' : '' ?>>Revisi</option>
                </select>
            </div>
            <div class="col-12 col-md-5">
                <input type="search" name="cari" class="form-control form-control-sm" value="<?= hubin_h($cari) ?>" placeholder="Cari nama siswa / NIS / DUDI / judul kegiatan / laporan...">
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-success btn-sm px-3 fw-semibold"><i class="bi bi-funnel-fill me-1"></i>Filter</button>
                <a href="laporan_jurnal_pkl.php?tab=<?= hubin_h($tab) ?>" class="btn btn-outline-secondary btn-sm px-3">Reset</a>
            </div>
        </form>
    </div>

    <!-- 4 KPI -->
    <div class="p-3">
        <div class="row g-3">
            <div class="col-6 col-lg-3">
                <div class="border rounded-4 p-3 bg-white h-100">
                    <div class="small text-muted fw-bold text-uppercase" style="font-size:0.7rem;">Jurnal Terkirim</div>
                    <div class="fs-3 fw-bold text-dark mt-1"><?= number_format($kpi_jurnal_total) ?></div>
                    <div class="small text-muted"><?= number_format($kpi_jurnal_foto) ?> dengan foto kegiatan</div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="border border-success-subtle rounded-4 p-3 bg-white h-100">
                    <div class="small text-success fw-bold text-uppercase" style="font-size:0.7rem;">Jurnal Disetujui</div>
                    <div class="fs-3 fw-bold text-success mt-1"><?= number_format($kpi_jurnal_ok) ?></div>
                    <div class="small text-muted">Dari <?= number_format($kpi_jurnal_total) ?> jurnal periode ini</div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="border border-primary-subtle rounded-4 p-3 bg-white h-100">
                    <div class="small text-primary fw-bold text-uppercase" style="font-size:0.7rem;">Laporan PKL Diunggah</div>
                    <div class="fs-3 fw-bold text-primary mt-1"><?= number_format($kpi_lap_total) ?></div>
                    <div class="small text-muted">Dokumen PDF / DOCX siswa</div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="border border-warning-subtle rounded-4 p-3 bg-white h-100">
                    <div class="small text-warning-emphasis fw-bold text-uppercase" style="font-size:0.7rem;">Status Laporan PKL</div>
                    <div class="fs-3 fw-bold text-warning mt-1"><?= number_format($kpi_lap_ok) ?> <span class="fs-6 text-muted">ACC</span></div>
                    <div class="small text-muted">Revisi: <?= $kpi_lap_rev ?> &bull; Menunggu: <?= max(0, $kpi_lap_total - $kpi_lap_ok - $kpi_lap_rev) ?></div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Tab Switcher: Jurnal & Foto Kegiatan vs Pengiriman Laporan PKL -->
<ul class="nav nav-pills mb-3 gap-2">
    <li class="nav-item">
        <a class="nav-link rounded-pill fw-semibold <?= $tab === 'jurnal' ? 'active bg-success' : 'bg-white border text-dark' ?>" href="?<?= http_build_query(array_merge($_GET, ['tab' => 'jurnal'])) ?>">
            <i class="bi bi-journal-text me-1"></i> Jurnal Harian &amp; Foto Kegiatan <span class="badge bg-light text-dark ms-1"><?= number_format($kpi_jurnal_total) ?></span>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link rounded-pill fw-semibold <?= $tab === 'laporan' ? 'active bg-success' : 'bg-white border text-dark' ?>" href="?<?= http_build_query(array_merge($_GET, ['tab' => 'laporan'])) ?>">
            <i class="bi bi-file-earmark-pdf-fill me-1"></i> Pengiriman Laporan PKL <span class="badge bg-light text-dark ms-1"><?= number_format($kpi_lap_total) ?></span>
        </a>
    </li>
</ul>

<?php if ($tab === 'jurnal'): ?>
<div class="hubin-card">
    <div class="table-responsive">
        <table class="table hubin-table table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr>
                    <th style="width:45px;" class="text-center">No</th>
                    <th>Tanggal</th>
                    <th>Murid, DUDI &amp; Pembimbing</th>
                    <th>Judul &amp; Uraian Kegiatan Harian</th>
                    <th class="text-center">Foto Kegiatan</th>
                    <th class="text-center">Validasi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($jurnal_rows)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-5">Belum ada jurnal harian PKL pada periode dan filter yang dipilih.</td></tr>
                <?php else: ?>
                    <?php $no = 1; foreach ($jurnal_rows as $r):
                        $valSt = strtolower((string)($r['status_validasi'] ?? 'menunggu'));
                        $valCls = $valSt === 'disetujui' ? 'bg-success-subtle text-success' : ($valSt === 'revisi' ? 'bg-danger-subtle text-danger' : 'bg-warning-subtle text-warning-emphasis');
                        $fotoRel = ltrim((string)($r['foto_kegiatan'] ?? ''), '/');
                        $fotoSrc = $fotoRel !== '' ? ('../' . $fotoRel) : '';
                    ?>
                    <tr>
                        <td class="text-center text-muted"><?= $no++ ?></td>
                        <td class="text-nowrap fw-semibold"><?= hubin_tgl_indo($r['tanggal'] ?? '') ?></td>
                        <td style="min-width:210px;">
                            <div class="fw-bold text-dark"><?= hubin_h($r['nama_siswa'] ?? '-') ?></div>
                            <div class="text-muted" style="font-size:0.75rem;"><?= hubin_h($r['nama_kelas'] ?? '-') ?> &bull; <?= hubin_h($r['nama_perusahaan'] ?: '-') ?></div>
                            <?php if (!empty($r['nama_pembimbing'])): ?>
                                <div class="text-muted" style="font-size:0.72rem;">Pembimbing: <strong><?= hubin_h($r['nama_pembimbing']) ?></strong></div>
                            <?php endif; ?>
                        </td>
                        <td style="max-width:360px;">
                            <?php if (!empty($r['judul_kegiatan'])): ?>
                                <div class="fw-bold text-dark mb-1"><?= hubin_h($r['judul_kegiatan']) ?></div>
                            <?php endif; ?>
                            <div class="text-secondary" style="white-space:pre-line; font-size:0.78rem;"><?= hubin_h($r['kegiatan_harian'] ?? '-') ?></div>
                        </td>
                        <td class="text-center">
                            <?php if ($fotoSrc !== ''): ?>
                                <img src="<?= hubin_h($fotoSrc) ?>" alt="Foto Kegiatan" class="pkl-keg-thumb" loading="lazy"
                                     onclick="openFotoKegiatan(this.src, <?= hubin_h(json_encode(($r['judul_kegiatan'] ?: 'Dokumentasi Kegiatan PKL'))) ?>, <?= hubin_h(json_encode(($r['nama_siswa'] ?? '-') . ' (' . ($r['nama_kelas'] ?? '-') . ') • ' . hubin_tgl_indo($r['tanggal'] ?? '') . ' • ' . ($r['nama_perusahaan'] ?? '-'))) ?>)">
                            <?php else: ?>
                                <span class="badge bg-light text-muted border">Tanpa Foto</span>
                            <?php endif; ?>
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
                    <th>Tanggal Unggah</th>
                    <th>Murid, DUDI &amp; Pembimbing</th>
                    <th>Judul &amp; Dokumen Laporan PKL</th>
                    <th class="text-center">Plagiarisme</th>
                    <th class="text-center">Validasi</th>
                    <th class="text-center">File</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($laporan_rows)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-5">Belum ada laporan PKL yang diunggah sesuai filter.</td></tr>
                <?php else: ?>
                    <?php $no = 1; foreach ($laporan_rows as $r):
                        $valSt = strtolower((string)($r['status_validasi'] ?? 'menunggu'));
                        $valCls = $valSt === 'disetujui' ? 'bg-success-subtle text-success' : ($valSt === 'revisi' ? 'bg-danger-subtle text-danger' : 'bg-warning-subtle text-warning-emphasis');
                        $fileRel = ltrim((string)($r['file_path'] ?? ''), '/');
                        $fileUrl = $fileRel !== '' ? ('../' . $fileRel) : '';
                        $plag = $r['plagiarisme_skor'];
                    ?>
                    <tr>
                        <td class="text-center text-muted"><?= $no++ ?></td>
                        <td class="text-nowrap">
                            <div class="fw-semibold"><?= hubin_tgl_indo(substr((string)($r['created_at'] ?? ''), 0, 10)) ?></div>
                            <div class="text-muted" style="font-size:0.74rem;"><?= !empty($r['created_at']) ? date('H:i', strtotime($r['created_at'])) . ' WIB' : '' ?></div>
                        </td>
                        <td style="min-width:210px;">
                            <div class="fw-bold text-dark"><?= hubin_h($r['nama_siswa'] ?? '-') ?></div>
                            <div class="text-muted" style="font-size:0.75rem;"><?= hubin_h($r['nama_kelas'] ?? '-') ?> &bull; <?= hubin_h($r['nama_perusahaan'] ?: '-') ?></div>
                            <?php if (!empty($r['nama_pembimbing'])): ?>
                                <div class="text-muted" style="font-size:0.72rem;">Pembimbing: <strong><?= hubin_h($r['nama_pembimbing']) ?></strong></div>
                            <?php endif; ?>
                        </td>
                        <td style="max-width:320px;">
                            <div class="fw-bold text-dark"><?= hubin_h($r['judul_laporan'] ?? '-') ?></div>
                            <?php if (!empty($r['keterangan'])): ?>
                                <div class="text-muted" style="font-size:0.74rem;"><?= hubin_h($r['keterangan']) ?></div>
                            <?php endif; ?>
                            <div class="text-secondary mt-1" style="font-size:0.72rem;">
                                <i class="bi bi-paperclip me-1"></i><?= hubin_h($r['file_name'] ?? '-') ?>
                                (<?= strtoupper(hubin_h($r['file_ext'] ?? '')) ?>, <?= hubin_fmt_bytes((int)($r['file_size'] ?? 0)) ?>)
                            </div>
                        </td>
                        <td class="text-center">
                            <?php if ($plag !== null && $plag !== ''):
                                $pf = (float)$plag;
                                $pCls = $pf >= 50 ? 'bg-danger text-white' : ($pf >= 25 ? 'bg-warning text-dark' : 'bg-success-subtle text-success');
                            ?>
                                <span class="badge rounded-pill <?= $pCls ?> px-2"><?= number_format($pf, 1) ?>%</span>
                            <?php else: ?>
                                <span class="text-muted small">Belum dicek</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <span class="badge rounded-pill <?= $valCls ?> px-3"><?= ucfirst(hubin_h($valSt)) ?></span>
                            <?php if (!empty($r['catatan_pembimbing'])): ?>
                                <div class="text-muted mt-1" style="font-size:0.72rem; max-width:170px; margin:auto;"><?= hubin_h($r['catatan_pembimbing']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="text-center text-nowrap">
                            <?php if ($fileUrl !== ''): ?>
                                <a href="<?= hubin_h($fileUrl) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success rounded-pill px-3 fw-semibold">
                                    <i class="bi bi-box-arrow-up-right me-1"></i>Buka
                                </a>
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

<!-- Modal Preview Foto Kegiatan -->
<div class="modal fade" id="modalFotoKegiatan" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content rounded-4 overflow-hidden">
            <div class="modal-header bg-dark text-white">
                <div>
                    <h6 class="modal-title fw-bold mb-0" id="kegModalTitle">Foto Kegiatan PKL</h6>
                    <div class="small opacity-75" id="kegModalSub"></div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-center bg-light p-3">
                <img id="kegModalImg" src="" alt="Preview Foto Kegiatan" class="img-fluid rounded-3 shadow-sm" style="max-height:70vh; object-fit:contain;">
            </div>
        </div>
    </div>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
function openFotoKegiatan(src, title, sub) {
    document.getElementById('kegModalImg').src = src;
    document.getElementById('kegModalTitle').textContent = title || 'Foto Kegiatan PKL';
    document.getElementById('kegModalSub').textContent = sub || '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalFotoKegiatan')).show();
}
</script>
HTML;

hubin_render_layout_end($extraScripts);
