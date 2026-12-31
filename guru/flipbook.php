<?php
/**
 * Flipbook ePerpus — Portal Guru / Wali Kelas
 * Guru mengunggah PDF untuk dijadikan Flipbook 3D di Perpustakaan.
 * Status awal: pending (Menunggu Approve Pustakawan) -> approved (Tayang di ePerpus Siswa).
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

// Proses Upload Flipbook oleh Guru (Status = pending)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'upload_guru') {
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
                $flash_msg  = 'Flipbook berhasil dikirim ke Perpustakaan! Status saat ini: Menunggu Approve Pustakawan.';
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

// Ambil daftar flipbook milik guru ini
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
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Flipbook ePerpus &bull; Portal Guru</title>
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
        .min-w-0 { min-width:0 !important; }
    </style>
</head>
<body class="pt-3 pb-5">
<div class="pw-ribbon"></div>

<div class="container" style="max-width: 1080px;">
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
                    <i class="bi bi-book-half me-1"></i>Karya &amp; Modul Digital Guru
                </span>
                <h1 class="h4 fw-bold mb-1">Flipbook ePerpus Digital</h1>
                <p class="small mb-0 opacity-90">Unggah modul ajar, LKPD, atau bahan bacaan PDF menjadi Flipbook 3D interaktif. Setelah di-approve pustakawan, flipbook otomatis tayang di ePerpus siswa.</p>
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

    <!-- KPI Ringkas Status -->
    <div class="row g-3 mb-4">
        <div class="col-4">
            <div class="gfb-card p-3 text-center">
                <div class="fs-4 fw-bold text-dark"><?= $cnt_total ?></div>
                <div class="small text-muted fw-semibold">Total Flipbook</div>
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

    <!-- Daftar Flipbook Guru -->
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
    const inp = document.getElementById('gfb_file_pdf');
    if (!inp) return;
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
})();
</script>
</body>
</html>
