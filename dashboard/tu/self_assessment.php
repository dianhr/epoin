<?php
date_default_timezone_set('Asia/Jakarta');
include '../../config/koneksi.php';
require_once __DIR__ . '/_init.php';

tu_require_auth();
tu_ensure_tables($conn);

$id_user   = (int)($_SESSION['id_user'] ?? 0);
$nama_sess = trim((string)($_SESSION['nama_user'] ?? 'Petugas TU'));
$is_admin  = (strtolower((string)($_SESSION['level'] ?? '')) === 'admin');
$indicators = tu_sa_indicators();

$flash_ok  = '';
$flash_err = '';
$active_tab = $_GET['tab'] ?? 'form';
if (!in_array($active_tab, ['form', 'riwayat', 'rekap'], true)) {
    $active_tab = 'form';
}
if ($active_tab === 'rekap' && !$is_admin) {
    $active_tab = 'form';
}

// Hapus riwayat milik sendiri (atau admin)
if (isset($_GET['hapus'])) {
    $delId = (int)$_GET['hapus'];
    if ($delId > 0) {
        if ($is_admin) {
            $stDel = $conn->prepare("DELETE FROM tu_self_assessment WHERE id_assessment = ?");
            $stDel->bind_param('i', $delId);
        } else {
            $stDel = $conn->prepare("DELETE FROM tu_self_assessment WHERE id_assessment = ? AND id_user = ?");
            $stDel->bind_param('ii', $delId, $id_user);
        }
        if ($stDel && $stDel->execute() && $stDel->affected_rows > 0) {
            $flash_ok = 'Data self-assessment berhasil dihapus.';
        }
        if ($stDel) $stDel->close();
    }
    $active_tab = 'riwayat';
}

// Proses Simpan / Update Self-Assessment
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_sa'])) {
    $periode_bulan = trim((string)($_POST['periode_bulan'] ?? date('Y-m')));
    if (!preg_match('/^\d{4}-\d{2}$/', $periode_bulan)) {
        $periode_bulan = date('Y-m');
    }
    $nama_pegawai = trim((string)($_POST['nama_pegawai'] ?? $nama_sess));
    if ($nama_pegawai === '') $nama_pegawai = $nama_sess;
    $nip_pegawai  = trim((string)($_POST['nip_pegawai'] ?? ''));
    $jabatan      = trim((string)($_POST['jabatan'] ?? 'Staf Tata Usaha'));
    if ($jabatan === '') $jabatan = 'Staf Tata Usaha';

    $capaian_utama     = trim((string)($_POST['capaian_utama'] ?? ''));
    $kendala           = trim((string)($_POST['kendala'] ?? ''));
    $rencana_perbaikan = trim((string)($_POST['rencana_perbaikan'] ?? ''));

    $detail = [];
    $groupScores = [];
    $allValid = true;

    foreach ($indicators as $gKey => $grp) {
        $sum = 0;
        $cnt = count($grp['items']);
        foreach ($grp['items'] as $iKey => $item) {
            $val = (int)($_POST['skor'][$iKey] ?? 0);
            if ($val < 1 || $val > 5) {
                $allValid = false;
                $val = 4;
            }
            $note = trim((string)($_POST['catatan'][$iKey] ?? ''));
            $detail[$iKey] = ['skor' => $val, 'catatan' => $note];
            $sum += $val;
        }
        // Konversi skala 1-5 ke 0-100
        $groupScores[$gKey] = $cnt > 0 ? round(($sum / ($cnt * 5)) * 100, 2) : 0;
    }

    if (!$allValid) {
        $flash_err = 'Pastikan seluruh indikator penilaian telah dipilih (skala 1 s/d 5).';
    } else {
        $skor_skp       = $groupScores['skp'] ?? 0;
        $skor_berakhlak = $groupScores['berakhlak'] ?? 0;
        $skor_disiplin  = $groupScores['disiplin'] ?? 0;
        $nilai_akhir    = round(($skor_skp * 0.50) + ($skor_berakhlak * 0.35) + ($skor_disiplin * 0.15), 2);

        $eks_hasil    = tu_sa_ekspektasi($skor_skp);
        $eks_perilaku = tu_sa_ekspektasi($skor_berakhlak);
        $predInfo     = tu_sa_predikat($nilai_akhir);
        $predikat     = $predInfo['label'];
        $detail_json  = json_encode($detail, JSON_UNESCAPED_UNICODE);

        $stUp = $conn->prepare("
            INSERT INTO tu_self_assessment
                (id_user, nama_pegawai, nip_pegawai, jabatan, periode_bulan,
                 skor_skp, skor_berakhlak, skor_disiplin, nilai_akhir,
                 ekspektasi_hasil, ekspektasi_perilaku, predikat,
                 detail_json, capaian_utama, kendala, rencana_perbaikan)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                nama_pegawai = VALUES(nama_pegawai),
                nip_pegawai = VALUES(nip_pegawai),
                jabatan = VALUES(jabatan),
                skor_skp = VALUES(skor_skp),
                skor_berakhlak = VALUES(skor_berakhlak),
                skor_disiplin = VALUES(skor_disiplin),
                nilai_akhir = VALUES(nilai_akhir),
                ekspektasi_hasil = VALUES(ekspektasi_hasil),
                ekspektasi_perilaku = VALUES(ekspektasi_perilaku),
                predikat = VALUES(predikat),
                detail_json = VALUES(detail_json),
                capaian_utama = VALUES(capaian_utama),
                kendala = VALUES(kendala),
                rencana_perbaikan = VALUES(rencana_perbaikan)
        ");
        if ($stUp) {
            $stUp->bind_param(
                'issssddddsssssss',
                $id_user, $nama_pegawai, $nip_pegawai, $jabatan, $periode_bulan,
                $skor_skp, $skor_berakhlak, $skor_disiplin, $nilai_akhir,
                $eks_hasil, $eks_perilaku, $predikat,
                $detail_json, $capaian_utama, $kendala, $rencana_perbaikan
            );
            if ($stUp->execute()) {
                $flash_ok = 'Self-Assessment periode ' . tu_bulan_indo($periode_bulan) . ' berhasil disimpan! Nilai Akhir: ' . number_format($nilai_akhir, 1) . ' (' . $predikat . ').';
                $_GET['periode'] = $periode_bulan;
            } else {
                $flash_err = 'Gagal menyimpan data: ' . $stUp->error;
            }
            $stUp->close();
        }
    }
}

