<?php
date_default_timezone_set('Asia/Jakarta');
include '../../config/koneksi.php';
require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../../includes/siswa_status_helper.php';

tu_require_auth();
tu_ensure_tables($conn);
siswa_status_ensure_columns($conn);

// KPI Statistik
$total_siswa = 0;
$siswa_aktif = 0;
$siswa_nonaktif = 0;
$total_guru = 0;
$total_kelas = 0;
$surat_bulan_ini = 0;
$belum_foto = 0;

if ($r = @$conn->query("
    SELECT COUNT(*) AS total,
           SUM(CASE WHEN COALESCE(status_aktif, 1) = 1 THEN 1 ELSE 0 END) AS aktif,
           SUM(CASE WHEN COALESCE(status_aktif, 1) = 0 THEN 1 ELSE 0 END) AS nonaktif
    FROM tb_siswa
")) {
    $rs_cnt = $r->fetch_assoc();
    $total_siswa    = (int)($rs_cnt['total'] ?? 0);
    $siswa_aktif    = (int)($rs_cnt['aktif'] ?? 0);
    $siswa_nonaktif = (int)($rs_cnt['nonaktif'] ?? 0);
}
if ($r = @$conn->query("SELECT COUNT(*) AS c FROM guru")) {
    $total_guru = (int)($r->fetch_assoc()['c'] ?? 0);
}
if ($r = @$conn->query("SELECT COUNT(*) AS c FROM tb_kelas")) {
    $total_kelas = (int)($r->fetch_assoc()['c'] ?? 0);
}
if ($r = @$conn->query("SELECT COUNT(*) AS c FROM tb_siswa WHERE foto_siswa IS NULL OR foto_siswa = ''")) {
    $belum_foto = (int)($r->fetch_assoc()['c'] ?? 0);
}
$ym = date('Y-m');
if ($st = @$conn->prepare("SELECT COUNT(*) AS c FROM tu_surat WHERE DATE_FORMAT(tanggal_surat, '%Y-%m') = ?")) {
    $st->bind_param('s', $ym);
    $st->execute();
    $surat_bulan_ini = (int)($st->get_result()->fetch_assoc()['c'] ?? 0);
    $st->close();
}

// Cek status Self-Assessment bulan berjalan untuk akun login
$sa_bulan_ini = null;
$id_user_login = (int)($_SESSION['id_user'] ?? 0);
if ($id_user_login > 0 && ($stSa = @$conn->prepare("SELECT id_assessment, nilai_akhir, predikat, skor_skp, skor_berakhlak, skor_disiplin FROM tu_self_assessment WHERE id_user = ? AND periode_bulan = ? LIMIT 1"))) {
    $stSa->bind_param('is', $id_user_login, $ym);
    if ($stSa->execute()) {
        $sa_bulan_ini = $stSa->get_result()->fetch_assoc();
    }
    $stSa->close();
}

// Rekap siswa per jurusan
$rekap_jurusan = [];
if ($rJ = @$conn->query("
    SELECT j.nama_jurusan,
           COUNT(DISTINCT k.id_kelas) AS jml_kelas,
           COUNT(DISTINCT s.id_siswa) AS jml_siswa,
           SUM(CASE WHEN s.foto_siswa IS NOT NULL AND s.foto_siswa != '' THEN 1 ELSE 0 END) AS punya_foto
    FROM jurusan j
    LEFT JOIN tb_kelas k ON k.id_jurusan = j.id_jurusan
    LEFT JOIN tb_siswa s ON s.id_kelas = k.id_kelas
    GROUP BY j.id_jurusan, j.nama_jurusan
    ORDER BY j.nama_jurusan ASC
")) {
    while ($row = $rJ->fetch_assoc()) {
        $rekap_jurusan[] = $row;
    }
}

// 6 surat terbaru
$recent_surat = [];
if ($rS = @$conn->query("
    SELECT ts.*, s.nama_siswa, k.nama_kelas
    FROM tu_surat ts
    LEFT JOIN tb_siswa s ON s.id_siswa = ts.id_siswa
    LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
    ORDER BY ts.id_surat DESC
    LIMIT 6
")) {
    while ($row = $rS->fetch_assoc()) {
        $recent_surat[] = $row;
    }
}

// Ringkasan cepat untuk shortcut menu Rekap Absensi & Data PKL
$absen_bulan_ini = 0;
if ($stAb = @$conn->prepare("SELECT COUNT(*) AS c FROM absensi WHERE DATE_FORMAT(tanggal, '%Y-%m') = ?")) {
    $stAb->bind_param('s', $ym);
    $stAb->execute();
    $absen_bulan_ini = (int)($stAb->get_result()->fetch_assoc()['c'] ?? 0);
    $stAb->close();
}
$total_pkl_siswa = 0;
if ($rPkl = @$conn->query("SELECT COUNT(DISTINCT id_siswa) AS c FROM data_pkl")) {
    $total_pkl_siswa = (int)($rPkl->fetch_assoc()['c'] ?? 0);
}

tu_render_layout_start('Dashboard Tata Usaha', 'dashboard');
?>

<div class="tu-hero d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
        <div class="pw-emblem-bar">
            <?php if (file_exists(__DIR__ . '/../../assets/jabar.png')): ?>
                <img src="../../assets/jabar.png" alt="Jawa Barat">
            <?php endif; ?>
            <?php if (file_exists(__DIR__ . '/../../assets/logo.png')): ?>
                <img src="../../assets/logo.png" alt="SMKN 1 Cikampek">
            <?php endif; ?>
            <span>Gapura Pancawaluya &bull; Tata Usaha Jawa Barat</span>
        </div>
        <h3 class="fw-bold mb-1">Wilujeng Sumping, <?= tu_h($_SESSION['nama_user'] ?? 'Petugas TU') ?></h3>
        <p class="mb-0 small opacity-75">Kelola persuratan siswa, agenda surat masuk/keluar, buku induk siswa, data kepegawaian, dan self-assessment kinerja dalam satu portal.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="surat.php?tab=buat" class="btn btn-warning fw-bold text-dark rounded-3 px-3">
            <i class="bi bi-file-earmark-plus me-1"></i> Buat Surat Baru
        </a>
        <a href="self_assessment.php" class="btn btn-light text-success fw-bold rounded-3 px-3">
            <i class="bi bi-clipboard2-check-fill me-1"></i> Self-Assessment Jabar
        </a>
        <a href="data_induk.php" class="btn btn-outline-light fw-semibold rounded-3 px-3">
            <i class="bi bi-search me-1"></i> Cari Siswa
        </a>
    </div>
</div>

<!-- 5 Pilar Pancawaluya Jawa Barat -->
<div class="pw-pillars">
    <div class="pw-pillar">
        <span class="pw-pillar-ico" style="background:#ecfdf5; color:#059669;"><i class="bi bi-heart-pulse-fill"></i></span>
        <div>
            <div class="pw-pillar-name">Cageur</div>
            <div class="pw-pillar-sub">Layanan Sehat &amp; Prima</div>
        </div>
    </div>
    <div class="pw-pillar">
        <span class="pw-pillar-ico" style="background:#eff6ff; color:#2563eb;"><i class="bi bi-people-fill"></i></span>
        <div>
            <div class="pw-pillar-name">Bageur</div>
            <div class="pw-pillar-sub">Ramah &amp; Melayani</div>
        </div>
    </div>
    <div class="pw-pillar">
        <span class="pw-pillar-ico" style="background:#fffbeb; color:#d97706;"><i class="bi bi-shield-check"></i></span>
        <div>
            <div class="pw-pillar-name">Bener</div>
            <div class="pw-pillar-sub">Akuntabel &amp; Tertib Arsip</div>
        </div>
    </div>
    <div class="pw-pillar">
        <span class="pw-pillar-ico" style="background:#f0fdfa; color:#0d9488;"><i class="bi bi-lightbulb-fill"></i></span>
        <div>
            <div class="pw-pillar-name">Pinter</div>
            <div class="pw-pillar-sub">Cerdas &amp; Digital</div>
        </div>
    </div>
    <div class="pw-pillar">
        <span class="pw-pillar-ico" style="background:#fff7ed; color:#ea580c;"><i class="bi bi-lightning-charge-fill"></i></span>
        <div>
            <div class="pw-pillar-name">Singer</div>
            <div class="pw-pillar-sub">Cekatan &amp; Solutif</div>
        </div>
    </div>
</div>

<!-- Banner Status Self-Assessment Bulan Ini -->
<div class="tu-card mb-4 p-3 d-flex flex-wrap justify-content-between align-items-center gap-3" style="border-left: 4px solid <?= $sa_bulan_ini ? '#16a34a' : '#f59e0b' ?>;">
    <div class="d-flex align-items-center gap-3">
        <div class="tu-stat-icon" style="background:<?= $sa_bulan_ini ? '#ecfdf5' : '#fffbeb' ?>; color:<?= $sa_bulan_ini ? '#16a34a' : '#d97706' ?>;">
            <i class="bi <?= $sa_bulan_ini ? 'bi-patch-check-fill' : 'bi-clipboard2-pulse-fill' ?>"></i>
        </div>
        <div>
            <div class="fw-bold text-dark">
                Self-Assessment Kinerja (Standar Pemprov Jabar) &mdash; <?= tu_h(tu_bulan_indo($ym)) ?>
            </div>
            <?php if ($sa_bulan_ini):
                $pSa = tu_sa_predikat((float)$sa_bulan_ini['nilai_akhir']);
            ?>
                <div class="small text-muted">
                    Sudah diisi &bull; Nilai Akhir: <strong class="text-primary"><?= number_format((float)$sa_bulan_ini['nilai_akhir'], 1) ?></strong>
                    <span class="badge bg-<?= $pSa['badge'] ?> rounded-pill ms-1"><?= tu_h($sa_bulan_ini['predikat']) ?></span>
                    (SKP <?= number_format((float)$sa_bulan_ini['skor_skp'], 1) ?> &bull; BerAKHLAK <?= number_format((float)$sa_bulan_ini['skor_berakhlak'], 1) ?> &bull; Disiplin <?= number_format((float)$sa_bulan_ini['skor_disiplin'], 1) ?>)
                </div>
            <?php else: ?>
                <div class="small text-muted">Anda belum mengisi evaluasi kinerja mandiri (SKP, ASN BerAKHLAK &amp; Disiplin TRK) untuk bulan ini.</div>
            <?php endif; ?>
        </div>
    </div>
    <div class="d-flex gap-2">
        <?php if ($sa_bulan_ini): ?>
            <a href="cetak_self_assessment_pdf.php?id=<?= (int)$sa_bulan_ini['id_assessment'] ?>" target="_blank" class="btn btn-outline-danger btn-sm rounded-pill px-3">
                <i class="bi bi-file-earmark-pdf-fill me-1"></i> Cetak PDF
            </a>
            <a href="self_assessment.php?tab=form&periode=<?= urlencode($ym) ?>" class="btn btn-outline-primary btn-sm rounded-pill px-3">
                <i class="bi bi-pencil me-1"></i> Perbarui
            </a>
        <?php else: ?>
            <a href="self_assessment.php?tab=form&periode=<?= urlencode($ym) ?>" class="btn btn-warning btn-sm fw-bold text-dark rounded-pill px-3">
                <i class="bi bi-clipboard2-check me-1"></i> Isi Sekarang
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- 4 Kartu KPI -->
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="tu-stat-card" style="border-top: 3px solid #2563eb;">
            <div>
                <div class="small text-muted fw-semibold">Total Siswa</div>
                <div class="fs-3 fw-bold text-dark"><?= number_format($total_siswa) ?></div>
                <div class="small d-flex flex-wrap gap-2 mt-1">
                    <a href="data_induk.php?status=aktif" class="text-success fw-semibold text-decoration-none">Aktif = <?= number_format($siswa_aktif) ?></a>
                    <span class="text-muted">&bull;</span>
                    <a href="data_induk.php?status=nonaktif" class="text-danger fw-semibold text-decoration-none">Tidak Aktif = <?= number_format($siswa_nonaktif) ?></a>
                </div>
            </div>
            <div class="tu-stat-icon" style="background:#eff6ff; color:#2563eb;"><i class="bi bi-people-fill"></i></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="tu-stat-card" style="border-top: 3px solid #059669;">
            <div>
                <div class="small text-muted fw-semibold">Guru &amp; Pegawai</div>
                <div class="fs-3 fw-bold text-success"><?= number_format($total_guru) ?></div>
                <div class="small text-muted">Terdaftar di sistem</div>
            </div>
            <div class="tu-stat-icon" style="background:#ecfdf5; color:#059669;"><i class="bi bi-person-badge-fill"></i></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="tu-stat-card" style="border-top: 3px solid #0d9488;">
            <div>
                <div class="small text-muted fw-semibold">Surat Bulan Ini</div>
                <div class="fs-3 fw-bold" style="color:#0f766e;"><?= number_format($surat_bulan_ini) ?></div>
                <div class="small text-muted"><?= date('F Y') ?></div>
            </div>
            <div class="tu-stat-icon" style="background:#f0fdfa; color:#0d9488;"><i class="bi bi-envelope-paper-fill"></i></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="tu-stat-card" style="border-top: 3px solid #d97706;">
            <div>
                <div class="small text-muted fw-semibold">Belum Ada Foto</div>
                <div class="fs-3 fw-bold text-warning"><?= number_format($belum_foto) ?></div>
                <div class="small text-muted">Kelengkapan data siswa</div>
            </div>
            <div class="tu-stat-icon" style="background:#fffbeb; color:#d97706;"><i class="bi bi-person-bounding-box"></i></div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Rekap Siswa per Jurusan -->
    <div class="col-lg-6">
        <div class="tu-card h-100">
            <div class="tu-card-header">
                <h6 class="mb-0 fw-bold"><i class="bi bi-diagram-3-fill text-primary me-2"></i>Rekap Siswa per Jurusan</h6>
                <a href="data_induk.php" class="btn btn-outline-primary btn-sm rounded-pill px-3">Buku Induk</a>
            </div>
            <div class="table-responsive">
                <table class="table tu-table mb-0">
                    <thead>
                        <tr>
                            <th>Jurusan</th>
                            <th class="text-center">Rombel</th>
                            <th class="text-center">Siswa</th>
                            <th class="text-center">Kelengkapan Foto</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($rekap_jurusan)): ?>
                        <tr><td colspan="4" class="text-center text-muted py-4">Belum ada data jurusan.</td></tr>
                    <?php else: ?>
                        <?php foreach ($rekap_jurusan as $rj):
                            $js = (int)$rj['jml_siswa'];
                            $pf = (int)$rj['punya_foto'];
                            $pct = $js > 0 ? round(($pf / $js) * 100) : 0;
                        ?>
                        <tr>
                            <td class="fw-semibold"><?= tu_h($rj['nama_jurusan']) ?></td>
                            <td class="text-center"><?= (int)$rj['jml_kelas'] ?></td>
                            <td class="text-center fw-bold"><?= number_format($js) ?></td>
                            <td class="text-center">
                                <span class="badge <?= $pct >= 80 ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning-emphasis' ?> rounded-pill px-3">
                                    <?= $pf ?>/<?= $js ?> (<?= $pct ?>%)
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Agenda Surat Terbaru -->
    <div class="col-lg-6">
        <div class="tu-card h-100">
            <div class="tu-card-header">
                <h6 class="mb-0 fw-bold"><i class="bi bi-clock-history text-info me-2"></i>Arsip Surat Terbaru</h6>
                <a href="surat.php" class="btn btn-outline-primary btn-sm rounded-pill px-3">Lihat Semua</a>
            </div>
            <div class="table-responsive">
                <table class="table tu-table mb-0">
                    <thead>
                        <tr>
                            <th>Nomor &amp; Jenis</th>
                            <th>Tujuan / Siswa</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($recent_surat)): ?>
                        <tr><td colspan="3" class="text-center text-muted py-4">Belum ada surat tercatat. Klik <strong>Buat Surat Baru</strong>.</td></tr>
                    <?php else: ?>
                        <?php foreach ($recent_surat as $rs): ?>
                        <tr>
                            <td>
                                <div class="fw-semibold small"><?= tu_h($rs['nomor_surat'] ?: '-') ?></div>
                                <div class="small text-muted"><?= tu_h($rs['jenis_surat']) ?> &bull; <?= date('d/m/Y', strtotime($rs['tanggal_surat'])) ?></div>
                            </td>
                            <td class="small">
                                <?= tu_h($rs['nama_siswa'] ?: ($rs['tujuan_asal'] ?: '-')) ?>
                                <?php if (!empty($rs['nama_kelas'])): ?>
                                    <span class="badge bg-light text-dark border ms-1"><?= tu_h($rs['nama_kelas']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <?php if ($rs['jenis_agenda'] === 'layanan_siswa'): ?>
                                    <a href="cetak_surat.php?id=<?= (int)$rs['id_surat'] ?>" target="_blank" class="btn btn-success btn-sm rounded-pill px-2"><i class="bi bi-printer"></i></a>
                                <?php else: ?>
                                    <span class="badge bg-secondary-subtle text-dark rounded-pill"><?= $rs['jenis_agenda'] === 'masuk' ? 'Masuk' : 'Keluar' ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Akses Cepat Rekap Absensi & Data PKL -->
<div class="row g-3 mt-2">
    <div class="col-md-6">
        <div class="tu-card p-3 h-100 d-flex justify-content-between align-items-center gap-3" style="border-left: 4px solid #059669;">
            <div class="d-flex align-items-center gap-3">
                <div class="tu-stat-icon" style="background:#ecfdf5; color:#059669;"><i class="bi bi-calendar-check-fill"></i></div>
                <div>
                    <div class="fw-bold text-dark">Rekap Absensi &amp; Poin Siswa</div>
                    <div class="small text-muted">Filter periode tanggal, cetak laporan, &amp; export Excel &bull; <strong><?= number_format($absen_bulan_ini) ?></strong> catatan bulan ini</div>
                </div>
            </div>
            <a href="rekap_absensi.php" class="btn btn-success btn-sm rounded-pill px-3 text-nowrap fw-semibold">
                Buka <i class="bi bi-arrow-right ms-1"></i>
            </a>
        </div>
    </div>
    <div class="col-md-6">
        <div class="tu-card p-3 h-100 d-flex justify-content-between align-items-center gap-3" style="border-left: 4px solid #2563eb;">
            <div class="d-flex align-items-center gap-3">
                <div class="tu-stat-icon" style="background:#eff6ff; color:#2563eb;"><i class="bi bi-briefcase-fill"></i></div>
                <div>
                    <div class="fw-bold text-dark">Data PKL Siswa</div>
                    <div class="small text-muted">Tempat DUDI, periode PKL, pembimbing, cetak &amp; Excel &bull; <strong><?= number_format($total_pkl_siswa) ?></strong> peserta PKL</div>
                </div>
            </div>
            <a href="data_pkl.php" class="btn btn-primary btn-sm rounded-pill px-3 text-nowrap fw-semibold">
                Buka <i class="bi bi-arrow-right ms-1"></i>
            </a>
        </div>
    </div>
</div>

<?php tu_render_layout_end(); ?>
