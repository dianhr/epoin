<?php
date_default_timezone_set('Asia/Jakarta');
session_start();
include '../../config/koneksi.php';
require_once __DIR__ . '/_init.php';

if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['guru', 'walas'], true) || empty($_SESSION['id_guru'])) {
    header('Location: ../../login.php');
    exit;
}

lms_ensure_tables($conn);

$id_guru = (int)$_SESSION['id_guru'];
$flash = '';
$flash_type = 'success';

// Handle hapus materi atau ubah status
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';
    $id_materi = (int)($_POST['id_materi'] ?? 0);

    if ($id_materi > 0 && $aksi === 'hapus') {
        $cek = $conn->prepare("SELECT id_materi, file_path FROM lms_materi WHERE id_materi = ? AND id_guru = ? LIMIT 1");
        if ($cek) {
            $cek->bind_param('ii', $id_materi, $id_guru);
            $cek->execute();
            $rowDel = $cek->get_result()->fetch_assoc();
            $cek->close();

            if ($rowDel) {
                // Hapus file fisik jika ada
                if (!empty($rowDel['file_path'])) {
                    $absFile = dirname(__DIR__, 2) . '/' . ltrim(str_replace('\\', '/', $rowDel['file_path']), '/');
                    if (is_file($absFile)) {
                        @unlink($absFile);
                    }
                }

                $d1 = $conn->prepare("DELETE FROM lms_materi_akses WHERE id_materi = ?");
                if ($d1) { $d1->bind_param('i', $id_materi); $d1->execute(); $d1->close(); }

                $dv1 = $conn->prepare("DELETE FROM lms_video_jawaban WHERE id_materi = ?");
                if ($dv1) { $dv1->bind_param('i', $id_materi); $dv1->execute(); $dv1->close(); }

                $dv2 = $conn->prepare("DELETE FROM lms_video_pertanyaan WHERE id_materi = ?");
                if ($dv2) { $dv2->bind_param('i', $id_materi); $dv2->execute(); $dv2->close(); }

                $d2 = $conn->prepare("DELETE FROM lms_materi_kelas WHERE id_materi = ?");
                if ($d2) { $d2->bind_param('i', $id_materi); $d2->execute(); $d2->close(); }

                $d3 = $conn->prepare("DELETE FROM lms_materi WHERE id_materi = ? AND id_guru = ?");
                if ($d3) { $d3->bind_param('ii', $id_materi, $id_guru); $d3->execute(); $d3->close(); }

                $flash = 'Materi LMS berhasil dihapus.';
            }
        }
    } elseif ($id_materi > 0 && $aksi === 'set_status') {
        $new_status = ($_POST['status'] ?? 'aktif') === 'draft' ? 'draft' : 'aktif';
        $upd = $conn->prepare("UPDATE lms_materi SET status = ? WHERE id_materi = ? AND id_guru = ?");
        if ($upd) {
            $upd->bind_param('sii', $new_status, $id_materi, $id_guru);
            if ($upd->execute()) {
                $flash = 'Status materi diperbarui menjadi ' . strtoupper($new_status) . '.';
            }
            $upd->close();
        }
    }
}

if (!empty($_GET['msg'])) {
    $flash = (string)$_GET['msg'];
}

// Ambil semua materi milik guru ini
$materi_list = [];
$stmt = $conn->prepare("
    SELECT
        lm.*,
        m.nama_mapel,
        (SELECT COUNT(*) FROM lms_materi_akses a WHERE a.id_materi = lm.id_materi) AS jumlah_akses,
        (SELECT COUNT(*) FROM lms_materi_akses a2 WHERE a2.id_materi = lm.id_materi AND a2.status_tuntas = 'tuntas') AS jumlah_tuntas,
        (SELECT COUNT(*) FROM lms_video_pertanyaan vp WHERE vp.id_materi = lm.id_materi) AS jumlah_pertanyaan,
        (SELECT GROUP_CONCAT(k.nama_kelas ORDER BY k.nama_kelas SEPARATOR ', ')
         FROM lms_materi_kelas mk
         JOIN tb_kelas k ON k.id_kelas = mk.id_kelas
         WHERE mk.id_materi = lm.id_materi) AS daftar_kelas
    FROM lms_materi lm
    LEFT JOIN mapel m ON m.id_mapel = lm.id_mapel
    WHERE lm.id_guru = ?
    ORDER BY lm.created_at DESC
");
if ($stmt) {
    $stmt->bind_param('i', $id_guru);
    if ($stmt->execute()) {
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $materi_list[] = $r;
        }
    }
    $stmt->close();
}