// Periode yang sedang dibuka di form
$selected_periode = trim((string)($_GET['periode'] ?? date('Y-m')));
if (!preg_match('/^\d{4}-\d{2}$/', $selected_periode)) {
    $selected_periode = date('Y-m');
}

// Muat data existing untuk periode terpilih (atau profil terakhir user untuk prefill NIP/Jabatan)
$existing = null;
$lastProfile = ['nama_pegawai' => $nama_sess, 'nip_pegawai' => '', 'jabatan' => 'Staf Tata Usaha'];
if ($stLast = $conn->prepare("SELECT nama_pegawai, nip_pegawai, jabatan FROM tu_self_assessment WHERE id_user = ? ORDER BY periode_bulan DESC LIMIT 1")) {
    $stLast->bind_param('i', $id_user);
    if ($stLast->execute()) {
        $rL = $stLast->get_result()->fetch_assoc();
        if ($rL) $lastProfile = $rL;
    }
    $stLast->close();
}

if ($stEx = $conn->prepare("SELECT * FROM tu_self_assessment WHERE id_user = ? AND periode_bulan = ? LIMIT 1")) {
    $stEx->bind_param('is', $id_user, $selected_periode);
    if ($stEx->execute()) {
        $existing = $stEx->get_result()->fetch_assoc();
    }
    $stEx->close();
}
$existingDetail = [];
if ($existing && !empty($existing['detail_json'])) {
    $decoded = json_decode($existing['detail_json'], true);
    if (is_array($decoded)) $existingDetail = $decoded;
}

// Riwayat milik user login
$my_history = [];
if ($stH = $conn->prepare("SELECT * FROM tu_self_assessment WHERE id_user = ? ORDER BY periode_bulan DESC, id_assessment DESC")) {
    $stH->bind_param('i', $id_user);
    if ($stH->execute()) {
        $rH = $stH->get_result();
        while ($row = $rH->fetch_assoc()) $my_history[] = $row;
    }
    $stH->close();
}

