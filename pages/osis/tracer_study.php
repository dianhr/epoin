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

$flash_msg  = '';
$flash_type = 'success';

// Proses simpan Pendataan Alumni & Masa Tunggu Kerja
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'simpan_tracer_alumni') {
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
    $nis_v  = trim((string)($siswa_info['nis'] ?? ''));
    $jur_v  = trim((string)($siswa_info['nama_jurusan'] ?? ($siswa_info['nama_kelas'] ?? '')));

    $stCek = $conn->prepare("SELECT id_alumni FROM tracer_alumni WHERE id_siswa = ? LIMIT 1");
    $stCek->bind_param('i', $id_siswa);
    $stCek->execute();
    $exAl = $stCek->get_result()->fetch_assoc();
    $stCek->close();

    if ($exAl) {
        $idAl = (int)$exAl['id_alumni'];
        $stUpd = $conn->prepare("
            UPDATE tracer_alumni
            SET nama_alumni=?, nis=?, jurusan=?, tahun_lulus=?, no_hp=?, email=?, alamat=?,
                status_aktivitas=?, nama_instansi=?, jabatan_prodi=?, kota_instansi=?,
                masa_tunggu_bulan=?, kesesuaian_jurusan=?, rentang_gaji=?
            WHERE id_alumni = ?
        ");
        $stUpd->bind_param('sssssssssssissi', $nama_siswa, $nis_v, $jur_v, $thn, $hp, $email, $alamat, $stAkt, $inst, $jab, $kota, $tunggu, $sesuai, $gaji, $idAl);
        $stUpd->execute();
        $stUpd->close();
        $flash_msg = 'Data Tracer Study Alumni Anda berhasil diperbarui!';
    } else {
        $stIns = $conn->prepare("
            INSERT INTO tracer_alumni
            (id_siswa, nama_alumni, nis, jurusan, tahun_lulus, no_hp, email, alamat, status_aktivitas, nama_instansi, jabatan_prodi, kota_instansi, masa_tunggu_bulan, kesesuaian_jurusan, rentang_gaji)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stIns->bind_param('isssssssssssiss', $id_siswa, $nama_siswa, $nis_v, $jur_v, $thn, $hp, $email, $alamat, $stAkt, $inst, $jab, $kota, $tunggu, $sesuai, $gaji);
        $stIns->execute();
        $stIns->close();
        $flash_msg = 'Data Tracer Study Alumni Anda berhasil disimpan!';
    }
}

// Proses simpan Kuesioner & Umpan Balik Lulusan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'simpan_kuesioner_siswa') {
    $thn   = trim((string)($_POST['tahun_lulus'] ?? date('Y')));
    $jur_v = trim((string)($siswa_info['nama_jurusan'] ?? ($siswa_info['nama_kelas'] ?? '')));
    $sKur  = max(1, min(5, (int)($_POST['skor_kurikulum'] ?? 4)));
    $sKom  = max(1, min(5, (int)($_POST['skor_kompetensi'] ?? 4)));
    $sFas  = max(1, min(5, (int)($_POST['skor_fasilitas'] ?? 4)));
    $sBkk  = max(1, min(5, (int)($_POST['skor_bkk'] ?? 4)));
    $sGur  = max(1, min(5, (int)($_POST['skor_guru'] ?? 4)));
    $komp  = trim((string)($_POST['kompetensi_dibutuhkan'] ?? ''));
    $saran = trim((string)($_POST['saran_umpan_balik'] ?? ''));

    $stInsK = $conn->prepare("
        INSERT INTO tracer_kuesioner
        (id_alumni, id_siswa, nama_responden, tahun_lulus, jurusan, skor_kurikulum, skor_kompetensi, skor_fasilitas, skor_bkk, skor_guru, kompetensi_dibutuhkan, saran_umpan_balik)
        VALUES (0, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    if ($stInsK) {
        $stInsK->bind_param('isssiiiiiss', $id_siswa, $nama_siswa, $thn, $jur_v, $sKur, $sKom, $sFas, $sBkk, $sGur, $komp, $saran);
        if ($stInsK->execute()) {
            $flash_msg = 'Terima kasih! Kuesioner & umpan balik lulusan Anda berhasil dikirim ke Hubin SMKN 1 Cikampek.';
        }
        $stInsK->close();
    }
}

// Ambil data tracer & kuesioner milik siswa ini
$my_alumni = null;
$stMa = $conn->prepare("SELECT * FROM tracer_alumni WHERE id_siswa = ? LIMIT 1");
if ($stMa) {
    $stMa->bind_param('i', $id_siswa);
    $stMa->execute();
    $my_alumni = $stMa->get_result()->fetch_assoc();
    $stMa->close();
}

$my_kuesioner_cnt = 0;
$stMk = $conn->prepare("SELECT COUNT(*) AS c FROM tracer_kuesioner WHERE id_siswa = ?");
if ($stMk) {
    $stMk->bind_param('i', $id_siswa);
    $stMk->execute();
    $my_kuesioner_cnt = (int)($stMk->get_result()->fetch_assoc()['c'] ?? 0);
    $stMk->close();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tracer Study Alumni — SMKN 1 Cikampek</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body { background: #f3f6f4; font-family: 'Segoe UI', system-ui, sans-serif; }
        .tr-hero {
            background: linear-gradient(125deg, #043326 0%, #065f46 55%, #0f766e 100%);
            color: #fff;
            border-radius: 18px;
            padding: 22px 26px;
            box-shadow: 0 10px 28px rgba(4, 51, 38, 0.16);
        }
        .tr-card {
            background: #fff;
            border: 1px solid #e2e8e4;
            border-radius: 16px;
            box-shadow: 0 4px 14px rgba(15, 23, 42, .04);
        }
    </style>
</head>
<body>
<div class="container py-4" style="max-width: 1080px;">
    <div class="tr-hero mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="small text-uppercase fw-bold" style="color:#fde68a; letter-spacing:0.05em;">
                <i class="bi bi-mortarboard-fill me-1"></i>Menu Alumni &bull; Tracer Study
            </div>
            <h3 class="fw-bold mb-1">Tracer Study &amp; Kuesioner Lulusan</h3>
            <div class="small opacity-75">
                Halo <strong><?= htmlspecialchars($nama_siswa, ENT_QUOTES, 'UTF-8') ?></strong> — lengkapi data status kelulusan, masa tunggu kerja, serta umpan balik Anda untuk kemajuan SMKN 1 Cikampek.
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="bkk.php" class="btn btn-warning text-dark btn-sm fw-bold rounded-pill px-3">
                <i class="bi bi-briefcase-fill me-1"></i>BKK (Lowongan)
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

    <div class="row g-4">
        <!-- Form 1: Pendataan Alumni & Masa Tunggu Kerja -->
        <div class="col-lg-6">
            <div class="tr-card p-4 h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="fw-bold mb-0"><i class="bi bi-person-vcard-fill text-success me-2"></i>1. Pendataan Alumni &amp; Pekerjaan</h5>
                    <?php if ($my_alumni): ?>
                        <span class="badge bg-success-subtle text-success rounded-pill">Sudah Terdata</span>
                    <?php endif; ?>
                </div>
                <form method="POST" class="d-grid gap-3">
                    <input type="hidden" name="aksi" value="simpan_tracer_alumni">
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1">Tahun Lulus</label>
                            <input type="text" name="tahun_lulus" class="form-control form-control-sm" value="<?= htmlspecialchars($my_alumni['tahun_lulus'] ?? date('Y')) ?>">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1">No. HP / WhatsApp</label>
                            <input type="text" name="no_hp" class="form-control form-control-sm" value="<?= htmlspecialchars($my_alumni['no_hp'] ?? '') ?>" placeholder="0812...">
                        </div>
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1">Email</label>
                            <input type="email" name="email" class="form-control form-control-sm" value="<?= htmlspecialchars($my_alumni['email'] ?? '') ?>">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1">Status Saat Ini</label>
                            <select name="status_aktivitas" class="form-select form-select-sm">
                                <?php $curSt = $my_alumni['status_aktivitas'] ?? 'bekerja'; ?>
                                <option value="bekerja" <?= $curSt === 'bekerja' ? 'selected' : '' ?>>Bekerja</option>
                                <option value="wirausaha" <?= $curSt === 'wirausaha' ? 'selected' : '' ?>>Wirausaha</option>
                                <option value="kuliah" <?= $curSt === 'kuliah' ? 'selected' : '' ?>>Melanjutkan Kuliah</option>
                                <option value="mencari_kerja" <?= $curSt === 'mencari_kerja' ? 'selected' : '' ?>>Sedang Mencari Kerja</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="form-label small fw-semibold mb-1">Nama Perusahaan / Usaha / Kampus</label>
                        <input type="text" name="nama_instansi" class="form-control form-control-sm" value="<?= htmlspecialchars($my_alumni['nama_instansi'] ?? '') ?>" placeholder="Contoh: PT. Pupuk Kujang / Universitas ...">
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1">Jabatan / Prodi</label>
                            <input type="text" name="jabatan_prodi" class="form-control form-control-sm" value="<?= htmlspecialchars($my_alumni['jabatan_prodi'] ?? '') ?>">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1">Kota</label>
                            <input type="text" name="kota_instansi" class="form-control form-control-sm" value="<?= htmlspecialchars($my_alumni['kota_instansi'] ?? '') ?>">
                        </div>
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1">Masa Tunggu Kerja (Bulan)</label>
                            <input type="number" name="masa_tunggu_bulan" class="form-control form-control-sm" min="0" value="<?= (int)($my_alumni['masa_tunggu_bulan'] ?? 1) ?>">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1">Kesesuaian Jurusan</label>
                            <select name="kesesuaian_jurusan" class="form-select form-select-sm">
                                <?php $curKj = $my_alumni['kesesuaian_jurusan'] ?? 'sesuai'; ?>
                                <option value="sangat_sesuai" <?= $curKj === 'sangat_sesuai' ? 'selected' : '' ?>>Sangat Sesuai</option>
                                <option value="sesuai" <?= $curKj === 'sesuai' ? 'selected' : '' ?>>Sesuai</option>
                                <option value="cukup" <?= $curKj === 'cukup' ? 'selected' : '' ?>>Cukup</option>
                                <option value="tidak_sesuai" <?= $curKj === 'tidak_sesuai' ? 'selected' : '' ?>>Tidak Sesuai</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="form-label small fw-semibold mb-1">Rentang Gaji / Penghasilan (Opsional)</label>
                        <input type="text" name="rentang_gaji" class="form-control form-control-sm" value="<?= htmlspecialchars($my_alumni['rentang_gaji'] ?? '') ?>" placeholder="Contoh: Rp 4.000.000 – Rp 6.000.000">
                    </div>
                    <button type="submit" class="btn btn-success fw-bold rounded-pill py-2">
                        <i class="bi bi-save me-1"></i><?= $my_alumni ? 'Perbarui Data Alumni' : 'Simpan Data Alumni' ?>
                    </button>
                </form>
            </div>
        </div>

        <!-- Form 2: Kuesioner & Umpan Balik Lulusan -->
        <div class="col-lg-6">
            <div class="tr-card p-4 h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="fw-bold mb-0"><i class="bi bi-clipboard2-check-fill text-primary me-2"></i>2. Kuesioner &amp; Umpan Balik</h5>
                    <?php if ($my_kuesioner_cnt > 0): ?>
                        <span class="badge bg-primary-subtle text-primary rounded-pill"><?= $my_kuesioner_cnt ?>x Terkirim</span>
                    <?php endif; ?>
                </div>
                <form method="POST" class="d-grid gap-3">
                    <input type="hidden" name="aksi" value="simpan_kuesioner_siswa">
                    <input type="hidden" name="tahun_lulus" value="<?= htmlspecialchars($my_alumni['tahun_lulus'] ?? date('Y')) ?>">
                    <div class="small text-muted">Berikan penilaian Anda terhadap layanan pembelajaran di SMKN 1 Cikampek (skala 1–5):</div>
                    <?php foreach ([
                        'skor_kurikulum'  => 'Relevansi Kurikulum dengan Dunia Kerja',
                        'skor_kompetensi' => 'Kesiapan Kompetensi Keahlian',
                        'skor_fasilitas'  => 'Fasilitas Bengkel & Praktik',
                        'skor_bkk'        => 'Layanan Bursa Kerja Khusus (BKK)',
                        'skor_guru'       => 'Pembimbingan Guru & Wali Kelas',
                    ] as $fn => $fl): ?>
                    <div class="d-flex justify-content-between align-items-center gap-2">
                        <label class="small fw-semibold mb-0"><?= $fl ?></label>
                        <select name="<?= $fn ?>" class="form-select form-select-sm" style="width:140px;">
                            <option value="5">5 - Sangat Baik</option>
                            <option value="4" selected>4 - Baik</option>
                            <option value="3">3 - Cukup</option>
                            <option value="2">2 - Kurang</option>
                            <option value="1">1 - Sangat Kurang</option>
                        </select>
                    </div>
                    <?php endforeach; ?>
                    <div>
                        <label class="form-label small fw-semibold mb-1">Kompetensi yang Paling Dibutuhkan di Industri</label>
                        <input type="text" name="kompetensi_dibutuhkan" class="form-control form-control-sm" placeholder="Contoh: Kedisiplinan K3, PLC, Bahasa Inggris Teknis">
                    </div>
                    <div>
                        <label class="form-label small fw-semibold mb-1">Umpan Balik &amp; Saran untuk Sekolah</label>
                        <textarea name="saran_umpan_balik" class="form-control form-control-sm" rows="3" placeholder="Tuliskan masukan membangun untuk SMKN 1 Cikampek..."></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary fw-bold rounded-pill py-2">
                        <i class="bi bi-send-fill me-1"></i>Kirim Kuesioner &amp; Umpan Balik
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
