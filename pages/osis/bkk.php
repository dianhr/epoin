<?php
date_default_timezone_set('Asia/Jakarta');
session_start();
include '../../config/koneksi.php';
include '../../includes/bkk_tracer_db.php';

if (!isset($_SESSION['login_siswa'])) {
    header("Location: ../../login_siswa.php");
    exit;
}

bkk_tracer_ensure_tables($conn);

$id_siswa   = (int)($_SESSION['siswa_id'] ?? $_SESSION['id_siswa'] ?? 0);
$nama_siswa = trim((string)($_SESSION['nama_siswa'] ?? 'Siswa'));

// Ambil detail siswa (NIS, kelas, jurusan)
$siswa_info = ['nis' => '', 'nama_kelas' => '', 'nama_jurusan' => ''];
$stSw = $conn->prepare("
    SELECT s.nis, s.nama_siswa, k.nama_kelas, j.nama_jurusan
    FROM tb_siswa s
    LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
    LEFT JOIN jurusan j ON j.id_jurusan = k.id_jurusan
    WHERE s.id_siswa = ?
    LIMIT 1
");
if ($stSw) {
    $stSw->bind_param('i', $id_siswa);
    if ($stSw->execute() && ($rSw = $stSw->get_result()->fetch_assoc())) {
        $siswa_info = $rSw;
        if (!empty($rSw['nama_siswa'])) $nama_siswa = $rSw['nama_siswa'];
    }
    $stSw->close();
}

$flash_msg = '';
$flash_type = 'success';

// Proses pendaftaran / lamaran kerja siswa
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'daftar_pencari') {
    $id_low  = (int)($_POST['id_lowongan'] ?? 0);
    $thn     = trim((string)($_POST['tahun_lulus'] ?? date('Y')));
    $hp      = trim((string)($_POST['no_hp'] ?? ''));
    $email   = trim((string)($_POST['email'] ?? ''));
    $skill   = trim((string)($_POST['keahlian'] ?? ''));
    $catatan = trim((string)($_POST['catatan'] ?? ''));
    $nis_v   = trim((string)($siswa_info['nis'] ?? ''));
    $jur_v   = trim((string)($siswa_info['nama_jurusan'] ?? ($siswa_info['nama_kelas'] ?? '')));

    if ($hp === '') {
        $flash_type = 'danger';
        $flash_msg  = 'Nomor HP / WhatsApp aktif wajib diisi agar BKK dapat menghubungi Anda.';
    } else {
        $st = $conn->prepare("
            INSERT INTO bkk_pencari_kerja
            (id_siswa, id_lowongan, nama_lengkap, nis, jurusan, tahun_lulus, no_hp, email, keahlian, status_lamaran, catatan)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'terdaftar', ?)
        ");
        if ($st) {
            $st->bind_param('iissssssss', $id_siswa, $id_low, $nama_siswa, $nis_v, $jur_v, $thn, $hp, $email, $skill, $catatan);
            if ($st->execute()) {
                $flash_msg = 'Pendaftaran pencari kerja / lamaran Anda berhasil dikirim ke BKK SMKN 1 Cikampek!';
            } else {
                $flash_type = 'danger';
                $flash_msg  = 'Gagal mengirim pendaftaran: ' . $st->error;
            }
            $st->close();
        }
    }
}

$lowongan_aktif  = [];
$rekrutmen_list  = [];
$lamaran_saya    = [];
$penempatan_list = [];

