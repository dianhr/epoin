<?php
/**
 * ePerpus & Flipbook Digital — Portal Guru / Wali Kelas
 * 3 Tab Terpadu:
 * 1. Pustaka Digital (Semua Flipbook & Sumber Ajar Approved di Perpustakaan)
 * 2. Flipbook Saya (Upload PDF baru + pantau status Pending / Approved / Ditolak)
 * 3. Katalog Buku Fisik Perpustakaan (cek stok & lokasi rak)
 */
session_start();
date_default_timezone_set('Asia/Jakarta');

if (!isset($_SESSION['level']) || !in_array(strtolower((string)$_SESSION['level']), ['guru', 'walas', 'admin'], true)) {
    header('Location: ../login.php');
    exit;
}

require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/flipbook_db.php';
flipbook_ensure_table($conn);

$id_guru = (int)($_SESSION['id_guru'] ?? ($_SESSION['id_user'] ?? 0));
$nama_guru = trim((string)($_SESSION['nama_user'] ?? ($_SESSION['username'] ?? 'Guru')));
if ($id_guru > 0 && ($stG = @$conn->prepare("SELECT nama_guru FROM guru WHERE id_guru = ? LIMIT 1"))) {
    $stG->bind_param('i', $id_guru);
    if ($stG->execute() && ($rg = $stG->get_result()->fetch_assoc())) {
        if (!empty($rg['nama_guru'])) $nama_guru = (string)$rg['nama_guru'];
    }
    $stG->close();
}

function gfb_h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

$flash_msg  = '';
$flash_type = 'success';
$active_tab = in_array(($_GET['tab'] ?? ''), ['pustaka', 'saya', 'buku'], true) ? $_GET['tab'] : 'pustaka';

// Proses Upload Flipbook oleh Guru (Status awal = pending)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'upload_guru') {
    $active_tab = 'saya';
    $judul     = trim((string)($_POST['judul'] ?? ''));
    $kategori  = trim((string)($_POST['kategori'] ?? 'Modul Ajar'));
    $deskripsi = trim((string)($_POST['deskripsi'] ?? ''));
    $jmlHal    = max(0, (int)($_POST['jumlah_halaman'] ?? 0));
    $allowDl   = !empty($_POST['allow_download']) ? 1 : 0;
    $coverData = (string)($_POST['cover_data'] ?? '');

    if ($judul === '') {
        $flash_msg  = 'Judul flipbook wajib diisi.';
        $flash_type = 'danger';
    } else {
        $up = flipbook_save_uploads($_FILES['file_pdf'] ?? [], $coverData);
        if (!$up['ok']) {
            $flash_msg  = $up['error'] ?? 'Gagal mengunggah file PDF.';
            $flash_type = 'danger';
        } else {
            $st2 = $conn->prepare("
                INSERT INTO perpus_flipbook
                    (judul, kategori, pengarang, deskripsi, file_pdf, cover, jumlah_halaman, allow_download, status, created_by_role, created_by_id, created_by_name)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', 'guru', ?, ?)
            ");
            $st2->bind_param('ssssssiiis', $judul, $kategori, $nama_guru, $deskripsi, $up['file_pdf'], $up['cover'], $jmlHal, $allowDl, $id_guru, $nama_guru);
            if ($st2->execute()) {
                $flash_msg  = 'Flipbook berhasil dikirim ke Perpustakaan! Status saat ini: Pending Approve Pustakawan.';
                $flash_type = 'success';
            } else {
                $flash_msg  = 'Gagal menyimpan data flipbook: ' . $st2->error;
                $flash_type = 'danger';
            }
            $st2->close();
        }
    }
}

// Proses Hapus Flipbook milik sendiri
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'delete_guru') {
    $active_tab = 'saya';
    $delId = (int)($_POST['id'] ?? 0);
    if ($delId > 0) {
        if ($stC = $conn->prepare("SELECT id, file_pdf, cover FROM perpus_flipbook WHERE id = ? AND created_by_role = 'guru' AND created_by_id = ? LIMIT 1")) {
            $stC->bind_param('ii', $delId, $id_guru);
            $stC->execute();
            $row = $stC->get_result()->fetch_assoc();
            $stC->close();
            if ($row) {
                flipbook_delete_files($row);
                $stD = $conn->prepare("DELETE FROM perpus_flipbook WHERE id = ?");
                $stD->bind_param('i', $delId);
                $stD->execute();
                $stD->close();
                $flash_msg  = 'Flipbook berhasil dihapus.';
                $flash_type = 'success';
            }
        }
    }
}

