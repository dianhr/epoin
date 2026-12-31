<?php
session_start();
include '../config/koneksi.php';
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/../includes/bkk_tracer_db.php';

hubin_require_auth();
bkk_tracer_ensure_tables($conn);

$allowed_tabs = ['alumni', 'kuesioner', 'masa_tunggu', 'bekerja', 'umpan_balik'];
$active_tab = isset($_GET['tab']) ? trim((string)$_GET['tab']) : 'alumni';
if (!in_array($active_tab, $allowed_tabs, true)) {
    $active_tab = 'alumni';
}

$flash_msg  = '';
$flash_type = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = trim((string)($_POST['aksi'] ?? ''));

    if ($aksi === 'simpan_alumni') {
        $active_tab = 'alumni';
        $nama   = trim((string)($_POST['nama_alumni'] ?? ''));
        $nis    = trim((string)($_POST['nis'] ?? ''));
        $jur    = trim((string)($_POST['jurusan'] ?? ''));
        $thn    = trim((string)($_POST['tahun_lulus'] ?? date('Y')));
        $hp     = trim((string)($_POST['no_hp'] ?? ''));
        $email  = trim((string)($_POST['email'] ?? ''));
        $alamat = trim((string)($_POST['alamat'] ?? ''));
        $stAkt  = $_POST['status_aktivitas'] ?? 'bekerja';
        if (!in_array($stAkt, ['bekerja', 'wirausaha', 'kuliah', 'mencari_kerja'], true)) $stAkt = 'bekerja';
        $inst   = trim((string)($_POST['nama_instansi'] ?? ''));
        $jab    = trim((string)($_POST['jabatan_prodi'] ?? ''));
        $kota   = trim((string)($_POST['kota_instansi'] ?? ''));
        $tunggu = max(0, (int)($_POST['masa_tunggu_bulan'] ?? 0));
        $sesuai = $_POST['kesesuaian_jurusan'] ?? 'sesuai';
        if (!in_array($sesuai, ['sangat_sesuai', 'sesuai', 'cukup', 'tidak_sesuai'], true)) $sesuai = 'sesuai';
        $gaji   = trim((string)($_POST['rentang_gaji'] ?? ''));

        if ($nama === '') {
            $flash_type = 'danger';
            $flash_msg  = 'Nama alumni wajib diisi.';
        } else {
            $st = $conn->prepare("
                INSERT INTO tracer_alumni
                (id_siswa, nama_alumni, nis, jurusan, tahun_lulus, no_hp, email, alamat, status_aktivitas, nama_instansi, jabatan_prodi, kota_instansi, masa_tunggu_bulan, kesesuaian_jurusan, rentang_gaji)
                VALUES (0, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            if ($st) {
                $st->bind_param('sssssssssssiss', $nama, $nis, $jur, $thn, $hp, $email, $alamat, $stAkt, $inst, $jab, $kota, $tunggu, $sesuai, $gaji);
                if ($st->execute()) {
                    $flash_msg = 'Data alumni berhasil ditambahkan.';
                }
                $st->close();
            }
        }
    } elseif ($aksi === 'hapus_alumni') {
        $active_tab = 'alumni';
        $idAl = (int)($_POST['id_alumni'] ?? 0);
        if ($idAl > 0) {
            $st = $conn->prepare("DELETE FROM tracer_alumni WHERE id_alumni = ?");
            $st->bind_param('i', $idAl);
            $st->execute();
            $st->close();
            $flash_msg = 'Data alumni berhasil dihapus.';
        }
    } elseif ($aksi === 'simpan_kuesioner') {
        $active_tab = 'kuesioner';
        $nama   = trim((string)($_POST['nama_responden'] ?? ''));
        $thn    = trim((string)($_POST['tahun_lulus'] ?? date('Y')));
        $jur    = trim((string)($_POST['jurusan'] ?? ''));
        $sKur   = max(1, min(5, (int)($_POST['skor_kurikulum'] ?? 4)));
        $sKom   = max(1, min(5, (int)($_POST['skor_kompetensi'] ?? 4)));
        $sFas   = max(1, min(5, (int)($_POST['skor_fasilitas'] ?? 4)));
        $sBkk   = max(1, min(5, (int)($_POST['skor_bkk'] ?? 4)));
        $sGur   = max(1, min(5, (int)($_POST['skor_guru'] ?? 4)));
        $komp   = trim((string)($_POST['kompetensi_dibutuhkan'] ?? ''));
        $saran  = trim((string)($_POST['saran_umpan_balik'] ?? ''));

        if ($nama === '') {
            $flash_type = 'danger';
            $flash_msg  = 'Nama responden wajib diisi.';
        } else {
            $st = $conn->prepare("
                INSERT INTO tracer_kuesioner
                (id_alumni, id_siswa, nama_responden, tahun_lulus, jurusan, skor_kurikulum, skor_kompetensi, skor_fasilitas, skor_bkk, skor_guru, kompetensi_dibutuhkan, saran_umpan_balik)
                VALUES (0, 0, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            if ($st) {
                $st->bind_param('sssiiiiiss', $nama, $thn, $jur, $sKur, $sKom, $sFas, $sBkk, $sGur, $komp, $saran);
                if ($st->execute()) {
                    $flash_msg = 'Kuesioner & umpan balik lulusan berhasil disimpan.';
                }
                $st->close();
            }
        }
    } elseif ($aksi === 'hapus_kuesioner') {
        $active_tab = 'kuesioner';
        $idK = (int)($_POST['id_kuesioner'] ?? 0);
        if ($idK > 0) {
            $st = $conn->prepare("DELETE FROM tracer_kuesioner WHERE id_kuesioner = ?");
            $st->bind_param('i', $idK);
            $st->execute();
            $st->close();
            $flash_msg = 'Data kuesioner berhasil dihapus.';
        }
    }
}

// Ambil seluruh data alumni & kuesioner
$alumni_list    = [];
$kuesioner_list = [];
if ($rA = @$conn->query("SELECT * FROM tracer_alumni ORDER BY tahun_lulus DESC, created_at DESC")) {
    while ($row = $rA->fetch_assoc()) $alumni_list[] = $row;
}
if ($rK = @$conn->query("SELECT * FROM tracer_kuesioner ORDER BY created_at DESC")) {
    while ($row = $rK->fetch_assoc()) $kuesioner_list[] = $row;
}

// Statistik Alumni & Masa Tunggu Kerja
$alumni_bekerja = [];
$stat_status = ['bekerja' => 0, 'wirausaha' => 0, 'kuliah' => 0, 'mencari_kerja' => 0];
$tunggu_bucket = ['<3' => 0, '3-6' => 0, '6-12' => 0, '>12' => 0];
$sum_tunggu = 0;
$cnt_tunggu = 0;
$sesuai_cnt = ['sangat_sesuai' => 0, 'sesuai' => 0, 'cukup' => 0, 'tidak_sesuai' => 0];

foreach ($alumni_list as $al) {
    $stA = (string)($al['status_aktivitas'] ?? 'bekerja');
    if (isset($stat_status[$stA])) $stat_status[$stA]++;
    if ($stA === 'bekerja' || $stA === 'wirausaha') {
        $alumni_bekerja[] = $al;
        $mt = (int)($al['masa_tunggu_bulan'] ?? 0);
        $sum_tunggu += $mt;
        $cnt_tunggu++;
        if ($mt < 3) $tunggu_bucket['<3']++;
        elseif ($mt <= 6) $tunggu_bucket['3-6']++;
        elseif ($mt <= 12) $tunggu_bucket['6-12']++;
        else $tunggu_bucket['>12']++;

        $kj = (string)($al['kesesuaian_jurusan'] ?? 'sesuai');
        if (isset($sesuai_cnt[$kj])) $sesuai_cnt[$kj]++;
    }
}
$avg_tunggu = $cnt_tunggu > 0 ? round($sum_tunggu / $cnt_tunggu, 1) : 0;

// Rata-rata skor kuesioner (skala 1-5)
$avg_kue = ['kurikulum' => 0, 'kompetensi' => 0, 'fasilitas' => 0, 'bkk' => 0, 'guru' => 0];
$nKue = count($kuesioner_list);
if ($nKue > 0) {
    foreach ($kuesioner_list as $ku) {
        $avg_kue['kurikulum']  += (int)$ku['skor_kurikulum'];
        $avg_kue['kompetensi'] += (int)$ku['skor_kompetensi'];
        $avg_kue['fasilitas']  += (int)$ku['skor_fasilitas'];
        $avg_kue['bkk']        += (int)$ku['skor_bkk'];
        $avg_kue['guru']       += (int)$ku['skor_guru'];
    }
    foreach ($avg_kue as $k => $v) {
        $avg_kue[$k] = round($v / $nKue, 2);
    }
}

$tab_titles = [
    'alumni'      => 'Tracer Study — Pendataan Alumni',
    'kuesioner'   => 'Tracer Study — Kuesioner Lulusan',
    'masa_tunggu' => 'Tracer Study — Masa Tunggu Kerja',
    'bekerja'     => 'Tracer Study — Data Alumni Bekerja',
    'umpan_balik' => 'Tracer Study — Umpan Balik Lulusan',
];

hubin_render_layout_start($tab_titles[$active_tab] ?? 'Tracer Study Alumni', 'tracer_study.php?tab=' . $active_tab);
?>

<div class="hubin-hero mb-4">
    <div class="hubin-hero-inner">
        <div>
            <div class="pw-eyebrow"><i class="bi bi-mortarboard-fill"></i> Tracer Study Alumni &bull; SMKN 1 Cikampek</div>
            <h3 class="fw-bold mb-1">Portal Tracer Study &amp; Pelacakan Lulusan</h3>
            <div class="small opacity-75">
                Pantau sebaran alumni, kuesioner lulusan, masa tunggu kerja, serapan industri, serta umpan balik perbaikan kurikulum — terhubung langsung dengan menu <strong>Alumni &rarr; Tracer Study</strong> di Portal Siswa.
            </div>
        </div>
    </div>
</div>

<?php if ($flash_msg !== ''): ?>
    <div class="alert alert-<?= hubin_h($flash_type) ?> alert-dismissible fade show rounded-3">
        <i class="bi bi-check-circle-fill me-1"></i><?= hubin_h($flash_msg) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<!-- 4 KPI Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="hubin-kpi h-100">
            <div class="small text-muted fw-bold text-uppercase" style="font-size:0.72rem;">Total Alumni Terdata</div>
            <div class="fs-3 fw-bold text-success mt-1"><?= count($alumni_list) ?></div>
            <div class="small text-muted">Kuliah: <?= $stat_status['kuliah'] ?> &bull; Cari Kerja: <?= $stat_status['mencari_kerja'] ?></div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="hubin-kpi h-100" style="border-top-color:#0284c7;">
            <div class="small text-muted fw-bold text-uppercase" style="font-size:0.72rem;">Alumni Bekerja / Wirausaha</div>
            <div class="fs-3 fw-bold text-primary mt-1"><?= count($alumni_bekerja) ?></div>
            <div class="small text-muted">Bekerja: <?= $stat_status['bekerja'] ?> &bull; Wirausaha: <?= $stat_status['wirausaha'] ?></div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="hubin-kpi h-100" style="border-top-color:#f59e0b;">
            <div class="small text-muted fw-bold text-uppercase" style="font-size:0.72rem;">Rerata Masa Tunggu</div>
            <div class="fs-3 fw-bold text-warning mt-1"><?= $avg_tunggu ?> <small class="fs-6 text-muted fw-normal">bulan</small></div>
            <div class="small text-muted">&lt; 3 bln: <?= $tunggu_bucket['<3'] ?> alumni</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="hubin-kpi h-100" style="border-top-color:#7c3aed;">
            <div class="small text-muted fw-bold text-uppercase" style="font-size:0.72rem;">Responden Kuesioner</div>
            <div class="fs-3 fw-bold mt-1" style="color:#7c3aed;"><?= $nKue ?></div>
            <div class="small text-muted">Umpan balik lulusan</div>
        </div>
    </div>
</div>

<!-- Tab Navigation -->
<ul class="nav nav-pills gap-2 mb-3">
    <li class="nav-item"><a class="nav-link rounded-pill <?= $active_tab === 'alumni' ? 'active bg-success' : 'bg-white border text-dark' ?>" href="?tab=alumni"><i class="bi bi-people-fill me-1"></i>Pendataan Alumni</a></li>
    <li class="nav-item"><a class="nav-link rounded-pill <?= $active_tab === 'kuesioner' ? 'active bg-success' : 'bg-white border text-dark' ?>" href="?tab=kuesioner"><i class="bi bi-clipboard2-check-fill me-1"></i>Kuesioner Lulusan</a></li>
    <li class="nav-item"><a class="nav-link rounded-pill <?= $active_tab === 'masa_tunggu' ? 'active bg-success' : 'bg-white border text-dark' ?>" href="?tab=masa_tunggu"><i class="bi bi-hourglass-split me-1"></i>Masa Tunggu Kerja</a></li>
    <li class="nav-item"><a class="nav-link rounded-pill <?= $active_tab === 'bekerja' ? 'active bg-success' : 'bg-white border text-dark' ?>" href="?tab=bekerja"><i class="bi bi-building-check me-1"></i>Data Alumni Bekerja</a></li>
    <li class="nav-item"><a class="nav-link rounded-pill <?= $active_tab === 'umpan_balik' ? 'active bg-success' : 'bg-white border text-dark' ?>" href="?tab=umpan_balik"><i class="bi bi-chat-quote-fill me-1"></i>Umpan Balik Lulusan</a></li>
</ul>

<?php if ($active_tab === 'alumni'): ?>
<!-- TAB 1: PENDATAAN ALUMNI -->
<div class="row g-4">
    <div class="col-lg-4">
        <div class="hubin-panel">
            <div class="hubin-panel-head"><h5 class="mb-0"><i class="bi bi-person-plus-fill text-success me-2"></i>Tambah Data Alumni</h5></div>
            <div class="p-3">
                <form method="POST" class="d-grid gap-2">
                    <input type="hidden" name="aksi" value="simpan_alumni">
                    <div>
                        <label class="form-label small fw-bold mb-1">Nama Alumni <span class="text-danger">*</span></label>
                        <input type="text" name="nama_alumni" class="form-control form-control-sm" required>
                    </div>
                    <div class="row g-2">
                        <div class="col-6"><input type="text" name="nis" class="form-control form-control-sm" placeholder="NIS"></div>
                        <div class="col-6"><input type="text" name="tahun_lulus" class="form-control form-control-sm" value="<?= date('Y') ?>" placeholder="Tahun Lulus"></div>
                    </div>
                    <div>
                        <input type="text" name="jurusan" class="form-control form-control-sm" placeholder="Jurusan (mis. TEI / TOI / TKL)">
                    </div>
                    <div class="row g-2">
                        <div class="col-6"><input type="text" name="no_hp" class="form-control form-control-sm" placeholder="No. HP / WA"></div>
                        <div class="col-6"><input type="email" name="email" class="form-control form-control-sm" placeholder="Email"></div>
                    </div>
                    <div>
                        <label class="form-label small fw-bold mb-1">Status Aktivitas</label>
                        <select name="status_aktivitas" class="form-select form-select-sm">
                            <option value="bekerja">Bekerja</option>
                            <option value="wirausaha">Wirausaha</option>
                            <option value="kuliah">Melanjutkan Kuliah</option>
                            <option value="mencari_kerja">Sedang Mencari Kerja</option>
                        </select>
                    </div>
                    <div><input type="text" name="nama_instansi" class="form-control form-control-sm" placeholder="Perusahaan / Kampus / Nama Usaha"></div>
                    <div class="row g-2">
                        <div class="col-6"><input type="text" name="jabatan_prodi" class="form-control form-control-sm" placeholder="Jabatan / Prodi"></div>
                        <div class="col-6"><input type="text" name="kota_instansi" class="form-control form-control-sm" placeholder="Kota"></div>
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small fw-bold mb-1">Masa Tunggu (bln)</label>
                            <input type="number" name="masa_tunggu_bulan" class="form-control form-control-sm" min="0" value="2">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold mb-1">Kesesuaian Jurusan</label>
                            <select name="kesesuaian_jurusan" class="form-select form-select-sm">
                                <option value="sangat_sesuai">Sangat Sesuai</option>
                                <option value="sesuai" selected>Sesuai</option>
                                <option value="cukup">Cukup</option>
                                <option value="tidak_sesuai">Tidak Sesuai</option>
                            </select>
                        </div>
                    </div>
                    <div><input type="text" name="rentang_gaji" class="form-control form-control-sm" placeholder="Rentang Gaji (opsional, mis. 4-6 jt)"></div>
                    <button type="submit" class="btn btn-success btn-sm fw-bold rounded-pill py-2 mt-1"><i class="bi bi-save me-1"></i>Simpan Data Alumni</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="hubin-panel">
            <div class="hubin-panel-head"><h5 class="mb-0"><i class="bi bi-people-fill text-success me-2"></i>Daftar Alumni Terdata (<?= count($alumni_list) ?>)</h5></div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light small text-uppercase">
                        <tr><th>Alumni &amp; Jurusan</th><th>Status &amp; Instansi</th><th class="text-center">Tunggu</th><th class="text-center">Aksi</th></tr>
                    </thead>
                    <tbody>
                        <?php if (empty($alumni_list)): ?>
                            <tr><td colspan="4" class="text-center text-muted py-4">Belum ada data alumni terdata.</td></tr>
                        <?php else: foreach ($alumni_list as $al): ?>
                        <tr>
                            <td class="small">
                                <div class="fw-bold"><?= hubin_h($al['nama_alumni']) ?></div>
                                <div class="text-muted"><?= hubin_h($al['jurusan'] ?: '-') ?> &bull; Lulus <?= hubin_h($al['tahun_lulus'] ?: '-') ?></div>
                            </td>
                            <td class="small">
                                <?php
                                $aCls = $al['status_aktivitas'] === 'bekerja' ? 'bg-success' : ($al['status_aktivitas'] === 'wirausaha' ? 'bg-warning text-dark' : ($al['status_aktivitas'] === 'kuliah' ? 'bg-info text-dark' : 'bg-secondary'));
                                ?>
                                <span class="badge <?= $aCls ?> rounded-pill me-1"><?= ucwords(str_replace('_', ' ', $al['status_aktivitas'])) ?></span>
                                <span><?= hubin_h($al['nama_instansi'] ?: '-') ?></span>
                                <?php if (!empty($al['jabatan_prodi'])): ?>
                                    <div class="text-muted"><?= hubin_h($al['jabatan_prodi']) ?><?= !empty($al['kota_instansi']) ? ' &bull; ' . hubin_h($al['kota_instansi']) : '' ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-center small fw-semibold"><?= (int)$al['masa_tunggu_bulan'] ?> bln</td>
                            <td class="text-center">
                                <form method="POST" class="d-inline" onsubmit="return confirm('Hapus data alumni ini?')">
                                    <input type="hidden" name="aksi" value="hapus_alumni">
                                    <input type="hidden" name="id_alumni" value="<?= (int)$al['id_alumni'] ?>">
                                    <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php elseif ($active_tab === 'kuesioner'): ?>
<!-- TAB 2: KUESIONER LULUSAN -->
<div class="row g-3 mb-4">
    <?php
    $aspek_kue = [
        'kurikulum'  => 'Relevansi Kurikulum',
        'kompetensi' => 'Kesiapan Kompetensi',
        'fasilitas'  => 'Fasilitas Praktik',
        'bkk'        => 'Layanan BKK',
        'guru'       => 'Pembimbingan Guru',
    ];
    foreach ($aspek_kue as $kKey => $kLbl):
        $sk = $avg_kue[$kKey];
        $pctK = round(($sk / 5) * 100);
    ?>
    <div class="col-6 col-md">
        <div class="hubin-panel p-3 h-100 text-center">
            <div class="small text-muted fw-semibold mb-1"><?= $kLbl ?></div>
            <div class="fs-4 fw-bold text-success"><?= number_format($sk, 2) ?> <small class="fs-6 text-muted">/ 5</small></div>
            <div class="progress rounded-pill mt-2" style="height:6px;">
                <div class="progress-bar bg-success" style="width:<?= $pctK ?>%;"></div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="hubin-panel">
            <div class="hubin-panel-head"><h5 class="mb-0"><i class="bi bi-clipboard-plus text-success me-2"></i>Input Kuesioner Lulusan</h5></div>
            <div class="p-3">
                <form method="POST" class="d-grid gap-2">
                    <input type="hidden" name="aksi" value="simpan_kuesioner">
                    <input type="text" name="nama_responden" class="form-control form-control-sm" required placeholder="Nama Alumni / Responden *">
                    <div class="row g-2">
                        <div class="col-6"><input type="text" name="tahun_lulus" class="form-control form-control-sm" value="<?= date('Y') ?>" placeholder="Tahun Lulus"></div>
                        <div class="col-6"><input type="text" name="jurusan" class="form-control form-control-sm" placeholder="Jurusan"></div>
                    </div>
                    <?php foreach (['skor_kurikulum'=>'Relevansi Kurikulum','skor_kompetensi'=>'Kesiapan Kompetensi','skor_fasilitas'=>'Fasilitas Praktik','skor_bkk'=>'Layanan BKK','skor_guru'=>'Pembimbingan Guru'] as $fn => $fl): ?>
                    <div class="d-flex justify-content-between align-items-center">
                        <label class="small fw-semibold"><?= $fl ?></label>
                        <select name="<?= $fn ?>" class="form-select form-select-sm" style="width:110px;">
                            <option value="5">5 - Sangat Baik</option>
                            <option value="4" selected>4 - Baik</option>
                            <option value="3">3 - Cukup</option>
                            <option value="2">2 - Kurang</option>
                            <option value="1">1 - Sangat Kurang</option>
                        </select>
                    </div>
                    <?php endforeach; ?>
                    <input type="text" name="kompetensi_dibutuhkan" class="form-control form-control-sm" placeholder="Kompetensi yang dibutuhkan di industri">
                    <textarea name="saran_umpan_balik" class="form-control form-control-sm" rows="2" placeholder="Saran & umpan balik untuk SMKN 1 Cikampek..."></textarea>
                    <button type="submit" class="btn btn-success btn-sm fw-bold rounded-pill py-2 mt-1"><i class="bi bi-save me-1"></i>Simpan Kuesioner</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="hubin-panel">
            <div class="hubin-panel-head"><h5 class="mb-0"><i class="bi bi-clipboard2-check-fill text-success me-2"></i>Rekap Kuesioner Lulusan (<?= $nKue ?>)</h5></div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light small text-uppercase">
                        <tr><th>Responden</th><th class="text-center">Kur</th><th class="text-center">Komp</th><th class="text-center">Fas</th><th class="text-center">BKK</th><th class="text-center">Guru</th><th class="text-center">Aksi</th></tr>
                    </thead>
                    <tbody>
                        <?php if (empty($kuesioner_list)): ?>
                            <tr><td colspan="7" class="text-center text-muted py-4">Belum ada responden kuesioner lulusan.</td></tr>
                        <?php else: foreach ($kuesioner_list as $ku): ?>
                        <tr>
                            <td class="small">
                                <div class="fw-bold"><?= hubin_h($ku['nama_responden']) ?></div>
                                <div class="text-muted"><?= hubin_h($ku['jurusan'] ?: '-') ?> &bull; Lulus <?= hubin_h($ku['tahun_lulus'] ?: '-') ?></div>
                            </td>
                            <td class="text-center fw-bold"><?= (int)$ku['skor_kurikulum'] ?></td>
                            <td class="text-center fw-bold"><?= (int)$ku['skor_kompetensi'] ?></td>
                            <td class="text-center fw-bold"><?= (int)$ku['skor_fasilitas'] ?></td>
                            <td class="text-center fw-bold"><?= (int)$ku['skor_bkk'] ?></td>
                            <td class="text-center fw-bold"><?= (int)$ku['skor_guru'] ?></td>
                            <td class="text-center">
                                <form method="POST" class="d-inline" onsubmit="return confirm('Hapus kuesioner ini?')">
                                    <input type="hidden" name="aksi" value="hapus_kuesioner">
                                    <input type="hidden" name="id_kuesioner" value="<?= (int)$ku['id_kuesioner'] ?>">
                                    <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php elseif ($active_tab === 'masa_tunggu'): ?>
<!-- TAB 3: MASA TUNGGU KERJA -->
<div class="row g-4">
    <div class="col-lg-6">
        <div class="hubin-panel p-4 h-100">
            <h5 class="fw-bold mb-3"><i class="bi bi-hourglass-split text-warning me-2"></i>Distribusi Masa Tunggu Kerja Alumni</h5>
            <?php
            $tunggu_labels = [
                '<3'   => ['label' => 'Kurang dari 3 Bulan (Cepat Terserap)', 'cls' => 'bg-success'],
                '3-6'  => ['label' => '3 – 6 Bulan (Ideal)',                  'cls' => 'bg-primary'],
                '6-12' => ['label' => '6 – 12 Bulan (Menengah)',              'cls' => 'bg-warning'],
                '>12'  => ['label' => 'Lebih dari 12 Bulan',                  'cls' => 'bg-danger'],
            ];
            foreach ($tunggu_labels as $tk => $tl):
                $c = $tunggu_bucket[$tk];
                $pct = $cnt_tunggu > 0 ? round(($c / $cnt_tunggu) * 100, 1) : 0;
            ?>
            <div class="mb-3">
                <div class="d-flex justify-content-between small mb-1">
                    <span class="fw-semibold"><?= $tl['label'] ?></span>
                    <span><strong><?= $c ?></strong> alumni (<?= $pct ?>%)</span>
                </div>
                <div class="progress rounded-pill" style="height:10px;">
                    <div class="progress-bar <?= $tl['cls'] ?>" style="width:<?= $pct ?>%;"></div>
                </div>
            </div>
            <?php endforeach; ?>
            <div class="alert alert-success small mb-0 mt-3">
                Rata-rata masa tunggu kerja lulusan: <strong><?= $avg_tunggu ?> bulan</strong> (dari <?= $cnt_tunggu ?> alumni bekerja/wirausaha).
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="hubin-panel p-4 h-100">
            <h5 class="fw-bold mb-3"><i class="bi bi-check2-circle text-success me-2"></i>Kesesuaian Bidang Pekerjaan dengan Jurusan</h5>
            <?php
            $kj_labels = [
                'sangat_sesuai' => ['label' => 'Sangat Sesuai', 'cls' => 'bg-success'],
                'sesuai'        => ['label' => 'Sesuai',        'cls' => 'bg-info'],
                'cukup'         => ['label' => 'Cukup Sesuai',  'cls' => 'bg-warning'],
                'tidak_sesuai'  => ['label' => 'Tidak Sesuai',  'cls' => 'bg-danger'],
            ];
            foreach ($kj_labels as $kk => $kl):
                $c = $sesuai_cnt[$kk];
                $pct = $cnt_tunggu > 0 ? round(($c / $cnt_tunggu) * 100, 1) : 0;
            ?>
            <div class="mb-3">
                <div class="d-flex justify-content-between small mb-1">
                    <span class="fw-semibold"><?= $kl['label'] ?></span>
                    <span><strong><?= $c ?></strong> alumni (<?= $pct ?>%)</span>
                </div>
                <div class="progress rounded-pill" style="height:10px;">
                    <div class="progress-bar <?= $kl['cls'] ?>" style="width:<?= $pct ?>%;"></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<?php elseif ($active_tab === 'bekerja'): ?>
<!-- TAB 4: DATA ALUMNI BEKERJA -->
<div class="hubin-panel">
    <div class="hubin-panel-head"><h5 class="mb-0"><i class="bi bi-building-check text-primary me-2"></i>Data Alumni yang Bekerja &amp; Berwirausaha (<?= count($alumni_bekerja) ?>)</h5></div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light small text-uppercase">
                <tr><th>Nama Alumni</th><th>Jurusan / Lulus</th><th>Perusahaan / Usaha</th><th>Jabatan &amp; Kota</th><th class="text-center">Masa Tunggu</th><th>Rentang Gaji</th></tr>
            </thead>
            <tbody>
                <?php if (empty($alumni_bekerja)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">Belum ada data alumni bekerja/wirausaha.</td></tr>
                <?php else: foreach ($alumni_bekerja as $ab): ?>
                <tr>
                    <td class="small fw-bold"><?= hubin_h($ab['nama_alumni']) ?></td>
                    <td class="small"><?= hubin_h($ab['jurusan'] ?: '-') ?> &bull; <?= hubin_h($ab['tahun_lulus'] ?: '-') ?></td>
                    <td class="small fw-semibold"><?= hubin_h($ab['nama_instansi'] ?: '-') ?></td>
                    <td class="small text-muted"><?= hubin_h($ab['jabatan_prodi'] ?: '-') ?><?= !empty($ab['kota_instansi']) ? ' (' . hubin_h($ab['kota_instansi']) . ')' : '' ?></td>
                    <td class="text-center small"><span class="badge bg-success-subtle text-success"><?= (int)$ab['masa_tunggu_bulan'] ?> bln</span></td>
                    <td class="small"><?= hubin_h($ab['rentang_gaji'] ?: '-') ?></td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php else: ?>
<!-- TAB 5: UMPAN BALIK LULUSAN -->
<div class="hubin-panel p-4">
    <h5 class="fw-bold mb-3"><i class="bi bi-chat-quote-fill text-success me-2"></i>Umpan Balik &amp; Saran Lulusan untuk Sekolah</h5>
    <?php
    $feedbacks = array_filter($kuesioner_list, function ($k) {
        return trim((string)($k['saran_umpan_balik'] ?? '')) !== '' || trim((string)($k['kompetensi_dibutuhkan'] ?? '')) !== '';
    });
    ?>
    <?php if (empty($feedbacks)): ?>
        <div class="text-center text-muted py-4">Belum ada umpan balik tertulis dari lulusan.</div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($feedbacks as $fb): ?>
            <div class="col-md-6">
                <div class="border rounded-4 p-3 h-100 bg-light bg-opacity-50">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div>
                            <strong class="small"><?= hubin_h($fb['nama_responden']) ?></strong>
                            <span class="badge bg-success-subtle text-success ms-1"><?= hubin_h($fb['jurusan'] ?: '-') ?> &bull; <?= hubin_h($fb['tahun_lulus'] ?: '-') ?></span>
                        </div>
                        <small class="text-muted"><?= date('d/m/Y', strtotime($fb['created_at'])) ?></small>
                    </div>
                    <?php if (!empty($fb['kompetensi_dibutuhkan'])): ?>
                        <div class="small mb-1"><strong>Kompetensi Industri:</strong> <?= hubin_h($fb['kompetensi_dibutuhkan']) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($fb['saran_umpan_balik'])): ?>
                        <div class="small text-dark fst-italic">"<?= nl2br(hubin_h($fb['saran_umpan_balik'])) ?>"</div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php hubin_render_layout_end(); ?>