if ($r1 = @$conn->query("SELECT * FROM bkk_lowongan WHERE status = 'aktif' ORDER BY created_at DESC")) {
    while ($row = $r1->fetch_assoc()) $lowongan_aktif[] = $row;
}
if ($r2 = @$conn->query("SELECT * FROM bkk_rekrutmen WHERE status IN ('terjadwal','berlangsung') ORDER BY tanggal_kegiatan ASC")) {
    while ($row = $r2->fetch_assoc()) $rekrutmen_list[] = $row;
}
$stMy = @$conn->prepare("
    SELECT pk.*, l.judul_lowongan, l.nama_perusahaan
    FROM bkk_pencari_kerja pk
    LEFT JOIN bkk_lowongan l ON l.id_lowongan = pk.id_lowongan
    WHERE pk.id_siswa = ?
    ORDER BY pk.created_at DESC
");
if ($stMy) {
    $stMy->bind_param('i', $id_siswa);
    if ($stMy->execute()) {
        $rMy = $stMy->get_result();
        while ($row = $rMy->fetch_assoc()) $lamaran_saya[] = $row;
    }
    $stMy->close();
}
if ($r4 = @$conn->query("SELECT * FROM bkk_penempatan ORDER BY tanggal_mulai DESC, id_penempatan DESC LIMIT 30")) {
    while ($row = $r4->fetch_assoc()) $penempatan_list[] = $row;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bursa Kerja Khusus (BKK) — Portal Alumni SMKN 1 Cikampek</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body { background: #f3f6f4; font-family: 'Segoe UI', system-ui, sans-serif; }
        .bkk-hero {
            background: linear-gradient(125deg, #043326 0%, #065f46 55%, #0284c7 100%);
            color: #fff;
            border-radius: 18px;
            padding: 22px 26px;
            box-shadow: 0 10px 28px rgba(4, 51, 38, 0.16);
        }
        .bkk-card {
            background: #fff;
            border: 1px solid #e2e8e4;
            border-radius: 16px;
            box-shadow: 0 4px 14px rgba(15, 23, 42, .04);
        }
    </style>
</head>
<body>
<div class="container py-4" style="max-width: 1120px;">
    <div class="bkk-hero mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="small text-uppercase fw-bold" style="color:#fde68a; letter-spacing:0.05em;">
                <i class="bi bi-briefcase-fill me-1"></i>Menu Alumni &bull; Bursa Kerja Khusus (BKK)
            </div>
            <h3 class="fw-bold mb-1">Bursa Kerja Khusus SMKN 1 Cikampek</h3>
            <div class="small opacity-75">
                Halo <strong><?= htmlspecialchars($nama_siswa, ENT_QUOTES, 'UTF-8') ?></strong> (<?= htmlspecialchars($siswa_info['nama_kelas'] ?: '-', ENT_QUOTES, 'UTF-8') ?>) — temukan lowongan kerja, jadwal rekrutmen, dan daftar pencari kerja.
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="tracer_study.php" class="btn btn-warning text-dark btn-sm fw-bold rounded-pill px-3">
                <i class="bi bi-mortarboard-fill me-1"></i>Tracer Study
            </a>
            <a href="dashboard.php" class="btn btn-outline-light btn-sm rounded-pill px-3">
                <i class="bi bi-arrow-left me-1"></i>Kembali ke Dashboard
            </a>
        </div>
    </div>

    <?php if ($flash_msg !== ''): ?>
        <div class="alert alert-<?= htmlspecialchars($flash_type) ?> alert-dismissible fade show rounded-3">
            <i class="bi bi-check-circle-fill me-1"></i><?= htmlspecialchars($flash_msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Tab Navigation -->
    <ul class="nav nav-pills gap-2 mb-4" id="bkkSiswaTabs" role="tablist">
        <li class="nav-item"><button class="nav-link active rounded-pill" data-bs-toggle="tab" data-bs-target="#tab-lowongan" type="button"><i class="bi bi-megaphone-fill me-1"></i>Lowongan Aktif (<?= count($lowongan_aktif) ?>)</button></li>
        <li class="nav-item"><button class="nav-link rounded-pill bg-white border text-dark" data-bs-toggle="tab" data-bs-target="#tab-rekrutmen" type="button"><i class="bi bi-calendar-event-fill me-1"></i>Jadwal Rekrutmen (<?= count($rekrutmen_list) ?>)</button></li>
        <li class="nav-item"><button class="nav-link rounded-pill bg-white border text-dark" data-bs-toggle="tab" data-bs-target="#tab-daftar" type="button"><i class="bi bi-person-badge-fill me-1"></i>Daftar Pencari Kerja (<?= count($lamaran_saya) ?>)</button></li>
        <li class="nav-item"><button class="nav-link rounded-pill bg-white border text-dark" data-bs-toggle="tab" data-bs-target="#tab-penempatan" type="button"><i class="bi bi-award-fill me-1"></i>Penempatan Lulusan (<?= count($penempatan_list) ?>)</button></li>
    </ul>

    <div class="tab-content">
        <!-- TAB 1: LOWONGAN AKTIF -->
        <div class="tab-pane fade show active" id="tab-lowongan">
            <?php if (empty($lowongan_aktif)): ?>
                <div class="bkk-card p-5 text-center text-muted">
                    <i class="bi bi-briefcase fs-1 opacity-50 d-block mb-2"></i>
                    Belum ada lowongan kerja aktif saat ini. Pantau terus informasi dari BKK SMKN 1 Cikampek.
                </div>
            <?php else: ?>
                <div class="row g-3">
                    <?php foreach ($lowongan_aktif as $lw): ?>
                    <div class="col-md-6">
                        <div class="bkk-card p-4 h-100 d-flex flex-column justify-content-between">
                            <div>
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill"><?= htmlspecialchars($lw['jurusan_target'] ?: 'Semua Jurusan') ?></span>
                                    <?php if (!empty($lw['batas_lamaran'])): ?>
                                        <small class="text-danger fw-semibold"><i class="bi bi-clock me-1"></i>Batas: <?= date('d/m/Y', strtotime($lw['batas_lamaran'])) ?></small>
                                    <?php endif; ?>
                                </div>
                                <h5 class="fw-bold mb-1"><?= htmlspecialchars($lw['judul_lowongan']) ?></h5>
                                <div class="small text-primary fw-semibold mb-2">
                                    <i class="bi bi-building me-1"></i><?= htmlspecialchars($lw['nama_perusahaan']) ?>
                                    <?= !empty($lw['lokasi']) ? ' &bull; ' . htmlspecialchars($lw['lokasi']) : '' ?>
                                </div>
                                <?php if (!empty($lw['gaji_info'])): ?>
                                    <div class="small text-success fw-semibold mb-2"><i class="bi bi-cash-coin me-1"></i><?= htmlspecialchars($lw['gaji_info']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($lw['kualifikasi'])): ?>
                                    <div class="small text-muted mb-2"><strong>Kualifikasi:</strong> <?= nl2br(htmlspecialchars($lw['kualifikasi'])) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($lw['deskripsi'])): ?>
                                    <div class="small text-muted mb-2"><?= nl2br(htmlspecialchars($lw['deskripsi'])) ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="border-top pt-3 mt-2 d-flex flex-wrap gap-2">
                                <button type="button" class="btn btn-success btn-sm rounded-pill px-3 fw-semibold" onclick="pilihLowonganLamar(<?= (int)$lw['id_lowongan'] ?>)">
                                    <i class="bi bi-send-fill me-1"></i>Daftar via BKK
                                </button>
                                <?php if (!empty($lw['link_daftar'])): ?>
                                    <a href="<?= htmlspecialchars($lw['link_daftar']) ?>" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm rounded-pill px-3">
                                        <i class="bi bi-box-arrow-up-right me-1"></i>Link Pendaftaran
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- TAB 2: JADWAL REKRUTMEN -->
        <div class="tab-pane fade" id="tab-rekrutmen">
            <div class="bkk-card overflow-hidden">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light small text-uppercase">
                            <tr><th>Kegiatan &amp; Perusahaan</th><th>Tanggal &amp; Waktu</th><th>Lokasi Tes</th><th>Persyaratan</th><th class="text-center">Status</th></tr>
                        </thead>
                        <tbody>
                            <?php if (empty($rekrutmen_list)): ?>
                                <tr><td colspan="5" class="text-center text-muted py-4">Belum ada jadwal rekrutmen terdekat.</td></tr>
                            <?php else: foreach ($rekrutmen_list as $rk): ?>
                            <tr>
                                <td class="small">
                                    <div class="fw-bold"><?= htmlspecialchars($rk['judul_kegiatan']) ?></div>
                                    <div class="text-muted"><?= htmlspecialchars($rk['nama_perusahaan']) ?></div>
                                </td>
                                <td class="small text-nowrap">
                                    <div><?= date('d/m/Y', strtotime($rk['tanggal_kegiatan'])) ?></div>
                                    <div class="text-muted"><?= htmlspecialchars($rk['waktu_kegiatan']) ?></div>
                                </td>
                                <td class="small"><?= htmlspecialchars($rk['lokasi_tes']) ?></td>
                                <td class="small text-muted"><?= nl2br(htmlspecialchars($rk['persyaratan'] ?: '-')) ?></td>
                                <td class="text-center"><span class="badge bg-primary rounded-pill"><?= strtoupper($rk['status']) ?></span></td>
                            </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- TAB 3: DAFTAR PENCARI KERJA -->
        <div class="tab-pane fade" id="tab-daftar">
            <div class="row g-4">
                <div class="col-lg-5">
                    <div class="bkk-card p-4">
                        <h5 class="fw-bold mb-3"><i class="bi bi-person-plus-fill text-success me-2"></i>Formulir Pencari Kerja / Lamar</h5>
                        <form method="POST" class="d-grid gap-3">
                            <input type="hidden" name="aksi" value="daftar_pencari">
                            <div>
                                <label class="form-label small fw-semibold mb-1">Pilih Lowongan (Opsional)</label>
                                <select name="id_lowongan" id="selectLowonganSiswa" class="form-select form-select-sm">
                                    <option value="0">-- Pendaftaran Pencari Kerja Umum --</option>
                                    <?php foreach ($lowongan_aktif as $lw): ?>
                                        <option value="<?= (int)$lw['id_lowongan'] ?>"><?= htmlspecialchars($lw['judul_lowongan'] . ' — ' . $lw['nama_perusahaan']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="row g-2">
                                <div class="col-6">
                                    <label class="form-label small fw-semibold mb-1">Tahun Lulus</label>
                                    <input type="text" name="tahun_lulus" class="form-control form-control-sm" value="<?= date('Y') ?>">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-semibold mb-1">No. HP / WA Aktif <span class="text-danger">*</span></label>
                                    <input type="text" name="no_hp" class="form-control form-control-sm" required placeholder="0812...">
                                </div>
                            </div>
                            <div>
                                <label class="form-label small fw-semibold mb-1">Email Aktif</label>
                                <input type="email" name="email" class="form-control form-control-sm" placeholder="nama@email.com">
                            </div>
                            <div>
                                <label class="form-label small fw-semibold mb-1">Keahlian / Sertifikat Kompetensi</label>
                                <input type="text" name="keahlian" class="form-control form-control-sm" placeholder="Contoh: PLC, AutoCAD, Las SMAW, BNSP">
                            </div>
                            <div>
                                <label class="form-label small fw-semibold mb-1">Catatan Tambahan</label>
                                <textarea name="catatan" class="form-control form-control-sm" rows="2" placeholder="Siap ditempatkan di luar kota..."></textarea>
                            </div>
                            <button type="submit" class="btn btn-success fw-bold rounded-pill py-2"><i class="bi bi-send-fill me-1"></i>Kirim Pendaftaran BKK</button>
                        </form>
                    </div>
                </div>
                <div class="col-lg-7">
                    <div class="bkk-card overflow-hidden">
                        <div class="p-3 bg-light border-bottom fw-bold small"><i class="bi bi-clock-history text-success me-1"></i>Riwayat Lamaran / Pendaftaran Anda</div>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover align-middle mb-0">
                                <thead class="table-light small">
                                    <tr><th>Lowongan / Tujuan</th><th>Tanggal</th><th class="text-center">Status</th></tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($lamaran_saya)): ?>
                                        <tr><td colspan="3" class="text-center text-muted py-4">Anda belum mengirim pendaftaran BKK.</td></tr>
                                    <?php else: foreach ($lamaran_saya as $ls): ?>
                                    <tr>
                                        <td class="small">
                                            <div class="fw-semibold"><?= !empty($ls['judul_lowongan']) ? htmlspecialchars($ls['judul_lowongan'] . ' (' . $ls['nama_perusahaan'] . ')') : 'Pendaftaran Pencari Kerja Umum' ?></div>
                                            <div class="text-muted"><?= htmlspecialchars($ls['keahlian'] ?: '-') ?></div>
                                        </td>
                                        <td class="small text-nowrap"><?= date('d/m/Y', strtotime($ls['created_at'])) ?></td>
                                        <td class="text-center">
                                            <?php $sCls = $ls['status_lamaran'] === 'diterima' ? 'bg-success' : ($ls['status_lamaran'] === 'ditolak' ? 'bg-danger' : 'bg-info text-dark'); ?>
                                            <span class="badge <?= $sCls ?> rounded-pill"><?= ucfirst($ls['status_lamaran']) ?></span>
                                        </td>
                                    </tr>
                                    <?php endforeach; endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 4: PENEMPATAN LULUSAN -->
        <div class="tab-pane fade" id="tab-penempatan">
            <div class="bkk-card overflow-hidden">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light small text-uppercase">
                            <tr><th>Nama Lulusan</th><th>Jurusan / Lulus</th><th>Perusahaan / Instansi</th><th>Jabatan &amp; Kota</th><th class="text-center">Kategori</th></tr>
                        </thead>
                        <tbody>
                            <?php if (empty($penempatan_list)): ?>
                                <tr><td colspan="5" class="text-center text-muted py-4">Belum ada data penempatan lulusan yang dipublikasikan.</td></tr>
                            <?php else: foreach ($penempatan_list as $pn): ?>
                            <tr>
                                <td class="small fw-bold"><?= htmlspecialchars($pn['nama_lulusan']) ?></td>
                                <td class="small"><?= htmlspecialchars($pn['jurusan'] ?: '-') ?> &bull; <?= htmlspecialchars($pn['tahun_lulus'] ?: '-') ?></td>
                                <td class="small fw-semibold"><?= htmlspecialchars($pn['nama_perusahaan']) ?></td>
                                <td class="small text-muted"><?= htmlspecialchars($pn['jabatan'] ?: '-') ?><?= !empty($pn['kota_kerja']) ? ' (' . htmlspecialchars($pn['kota_kerja']) . ')' : '' ?></td>
                                <td class="text-center"><span class="badge bg-success-subtle text-success rounded-pill"><?= ucfirst($pn['status_kerja']) ?></span></td>
                            </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
function pilihLowonganLamar(idLow) {
    const sel = document.getElementById('selectLowonganSiswa');
    if (sel) sel.value = String(idLow);
    const tabBtn = document.querySelector('[data-bs-target="#tab-daftar"]');
    if (tabBtn) bootstrap.Tab.getOrCreateInstance(tabBtn).show();
    window.scrollTo({ top: 0, behavior: 'smooth' });
}
</script>
</body>
</html>