// Rekap semua pegawai TU (khusus admin)
$filter_rekap_bulan = trim((string)($_GET['rekap_bulan'] ?? date('Y-m')));
$rekap_all = [];
if ($is_admin) {
    if ($filter_rekap_bulan !== '' && preg_match('/^\d{4}-\d{2}$/', $filter_rekap_bulan)) {
        $stR = $conn->prepare("SELECT * FROM tu_self_assessment WHERE periode_bulan = ? ORDER BY nilai_akhir DESC, nama_pegawai ASC");
        $stR->bind_param('s', $filter_rekap_bulan);
    } else {
        $stR = $conn->prepare("SELECT * FROM tu_self_assessment ORDER BY periode_bulan DESC, nilai_akhir DESC LIMIT 100");
    }
    if ($stR && $stR->execute()) {
        $resR = $stR->get_result();
        while ($row = $resR->fetch_assoc()) $rekap_all[] = $row;
    }
    if ($stR) $stR->close();
}

$skalaLabels = [
    1 => '1 - Sangat Kurang',
    2 => '2 - Kurang',
    3 => '3 - Cukup',
    4 => '4 - Baik',
    5 => '5 - Sangat Baik',
];

$extraHead = <<<'HTML'
<style>
    .sa-scale-group {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
    }
    .sa-scale-btn {
        position: relative;
    }
    .sa-scale-btn input[type="radio"] {
        position: absolute;
        opacity: 0;
        pointer-events: none;
    }
    .sa-scale-btn label {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 44px;
        height: 36px;
        padding: 0 11px;
        border-radius: 10px;
        border: 1.5px solid #cbd5e1;
        background: #fff;
        font-size: 13px;
        font-weight: 700;
        color: #475569;
        cursor: pointer;
        transition: all .15s ease;
    }
    .sa-scale-btn label:hover {
        border-color: #0ea5e9;
        color: #0284c7;
        background: #f0f9ff;
    }
    .sa-scale-btn input[type="radio"]:checked + label {
        background: #0284c7;
        border-color: #0284c7;
        color: #fff;
        box-shadow: 0 3px 10px rgba(2, 132, 199, .28);
    }
    .sa-ind-row {
        padding: 14px 18px;
        border-bottom: 1px solid #eef2f6;
    }
    .sa-ind-row:last-child { border-bottom: 0; }
    .sa-live-sticky {
        position: sticky;
        top: 76px;
        z-index: 1010;
    }
</style>
HTML;

tu_render_layout_start('Self-Assessment Kinerja (Pemprov Jabar)', 'self_assessment', $extraHead);
?>

<div class="tu-hero d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
        <div class="small text-uppercase fw-semibold opacity-75 mb-1">
            <i class="bi bi-award-fill text-warning me-1"></i> Tolok Ukur Kinerja Kepegawaian Provinsi Jawa Barat
        </div>
        <h3 class="fw-bold mb-1">Self-Assessment Kinerja Pegawai TU</h3>
        <p class="mb-0 small opacity-75">
            Evaluasi mandiri berbasis <strong>SKP / Hasil Kerja (50%)</strong>, <strong>Perilaku ASN BerAKHLAK (35%)</strong>, dan <strong>Disiplin &amp; Aktivitas Harian TRK Jabar (15%)</strong>.
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($existing): ?>
            <a href="cetak_self_assessment_pdf.php?id=<?= (int)$existing['id_assessment'] ?>" target="_blank" class="btn btn-warning fw-bold text-dark rounded-3 px-3">
                <i class="bi bi-file-earmark-pdf-fill me-1"></i> Cetak PDF Periode Ini
            </a>
        <?php endif; ?>
        <a href="self_assessment.php?tab=riwayat" class="btn btn-light fw-semibold rounded-3 px-3">
            <i class="bi bi-clock-history me-1 text-primary"></i> Riwayat (<?= count($my_history) ?>)
        </a>
    </div>
</div>