$stat_total   = count($materi_list);
$stat_aktif   = 0;
$stat_dokumen = 0;
$stat_youtube = 0;
$stat_akses   = 0;
foreach ($materi_list as $mt) {
    if (($mt['status'] ?? '') === 'aktif') $stat_aktif++;
    if (($mt['tipe_materi'] ?? '') === 'youtube') $stat_youtube++;
    else $stat_dokumen++;
    $stat_akses += (int)($mt['jumlah_akses'] ?? 0);
}

$extraHead = <<<'HTML'
<style>
    .lms-hero {
        background: linear-gradient(125deg, #064e3b 0%, #047857 55%, #0d9488 100%);
        color: #fff;
        border-radius: 18px;
        padding: 20px 24px;
        margin-bottom: 18px;
        box-shadow: 0 10px 26px rgba(6, 78, 59, 0.16);
    }
    .lms-chip {
        border: 1px solid #cbd5e1;
        background: #fff;
        color: #334155;
        font-size: 13px;
        font-weight: 600;
        padding: 6px 14px;
        border-radius: 999px;
        cursor: pointer;
        transition: all .15s ease;
        white-space: nowrap;
    }
    .lms-chip.active {
        background: #047857;
        color: #fff;
        border-color: #047857;
        box-shadow: 0 3px 10px rgba(4, 120, 87, .24);
    }
    .lms-card {
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        padding: 18px;
        box-shadow: 0 4px 14px rgba(15, 23, 42, .04);
        transition: transform .15s ease, box-shadow .15s ease;
    }
    .lms-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 20px rgba(15, 23, 42, .08);
    }
</style>
HTML;

lms_render_layout_start($conn, 'LMS — Materi Daring', $extraHead);
?>

<div class="lms-hero d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
        <div class="small text-uppercase fw-bold" style="color:#fde68a; letter-spacing:0.06em;">
            <i class="fas fa-graduation-cap me-1"></i>Learning Management System
        </div>
        <h4 class="fw-bold mb-1">LMS — Materi Pembelajaran Daring</h4>
        <div class="small opacity-75">
            Bagikan bahan ajar berbentuk <strong>PDF</strong>, <strong>PPT / PPTX</strong>, atau <strong>Video YouTube</strong> langsung ke kelas yang Anda pilih.
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="../index.php" class="btn btn-outline-light btn-sm rounded-pill px-3">
            <i class="fas fa-arrow-left me-1"></i>Beranda
        </a>
        <a href="lab_bahasa.php" class="btn btn-light text-primary fw-bold btn-sm rounded-pill px-3">
            <i class="fas fa-headphones-alt me-1"></i>Virtual Lab Bahasa
        </a>
        <a href="form.php" class="btn btn-warning text-dark fw-bold btn-sm rounded-pill px-3">
            <i class="fas fa-plus me-1"></i>Tambah Materi Baru
        </a>
    </div>
</div>

<?php if ($flash !== ''): ?>
    <div class="alert alert-<?= htmlspecialchars($flash_type, ENT_QUOTES, 'UTF-8') ?> alert-dismissible fade show">
        <i class="fas fa-check-circle me-1"></i><?= htmlspecialchars($flash, ENT_QUOTES, 'UTF-8') ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<!-- 4 KPI Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="lms-stat">
            <div class="small text-muted fw-semibold">Total Materi</div>
            <div class="fs-3 fw-bold text-success"><?= $stat_total ?></div>
            <div class="small text-muted"><?= $stat_aktif ?> aktif dibagikan</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="lms-stat">
            <div class="small text-muted fw-semibold">Dokumen PDF / PPT</div>
            <div class="fs-3 fw-bold text-danger"><?= $stat_dokumen ?></div>
            <div class="small text-muted">Modul &amp; presentasi</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="lms-stat">
            <div class="small text-muted fw-semibold">Video YouTube</div>
            <div class="fs-3 fw-bold text-primary"><?= $stat_youtube ?></div>
            <div class="small text-muted">Embed pembelajaran</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="lms-stat">
            <div class="small text-muted fw-semibold">Total Akses Siswa</div>
            <div class="fs-3 fw-bold text-dark"><?= $stat_akses ?></div>
            <div class="small text-muted">Siswa membuka materi</div>
        </div>
    </div>
</div>

<!-- Filter & Search -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="d-flex flex-wrap gap-2" id="lmsFilterChips">
        <button type="button" class="lms-chip active" data-filter="all">Semua (<?= $stat_total ?>)</button>
        <button type="button" class="lms-chip" data-filter="pdf"><i class="fas fa-file-pdf text-danger me-1"></i>PDF</button>
        <button type="button" class="lms-chip" data-filter="ppt"><i class="fas fa-file-powerpoint text-warning me-1"></i>PPT</button>
        <button type="button" class="lms-chip" data-filter="youtube"><i class="fab fa-youtube text-danger me-1"></i>YouTube</button>
        <button type="button" class="lms-chip" data-filter="draft">Draft</button>
    </div>
    <div style="min-width:220px; max-width:320px; flex:1;">
        <input type="search" id="lmsSearchInput" class="form-control form-control-sm rounded-pill px-3" placeholder="Cari judul / mapel / kelas...">
    </div>