// 1. Semua Sumber Ajar / Flipbook Approved di Perpustakaan (buatan pustakawan + semua guru)
$all_approved_fb = [];
$fb_categories   = [];
if ($rAll = @$conn->query("SELECT * FROM perpus_flipbook WHERE status = 'approved' ORDER BY id DESC")) {
    while ($w = $rAll->fetch_assoc()) {
        $all_approved_fb[] = $w;
        $kat = trim((string)($w['kategori'] ?? ''));
        if ($kat !== '' && !in_array($kat, $fb_categories, true)) {
            $fb_categories[] = $kat;
        }
    }
}
sort($fb_categories);

// 2. Flipbook milik guru yang sedang login
$my_flipbooks = [];
$cnt_total = 0; $cnt_approved = 0; $cnt_pending = 0; $cnt_rejected = 0;
if ($stL = $conn->prepare("SELECT * FROM perpus_flipbook WHERE created_by_role = 'guru' AND created_by_id = ? ORDER BY id DESC")) {
    $stL->bind_param('i', $id_guru);
    if ($stL->execute()) {
        $resL = $stL->get_result();
        while ($r = $resL->fetch_assoc()) {
            $my_flipbooks[] = $r;
            $cnt_total++;
            if ($r['status'] === 'approved') $cnt_approved++;
            elseif ($r['status'] === 'rejected') $cnt_rejected++;
            else $cnt_pending++;
        }
    }
    $stL->close();
}