<?php if ($flash_ok !== ''): ?>
    <div class="alert alert-success alert-dismissible fade show rounded-4 shadow-sm" role="alert">
        <i class="bi bi-check-circle-fill me-2"></i><?= tu_h($flash_ok) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>
<?php if ($flash_err !== ''): ?>
    <div class="alert alert-danger alert-dismissible fade show rounded-4 shadow-sm" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-2"></i><?= tu_h($flash_err) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<!-- Navigasi Tab -->
<ul class="nav nav-pills gap-2 mb-4">
    <li class="nav-item">
        <a class="nav-link rounded-pill px-4 fw-semibold <?= $active_tab === 'form' ? 'active' : 'bg-white border text-dark' ?>" href="self_assessment.php?tab=form&periode=<?= urlencode($selected_periode) ?>">
            <i class="bi bi-pencil-square me-1"></i> Isi Self-Assessment
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link rounded-pill px-4 fw-semibold <?= $active_tab === 'riwayat' ? 'active' : 'bg-white border text-dark' ?>" href="self_assessment.php?tab=riwayat">
            <i class="bi bi-journal-check me-1"></i> Riwayat Penilaian Saya (<?= count($my_history) ?>)
        </a>
    </li>
    <?php if ($is_admin): ?>
    <li class="nav-item">
        <a class="nav-link rounded-pill px-4 fw-semibold <?= $active_tab === 'rekap' ? 'active' : 'bg-white border text-dark' ?>" href="self_assessment.php?tab=rekap">
            <i class="bi bi-people-fill me-1"></i> Rekap Semua Pegawai TU
        </a>
    </li>
    <?php endif; ?>
</ul>

