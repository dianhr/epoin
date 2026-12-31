<?php
/**
 * Manajemen Pengumuman Kegiatan Sekolah (KBM, Penggunaan Ruangan Khusus, Rekrutmen PT, dll.)
 * - Opsi 1: Kirim ke Semua Dashboard
 * - Opsi 2: Target Khusus (Bidang/Wakasek, Guru, Walas, Siswa/KM)
 * - Tayang otomatis pada H-2, H-1, dan Hari H di dashboard tujuan.
 * Kompatibel penuh PHP 7.4 & PHP 8.1+.
 */
session_start();
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/pengumuman_kegiatan_db.php';

pengumuman_kegiatan_ensure_table($conn);

if (!pengumuman_kegiatan_can_manage()) {
    header('Location: ../login.php');
    exit;
}

$lvl = strtolower(trim((string)($_SESSION['level'] ?? 'admin')));
$namaUser = trim((string)($_SESSION['nama_user'] ?? $_SESSION['username'] ?? 'Admin'));
$backUrl = 'admin.php';
if (in_array($lvl, ['kurikulum', 'wakasek_kurikulum'], true)) $backUrl = 'kurikulum/index.php';
elseif (in_array($lvl, ['kesiswaan', 'wakasek_kesiswaan'], true)) $backUrl = 'kesiswaan/index.php';
elseif (in_array($lvl, ['sarpras', 'wakasek_sarpras'], true)) $backUrl = 'sarpras/index.php';
elseif ($lvl === 'hubin') $backUrl = '../hubin/index.php';
elseif (in_array($lvl, ['bk', 'bp', 'guru_bk'], true)) $backUrl = 'bp/index.php';
elseif (in_array($lvl, ['tu', 'tata_usaha'], true)) $backUrl = 'tu/index.php';
elseif ($lvl === 'kajur') $backUrl = 'kajur/index.php';