// 3. Katalog Buku Fisik Perpustakaan
$katalog_buku = [];
$buku_tersedia_cnt = 0;
if (($chkB = @$conn->query("SHOW TABLES LIKE 'buku'")) && $chkB->num_rows > 0) {
    if ($rB = @$conn->query("SELECT id_buku, kode_buku, judul, pengarang, penerbit, tahun_terbit, stok, tersedia, lokasi_rak, cover, status FROM buku ORDER BY (tersedia > 0) DESC, judul ASC")) {
        while ($b = $rB->fetch_assoc()) {
            $katalog_buku[] = $b;
            if ((int)($b['tersedia'] ?? 0) > 0 && !in_array(($b['status'] ?? 'tersedia'), ['rusak', 'hilang'], true)) {
                $buku_tersedia_cnt++;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ePerpus &amp; Flipbook Digital &bull; Portal Guru</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root { --pw-forest:#053d2e; --pw-emerald:#065f46; --pw-cream:#f6f7f2; --pw-border:#dfe7e1; }
        body {
            background: radial-gradient(circle at 0% 0%, rgba(16,185,129,0.08), transparent 36%),
                        radial-gradient(circle at 100% 0%, rgba(245,158,11,0.08), transparent 32%), var(--pw-cream);
            font-family: 'Plus Jakarta Sans', system-ui, sans-serif;
            color: #142822;
            min-height: 100vh;
        }
        .pw-ribbon { height:4px; background:linear-gradient(90deg,#065f46 0%,#10b981 35%,#f59e0b 70%,#0284c7 100%); position:fixed; top:0; left:0; right:0; z-index:1060; }
        .gfb-hero { background:linear-gradient(125deg,#043326 0%,#065f46 55%,#0f766e 100%); color:#fff; border-radius:18px; padding:22px 24px; border-bottom:3px solid #f59e0b; box-shadow:0 12px 28px rgba(4,51,38,0.18); }
        .gfb-card { background:#fff; border:1px solid var(--pw-border); border-radius:16px; box-shadow:0 6px 20px rgba(5,61,46,0.05); }
        .btn-emerald { background:#065f46; border-color:#065f46; color:#fff; }
        .btn-emerald:hover { background:#053d2e; border-color:#053d2e; color:#fff; }
        .gfb-tabs { display:flex; flex-wrap:wrap; gap:8px; }
        .gfb-tab-btn {
            border: 1.5px solid var(--pw-border);
            background: #fff;
            color: #334155;
            border-radius: 999px;
            padding: 8px 16px;
            font-size: 0.85rem;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 7px;
            cursor: pointer;
            transition: all 0.16s ease;
        }
        .gfb-tab-btn:hover { border-color: #065f46; color: #065f46; }
        .gfb-tab-btn.active {
            background: linear-gradient(135deg, #065f46, #0f766e);
            border-color: transparent;
            color: #fff;
            box-shadow: 0 6px 16px rgba(6, 95, 70, 0.25);
        }
        .min-w-0 { min-width:0 !important; }
    </style>
</head>
<body class="pt-3 pb-5">
<div class="pw-ribbon"></div>

<div class="container" style="max-width: 1120px;">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
        <a href="index.php" class="btn btn-light border rounded-pill btn-sm px-3 fw-semibold">
            <i class="bi bi-arrow-left me-1"></i>Kembali ke Dashboard Guru
        </a>
        <span class="badge rounded-pill text-bg-light border px-3 py-2 text-dark">
            <i class="bi bi-person-circle text-success me-1"></i><?= gfb_h($nama_guru) ?>
        </span>
    </div>

    <!-- Hero -->
    <div class="gfb-hero mb-4">
        <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
            <div>
                <span class="badge rounded-pill mb-2" style="background:rgba(251,191,36,0.22);color:#fde68a;border:1px solid rgba(251,191,36,0.35);">
                    <i class="bi bi-book-half me-1"></i>ePerpus Digital &bull; Sumber Ajar Guru
                </span>
                <h1 class="h4 fw-bold mb-1">Perpustakaan &amp; Flipbook Digital</h1>
                <p class="small mb-0 opacity-90">Akses seluruh sumber ajar &amp; flipbook perpustakaan, unggah modul PDF Anda sendiri, dan cek katalog buku fisik sekolah.</p>
            </div>
            <button type="button" class="btn btn-warning fw-bold rounded-pill px-4 flex-shrink-0" data-bs-toggle="modal" data-bs-target="#modalUploadGuruFb">
                <i class="bi bi-cloud-upload-fill me-1"></i>Buat Flipbook Baru
            </button>
        </div>
    </div>

    <?php if ($flash_msg !== ''): ?>
        <div class="alert alert-<?= gfb_h($flash_type) ?> border-0 shadow-sm rounded-4 mb-4 d-flex align-items-center gap-2">
            <i class="bi bi-info-circle-fill fs-5"></i>
            <div><?= gfb_h($flash_msg) ?></div>
        </div>
    <?php endif; ?>

    <!-- Tab Navigation -->
    <div class="gfb-tabs mb-3" role="tablist">
        <button type="button" class="gfb-tab-btn <?= $active_tab === 'pustaka' ? 'active' : '' ?>" data-gfb-tab="pustaka">
            <i class="bi bi-journal-richtext"></i>
            <span>Pustaka Digital</span>
            <span class="badge rounded-pill bg-warning text-dark"><?= count($all_approved_fb) ?></span>
        </button>
        <button type="button" class="gfb-tab-btn <?= $active_tab === 'saya' ? 'active' : '' ?>" data-gfb-tab="saya">
            <i class="bi bi-cloud-check-fill"></i>
            <span>Flipbook Saya</span>
            <span class="badge rounded-pill <?= $cnt_pending > 0 ? 'bg-danger' : 'bg-secondary' ?>"><?= $cnt_total ?></span>
        </button>
        <button type="button" class="gfb-tab-btn <?= $active_tab === 'buku' ? 'active' : '' ?>" data-gfb-tab="buku">
            <i class="bi bi-journal-bookmark-fill"></i>
            <span>Katalog Buku Fisik</span>
            <span class="badge rounded-pill bg-success"><?= count($katalog_buku) ?></span>
        </button>
    </div>

    <!-- ==================== TAB 1: PUSTAKA DIGITAL (SEMUA SUMBER AJAR APPROVED) ==================== -->
    <div id="panel_pustaka" class="gfb-panel <?= $active_tab === 'pustaka' ? '' : 'd-none' ?>">
        <div class="gfb-card p-3 p-md-4">
            <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-3">
                <div>
                    <h2 class="h6 fw-bold mb-0"><i class="bi bi-journal-richtext text-warning me-2"></i>Semua Sumber Ajar &amp; Flipbook Perpustakaan</h2>
                    <small class="text-muted"><?= count($all_approved_fb) ?> media digital terverifikasi siap dibaca oleh guru &amp; siswa</small>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <input type="text" id="gfbSearchAll" class="form-control form-control-sm" style="width:220px;" placeholder="Cari judul, penulis, guru...">
                    <select id="gfbFilterKat" class="form-select form-select-sm" style="width:auto;min-width:140px;">
                        <option value="">Semua Kategori</option>
                        <?php foreach ($fb_categories as $kat): ?>
                            <option value="<?= gfb_h(strtolower($kat)) ?>"><?= gfb_h($kat) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <?php if (empty($all_approved_fb)): ?>
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-book-half display-5 opacity-50 d-block mb-2"></i>
                    <p class="mb-0">Belum ada sumber ajar / flipbook yang tayang di perpustakaan.</p>
                </div>
            <?php else: ?>
                <div class="row g-3">
                    <?php foreach ($all_approved_fb as $fb):
                        $covFile = trim((string)($fb['cover'] ?? ''));
                        $covUrl  = ($covFile !== '' && is_file(__DIR__ . '/../perpus/uploads/flipbook_covers/' . basename($covFile)))
                            ? '../perpus/uploads/flipbook_covers/' . rawurlencode(basename($covFile))
                            : '';
                        $sKey = strtolower(($fb['judul'] ?? '') . ' ' . ($fb['kategori'] ?? '') . ' ' . ($fb['pengarang'] ?? '') . ' ' . ($fb['created_by_name'] ?? ''));
                    ?>
                    <div class="col-12 col-md-6 col-xl-4 gfb-all-item" data-search="<?= gfb_h($sKey) ?>" data-kat="<?= gfb_h(strtolower((string)$fb['kategori'])) ?>">
                        <div class="border rounded-4 p-3 h-100 d-flex flex-column justify-content-between bg-white">
                            <div class="d-flex gap-3">
                                <div class="flex-shrink-0">
                                    <?php if ($covUrl !== ''): ?>
                                        <img src="<?= gfb_h($covUrl) ?>" alt="Cover" style="width:60px;height:82px;object-fit:cover;border-radius:10px;border:1px solid #dfe7e1;">
                                    <?php else: ?>
                                        <div style="width:60px;height:82px;border-radius:10px;background:#fef3c7;color:#d97706;display:grid;place-items:center;font-size:1.45rem;border:1px solid #fde68a;">
                                            <i class="bi bi-journal-richtext"></i>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="min-w-0 flex-grow-1">
                                    <span class="badge rounded-pill bg-warning-subtle text-warning-emphasis mb-1"><?= gfb_h($fb['kategori']) ?></span>
                                    <div class="fw-bold text-dark text-truncate" title="<?= gfb_h($fb['judul']) ?>"><?= gfb_h($fb['judul']) ?></div>
                                    <div class="small text-muted text-truncate">
                                        <i class="bi bi-person me-1"></i><?= gfb_h($fb['pengarang'] ?: $fb['created_by_name']) ?>
                                    </div>
                                    <div class="d-flex flex-wrap gap-1 mt-2">
                                        <?php if ((int)$fb['jumlah_halaman'] > 0): ?>
                                            <span class="badge bg-light text-secondary border"><?= (int)$fb['jumlah_halaman'] ?> hal</span>
                                        <?php endif; ?>
                                        <span class="badge bg-light text-secondary border"><i class="bi bi-eye me-1"></i><?= (int)$fb['views'] ?></span>
                                    </div>
                                </div>
                            </div>
                            <div class="mt-3 pt-2 border-top d-flex justify-content-between align-items-center">
                                <span class="small text-muted"><?= ucfirst(gfb_h($fb['created_by_role'])) ?></span>
                                <a href="../perpus/baca.php?id=<?= (int)$fb['id'] ?>" target="_blank" class="btn btn-sm btn-emerald rounded-pill px-3 fw-semibold">
                                    <i class="bi bi-book-half me-1"></i>Baca 3D
                                </a>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- ==================== TAB 2: FLIPBOOK SAYA (UPLOAD & STATUS APPROVE) ==================== -->
    <div id="panel_saya" class="gfb-panel <?= $active_tab === 'saya' ? '' : 'd-none' ?>">
        <div class="row g-3 mb-3">
            <div class="col-4">
                <div class="gfb-card p-3 text-center">
                    <div class="fs-4 fw-bold text-dark"><?= $cnt_total ?></div>
                    <div class="small text-muted fw-semibold">Total Karya</div>
                </div>
            </div>
            <div class="col-4">
                <div class="gfb-card p-3 text-center">
                    <div class="fs-4 fw-bold text-success"><?= $cnt_approved ?></div>
                    <div class="small text-muted fw-semibold">Approved (Tayang)</div>
                </div>
            </div>
            <div class="col-4">
                <div class="gfb-card p-3 text-center">
                    <div class="fs-4 fw-bold text-warning"><?= $cnt_pending ?></div>
                    <div class="small text-muted fw-semibold">Pending Approve</div>
                </div>
            </div>
        </div>

        <div class="gfb-card p-3 p-md-4">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-collection-fill text-success me-2"></i>Daftar Flipbook Saya</h2>
                <small class="text-muted">Status moderasi diperbarui otomatis oleh Pustakawan</small>
            </div>

            <?php if (empty($my_flipbooks)): ?>
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-journal-richtext display-5 opacity-50 d-block mb-2"></i>
                    <p class="mb-3">Anda belum mengunggah Flipbook Digital.</p>
                    <button type="button" class="btn btn-emerald btn-sm rounded-pill px-4 fw-semibold" data-bs-toggle="modal" data-bs-target="#modalUploadGuruFb">
                        <i class="bi bi-plus-lg me-1"></i>Upload Flipbook Pertama
                    </button>
                </div>
            <?php else: ?>
                <div class="row g-3">
                    <?php foreach ($my_flipbooks as $fb):
                        $st = (string)$fb['status'];
                        $covFile = trim((string)($fb['cover'] ?? ''));
                        $covUrl  = ($covFile !== '' && is_file(__DIR__ . '/../perpus/uploads/flipbook_covers/' . basename($covFile)))
                            ? '../perpus/uploads/flipbook_covers/' . rawurlencode(basename($covFile))
                            : '';
                    ?>
                    <div class="col-12 col-md-6">
                        <div class="border rounded-4 p-3 h-100 d-flex flex-column justify-content-between bg-white <?= $st === 'pending' ? 'border-warning' : ($st === 'rejected' ? 'border-danger' : '') ?>">
                            <div class="d-flex gap-3">
                                <div class="flex-shrink-0">
                                    <?php if ($covUrl !== ''): ?>
                                        <img src="<?= gfb_h($covUrl) ?>" alt="Cover" style="width:62px;height:84px;object-fit:cover;border-radius:10px;border:1px solid #dfe7e1;">
                                    <?php else: ?>
                                        <div style="width:62px;height:84px;border-radius:10px;background:#ecfdf5;color:#059669;display:grid;place-items:center;font-size:1.5rem;border:1px solid #d1fae5;">
                                            <i class="bi bi-file-earmark-pdf-fill"></i>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="min-w-0 flex-grow-1">
                                    <div class="mb-1">
                                        <?php if ($st === 'approved'): ?>
                                            <span class="badge rounded-pill bg-success-subtle text-success"><i class="bi bi-check-circle-fill me-1"></i>Approved &bull; Tayang di ePerpus</span>
                                        <?php elseif ($st === 'rejected'): ?>
                                            <span class="badge rounded-pill bg-danger-subtle text-danger"><i class="bi bi-x-circle-fill me-1"></i>Ditolak / Revisi</span>
                                        <?php else: ?>
                                            <span class="badge rounded-pill bg-warning text-dark"><i class="bi bi-hourglass-split me-1"></i>Pending Approve Pustakawan</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="fw-bold text-dark text-truncate" title="<?= gfb_h($fb['judul']) ?>"><?= gfb_h($fb['judul']) ?></div>
                                    <div class="d-flex flex-wrap gap-1 mt-2">
                                        <span class="badge bg-light text-dark border"><?= gfb_h($fb['kategori']) ?></span>
                                        <?php if ((int)$fb['jumlah_halaman'] > 0): ?>
                                            <span class="badge bg-light text-secondary border"><?= (int)$fb['jumlah_halaman'] ?> hal</span>
                                        <?php endif; ?>
                                        <span class="badge bg-light text-secondary border"><i class="bi bi-eye me-1"></i><?= (int)$fb['views'] ?> dibaca</span>
                                    </div>
                                    <?php if ($st === 'approved' && !empty($fb['approved_by'])): ?>
                                        <div class="small text-muted mt-1" style="font-size:0.74rem;">Disetujui oleh: <strong><?= gfb_h($fb['approved_by']) ?></strong></div>
                                    <?php endif; ?>
                                    <?php if ($st === 'rejected' && !empty($fb['catatan_moderasi'])): ?>
                                        <div class="small text-danger mt-2 p-2 rounded-2 bg-danger-subtle">
                                            <strong>Catatan Pustakawan:</strong> <?= gfb_h($fb['catatan_moderasi']) ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="d-flex gap-2 mt-3 pt-2 border-top">
                                <a href="../perpus/baca.php?id=<?= (int)$fb['id'] ?>" target="_blank" class="btn btn-sm btn-emerald rounded-pill px-3 fw-semibold">
                                    <i class="bi bi-book-half me-1"></i>Buka Flipbook 3D
                                </a>
                                <form method="POST" class="ms-auto" onsubmit="return confirm('Hapus flipbook ini?')">
                                    <input type="hidden" name="act" value="delete_guru">
                                    <input type="hidden" name="id" value="<?= (int)$fb['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-3">
                                        <i class="bi bi-trash3"></i> Hapus
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- ==================== TAB 3: KATALOG BUKU FISIK PERPUSTAKAAN ==================== -->
    <div id="panel_buku" class="gfb-panel <?= $active_tab === 'buku' ? '' : 'd-none' ?>">
        <div class="gfb-card p-3 p-md-4">
            <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-3">
                <div>
                    <h2 class="h6 fw-bold mb-0"><i class="bi bi-journal-bookmark-fill text-success me-2"></i>Katalog Buku Fisik Perpustakaan</h2>
                    <small class="text-muted"><?= count($katalog_buku) ?> judul terdaftar &bull; <?= $buku_tersedia_cnt ?> judul tersedia di rak</small>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <input type="text" id="gfbSearchBuku" class="form-control form-control-sm" style="width:220px;" placeholder="Cari judul, pengarang, kode, rak...">
                    <select id="gfbFilterBuku" class="form-select form-select-sm" style="width:auto;">
                        <option value="all">Semua Buku</option>
                        <option value="ready">Tersedia Saja</option>
                    </select>
                </div>
            </div>

            <?php if (empty($katalog_buku)): ?>
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-book display-5 opacity-50 d-block mb-2"></i>
                    <p class="mb-0">Belum ada buku fisik di katalog perpustakaan.</p>
                </div>
            <?php else: ?>
                <div class="row g-3">
                    <?php foreach ($katalog_buku as $bk):
                        $tersedia = (int)($bk['tersedia'] ?? 0);
                        $stok     = (int)($bk['stok'] ?? 0);
                        $isReady  = ($tersedia > 0 && !in_array(($bk['status'] ?? 'tersedia'), ['rusak', 'hilang'], true));
                        $cvFile   = trim((string)($bk['cover'] ?? ''));
                        $cvUrl    = ($cvFile !== '' && is_file(__DIR__ . '/../perpus/uploads/buku/' . basename($cvFile)))
                            ? '../perpus/uploads/buku/' . rawurlencode(basename($cvFile))
                            : '';
                        $bKey = strtolower(($bk['kode_buku'] ?? '') . ' ' . ($bk['judul'] ?? '') . ' ' . ($bk['pengarang'] ?? '') . ' ' . ($bk['penerbit'] ?? '') . ' ' . ($bk['lokasi_rak'] ?? ''));
                    ?>
                    <div class="col-12 col-md-6 col-xl-4 gfb-buku-item" data-search="<?= gfb_h($bKey) ?>" data-ready="<?= $isReady ? '1' : '0' ?>">
                        <div class="border rounded-4 p-3 h-100 d-flex gap-3 bg-white">
                            <div class="flex-shrink-0">
                                <?php if ($cvUrl !== ''): ?>
                                    <img src="<?= gfb_h($cvUrl) ?>" alt="Cover" style="width:54px;height:74px;object-fit:cover;border-radius:8px;border:1px solid #dfe7e1;">
                                <?php else: ?>
                                    <div style="width:54px;height:74px;border-radius:8px;background:#ecfdf5;color:#059669;display:grid;place-items:center;font-size:1.35rem;border:1px solid #d1fae5;">
                                        <i class="bi bi-book"></i>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="min-w-0 flex-grow-1 d-flex flex-column justify-content-between">
                                <div>
                                    <div class="fw-bold text-dark text-truncate" title="<?= gfb_h($bk['judul']) ?>"><?= gfb_h($bk['judul']) ?></div>
                                    <div class="small text-muted text-truncate"><?= gfb_h($bk['pengarang'] ?: 'Tanpa Pengarang') ?></div>
                                </div>
                                <div class="d-flex flex-wrap gap-1 mt-2">
                                    <span class="badge rounded-pill <?= $isReady ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' ?>">
                                        <?= $isReady ? "Tersedia ($tersedia/$stok)" : 'Dipinjam / Habis' ?>
                                    </span>
                                    <?php if (!empty($bk['lokasi_rak'])): ?>
                                        <span class="badge bg-light text-secondary border">Rak <?= gfb_h($bk['lokasi_rak']) ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Modal Upload Flipbook Guru -->
<div class="modal fade" id="modalUploadGuruFb" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form method="POST" enctype="multipart/form-data" class="modal-content border-0 shadow-lg rounded-4">
            <input type="hidden" name="act" value="upload_guru">
            <input type="hidden" name="cover_data" id="gfb_cover_data" value="">
            <input type="hidden" name="jumlah_halaman" id="gfb_jml_hal" value="0">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold"><i class="bi bi-cloud-upload-fill text-success me-2"></i>Upload Flipbook Baru (PDF)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-12 col-md-8">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Judul Modul / Flipbook <span class="text-danger">*</span></label>
                            <input type="text" name="judul" class="form-control" required placeholder="Mis. Modul Dasar Pemrograman Kelas X">
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Kategori</label>
                            <select name="kategori" class="form-select">
                                <option value="Modul Ajar">Modul Ajar</option>
                                <option value="Bahan Ajar / LKPD">Bahan Ajar / LKPD</option>
                                <option value="Panduan Praktik">Panduan Praktik</option>
                                <option value="Literasi &amp; Bacaan">Literasi &amp; Bacaan</option>
                                <option value="Umum">Umum</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">File PDF (Maks. 25 MB) <span class="text-danger">*</span></label>
                            <input type="file" name="file_pdf" id="gfb_file_pdf" class="form-control" accept="application/pdf,.pdf" required>
                            <div class="form-text" id="gfbPdfInfo">Cover halaman 1 &amp; jumlah halaman akan diambil otomatis.</div>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold">Deskripsi Singkat</label>
                            <textarea name="deskripsi" class="form-control" rows="2" placeholder="Ringkasan materi untuk siswa..."></textarea>
                        </div>
                        <div class="form-check mt-2">
                            <input class="form-check-input" type="checkbox" name="allow_download" value="1" id="gfb_allow_dl" checked>
                            <label class="form-check-label small" for="gfb_allow_dl">Izinkan siswa mengunduh PDF asli</label>
                        </div>
                    </div>
                    <div class="col-12 col-md-4 d-flex flex-column align-items-center justify-content-center">
                        <div class="small fw-semibold text-muted mb-2">Preview Cover (Hal 1)</div>
                        <div id="gfbCoverBox" class="border rounded-3 d-flex align-items-center justify-content-center bg-light overflow-hidden" style="width:150px;height:210px;">
                            <span class="small text-muted text-center px-2"><i class="bi bi-file-earmark-pdf fs-2 d-block mb-1 opacity-50"></i>Pilih PDF</span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-emerald rounded-pill px-4 fw-semibold">
                    <i class="bi bi-send-fill me-1"></i>Kirim ke Perpustakaan
                </button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
<script>
(function(){
    // Switch Tab Client-Side (instan tanpa reload)
    document.querySelectorAll('.gfb-tab-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const target = btn.dataset.gfbTab;
            document.querySelectorAll('.gfb-tab-btn').forEach(b => b.classList.toggle('active', b === btn));
            document.querySelectorAll('.gfb-panel').forEach(p => p.classList.toggle('d-none', p.id !== 'panel_' + target));
        });
    });

    // Filter Tab 1: Pustaka Digital
    const sAll = document.getElementById('gfbSearchAll');
    const fKat = document.getElementById('gfbFilterKat');
    function filterAllFb() {
        const q = (sAll ? sAll.value : '').trim().toLowerCase();
        const k = fKat ? fKat.value : '';
        document.querySelectorAll('.gfb-all-item').forEach(el => {
            const mQ = !q || (el.dataset.search || '').includes(q);
            const mK = !k || (el.dataset.kat || '') === k;
            el.style.display = (mQ && mK) ? '' : 'none';
        });
    }
    if (sAll) sAll.addEventListener('input', filterAllFb);
    if (fKat) fKat.addEventListener('change', filterAllFb);

    // Filter Tab 3: Katalog Buku Fisik
    const sBk = document.getElementById('gfbSearchBuku');
    const fBk = document.getElementById('gfbFilterBuku');
    function filterBuku() {
        const q = (sBk ? sBk.value : '').trim().toLowerCase();
        const m = fBk ? fBk.value : 'all';
        document.querySelectorAll('.gfb-buku-item').forEach(el => {
            const mQ = !q || (el.dataset.search || '').includes(q);
            const mR = (m !== 'ready') || el.dataset.ready === '1';
            el.style.display = (mQ && mR) ? '' : 'none';
        });
    }
    if (sBk) sBk.addEventListener('input', filterBuku);
    if (fBk) fBk.addEventListener('change', filterBuku);

    // Auto-Cover Halaman 1 PDF via PDF.js
    const inp = document.getElementById('gfb_file_pdf');
    if (inp) {
        inp.addEventListener('change', async () => {
            const file = inp.files && inp.files[0];
            if (!file || typeof pdfjsLib === 'undefined') return;
            const info = document.getElementById('gfbPdfInfo');
            const box  = document.getElementById('gfbCoverBox');
            if (info) info.textContent = 'Membaca halaman 1 PDF untuk cover otomatis...';
            try {
                pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
                const buf = await file.arrayBuffer();
                const pdf = await pdfjsLib.getDocument({ data: buf }).promise;
                document.getElementById('gfb_jml_hal').value = pdf.numPages;
                const page = await pdf.getPage(1);
                const vp = page.getViewport({ scale: 0.6 });
                const canvas = document.createElement('canvas');
                canvas.width = vp.width;
                canvas.height = vp.height;
                await page.render({ canvasContext: canvas.getContext('2d'), viewport: vp }).promise;
                const dataUrl = canvas.toDataURL('image/jpeg', 0.82);
                document.getElementById('gfb_cover_data').value = dataUrl;
                if (box) box.innerHTML = '<img src="' + dataUrl + '" style="width:100%;height:100%;object-fit:cover;">';
                if (info) info.textContent = 'Terdeteksi ' + pdf.numPages + ' halaman • Cover otomatis siap!';
            } catch (e) {
                if (info) info.textContent = 'PDF siap diunggah.';
            }
        });
    }
})();
</script>
</body>
</html>