<?php if ($active_tab === 'form'): ?>
<form method="post" action="self_assessment.php?tab=form&periode=<?= urlencode($selected_periode) ?>" id="saForm">
    <div class="row g-4">
        <!-- Kolom Utama Form -->
        <div class="col-lg-8">
            <!-- Identitas & Periode -->
            <div class="tu-card mb-4">
                <div class="tu-card-header">
                    <h6 class="mb-0 fw-bold"><i class="bi bi-person-badge-fill text-primary me-2"></i>Identitas Pegawai &amp; Periode Penilaian</h6>
                    <?php if ($existing): ?>
                        <span class="badge bg-success-subtle text-success rounded-pill px-3"><i class="bi bi-check-circle me-1"></i>Sudah Diisi (Mode Edit)</span>
                    <?php else: ?>
                        <span class="badge bg-warning-subtle text-warning-emphasis rounded-pill px-3">Belum Diisi</span>
                    <?php endif; ?>
                </div>
                <div class="p-3">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Periode Bulan</label>
                            <input type="month" name="periode_bulan" id="periodePicker" class="form-control" value="<?= tu_h($selected_periode) ?>" required onchange="window.location='self_assessment.php?tab=form&periode='+this.value;">
                            <div class="form-text">Pilih bulan untuk mengisi/mengedit penilaian.</div>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label small fw-semibold">Nama Pegawai</label>
                            <input type="text" name="nama_pegawai" class="form-control" value="<?= tu_h($existing['nama_pegawai'] ?? $lastProfile['nama_pegawai']) ?>" required>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small fw-semibold">NIP / NUPTK / ID Pegawai <span class="text-muted fw-normal">(opsional)</span></label>
                            <input type="text" name="nip_pegawai" class="form-control" placeholder="Contoh: 198501012010011001" value="<?= tu_h($existing['nip_pegawai'] ?? $lastProfile['nip_pegawai']) ?>">
                        </div>
                        <div class="col-md-7">
                            <label class="form-label small fw-semibold">Jabatan / Bidang Tugas TU</label>
                            <input type="text" name="jabatan" class="form-control" placeholder="Contoh: Pengadministrasi Kesiswaan / Persuratan / Operator" value="<?= tu_h($existing['jabatan'] ?? $lastProfile['jabatan']) ?>" required>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Panduan Skala -->
            <div class="alert alert-info border-0 rounded-4 py-2 px-3 small mb-4">
                <strong>Panduan Skala Penilaian:</strong>
                <span class="ms-2"><strong>1</strong> = Sangat Kurang</span> &bull;
                <span><strong>2</strong> = Kurang</span> &bull;
                <span><strong>3</strong> = Cukup / Butuh Perbaikan</span> &bull;
                <span><strong>4</strong> = Baik / Sesuai Ekspektasi</span> &bull;
                <span><strong>5</strong> = Sangat Baik / Di Atas Ekspektasi</span>
            </div>

            <!-- 3 Kelompok Indikator -->
            <?php foreach ($indicators as $gKey => $grp): ?>
            <div class="tu-card mb-4">
                <div class="tu-card-header">
                    <div>
                        <h6 class="mb-0 fw-bold"><?= tu_h($grp['label']) ?></h6>
                        <div class="small text-muted"><?= tu_h($grp['desc']) ?></div>
                    </div>
                    <span class="badge bg-primary rounded-pill px-3">Bobot <?= (int)$grp['bobot'] ?>%</span>
                </div>
                <div>
                    <?php $idx = 1; foreach ($grp['items'] as $iKey => $item):
                        $savedVal  = isset($existingDetail[$iKey]['skor']) ? (int)$existingDetail[$iKey]['skor'] : 4;
                        $savedNote = (string)($existingDetail[$iKey]['catatan'] ?? '');
                    ?>
                    <div class="sa-ind-row">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                            <div class="flex-grow-1" style="min-width: 240px;">
                                <div class="fw-semibold text-dark"><?= $idx++ ?>. <?= tu_h($item['label']) ?></div>
                                <div class="small text-muted"><?= tu_h($item['desc']) ?></div>
                            </div>
                            <div class="sa-scale-group">
                                <?php for ($v = 1; $v <= 5; $v++): ?>
                                <div class="sa-scale-btn">
                                    <input type="radio"
                                           name="skor[<?= tu_h($iKey) ?>]"
                                           id="r_<?= tu_h($iKey) ?>_<?= $v ?>"
                                           value="<?= $v ?>"
                                           data-group="<?= tu_h($gKey) ?>"
                                           <?= $savedVal === $v ? 'checked' : '' ?>
                                           required>
                                    <label for="r_<?= tu_h($iKey) ?>_<?= $v ?>" title="<?= tu_h($skalaLabels[$v]) ?>"><?= $v ?></label>
                                </div>
                                <?php endfor; ?>
                            </div>
                        </div>
                        <div class="mt-2">
                            <input type="text"
                                   name="catatan[<?= tu_h($iKey) ?>]"
                                   class="form-control form-control-sm bg-light border-0"
                                   placeholder="Bukti dukung / catatan singkat indikator ini (opsional)..."
                                   value="<?= tu_h($savedNote) ?>">
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endforeach; ?>

            <!-- Refleksi & Tindak Lanjut -->
            <div class="tu-card mb-4">
                <div class="tu-card-header">
                    <h6 class="mb-0 fw-bold"><i class="bi bi-journal-text text-success me-2"></i>Ringkasan Capaian, Kendala &amp; Rencana Perbaikan</h6>
                </div>
                <div class="p-3">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Capaian Kerja Utama Bulan Ini (Beserta Bukti Dukung)</label>
                        <textarea name="capaian_utama" rows="3" class="form-control" placeholder="Contoh: Menyelesaikan 45 surat keterangan siswa tepat waktu, merapikan buku induk kelas X, dan mengarsipkan 30 surat masuk/keluar..."><?= tu_h($existing['capaian_utama'] ?? '') ?></textarea>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Kendala / Hambatan Kerja</label>
                            <textarea name="kendala" rows="3" class="form-control" placeholder="Tuliskan kendala teknis/administratif yang dihadapi bulan ini..."><?= tu_h($existing['kendala'] ?? '') ?></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Rencana Perbaikan Bulan Berikutnya</label>
                            <textarea name="rencana_perbaikan" rows="3" class="form-control" placeholder="Tuliskan langkah peningkatan kualitas layanan & disiplin bulan depan..."><?= tu_h($existing['rencana_perbaikan'] ?? '') ?></textarea>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Kolom Kanan: Ringkasan Skor Live -->
        <div class="col-lg-4">
            <div class="sa-live-sticky">
                <div class="tu-card mb-3">
                    <div class="tu-card-header bg-light">
                        <h6 class="mb-0 fw-bold"><i class="bi bi-speedometer2 text-primary me-2"></i>Pratinjau Skor Kinerja</h6>
                        <span class="small text-muted"><?= tu_h(tu_bulan_indo($selected_periode)) ?></span>
                    </div>
                    <div class="p-4 text-center">
                        <div class="small text-muted text-uppercase fw-semibold">Nilai Akhir Terbobot</div>
                        <div class="display-4 fw-bold text-primary my-1" id="liveTotal">80.0</div>
                        <div class="mb-3">
                            <span class="badge bg-primary rounded-pill px-3 py-2 fs-6" id="livePredikat">Baik</span>
                        </div>

                        <div class="text-start border-top pt-3 small">
                            <div class="d-flex justify-content-between mb-1">
                                <span>A. Hasil Kerja / SKP (50%)</span>
                                <strong id="liveSkp">80.0</strong>
                            </div>
                            <div class="progress mb-2" style="height:7px;">
                                <div class="progress-bar bg-primary" id="barSkp" style="width:80%"></div>
                            </div>
                            <div class="small text-muted mb-3">Ekspektasi: <strong id="eksSkp">Sesuai Ekspektasi</strong></div>

                            <div class="d-flex justify-content-between mb-1">
                                <span>B. Perilaku BerAKHLAK (35%)</span>
                                <strong id="liveBerakhlak">80.0</strong>
                            </div>
                            <div class="progress mb-2" style="height:7px;">
                                <div class="progress-bar bg-success" id="barBerakhlak" style="width:80%"></div>
                            </div>
                            <div class="small text-muted mb-3">Ekspektasi: <strong id="eksBerakhlak">Sesuai Ekspektasi</strong></div>

                            <div class="d-flex justify-content-between mb-1">
                                <span>C. Disiplin &amp; TRK Jabar (15%)</span>
                                <strong id="liveDisiplin">80.0</strong>
                            </div>
                            <div class="progress mb-3" style="height:7px;">
                                <div class="progress-bar bg-warning" id="barDisiplin" style="width:80%"></div>
                            </div>
                        </div>

                        <button type="submit" name="simpan_sa" value="1" class="btn btn-primary w-100 rounded-3 fw-bold py-2">
                            <i class="bi bi-save2-fill me-1"></i> <?= $existing ? 'Perbarui Self-Assessment' : 'Simpan Self-Assessment' ?>
                        </button>
                        <?php if ($existing): ?>
                            <a href="cetak_self_assessment_pdf.php?id=<?= (int)$existing['id_assessment'] ?>" target="_blank" class="btn btn-outline-danger w-100 rounded-3 fw-semibold mt-2">
                                <i class="bi bi-file-earmark-pdf-fill me-1"></i> Cetak Laporan PDF
                            </a>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="tu-card p-3 small text-muted">
                    <div class="fw-bold text-dark mb-1"><i class="bi bi-info-circle-fill text-info me-1"></i>Acuan Predikat Kinerja</div>
                    <ul class="mb-0 ps-3">
                        <li><strong>&ge; 90</strong>: Sangat Baik (Di Atas Ekspektasi)</li>
                        <li><strong>75 &ndash; 89.9</strong>: Baik (Sesuai Ekspektasi)</li>
                        <li><strong>60 &ndash; 74.9</strong>: Butuh Perbaikan</li>
                        <li><strong>45 &ndash; 59.9</strong>: Kurang</li>
                        <li><strong>&lt; 45</strong>: Sangat Kurang</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</form>