</div>

<?php if (empty($materi_list)): ?>
    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-body text-center py-5">
            <i class="fas fa-laptop-house fa-3x text-success opacity-50 mb-3"></i>
            <h5 class="fw-bold">Belum Ada Materi LMS</h5>
            <p class="text-muted small mb-3">Mulai unggah bahan ajar PDF, PPT, atau tautan YouTube lalu bagikan ke kelas yang Anda ampu.</p>
            <a href="form.php" class="btn btn-success rounded-pill px-4">
                <i class="fas fa-plus me-1"></i>Buat Materi Pertama
            </a>
        </div>
    </div>
<?php else: ?>
    <div class="row g-3" id="lmsMateriGrid">
        <?php foreach ($materi_list as $mt):
            $idM   = (int)$mt['id_materi'];
            $tipe  = (string)($mt['tipe_materi'] ?? 'pdf');
            $st    = (string)($mt['status'] ?? 'aktif');
            $shareUrl = lms_build_share_url((string)$mt['share_token']);
            $previewUrl = '../../materi.php?token=' . urlencode((string)$mt['share_token']) . '&preview=1';
            $searchTxt = strtolower(trim(($mt['judul'] ?? '') . ' ' . ($mt['nama_mapel'] ?? '') . ' ' . ($mt['daftar_kelas'] ?? '') . ' ' . $tipe));

            if ($tipe === 'pdf') {
                $tipeBadge = '<span class="badge rounded-pill lms-badge-pdf"><i class="fas fa-file-pdf me-1"></i>PDF</span>';
            } elseif ($tipe === 'ppt') {
                $tipeBadge = '<span class="badge rounded-pill lms-badge-ppt"><i class="fas fa-file-powerpoint me-1"></i>PPT</span>';
            } else {
                $tipeBadge = '<span class="badge rounded-pill lms-badge-youtube"><i class="fab fa-youtube me-1"></i>YouTube</span>';
            }
        ?>
        <div class="col-12 col-lg-6 lms-item-col" data-tipe="<?= htmlspecialchars($tipe, ENT_QUOTES, 'UTF-8') ?>" data-status="<?= htmlspecialchars($st, ENT_QUOTES, 'UTF-8') ?>" data-search="<?= htmlspecialchars($searchTxt, ENT_QUOTES, 'UTF-8') ?>">
            <div class="lms-card h-100 d-flex flex-column justify-content-between">
                <div>
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                        <div class="d-flex flex-wrap align-items-center gap-1">
                            <?= $tipeBadge ?>
                            <?php if ($st === 'aktif'): ?>
                                <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill">Aktif</span>
                            <?php else: ?>
                                <span class="badge bg-secondary-subtle text-secondary border rounded-pill">Draft</span>
                            <?php endif; ?>
                            <?php if (!empty($mt['nama_mapel'])): ?>
                                <span class="badge bg-light text-dark border rounded-pill"><?= htmlspecialchars($mt['nama_mapel'], ENT_QUOTES, 'UTF-8') ?></span>
                            <?php endif; ?>
                        </div>
                        <small class="text-muted text-nowrap"><?= date('d/m/Y', strtotime($mt['created_at'])) ?></small>
                    </div>

                    <h6 class="fw-bold text-dark mb-1"><?= htmlspecialchars($mt['judul'], ENT_QUOTES, 'UTF-8') ?></h6>
                    <?php if (!empty($mt['deskripsi'])): ?>
                        <p class="small text-muted mb-2" style="display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;">
                            <?= htmlspecialchars($mt['deskripsi'], ENT_QUOTES, 'UTF-8') ?>
                        </p>
                    <?php endif; ?>

                    <div class="small text-muted mb-2">
                        <i class="fas fa-users text-success me-1"></i>
                        <strong>Kelas:</strong>
                        <?= !empty($mt['daftar_kelas']) ? htmlspecialchars($mt['daftar_kelas'], ENT_QUOTES, 'UTF-8') : '<em class="text-danger">Belum dipilih</em>' ?>
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-3 small text-muted mb-3">
                        <?php if ($tipe !== 'youtube' && !empty($mt['file_nama_asli'])): ?>
                            <span><i class="fas fa-paperclip me-1"></i><?= htmlspecialchars($mt['file_nama_asli'], ENT_QUOTES, 'UTF-8') ?> (<?= lms_format_bytes((int)$mt['file_ukuran']) ?>)</span>
                        <?php elseif ($tipe === 'youtube' && !empty($mt['youtube_id'])): ?>
                            <span><i class="fab fa-youtube text-danger me-1"></i>ID: <code><?= htmlspecialchars($mt['youtube_id'], ENT_QUOTES, 'UTF-8') ?></code></span>
                            <?php if ((int)($mt['jumlah_pertanyaan'] ?? 0) > 0): ?>
                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill">
                                    <i class="fas fa-bolt me-1"></i><?= (int)$mt['jumlah_pertanyaan'] ?> Pertanyaan Interaktif
                                </span>
                            <?php endif; ?>
                        <?php endif; ?>
                        <span><i class="fas fa-eye text-primary me-1"></i><strong><?= (int)$mt['jumlah_akses'] ?></strong> membuka &bull; <strong class="text-success"><?= (int)($mt['jumlah_tuntas'] ?? 0) ?></strong> tuntas</span>
                        <?php if (!empty($mt['cegah_skip']) && $tipe === 'youtube'): ?>
                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill"><i class="fas fa-shield-alt me-1"></i>Anti-Skip</span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="border-top pt-2 d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div class="d-flex flex-wrap gap-1">
                        <a href="monitoring.php?id=<?= $idM ?>" class="btn btn-sm btn-primary rounded-pill px-3" title="Monitoring progres siswa">
                            <i class="fas fa-chart-line me-1"></i>Monitoring
                        </a>
                        <a href="<?= htmlspecialchars($previewUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" class="btn btn-sm btn-outline-primary rounded-pill px-3">
                            <i class="fas fa-play me-1"></i>Buka
                        </a>
                        <button type="button" class="btn btn-sm btn-success rounded-pill px-3 btn-copy-lms" data-url="<?= htmlspecialchars($shareUrl, ENT_QUOTES, 'UTF-8') ?>">
                            <i class="fas fa-link me-1"></i>Salin Link
                        </button>
                    </div>
                    <div class="d-flex align-items-center gap-1">
                        <a href="form.php?id=<?= $idM ?>" class="btn btn-sm btn-outline-warning text-dark" title="Edit Materi">
                            <i class="fas fa-edit"></i>
                        </a>
                        <form method="POST" class="d-inline m-0">
                            <input type="hidden" name="aksi" value="set_status">
                            <input type="hidden" name="id_materi" value="<?= $idM ?>">
                            <input type="hidden" name="status" value="<?= $st === 'aktif' ? 'draft' : 'aktif' ?>">
                            <button type="submit" class="btn btn-sm btn-outline-secondary" title="<?= $st === 'aktif' ? 'Jadikan Draft' : 'Aktifkan & Bagikan' ?>">
                                <i class="fas <?= $st === 'aktif' ? 'fa-eye-slash' : 'fa-check-circle text-success' ?>"></i>
                            </button>
                        </form>
                        <form method="POST" class="d-inline m-0" onsubmit="return confirm('Hapus materi ini beserta file dan riwayat aksesnya?')">
                            <input type="hidden" name="aksi" value="hapus">
                            <input type="hidden" name="id_materi" value="<?= $idM ?>">
                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus Materi">
                                <i class="fas fa-trash"></i>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<script>