$flash_msg = '';
$flash_type = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = trim((string)($_POST['action'] ?? ''));

    if ($act === 'save') {
        $id       = (int)($_POST['id'] ?? 0);
        $judul    = trim((string)($_POST['judul'] ?? ''));
        $kategori = trim((string)($_POST['kategori'] ?? 'Kegiatan Sekolah'));
        $tglMulai = trim((string)($_POST['tanggal_kegiatan'] ?? ''));
        $tglSel   = trim((string)($_POST['tanggal_selesai'] ?? ''));
        $jamMulai = trim((string)($_POST['jam_mulai'] ?? ''));
        $jamSel   = trim((string)($_POST['jam_selesai'] ?? ''));
        $lokasi   = trim((string)($_POST['lokasi_ruangan'] ?? ''));
        $isi      = trim((string)($_POST['isi_pengumuman'] ?? ''));
        $peny     = trim((string)($_POST['penyelenggara'] ?? ''));
        $tMode    = ($_POST['target_mode'] ?? 'semua') === 'khusus' ? 'khusus' : 'semua';
        $tRolesArr = isset($_POST['target_roles']) && is_array($_POST['target_roles']) ? $_POST['target_roles'] : [];
        $allowedTarget = ['wakasek', 'guru', 'walas', 'siswa'];
        $cleanTargets = [];
        foreach ($tRolesArr as $tr) {
            $trc = strtolower(trim((string)$tr));
            if (in_array($trc, $allowedTarget, true)) $cleanTargets[] = $trc;
        }
        $targetRolesStr = ($tMode === 'khusus') ? implode(',', array_values(array_unique($cleanTargets))) : '';

        $allowedKat = ['KBM', 'Ruangan Khusus', 'Rekrutmen PT / Industri', 'Kegiatan Sekolah', 'Lainnya'];
        if (!in_array($kategori, $allowedKat, true)) $kategori = 'Kegiatan Sekolah';

        if ($judul === '' || $tglMulai === '' || $isi === '') {
            $flash_msg = 'Judul, Tanggal Kegiatan, dan Isi Pengumuman wajib diisi.';
            $flash_type = 'danger';
        } elseif ($tMode === 'khusus' && $targetRolesStr === '') {
            $flash_msg = 'Pilih minimal 1 target dashboard saat menggunakan opsi Target Khusus.';
            $flash_type = 'danger';
        } else {
            $tsVal = $tglSel !== '' ? $tglSel : null;
            $jmVal = $jamMulai !== '' ? $jamMulai : null;
            $jsVal = $jamSel !== '' ? $jamSel : null;
            $hapusPdf = !empty($_POST['hapus_lampiran_pdf']);

            $pdfRes = pengumuman_kegiatan_save_pdf($_FILES['lampiran_pdf'] ?? null);
            if (!$pdfRes['ok']) {
                $flash_msg = $pdfRes['error'];
                $flash_type = 'danger';
            } elseif ($id > 0) {
                $oldPdf = null;
                $oldNama = null;
                if ($stOld = @$conn->prepare("SELECT lampiran_pdf, lampiran_nama FROM tb_pengumuman_kegiatan WHERE id = ? LIMIT 1")) {
                    $stOld->bind_param('i', $id);
                    if ($stOld->execute() && ($rOld = $stOld->get_result()->fetch_assoc())) {
                        $oldPdf = $rOld['lampiran_pdf'] ?? null;
                        $oldNama = $rOld['lampiran_nama'] ?? null;
                    }
                    $stOld->close();
                }

                $finalPdf = $oldPdf;
                $finalNama = $oldNama;
                if (!$pdfRes['skipped']) {
                    if (!empty($oldPdf)) pengumuman_kegiatan_delete_pdf_file($oldPdf);
                    $finalPdf = $pdfRes['path'];
                    $finalNama = $pdfRes['name'];
                } elseif ($hapusPdf) {
                    if (!empty($oldPdf)) pengumuman_kegiatan_delete_pdf_file($oldPdf);
                    $finalPdf = null;
                    $finalNama = null;
                }

                $st = $conn->prepare("
                    UPDATE tb_pengumuman_kegiatan
                    SET judul=?, kategori=?, tanggal_kegiatan=?, tanggal_selesai=?, jam_mulai=?, jam_selesai=?,
                        lokasi_ruangan=?, isi_pengumuman=?, penyelenggara=?, target_mode=?, target_roles=?,
                        lampiran_pdf=?, lampiran_nama=?
                    WHERE id=?
                ");
                $st->bind_param('sssssssssssssi', $judul, $kategori, $tglMulai, $tsVal, $jmVal, $jsVal, $lokasi, $isi, $peny, $tMode, $targetRolesStr, $finalPdf, $finalNama, $id);
                $st->execute();
                $st->close();
                $flash_msg = 'Pengumuman kegiatan berhasil diperbarui.';
                $flash_type = 'success';
            } else {
                $newPdf = !$pdfRes['skipped'] ? $pdfRes['path'] : null;
                $newNama = !$pdfRes['skipped'] ? $pdfRes['name'] : null;
                $st = $conn->prepare("
                    INSERT INTO tb_pengumuman_kegiatan
                        (judul, kategori, tanggal_kegiatan, tanggal_selesai, jam_mulai, jam_selesai, lokasi_ruangan, isi_pengumuman, penyelenggara, target_mode, target_roles, status, lampiran_pdf, lampiran_nama, created_by, created_role)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'aktif', ?, ?, ?, ?)
                ");
                $st->bind_param('sssssssssssssss', $judul, $kategori, $tglMulai, $tsVal, $jmVal, $jsVal, $lokasi, $isi, $peny, $tMode, $targetRolesStr, $newPdf, $newNama, $namaUser, $lvl);
                $st->execute();
                $st->close();
                $flash_msg = 'Pengumuman kegiatan berhasil dibuat. Tayang otomatis mulai H-2 hingga Hari H dan otomatis terhapus pada H+1.';
                $flash_type = 'success';
            }
        }
    } elseif ($act === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        $newSt = ($_POST['new_status'] ?? '') === 'nonaktif' ? 'nonaktif' : 'aktif';
        if ($id > 0 && ($st = @$conn->prepare("UPDATE tb_pengumuman_kegiatan SET status = ? WHERE id = ?"))) {
            $st->bind_param('si', $newSt, $id);
            $st->execute();
            $st->close();
            $flash_msg = 'Status pengumuman diperbarui.';
        }
    } elseif ($act === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            if ($stOld = @$conn->prepare("SELECT lampiran_pdf FROM tb_pengumuman_kegiatan WHERE id = ? LIMIT 1")) {
                $stOld->bind_param('i', $id);
                if ($stOld->execute() && ($rOld = $stOld->get_result()->fetch_assoc()) && !empty($rOld['lampiran_pdf'])) {
                    pengumuman_kegiatan_delete_pdf_file($rOld['lampiran_pdf']);
                }
                $stOld->close();
            }
            @$conn->query("DELETE FROM tb_pengumuman_kegiatan WHERE id = {$id}");
            $flash_msg = 'Pengumuman kegiatan berhasil dihapus.';
        }
    }
}