<?php elseif ($active_tab === 'riwayat'): ?>
<div class="tu-card">
    <div class="tu-card-header">
        <div>
            <h6 class="mb-0 fw-bold"><i class="bi bi-clock-history text-primary me-2"></i>Riwayat Self-Assessment Saya</h6>
            <div class="small text-muted">Rekam jejak evaluasi kinerja mandiri Anda per bulan</div>
        </div>
        <a href="self_assessment.php?tab=form" class="btn btn-primary btn-sm rounded-pill px-3 fw-semibold">
            <i class="bi bi-plus-lg me-1"></i> Isi Periode Baru
        </a>
    </div>
    <div class="table-responsive">
        <table class="table tu-table mb-0">
            <thead>
                <tr>
                    <th>Periode</th>
                    <th>Jabatan</th>
                    <th class="text-center">SKP (50%)</th>
                    <th class="text-center">BerAKHLAK (35%)</th>
                    <th class="text-center">Disiplin (15%)</th>
                    <th class="text-center">Nilai Akhir</th>
                    <th class="text-center">Predikat</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($my_history)): ?>
                <tr><td colspan="8" class="text-center text-muted py-4">Belum ada riwayat self-assessment. Silakan isi penilaian bulan ini.</td></tr>
            <?php else: ?>
                <?php foreach ($my_history as $h):
                    $pInfo = tu_sa_predikat((float)$h['nilai_akhir']);
                ?>
                <tr>
                    <td class="fw-bold"><?= tu_h(tu_bulan_indo($h['periode_bulan'])) ?></td>
                    <td class="small"><?= tu_h($h['jabatan']) ?></td>
                    <td class="text-center"><?= number_format((float)$h['skor_skp'], 1) ?></td>
                    <td class="text-center"><?= number_format((float)$h['skor_berakhlak'], 1) ?></td>
                    <td class="text-center"><?= number_format((float)$h['skor_disiplin'], 1) ?></td>
                    <td class="text-center fw-bold text-primary"><?= number_format((float)$h['nilai_akhir'], 1) ?></td>
                    <td class="text-center">
                        <span class="badge bg-<?= $pInfo['badge'] ?> rounded-pill px-3"><?= tu_h($h['predikat']) ?></span>
                    </td>
                    <td class="text-end text-nowrap">
                        <a href="self_assessment.php?tab=form&periode=<?= urlencode($h['periode_bulan']) ?>" class="btn btn-outline-primary btn-sm rounded-pill px-2" title="Edit">
                            <i class="bi bi-pencil"></i>
                        </a>
                        <a href="cetak_self_assessment_pdf.php?id=<?= (int)$h['id_assessment'] ?>" target="_blank" class="btn btn-outline-danger btn-sm rounded-pill px-2" title="Cetak PDF">
                            <i class="bi bi-file-earmark-pdf-fill"></i> PDF
                        </a>
                        <a href="self_assessment.php?tab=riwayat&hapus=<?= (int)$h['id_assessment'] ?>" class="btn btn-outline-secondary btn-sm rounded-pill px-2" title="Hapus" onclick="return confirm('Hapus data self-assessment periode ini?')">
                            <i class="bi bi-trash"></i>
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php elseif ($active_tab === 'rekap' && $is_admin): ?>
<div class="tu-card">
    <div class="tu-card-header">
        <div>
            <h6 class="mb-0 fw-bold"><i class="bi bi-people-fill text-primary me-2"></i>Rekap Self-Assessment Seluruh Pegawai TU</h6>
            <div class="small text-muted">Monitoring hasil evaluasi mandiri seluruh akun Tata Usaha</div>
        </div>
        <form method="get" class="d-flex align-items-center gap-2">
            <input type="hidden" name="tab" value="rekap">
            <input type="month" name="rekap_bulan" class="form-control form-control-sm" value="<?= tu_h($filter_rekap_bulan) ?>">
            <button type="submit" class="btn btn-primary btn-sm rounded-pill px-3">Filter</button>
            <a href="self_assessment.php?tab=rekap&rekap_bulan=" class="btn btn-outline-secondary btn-sm rounded-pill px-3">Semua</a>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table tu-table mb-0">
            <thead>
                <tr>
                    <th>No</th>
                    <th>Periode</th>
                    <th>Nama Pegawai &amp; NIP</th>
                    <th>Jabatan</th>
                    <th class="text-center">SKP</th>
                    <th class="text-center">BerAKHLAK</th>
                    <th class="text-center">Disiplin</th>
                    <th class="text-center">Nilai Akhir</th>
                    <th class="text-center">Predikat</th>
                    <th class="text-end">PDF</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($rekap_all)): ?>
                <tr><td colspan="10" class="text-center text-muted py-4">Belum ada pegawai TU yang mengisi self-assessment pada periode ini.</td></tr>
            <?php else: ?>
                <?php $no = 1; foreach ($rekap_all as $r):
                    $pInfo = tu_sa_predikat((float)$r['nilai_akhir']);
                ?>
                <tr>
                    <td class="text-muted"><?= $no++ ?></td>
                    <td class="small fw-semibold"><?= tu_h(tu_bulan_indo($r['periode_bulan'])) ?></td>
                    <td>
                        <div class="fw-bold"><?= tu_h($r['nama_pegawai']) ?></div>
                        <div class="small text-muted"><?= tu_h($r['nip_pegawai'] ?: '-') ?></div>
                    </td>
                    <td class="small"><?= tu_h($r['jabatan']) ?></td>
                    <td class="text-center"><?= number_format((float)$r['skor_skp'], 1) ?></td>
                    <td class="text-center"><?= number_format((float)$r['skor_berakhlak'], 1) ?></td>
                    <td class="text-center"><?= number_format((float)$r['skor_disiplin'], 1) ?></td>
                    <td class="text-center fw-bold text-primary"><?= number_format((float)$r['nilai_akhir'], 1) ?></td>
                    <td class="text-center"><span class="badge bg-<?= $pInfo['badge'] ?> rounded-pill px-3"><?= tu_h($r['predikat']) ?></span></td>
                    <td class="text-end">
                        <a href="cetak_self_assessment_pdf.php?id=<?= (int)$r['id_assessment'] ?>" target="_blank" class="btn btn-outline-danger btn-sm rounded-pill px-2">
                            <i class="bi bi-file-earmark-pdf-fill"></i> PDF
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php
$extraScripts = <<<'HTML'
<script>
(function() {
    const form = document.getElementById('saForm');
    if (!form) return;

    function ekspektasi(v) {
        if (v >= 90) return 'Di Atas Ekspektasi';
        if (v >= 75) return 'Sesuai Ekspektasi';
        return 'Di Bawah Ekspektasi';
    }
    function predikat(v) {
        if (v >= 90) return { label: 'Sangat Baik', cls: 'bg-success' };
        if (v >= 75) return { label: 'Baik', cls: 'bg-primary' };
        if (v >= 60) return { label: 'Butuh Perbaikan', cls: 'bg-warning text-dark' };
        if (v >= 45) return { label: 'Kurang', cls: 'bg-danger' };
        return { label: 'Sangat Kurang', cls: 'bg-dark' };
    }

    function recalc() {
        const groups = { skp: [], berakhlak: [], disiplin: [] };
        form.querySelectorAll('input[type="radio"]:checked').forEach(el => {
            const g = el.dataset.group;
            if (groups[g]) groups[g].push(parseInt(el.value, 10) || 0);
        });

        const avgPct = arr => arr.length ? (arr.reduce((a, b) => a + b, 0) / (arr.length * 5)) * 100 : 0;
        const sSkp = avgPct(groups.skp);
        const sBh  = avgPct(groups.berakhlak);
        const sDis = avgPct(groups.disiplin);
        const total = (sSkp * 0.50) + (sBh * 0.35) + (sDis * 0.15);

        document.getElementById('liveSkp').textContent = sSkp.toFixed(1);
        document.getElementById('barSkp').style.width = Math.min(100, sSkp) + '%';
        document.getElementById('eksSkp').textContent = ekspektasi(sSkp);

        document.getElementById('liveBerakhlak').textContent = sBh.toFixed(1);
        document.getElementById('barBerakhlak').style.width = Math.min(100, sBh) + '%';
        document.getElementById('eksBerakhlak').textContent = ekspektasi(sBh);

        document.getElementById('liveDisiplin').textContent = sDis.toFixed(1);
        document.getElementById('barDisiplin').style.width = Math.min(100, sDis) + '%';

        document.getElementById('liveTotal').textContent = total.toFixed(1);
        const p = predikat(total);
        const badge = document.getElementById('livePredikat');
        badge.textContent = p.label;
        badge.className = 'badge rounded-pill px-3 py-2 fs-6 ' + p.cls;
    }

    form.addEventListener('change', recalc);
    recalc();
})();
</script>
HTML;

tu_render_layout_end($extraScripts);