(function () {
    let activeFilter = 'all';
    const searchInp = document.getElementById('lmsSearchInput');
    const items = document.querySelectorAll('.lms-item-col');

    function applyFilter() {
        const q = searchInp ? searchInp.value.trim().toLowerCase() : '';
        items.forEach(el => {
            const tipe = el.dataset.tipe || '';
            const status = el.dataset.status || '';
            const txt = el.dataset.search || '';
            let matchFilter = true;
            if (activeFilter === 'draft') matchFilter = (status === 'draft');
            else if (activeFilter !== 'all') matchFilter = (tipe === activeFilter);
            const matchText = !q || txt.includes(q);
            el.classList.toggle('d-none', !(matchFilter && matchText));
        });
    }

    document.querySelectorAll('#lmsFilterChips .lms-chip').forEach(btn => {
        btn.addEventListener('click', function () {
            document.querySelectorAll('#lmsFilterChips .lms-chip').forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            activeFilter = this.dataset.filter || 'all';
            applyFilter();
        });
    });

    if (searchInp) searchInp.addEventListener('input', applyFilter);

    document.querySelectorAll('.btn-copy-lms').forEach(btn => {
        btn.addEventListener('click', function () {
            const url = this.dataset.url || '';
            if (!url) return;
            const origHtml = this.innerHTML;
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(url).then(() => {
                    this.innerHTML = '<i class="fas fa-check me-1"></i>Tersalin!';
                    setTimeout(() => { this.innerHTML = origHtml; }, 1800);
                });
            } else {
                window.prompt('Salin link materi untuk dibagikan ke siswa:', url);
            }
        });
    });
})();
</script>

<?php lms_render_layout_end(); ?>