$list = [];
if ($r = @$conn->query("SELECT * FROM tb_pengumuman_kegiatan ORDER BY tanggal_kegiatan DESC, id DESC LIMIT 100")) {
    while ($w = $r->fetch_assoc()) $list[] = $w;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengumuman Kegiatan Sekolah — E-Poin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', 'Segoe UI', sans-serif; background: #f1f5f9; color: #0f172a; }
        .pk-hero {
            background: linear-gradient(120deg, #b45309 0%, #d97706 55%, #0284c7 100%);
            color: #fff; border-radius: 18px; padding: 20px 24px;
            box-shadow: 0 10px 26px rgba(180, 83, 9, 0.18);
        }
        .pk-card {
            background: #fff; border: 1px solid #e2e8f0; border-radius: 16px;
            padding: 15px 17px; height: 100%; display: flex; flex-direction: column;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04);
        }
    </style>
</head>
<body>
<div class="container-fluid py-4 px-3 px-md-4" style="max-width: 1320px;">
    <div class="pk-hero mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="small text-uppercase fw-bold opacity-75"><i class="bi bi-megaphone-fill me-1"></i>Koordinasi Lintas Bidang</div>
            <h1 class="h4 fw-bold mb-1">Pengumuman Kegiatan Sekolah (H-2, H-1, &amp; Hari H)</h1>
            <p class="mb-0 small opacity-90">Informasikan agenda KBM, penggunaan ruangan khusus, atau rekrutmen PT. Tayang mulai H-2 s.d. Hari H dan otomatis terhapus pada H+1.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-light text-dark fw-bold rounded-pill px-4" onclick="openFormPk()">
                <i class="bi bi-plus-circle-fill text-warning me-1"></i>Buat Pengumuman
            </button>
            <a href="<?= htmlspecialchars($backUrl) ?>" class="btn btn-outline-light fw-semibold rounded-pill px-3">
                <i class="bi bi-arrow-left me-1"></i>Kembali
            </a>
        </div>
    </div>

    <?php if ($flash_msg !== ''): ?>
        <div class="alert alert-<?= htmlspecialchars($flash_type) ?> alert-dismissible fade show rounded-4 shadow-sm small fw-semibold">
            <?= htmlspecialchars($flash_msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Preview Banner yang sedang tayang hari ini -->
    <?= pengumuman_kegiatan_render_banner($conn, 'admin') ?>

    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
        <div class="card-header bg-white border-bottom py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="fw-bold text-dark"><i class="bi bi-calendar-event-fill text-warning me-2"></i>Daftar Semua Pengumuman Kegiatan (<?= count($list) ?>)</div>
            <input type="search" id="pkCari" class="form-control form-control-sm rounded-pill px-3" style="max-width:250px;" placeholder="Cari judul / ruangan / kategori..." oninput="filterPkCards()">
        </div>
        <div class="p-3">
            <?php if (empty($list)): ?>
                <div class="text-center text-muted py-5 small">
                    <i class="bi bi-megaphone fs-1 opacity-50 d-block mb-2"></i>
                    Belum ada pengumuman kegiatan. Klik <strong>Buat Pengumuman</strong> untuk menambahkan agenda.
                </div>
            <?php else: ?>
                <div class="row g-3" id="pkGrid">
                    <?php foreach ($list as $it):
                        $meta = pengumuman_kegiatan_countdown_meta($it['tanggal_kegiatan'], $it['tanggal_selesai'] ?? null);
                        $tglStr = date('d M Y', strtotime($it['tanggal_kegiatan']));
                        if (!empty($it['tanggal_selesai']) && $it['tanggal_selesai'] !== $it['tanggal_kegiatan']) {
                            $tglStr .= ' s.d. ' . date('d M Y', strtotime($it['tanggal_selesai']));
                        }
                        $targetLabel = ($it['target_mode'] === 'semua')
                            ? 'Semua Dashboard'
                            : ('Khusus: ' . strtoupper(str_replace(',', ', ', (string)$it['target_roles'])));
                        $it['lampiran_url'] = !empty($it['lampiran_pdf']) ? pengumuman_kegiatan_attachment_url($it['lampiran_pdf']) : '';
                        $itJson = htmlspecialchars(json_encode($it, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                    ?>
                    <div class="col-12 col-md-6 pk-col">
                        <div class="pk-card" style="border-top: 4px solid <?= $meta['accent'] ?>; <?= $it['status'] === 'nonaktif' ? 'opacity:0.65;' : '' ?>">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-2 flex-wrap">
                                <div class="d-flex flex-wrap gap-1">
                                    <span class="badge rounded-pill" style="background:<?= $meta['bg'] ?>; color:<?= $meta['fg'] ?>;"><?= htmlspecialchars($meta['label']) ?></span>
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle"><?= htmlspecialchars($it['kategori']) ?></span>
                                </div>
                                <span class="badge rounded-pill <?= $it['status'] === 'aktif' ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= ucfirst($it['status']) ?></span>
                            </div>
                            <div class="fw-bold text-dark fs-6"><?= htmlspecialchars($it['judul']) ?></div>
                            <div class="small text-muted mt-1">
                                <i class="bi bi-calendar3 text-primary me-1"></i><strong><?= htmlspecialchars($tglStr) ?></strong>
                                <?php if (!empty($it['jam_mulai'])): ?>
                                    &bull; <?= htmlspecialchars(substr((string)$it['jam_mulai'], 0, 5)) ?><?= !empty($it['jam_selesai']) ? '-' . htmlspecialchars(substr((string)$it['jam_selesai'], 0, 5)) : '' ?> WIB
                                <?php endif; ?>
                                <?php if (!empty($it['lokasi_ruangan'])): ?>
                                    &bull; <i class="bi bi-geo-alt-fill text-danger"></i> <strong><?= htmlspecialchars($it['lokasi_ruangan']) ?></strong>
                                <?php endif; ?>
                            </div>
                            <div class="small bg-light border rounded-3 p-2 my-2 flex-grow-1" style="white-space:pre-line;"><?= htmlspecialchars($it['isi_pengumuman']) ?></div>
                            <?php if (!empty($it['lampiran_pdf'])): ?>
                                <div class="mb-2">
                                    <a href="<?= htmlspecialchars($it['lampiran_url']) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-danger rounded-pill px-3 fw-semibold">
                                        <i class="bi bi-file-earmark-pdf-fill me-1"></i><?= htmlspecialchars($it['lampiran_nama'] ?: 'Lihat Dokumen Surat (PDF)') ?>
                                    </a>
                                </div>
                            <?php endif; ?>
                            <div class="small text-muted mb-2 d-flex flex-wrap justify-content-between gap-1">
                                <span><i class="bi bi-broadcast me-1 text-success"></i><strong><?= htmlspecialchars($targetLabel) ?></strong></span>
                                <?php if (!empty($it['penyelenggara'])): ?><span>Oleh: <?= htmlspecialchars($it['penyelenggara']) ?></span><?php endif; ?>
                            </div>
                            <div class="d-flex flex-wrap gap-2 pt-2 border-top">
                                <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" data-item="<?= $itJson ?>" onclick="openFormPk(this)"><i class="bi bi-pencil me-1"></i>Edit</button>
                                <form method="POST" class="d-inline">
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="id" value="<?= (int)$it['id'] ?>">
                                    <input type="hidden" name="new_status" value="<?= $it['status'] === 'aktif' ? 'nonaktif' : 'aktif' ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary rounded-pill px-3"><?= $it['status'] === 'aktif' ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                                </form>
                                <form method="POST" class="d-inline ms-auto" onsubmit="return confirm('Hapus pengumuman kegiatan ini?')">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int)$it['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-2"><i class="bi bi-trash"></i></button>
                                </form>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Modal Buat / Edit Pengumuman Kegiatan -->
<div class="modal fade" id="modalPk" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow rounded-4 overflow-hidden">
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" id="pk_id" value="0">
                <div class="modal-header text-white" style="background:linear-gradient(120deg,#b45309,#d97706);">
                    <h6 class="modal-title fw-bold" id="pk_modal_title"><i class="bi bi-megaphone-fill me-2"></i>Buat Pengumuman Kegiatan</h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-8"><label class="form-label small fw-bold">Judul Kegiatan <span class="text-danger">*</span></label><input type="text" name="judul" id="pk_judul" class="form-control form-control-sm" placeholder="Contoh: Rekrutmen PT Yamaha di Aula Utama" required></div>
                        <div class="col-md-4"><label class="form-label small fw-bold">Kategori</label><select name="kategori" id="pk_kat" class="form-select form-select-sm"><option>KBM</option><option>Ruangan Khusus</option><option>Rekrutmen PT / Industri</option><option selected>Kegiatan Sekolah</option><option>Lainnya</option></select></div>
                        <div class="col-6 col-md-3"><label class="form-label small fw-bold">Tanggal Kegiatan <span class="text-danger">*</span></label><input type="date" name="tanggal_kegiatan" id="pk_tgl" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required></div>
                        <div class="col-6 col-md-3"><label class="form-label small fw-bold">Tgl Selesai <span class="text-muted fw-normal">(Opsional)</span></label><input type="date" name="tanggal_selesai" id="pk_tgl_s" class="form-control form-control-sm"></div>
                        <div class="col-6 col-md-3"><label class="form-label small fw-bold">Jam Mulai</label><input type="time" name="jam_mulai" id="pk_jm" class="form-control form-control-sm"></div>
                        <div class="col-6 col-md-3"><label class="form-label small fw-bold">Jam Selesai</label><input type="time" name="jam_selesai" id="pk_js" class="form-control form-control-sm"></div>
                        <div class="col-md-6"><label class="form-label small fw-bold">Lokasi / Ruangan Khusus</label><input type="text" name="lokasi_ruangan" id="pk_lok" class="form-control form-control-sm" placeholder="Aula Utama / Lab Komputer 1 / Lapangan"></div>
                        <div class="col-md-6"><label class="form-label small fw-bold">Penyelenggara / Bidang</label><input type="text" name="penyelenggara" id="pk_peny" class="form-control form-control-sm" placeholder="Hubinmas / Kurikulum / Sarpras / Kesiswaan"></div>
                        <div class="col-12"><label class="form-label small fw-bold">Isi Pengumuman <span class="text-danger">*</span></label><textarea name="isi_pengumuman" id="pk_isi" class="form-control form-control-sm" rows="3" placeholder="Rincian kegiatan, penyesuaian KBM, atau himbauan penggunaan ruangan..." required></textarea></div>
                        <div class="col-12">
                            <div class="p-3 rounded-3 border bg-light">
                                <label class="form-label small fw-bold mb-1" for="pk_pdf">
                                    <i class="bi bi-file-earmark-pdf-fill text-danger me-1"></i>Lampiran Dokumen / Surat Pengumuman <span class="text-muted fw-normal">(PDF, Opsional, maks. 10 MB)</span>
                                </label>
                                <input type="file" name="lampiran_pdf" id="pk_pdf" class="form-control form-control-sm" accept="application/pdf,.pdf">
                                <div class="form-text small mb-0">Unggah surat edaran, jadwal kegiatan, atau dokumen pengumuman resmi dalam format PDF agar dapat dibuka langsung dari dashboard tujuan.</div>
                                <div id="pk_pdf_existing" class="d-none mt-2 pt-2 border-top d-flex flex-wrap align-items-center justify-content-between gap-2">
                                    <a href="#" id="pk_pdf_existing_link" target="_blank" rel="noopener" class="small fw-semibold text-danger text-decoration-none">
                                        <i class="bi bi-file-earmark-pdf-fill me-1"></i><span id="pk_pdf_existing_name">Dokumen.pdf</span>
                                    </a>
                                    <div class="form-check mb-0">
                                        <input class="form-check-input" type="checkbox" name="hapus_lampiran_pdf" value="1" id="pk_hapus_pdf">
                                        <label class="form-check-label small text-muted" for="pk_hapus_pdf">Hapus lampiran PDF ini</label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold d-block">Target Pengiriman Dashboard (Otomatis tayang H-2, H-1, &amp; Hari H)</label>
                            <div class="d-flex flex-wrap gap-3 mb-2">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="target_mode" id="tm_semua" value="semua" checked onchange="toggleTargetRolesBox()">
                                    <label class="form-check-label small fw-semibold" for="tm_semua">Kirim ke Semua Dashboard (Semua Bidang, Guru, Walas, &amp; Siswa)</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="target_mode" id="tm_khusus" value="khusus" onchange="toggleTargetRolesBox()">
                                    <label class="form-check-label small fw-semibold" for="tm_khusus">Pilih Target Khusus</label>
                                </div>
                            </div>
                            <div id="pkTargetRolesBox" class="d-none p-2 px-3 bg-light border rounded-3 d-flex flex-wrap gap-3">
                                <div class="form-check"><input class="form-check-input pk-tr-chk" type="checkbox" name="target_roles[]" value="wakasek" id="tr_wakasek"><label class="form-check-label small" for="tr_wakasek">Semua Bidang / Wakasek</label></div>
                                <div class="form-check"><input class="form-check-input pk-tr-chk" type="checkbox" name="target_roles[]" value="guru" id="tr_guru"><label class="form-check-label small" for="tr_guru">Guru</label></div>
                                <div class="form-check"><input class="form-check-input pk-tr-chk" type="checkbox" name="target_roles[]" value="walas" id="tr_walas"><label class="form-check-label small" for="tr_walas">Wali Kelas</label></div>
                                <div class="form-check"><input class="form-check-input pk-tr-chk" type="checkbox" name="target_roles[]" value="siswa" id="tr_siswa"><label class="form-check-label small" for="tr_siswa">Siswa / KM</label></div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-sm btn-secondary rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-sm btn-warning text-dark rounded-pill px-4 fw-bold"><i class="bi bi-send-fill me-1"></i>Simpan Pengumuman</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleTargetRolesBox() {
    var isKhusus = document.getElementById('tm_khusus').checked;
    document.getElementById('pkTargetRolesBox').classList.toggle('d-none', !isKhusus);
}
function openFormPk(btn) {
    var d = null;
    if (btn) { try { d = JSON.parse(btn.getAttribute('data-item')); } catch (e) {} }
    document.getElementById('pk_modal_title').innerHTML = d ? '<i class="bi bi-pencil me-2"></i>Edit Pengumuman Kegiatan' : '<i class="bi bi-megaphone-fill me-2"></i>Buat Pengumuman Kegiatan';
    document.getElementById('pk_id').value = d ? d.id : 0;
    document.getElementById('pk_judul').value = d ? d.judul : '';
    document.getElementById('pk_kat').value = d ? d.kategori : 'Kegiatan Sekolah';
    document.getElementById('pk_tgl').value = d ? d.tanggal_kegiatan : '<?= date('Y-m-d') ?>';
    document.getElementById('pk_tgl_s').value = d ? (d.tanggal_selesai || '') : '';
    document.getElementById('pk_jm').value = d && d.jam_mulai ? String(d.jam_mulai).slice(0,5) : '';
    document.getElementById('pk_js').value = d && d.jam_selesai ? String(d.jam_selesai).slice(0,5) : '';
    document.getElementById('pk_lok').value = d ? (d.lokasi_ruangan || '') : '';
    document.getElementById('pk_peny').value = d ? (d.penyelenggara || '') : '';
    document.getElementById('pk_isi').value = d ? d.isi_pengumuman : '';
    var pdfInput = document.getElementById('pk_pdf');
    if (pdfInput) pdfInput.value = '';
    var hapusPdfChk = document.getElementById('pk_hapus_pdf');
    if (hapusPdfChk) hapusPdfChk.checked = false;
    var pdfExistBox = document.getElementById('pk_pdf_existing');
    if (pdfExistBox) {
        if (d && d.lampiran_url) {
            pdfExistBox.classList.remove('d-none');
            document.getElementById('pk_pdf_existing_link').href = d.lampiran_url;
            document.getElementById('pk_pdf_existing_name').textContent = d.lampiran_nama || 'Dokumen Surat Pengumuman.pdf';
        } else {
            pdfExistBox.classList.add('d-none');
        }
    }
    var mode = d ? d.target_mode : 'semua';
    document.getElementById('tm_semua').checked = (mode !== 'khusus');
    document.getElementById('tm_khusus').checked = (mode === 'khusus');
    var roles = d && d.target_roles ? String(d.target_roles).split(',') : [];
    document.querySelectorAll('.pk-tr-chk').forEach(function(cb) {
        cb.checked = roles.indexOf(cb.value) !== -1;
    });
    toggleTargetRolesBox();
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalPk')).show();
}
function filterPkCards() {
    var q = (document.getElementById('pkCari')?.value || '').trim().toLowerCase();
    document.querySelectorAll('#pkGrid .pk-col').forEach(function(c) {
        c.classList.toggle('d-none', !!q && c.textContent.toLowerCase().indexOf(q) === -1);
    });
}
</script>
</body>
</html>
