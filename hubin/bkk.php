<?php
session_start();
include '../config/koneksi.php';
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/../includes/bkk_tracer_db.php';

hubin_require_auth();
bkk_tracer_ensure_tables($conn);

$allowed_tabs = ['lowongan', 'rekrutmen', 'pencari', 'penempatan'];
$active_tab = isset($_GET['tab']) ? trim((string)$_GET['tab']) : 'lowongan';
if (!in_array($active_tab, $allowed_tabs, true)) {
    $active_tab = 'lowongan';
}

$flash_msg  = '';
$flash_type = 'success';
$user_aktor = trim((string)($_SESSION['nama_user'] ?? $_SESSION['username'] ?? 'Staf Hubin'));

// Proses CRUD POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = trim((string)($_POST['aksi'] ?? ''));

    // 1. Lowongan Kerja
    if ($aksi === 'simpan_lowongan') {
        $active_tab = 'lowongan';
        $judul   = trim((string)($_POST['judul_lowongan'] ?? ''));
        $perus   = trim((string)($_POST['nama_perusahaan'] ?? ''));
        $posisi  = trim((string)($_POST['posisi'] ?? ''));
        $jurusan = trim((string)($_POST['jurusan_target'] ?? 'Semua Jurusan'));
        $lokasi  = trim((string)($_POST['lokasi'] ?? ''));
        $gaji    = trim((string)($_POST['gaji_info'] ?? ''));
        $kual    = trim((string)($_POST['kualifikasi'] ?? ''));
        $desk    = trim((string)($_POST['deskripsi'] ?? ''));
        $batas   = trim((string)($_POST['batas_lamaran'] ?? ''));
        $batasDb = preg_match('/^\d{4}-\d{2}-\d{2}$/', $batas) ? $batas : null;
        $link    = trim((string)($_POST['link_daftar'] ?? ''));
        $kontak  = trim((string)($_POST['kontak'] ?? ''));
        $status  = ($_POST['status'] ?? 'aktif') === 'tutup' ? 'tutup' : 'aktif';

        if ($judul === '' || $perus === '') {
            $flash_type = 'danger';
            $flash_msg  = 'Judul lowongan dan nama perusahaan wajib diisi.';
        } else {
            $st = $conn->prepare("
                INSERT INTO bkk_lowongan
                (judul_lowongan, nama_perusahaan, posisi, jurusan_target, lokasi, gaji_info, kualifikasi, deskripsi, batas_lamaran, link_daftar, kontak, status, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            if ($st) {
                $st->bind_param('sssssssssssss', $judul, $perus, $posisi, $jurusan, $lokasi, $gaji, $kual, $desk, $batasDb, $link, $kontak, $status, $user_aktor);
                if ($st->execute()) {
                    $flash_msg = 'Lowongan kerja berhasil ditambahkan.';
                } else {
                    $flash_type = 'danger';
                    $flash_msg  = 'Gagal menyimpan lowongan: ' . $st->error;
                }
                $st->close();
            }
        }
    } elseif ($aksi === 'toggle_lowongan') {
        $active_tab = 'lowongan';
        $idL = (int)($_POST['id_lowongan'] ?? 0);
        $stNew = ($_POST['status'] ?? 'aktif') === 'tutup' ? 'tutup' : 'aktif';
        if ($idL > 0) {
            $st = $conn->prepare("UPDATE bkk_lowongan SET status = ? WHERE id_lowongan = ?");
            $st->bind_param('si', $stNew, $idL);
            $st->execute();
            $st->close();
            $flash_msg = 'Status lowongan diperbarui menjadi ' . strtoupper($stNew) . '.';
        }
    } elseif ($aksi === 'hapus_lowongan') {
        $active_tab = 'lowongan';
        $idL = (int)($_POST['id_lowongan'] ?? 0);
        if ($idL > 0) {
            $st = $conn->prepare("DELETE FROM bkk_lowongan WHERE id_lowongan = ?");
            $st->bind_param('i', $idL);
            $st->execute();
            $st->close();
            $flash_msg = 'Lowongan kerja berhasil dihapus.';
        }
    }

    // 2. Informasi Rekrutmen
    elseif ($aksi === 'simpan_rekrutmen') {
        $active_tab = 'rekrutmen';
        $judul  = trim((string)($_POST['judul_kegiatan'] ?? ''));
        $perus  = trim((string)($_POST['nama_perusahaan'] ?? ''));
        $tgl    = trim((string)($_POST['tanggal_kegiatan'] ?? date('Y-m-d')));
        $waktu  = trim((string)($_POST['waktu_kegiatan'] ?? '08:00 WIB - Selesai'));
        $lokasi = trim((string)($_POST['lokasi_tes'] ?? 'Aula SMKN 1 Cikampek'));
        $kuota  = max(0, (int)($_POST['kuota'] ?? 0));
        $syarat = trim((string)($_POST['persyaratan'] ?? ''));
        $ket    = trim((string)($_POST['keterangan'] ?? ''));
        $status = $_POST['status'] ?? 'terjadwal';
        if (!in_array($status, ['terjadwal', 'berlangsung', 'selesai'], true)) $status = 'terjadwal';

        if ($judul === '' || $perus === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) {
            $flash_type = 'danger';
            $flash_msg  = 'Judul kegiatan, perusahaan, dan tanggal rekrutmen wajib diisi.';
        } else {
            $st = $conn->prepare("
                INSERT INTO bkk_rekrutmen
                (judul_kegiatan, nama_perusahaan, tanggal_kegiatan, waktu_kegiatan, lokasi_tes, kuota, persyaratan, keterangan, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            if ($st) {
                $st->bind_param('sssssisss', $judul, $perus, $tgl, $waktu, $lokasi, $kuota, $syarat, $ket, $status);
                if ($st->execute()) {
                    $flash_msg = 'Informasi jadwal rekrutmen berhasil disimpan.';
                } else {
                    $flash_type = 'danger';
                    $flash_msg  = 'Gagal menyimpan rekrutmen: ' . $st->error;
                }
                $st->close();
            }
        }
    } elseif ($aksi === 'hapus_rekrutmen') {
        $active_tab = 'rekrutmen';
        $idR = (int)($_POST['id_rekrutmen'] ?? 0);
        if ($idR > 0) {
            $st = $conn->prepare("DELETE FROM bkk_rekrutmen WHERE id_rekrutmen = ?");
            $st->bind_param('i', $idR);
            $st->execute();
            $st->close();
            $flash_msg = 'Data rekrutmen berhasil dihapus.';
        }
    }

    // 3. Data Pencari Kerja
    elseif ($aksi === 'simpan_pencari') {
        $active_tab = 'pencari';
        $idLow  = (int)($_POST['id_lowongan'] ?? 0);
        $nama   = trim((string)($_POST['nama_lengkap'] ?? ''));
        $nis    = trim((string)($_POST['nis'] ?? ''));
        $jur    = trim((string)($_POST['jurusan'] ?? ''));
        $thn    = trim((string)($_POST['tahun_lulus'] ?? date('Y')));
        $hp     = trim((string)($_POST['no_hp'] ?? ''));
        $email  = trim((string)($_POST['email'] ?? ''));
        $skill  = trim((string)($_POST['keahlian'] ?? ''));
        $cat    = trim((string)($_POST['catatan'] ?? ''));

        if ($nama === '') {
            $flash_type = 'danger';
            $flash_msg  = 'Nama pencari kerja wajib diisi.';
        } else {
            $st = $conn->prepare("
                INSERT INTO bkk_pencari_kerja
                (id_siswa, id_lowongan, nama_lengkap, nis, jurusan, tahun_lulus, no_hp, email, keahlian, status_lamaran, catatan)
                VALUES (0, ?, ?, ?, ?, ?, ?, ?, ?, 'terdaftar', ?)
            ");
            if ($st) {
                $st->bind_param('issssssss', $idLow, $nama, $nis, $jur, $thn, $hp, $email, $skill, $cat);
                if ($st->execute()) {
                    $flash_msg = 'Data pencari kerja berhasil ditambahkan.';
                }
                $st->close();
            }
        }
    } elseif ($aksi === 'update_status_pencari') {
        $active_tab = 'pencari';
        $idP   = (int)($_POST['id_pencari'] ?? 0);
        $stLam = trim((string)($_POST['status_lamaran'] ?? 'terdaftar'));
        if ($idP > 0 && in_array($stLam, ['terdaftar', 'diproses', 'wawancara', 'diterima', 'ditolak'], true)) {
            $st = $conn->prepare("UPDATE bkk_pencari_kerja SET status_lamaran = ? WHERE id_pencari = ?");
            $st->bind_param('si', $stLam, $idP);
            $st->execute();
            $st->close();
            $flash_msg = 'Status lamaran berhasil diperbarui menjadi ' . strtoupper($stLam) . '.';
        }
    } elseif ($aksi === 'hapus_pencari') {
        $active_tab = 'pencari';
        $idP = (int)($_POST['id_pencari'] ?? 0);
        if ($idP > 0) {
            $st = $conn->prepare("DELETE FROM bkk_pencari_kerja WHERE id_pencari = ?");
            $st->bind_param('i', $idP);
            $st->execute();
            $st->close();
            $flash_msg = 'Data pencari kerja berhasil dihapus.';
        }
    }

    // 4. Penempatan Lulusan
    elseif ($aksi === 'simpan_penempatan') {
        $active_tab = 'penempatan';
        $nama   = trim((string)($_POST['nama_lulusan'] ?? ''));
        $nis    = trim((string)($_POST['nis'] ?? ''));
        $jur    = trim((string)($_POST['jurusan'] ?? ''));
        $thn    = trim((string)($_POST['tahun_lulus'] ?? date('Y')));
        $perus  = trim((string)($_POST['nama_perusahaan'] ?? ''));
        $jab    = trim((string)($_POST['jabatan'] ?? ''));
        $kota   = trim((string)($_POST['kota_kerja'] ?? ''));
        $tgl    = trim((string)($_POST['tanggal_mulai'] ?? ''));
        $tglDb  = preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl) ? $tgl : null;
        $stKrj  = $_POST['status_kerja'] ?? 'bekerja';
        if (!in_array($stKrj, ['bekerja', 'wirausaha', 'kuliah'], true)) $stKrj = 'bekerja';
        $ket    = trim((string)($_POST['keterangan'] ?? ''));

        if ($nama === '' || $perus === '') {
            $flash_type = 'danger';
            $flash_msg  = 'Nama lulusan dan nama perusahaan/instansi wajib diisi.';
        } else {
            $st = $conn->prepare("
                INSERT INTO bkk_penempatan
                (id_siswa, nama_lulusan, nis, jurusan, tahun_lulus, nama_perusahaan, jabatan, kota_kerja, tanggal_mulai, status_kerja, keterangan)
                VALUES (0, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            if ($st) {
                $st->bind_param('ssssssssss', $nama, $nis, $jur, $thn, $perus, $jab, $kota, $tglDb, $stKrj, $ket);
                if ($st->execute()) {
                    $flash_msg = 'Data penempatan lulusan berhasil disimpan.';
                }
                $st->close();
            }
        }
    } elseif ($aksi === 'hapus_penempatan') {
        $active_tab = 'penempatan';
        $idPen = (int)($_POST['id_penempatan'] ?? 0);
        if ($idPen > 0) {
            $st = $conn->prepare("DELETE FROM bkk_penempatan WHERE id_penempatan = ?");
            $st->bind_param('i', $idPen);
            $st->execute();
            $st->close();
            $flash_msg = 'Data penempatan lulusan berhasil dihapus.';
        }
    }
}

// Ambil seluruh data 4 modul BKK
$lowongan_list   = [];
$rekrutmen_list  = [];
$pencari_list    = [];
$penempatan_list = [];

if ($r1 = @$conn->query("SELECT * FROM bkk_lowongan ORDER BY status ASC, created_at DESC")) {
    while ($row = $r1->fetch_assoc()) $lowongan_list[] = $row;
}
if ($r2 = @$conn->query("SELECT * FROM bkk_rekrutmen ORDER BY tanggal_kegiatan DESC, id_rekrutmen DESC")) {
    while ($row = $r2->fetch_assoc()) $rekrutmen_list[] = $row;
}
if ($r3 = @$conn->query("
    SELECT pk.*, l.judul_lowongan, l.nama_perusahaan AS low_perusahaan
    FROM bkk_pencari_kerja pk
    LEFT JOIN bkk_lowongan l ON l.id_lowongan = pk.id_lowongan
    ORDER BY pk.created_at DESC
")) {
    while ($row = $r3->fetch_assoc()) $pencari_list[] = $row;
}
if ($r4 = @$conn->query("SELECT * FROM bkk_penempatan ORDER BY tanggal_mulai DESC, id_penempatan DESC")) {
    while ($row = $r4->fetch_assoc()) $penempatan_list[] = $row;
}

$cnt_low_aktif = count(array_filter($lowongan_list, function ($x) { return ($x['status'] ?? '') === 'aktif'; }));
$cnt_rek       = count($rekrutmen_list);
$cnt_pencari   = count($pencari_list);
$cnt_penemp    = count($penempatan_list);

$tab_titles = [
    'lowongan'   => 'BKK — Pendataan Lowongan Kerja',
    'rekrutmen'  => 'BKK — Informasi Rekrutmen',
    'pencari'    => 'BKK — Data Pencari Kerja',
    'penempatan' => 'BKK — Penempatan Lulusan',
];

hubin_render_layout_start($tab_titles[$active_tab] ?? 'Bursa Kerja Khusus (BKK)', 'bkk.php?tab=' . $active_tab);
?>

<div class="hubin-hero mb-4">
    <div class="hubin-hero-inner">
        <div>
            <div class="pw-eyebrow"><i class="bi bi-briefcase-fill"></i> Bursa Kerja Khusus (BKK) &bull; SMKN 1 Cikampek</div>
            <h3 class="fw-bold mb-1">Portal Bursa Kerja Khusus (BKK)</h3>
            <div class="small opacity-75">
                Kelola lowongan kerja mitra DUDI, jadwal rekrutmen, pelamar pencari kerja, dan penempatan lulusan — tersinkron langsung dengan menu <strong>Alumni &rarr; BKK</strong> di Portal Siswa.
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
        <a href="?tab=lowongan" class="text-decoration-none">
            <div class="hubin-kpi h-100">
                <div class="small text-muted fw-bold text-uppercase" style="font-size:0.72rem;">Lowongan Aktif</div>
                <div class="fs-3 fw-bold text-success mt-1"><?= $cnt_low_aktif ?> <small class="fs-6 text-muted fw-normal">/ <?= count($lowongan_list) ?></small></div>
                <div class="small text-muted">Pendataan lowongan DUDI</div>
            </div>
        </a>
    </div>
    <div class="col-6 col-lg-3">
        <a href="?tab=rekrutmen" class="text-decoration-none">
            <div class="hubin-kpi h-100" style="border-top-color:#0284c7;">
                <div class="small text-muted fw-bold text-uppercase" style="font-size:0.72rem;">Info Rekrutmen</div>
                <div class="fs-3 fw-bold text-primary mt-1"><?= $cnt_rek ?></div>
                <div class="small text-muted">Jadwal tes &amp; interview</div>
            </div>
        </a>
    </div>
    <div class="col-6 col-lg-3">
        <a href="?tab=pencari" class="text-decoration-none">
            <div class="hubin-kpi h-100" style="border-top-color:#f59e0b;">
                <div class="small text-muted fw-bold text-uppercase" style="font-size:0.72rem;">Pencari Kerja</div>
                <div class="fs-3 fw-bold text-warning mt-1"><?= $cnt_pencari ?></div>
                <div class="small text-muted">Pelamar terdaftar</div>
            </div>
        </a>
    </div>
    <div class="col-6 col-lg-3">
        <a href="?tab=penempatan" class="text-decoration-none">
            <div class="hubin-kpi h-100" style="border-top-color:#7c3aed;">
                <div class="small text-muted fw-bold text-uppercase" style="font-size:0.72rem;">Penempatan Lulusan</div>
                <div class="fs-3 fw-bold mt-1" style="color:#7c3aed;"><?= $cnt_penemp ?></div>
                <div class="small text-muted">Terserap kerja / BMW</div>
            </div>
        </a>
    </div>
</div>

<!-- Tab Navigation -->
<ul class="nav nav-pills gap-2 mb-3">
    <li class="nav-item"><a class="nav-link rounded-pill <?= $active_tab === 'lowongan' ? 'active bg-success' : 'bg-white border text-dark' ?>" href="?tab=lowongan"><i class="bi bi-megaphone-fill me-1"></i>Pendataan Lowongan</a></li>
    <li class="nav-item"><a class="nav-link rounded-pill <?= $active_tab === 'rekrutmen' ? 'active bg-success' : 'bg-white border text-dark' ?>" href="?tab=rekrutmen"><i class="bi bi-calendar-event-fill me-1"></i>Informasi Rekrutmen</a></li>
    <li class="nav-item"><a class="nav-link rounded-pill <?= $active_tab === 'pencari' ? 'active bg-success' : 'bg-white border text-dark' ?>" href="?tab=pencari"><i class="bi bi-person-badge-fill me-1"></i>Data Pencari Kerja</a></li>
    <li class="nav-item"><a class="nav-link rounded-pill <?= $active_tab === 'penempatan' ? 'active bg-success' : 'bg-white border text-dark' ?>" href="?tab=penempatan"><i class="bi bi-award-fill me-1"></i>Penempatan Lulusan</a></li>
</ul>

<?php if ($active_tab === 'lowongan'): ?>
<!-- TAB 1: PENDATAAN LOWONGAN -->
<div class="row g-4">
    <div class="col-lg-4">
        <div class="hubin-panel">
            <div class="hubin-panel-head"><h5 class="mb-0"><i class="bi bi-plus-circle-fill text-success me-2"></i>Tambah Lowongan Kerja</h5></div>
            <div class="p-3">
                <form method="POST" class="d-grid gap-2">
                    <input type="hidden" name="aksi" value="simpan_lowongan">
                    <div>
                        <label class="form-label small fw-bold mb-1">Judul Lowongan <span class="text-danger">*</span></label>
                        <input type="text" name="judul_lowongan" class="form-control form-control-sm" required placeholder="Contoh: Operator Produksi">
                    </div>
                    <div>
                        <label class="form-label small fw-bold mb-1">Nama Perusahaan <span class="text-danger">*</span></label>
                        <input type="text" name="nama_perusahaan" class="form-control form-control-sm" required placeholder="Contoh: PT. Pupuk Kujang">
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small fw-bold mb-1">Posisi</label>
                            <input type="text" name="posisi" class="form-control form-control-sm" placeholder="Teknisi / Staff">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold mb-1">Jurusan Target</label>
                            <input type="text" name="jurusan_target" class="form-control form-control-sm" value="Semua Jurusan">
                        </div>
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small fw-bold mb-1">Lokasi</label>
                            <input type="text" name="lokasi" class="form-control form-control-sm" placeholder="Karawang / Cikarang">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold mb-1">Batas Lamaran</label>
                            <input type="date" name="batas_lamaran" class="form-control form-control-sm">
                        </div>
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small fw-bold mb-1">Kisaran Gaji</label>
                            <input type="text" name="gaji_info" class="form-control form-control-sm" placeholder="UMK Karawang">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold mb-1">Kontak / WA</label>
                            <input type="text" name="kontak" class="form-control form-control-sm" placeholder="0812...">
                        </div>
                    </div>
                    <div>
                        <label class="form-label small fw-bold mb-1">Kualifikasi</label>
                        <textarea name="kualifikasi" class="form-control form-control-sm" rows="2" placeholder="Lulusan SMK, usia maks. 22 th..."></textarea>
                    </div>
                    <div>
                        <label class="form-label small fw-bold mb-1">Deskripsi / Link Pendaftaran</label>
                        <input type="text" name="link_daftar" class="form-control form-control-sm mb-1" placeholder="https://... (opsional)">
                        <textarea name="deskripsi" class="form-control form-control-sm" rows="2" placeholder="Informasi tambahan..."></textarea>
                    </div>
                    <button type="submit" class="btn btn-success btn-sm fw-bold rounded-pill py-2 mt-1"><i class="bi bi-save me-1"></i>Simpan Lowongan</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="hubin-panel">
            <div class="hubin-panel-head">
                <h5 class="mb-0"><i class="bi bi-list-ul text-success me-2"></i>Daftar Lowongan Kerja (<?= count($lowongan_list) ?>)</h5>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light small text-uppercase">
                        <tr><th>Lowongan &amp; Perusahaan</th><th>Jurusan &amp; Lokasi</th><th>Batas</th><th class="text-center">Status</th><th class="text-center">Aksi</th></tr>
                    </thead>
                    <tbody>
                        <?php if (empty($lowongan_list)): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">Belum ada data lowongan kerja.</td></tr>
                        <?php else: foreach ($lowongan_list as $lw): ?>
                        <tr>
                            <td class="small">
                                <div class="fw-bold text-dark"><?= hubin_h($lw['judul_lowongan']) ?></div>
                                <div class="text-muted"><?= hubin_h($lw['nama_perusahaan']) ?><?= !empty($lw['posisi']) ? ' &bull; ' . hubin_h($lw['posisi']) : '' ?></div>
                            </td>
                            <td class="small">
                                <div><?= hubin_h($lw['jurusan_target'] ?: 'Semua Jurusan') ?></div>
                                <div class="text-muted"><?= hubin_h($lw['lokasi'] ?: '-') ?></div>
                            </td>
                            <td class="small text-nowrap"><?= hubin_tgl_indo($lw['batas_lamaran']) ?></td>
                            <td class="text-center">
                                <span class="badge <?= $lw['status'] === 'aktif' ? 'bg-success' : 'bg-secondary' ?> rounded-pill"><?= strtoupper($lw['status']) ?></span>
                            </td>
                            <td class="text-center text-nowrap">
                                <form method="POST" class="d-inline">
                                    <input type="hidden" name="aksi" value="toggle_lowongan">
                                    <input type="hidden" name="id_lowongan" value="<?= (int)$lw['id_lowongan'] ?>">
                                    <input type="hidden" name="status" value="<?= $lw['status'] === 'aktif' ? 'tutup' : 'aktif' ?>">
                                    <button class="btn btn-sm btn-outline-secondary" title="Ubah status"><i class="bi bi-arrow-repeat"></i></button>
                                </form>
                                <form method="POST" class="d-inline" onsubmit="return confirm('Hapus lowongan ini?')">
                                    <input type="hidden" name="aksi" value="hapus_lowongan">
                                    <input type="hidden" name="id_lowongan" value="<?= (int)$lw['id_lowongan'] ?>">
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

<?php elseif ($active_tab === 'rekrutmen'): ?>
<!-- TAB 2: INFORMASI REKRUTMEN -->
<div class="row g-4">
    <div class="col-lg-4">
        <div class="hubin-panel">
            <div class="hubin-panel-head"><h5 class="mb-0"><i class="bi bi-calendar-plus-fill text-primary me-2"></i>Tambah Info Rekrutmen</h5></div>
            <div class="p-3">
                <form method="POST" class="d-grid gap-2">
                    <input type="hidden" name="aksi" value="simpan_rekrutmen">
                    <div>
                        <label class="form-label small fw-bold mb-1">Judul Kegiatan <span class="text-danger">*</span></label>
                        <input type="text" name="judul_kegiatan" class="form-control form-control-sm" required placeholder="Tes Psikotes & Interview Batch 1">
                    </div>
                    <div>
                        <label class="form-label small fw-bold mb-1">Perusahaan Penyelenggara <span class="text-danger">*</span></label>
                        <input type="text" name="nama_perusahaan" class="form-control form-control-sm" required placeholder="PT. Astra Honda Motor">
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small fw-bold mb-1">Tanggal <span class="text-danger">*</span></label>
                            <input type="date" name="tanggal_kegiatan" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold mb-1">Waktu</label>
                            <input type="text" name="waktu_kegiatan" class="form-control form-control-sm" value="08:00 WIB - Selesai">
                        </div>
                    </div>
                    <div class="row g-2">
                        <div class="col-8">
                            <label class="form-label small fw-bold mb-1">Lokasi Tes</label>
                            <input type="text" name="lokasi_tes" class="form-control form-control-sm" value="Aula SMKN 1 Cikampek">
                        </div>
                        <div class="col-4">
                            <label class="form-label small fw-bold mb-1">Kuota</label>
                            <input type="number" name="kuota" class="form-control form-control-sm" min="0" value="50">
                        </div>
                    </div>
                    <div>
                        <label class="form-label small fw-bold mb-1">Persyaratan &amp; Berkas</label>
                        <textarea name="persyaratan" class="form-control form-control-sm" rows="2" placeholder="Membawa CV, fotokopi ijazah, alat tulis..."></textarea>
                    </div>
                    <div>
                        <label class="form-label small fw-bold mb-1">Status</label>
                        <select name="status" class="form-select form-select-sm">
                            <option value="terjadwal">Terjadwal</option>
                            <option value="berlangsung">Sedang Berlangsung</option>
                            <option value="selesai">Selesai</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm fw-bold rounded-pill py-2 mt-1"><i class="bi bi-save me-1"></i>Simpan Jadwal Rekrutmen</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="hubin-panel">
            <div class="hubin-panel-head"><h5 class="mb-0"><i class="bi bi-calendar-event-fill text-primary me-2"></i>Jadwal &amp; Informasi Rekrutmen (<?= count($rekrutmen_list) ?>)</h5></div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light small text-uppercase">
                        <tr><th>Kegiatan &amp; Perusahaan</th><th>Jadwal &amp; Lokasi</th><th class="text-center">Kuota</th><th class="text-center">Status</th><th class="text-center">Aksi</th></tr>
                    </thead>
                    <tbody>
                        <?php if (empty($rekrutmen_list)): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">Belum ada jadwal rekrutmen.</td></tr>
                        <?php else: foreach ($rekrutmen_list as $rk): ?>
                        <tr>
                            <td class="small">
                                <div class="fw-bold"><?= hubin_h($rk['judul_kegiatan']) ?></div>
                                <div class="text-muted"><?= hubin_h($rk['nama_perusahaan']) ?></div>
                            </td>
                            <td class="small">
                                <div><i class="bi bi-calendar3 me-1"></i><?= hubin_tgl_indo($rk['tanggal_kegiatan']) ?> (<?= hubin_h($rk['waktu_kegiatan']) ?>)</div>
                                <div class="text-muted"><i class="bi bi-geo-alt me-1"></i><?= hubin_h($rk['lokasi_tes']) ?></div>
                            </td>
                            <td class="text-center small fw-bold"><?= (int)$rk['kuota'] > 0 ? (int)$rk['kuota'] : '-' ?></td>
                            <td class="text-center">
                                <?php $rCls = $rk['status'] === 'berlangsung' ? 'bg-success' : ($rk['status'] === 'terjadwal' ? 'bg-primary' : 'bg-secondary'); ?>
                                <span class="badge <?= $rCls ?> rounded-pill"><?= strtoupper($rk['status']) ?></span>
                            </td>
                            <td class="text-center">
                                <form method="POST" class="d-inline" onsubmit="return confirm('Hapus jadwal rekrutmen ini?')">
                                    <input type="hidden" name="aksi" value="hapus_rekrutmen">
                                    <input type="hidden" name="id_rekrutmen" value="<?= (int)$rk['id_rekrutmen'] ?>">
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

<?php elseif ($active_tab === 'pencari'): ?>
<!-- TAB 3: DATA PENCARI KERJA -->
<div class="row g-4">
    <div class="col-lg-4">
        <div class="hubin-panel">
            <div class="hubin-panel-head"><h5 class="mb-0"><i class="bi bi-person-plus-fill text-warning me-2"></i>Tambah Pencari Kerja</h5></div>
            <div class="p-3">
                <form method="POST" class="d-grid gap-2">
                    <input type="hidden" name="aksi" value="simpan_pencari">
                    <div>
                        <label class="form-label small fw-bold mb-1">Nama Lengkap <span class="text-danger">*</span></label>
                        <input type="text" name="nama_lengkap" class="form-control form-control-sm" required>
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small fw-bold mb-1">NIS</label>
                            <input type="text" name="nis" class="form-control form-control-sm">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold mb-1">Tahun Lulus</label>
                            <input type="text" name="tahun_lulus" class="form-control form-control-sm" value="<?= date('Y') ?>">
                        </div>
                    </div>
                    <div>
                        <label class="form-label small fw-bold mb-1">Jurusan / Kompetensi</label>
                        <input type="text" name="jurusan" class="form-control form-control-sm" placeholder="TEI / TOI / TKL / Mesin">
                    </div>
                    <div>
                        <label class="form-label small fw-bold mb-1">Lowongan yang Dilamar</label>
                        <select name="id_lowongan" class="form-select form-select-sm">
                            <option value="0">-- Umum / Belum pilih lowongan --</option>
                            <?php foreach ($lowongan_list as $lw): ?>
                                <option value="<?= (int)$lw['id_lowongan'] ?>"><?= hubin_h($lw['judul_lowongan'] . ' — ' . $lw['nama_perusahaan']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row g-2">
                        <div class="col-6"><input type="text" name="no_hp" class="form-control form-control-sm" placeholder="No. HP / WA"></div>
                        <div class="col-6"><input type="email" name="email" class="form-control form-control-sm" placeholder="Email"></div>
                    </div>
                    <div>
                        <input type="text" name="keahlian" class="form-control form-control-sm" placeholder="Keahlian / Sertifikat (opsional)">
                    </div>
                    <button type="submit" class="btn btn-warning text-dark btn-sm fw-bold rounded-pill py-2 mt-1"><i class="bi bi-save me-1"></i>Simpan Pencari Kerja</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="hubin-panel">
            <div class="hubin-panel-head"><h5 class="mb-0"><i class="bi bi-person-badge-fill text-warning me-2"></i>Daftar Pencari Kerja &amp; Pelamar (<?= count($pencari_list) ?>)</h5></div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light small text-uppercase">
                        <tr><th>Nama &amp; Jurusan</th><th>Lowongan / Kontak</th><th class="text-center">Status Lamaran</th><th class="text-center">Aksi</th></tr>
                    </thead>
                    <tbody>
                        <?php if (empty($pencari_list)): ?>
                            <tr><td colspan="4" class="text-center text-muted py-4">Belum ada pencari kerja terdaftar.</td></tr>
                        <?php else: foreach ($pencari_list as $pk): ?>
                        <tr>
                            <td class="small">
                                <div class="fw-bold"><?= hubin_h($pk['nama_lengkap']) ?></div>
                                <div class="text-muted"><?= hubin_h($pk['jurusan'] ?: '-') ?> &bull; Lulus <?= hubin_h($pk['tahun_lulus'] ?: '-') ?></div>
                            </td>
                            <td class="small">
                                <div><?= !empty($pk['judul_lowongan']) ? hubin_h($pk['judul_lowongan'] . ' (' . $pk['low_perusahaan'] . ')') : '<span class="text-muted">Pendaftaran Umum</span>' ?></div>
                                <div class="text-muted"><?= hubin_h($pk['no_hp'] ?: '-') ?> <?= !empty($pk['keahlian']) ? '&bull; ' . hubin_h($pk['keahlian']) : '' ?></div>
                            </td>
                            <td class="text-center">
                                <form method="POST" class="d-inline">
                                    <input type="hidden" name="aksi" value="update_status_pencari">
                                    <input type="hidden" name="id_pencari" value="<?= (int)$pk['id_pencari'] ?>">
                                    <select name="status_lamaran" class="form-select form-select-sm" style="width:125px; display:inline-block;" onchange="this.form.submit()">
                                        <?php foreach (['terdaftar','diproses','wawancara','diterima','ditolak'] as $stOpt): ?>
                                            <option value="<?= $stOpt ?>" <?= $pk['status_lamaran'] === $stOpt ? 'selected' : '' ?>><?= ucfirst($stOpt) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </form>
                            </td>
                            <td class="text-center">
                                <form method="POST" class="d-inline" onsubmit="return confirm('Hapus data pencari kerja ini?')">
                                    <input type="hidden" name="aksi" value="hapus_pencari">
                                    <input type="hidden" name="id_pencari" value="<?= (int)$pk['id_pencari'] ?>">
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

<?php else: ?>
<!-- TAB 4: PENEMPATAN LULUSAN -->
<div class="row g-4">
    <div class="col-lg-4">
        <div class="hubin-panel">
            <div class="hubin-panel-head"><h5 class="mb-0"><i class="bi bi-award-fill me-2" style="color:#7c3aed;"></i>Catat Penempatan Lulusan</h5></div>
            <div class="p-3">
                <form method="POST" class="d-grid gap-2">
                    <input type="hidden" name="aksi" value="simpan_penempatan">
                    <div>
                        <label class="form-label small fw-bold mb-1">Nama Lulusan <span class="text-danger">*</span></label>
                        <input type="text" name="nama_lulusan" class="form-control form-control-sm" required>
                    </div>
                    <div class="row g-2">
                        <div class="col-6"><input type="text" name="nis" class="form-control form-control-sm" placeholder="NIS"></div>
                        <div class="col-6"><input type="text" name="tahun_lulus" class="form-control form-control-sm" value="<?= date('Y') ?>" placeholder="Tahun Lulus"></div>
                    </div>
                    <div>
                        <label class="form-label small fw-bold mb-1">Jurusan</label>
                        <input type="text" name="jurusan" class="form-control form-control-sm" placeholder="Teknik Elektronika Industri">
                    </div>
                    <div>
                        <label class="form-label small fw-bold mb-1">Perusahaan / Kampus / Usaha <span class="text-danger">*</span></label>
                        <input type="text" name="nama_perusahaan" class="form-control form-control-sm" required placeholder="PT. ...">
                    </div>
                    <div class="row g-2">
                        <div class="col-6"><input type="text" name="jabatan" class="form-control form-control-sm" placeholder="Jabatan / Prodi"></div>
                        <div class="col-6"><input type="text" name="kota_kerja" class="form-control form-control-sm" placeholder="Kota"></div>
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small fw-bold mb-1">Tanggal Mulai</label>
                            <input type="date" name="tanggal_mulai" class="form-control form-control-sm">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold mb-1">Kategori BMW</label>
                            <select name="status_kerja" class="form-select form-select-sm">
                                <option value="bekerja">Bekerja</option>
                                <option value="wirausaha">Wirausaha</option>
                                <option value="kuliah">Melanjutkan Kuliah</option>
                            </select>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-success btn-sm fw-bold rounded-pill py-2 mt-1"><i class="bi bi-save me-1"></i>Simpan Penempatan</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="hubin-panel">
            <div class="hubin-panel-head"><h5 class="mb-0"><i class="bi bi-award-fill me-2" style="color:#7c3aed;"></i>Daftar Penempatan Lulusan (<?= count($penempatan_list) ?>)</h5></div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light small text-uppercase">
                        <tr><th>Nama Lulusan</th><th>Perusahaan / Instansi</th><th>Mulai</th><th class="text-center">Kategori</th><th class="text-center">Aksi</th></tr>
                    </thead>
                    <tbody>
                        <?php if (empty($penempatan_list)): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">Belum ada data penempatan lulusan.</td></tr>
                        <?php else: foreach ($penempatan_list as $pn): ?>
                        <tr>
                            <td class="small">
                                <div class="fw-bold"><?= hubin_h($pn['nama_lulusan']) ?></div>
                                <div class="text-muted"><?= hubin_h($pn['jurusan'] ?: '-') ?> &bull; Lulus <?= hubin_h($pn['tahun_lulus'] ?: '-') ?></div>
                            </td>
                            <td class="small">
                                <div class="fw-semibold"><?= hubin_h($pn['nama_perusahaan']) ?></div>
                                <div class="text-muted"><?= hubin_h($pn['jabatan'] ?: '-') ?><?= !empty($pn['kota_kerja']) ? ' &bull; ' . hubin_h($pn['kota_kerja']) : '' ?></div>
                            </td>
                            <td class="small text-nowrap"><?= hubin_tgl_indo($pn['tanggal_mulai']) ?></td>
                            <td class="text-center">
                                <?php $pCls = $pn['status_kerja'] === 'bekerja' ? 'bg-success' : ($pn['status_kerja'] === 'wirausaha' ? 'bg-warning text-dark' : 'bg-info text-dark'); ?>
                                <span class="badge <?= $pCls ?> rounded-pill"><?= ucfirst($pn['status_kerja']) ?></span>
                            </td>
                            <td class="text-center">
                                <form method="POST" class="d-inline" onsubmit="return confirm('Hapus data penempatan ini?')">
                                    <input type="hidden" name="aksi" value="hapus_penempatan">
                                    <input type="hidden" name="id_penempatan" value="<?= (int)$pn['id_penempatan'] ?>">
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
<?php endif; ?>

<?php hubin_render_layout_end(); ?>
