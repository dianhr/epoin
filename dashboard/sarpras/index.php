<?php
/**
 * Dashboard Wakil Kepala Sekolah Bidang Sarana & Prasarana (SPA Modular)
 * Kompatibel penuh PHP 7.4 & PHP 8.1+.
 */
session_start();
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/sarpras_db.php';

sarpras_ensure_tables($conn);

if (!sarpras_is_authorized()) {
    header('Location: ../../login.php');
    exit;
}

$namaUser = trim((string)($_SESSION['nama_user'] ?? $_SESSION['username'] ?? 'Wakasek Sarpras'));
$isAdmin  = in_array(strtolower((string)($_SESSION['level'] ?? '')), ['admin', 'administrator'], true);
$hasMultiRole = (isset($_SESSION['roles']) && is_array($_SESSION['roles']) && count($_SESSION['roles']) > 1);

// Badge ringan untuk sidebar (tiket kerusakan aktif)
$cntTiketAktif = 0;
if ($rC = @$conn->query("SELECT COUNT(*) AS c FROM sarpras_kerusakan WHERE status IN ('dilaporkan','dicek','perbaikan')")) {
    $cntTiketAktif = (int)($rC->fetch_assoc()['c'] ?? 0);
}
$cntPinjamAktif = 0;
if ($rP = @$conn->query("SELECT COUNT(*) AS c FROM sarpras_peminjaman WHERE status = 'dipinjam'")) {
    $cntPinjamAktif = (int)($rP->fetch_assoc()['c'] ?? 0);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Sarana &amp; Prasarana — E-Poin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../../assets/css/sarpras.css?v=<?= @filemtime(__DIR__ . '/../../assets/css/sarpras.css') ?: time() ?>" rel="stylesheet">
</head>
<body>
<div class="sp-overlay" id="spOverlay" onclick="closeSpSidebar()"></div>

<div class="sp-layout">
    <!-- Sidebar -->
    <aside class="sp-sidebar" id="spSidebar">
        <div class="sp-brand d-flex align-items-center justify-content-between">
            <div class="d-flex align-items-center gap-2">
                <span class="d-inline-flex align-items-center justify-content-center rounded-3 bg-white text-primary" style="width:38px;height:38px;font-size:1.2rem;">
                    <i class="bi bi-building-gear"></i>
                </span>
                <div>
                    <div class="sp-brand-title">SARPRAS E-POIN</div>
                    <div class="sp-brand-sub">SMKN 1 Cikampek</div>
                </div>
            </div>
            <button type="button" class="btn btn-sm text-white d-lg-none" onclick="closeSpSidebar()"><i class="bi bi-x-lg"></i></button>
        </div>

        <nav class="sp-nav">
            <div class="sp-nav-sec">Utama</div>
            <button type="button" class="sp-nav-btn active" data-tab="beranda" data-title="Ringkasan Sarana & Prasarana" onclick="loadSarprasTab('beranda')">
                <i class="bi bi-speedometer2"></i><span>Beranda</span>
            </button>

            <div class="sp-nav-sec">Aset &amp; Fasilitas</div>
            <button type="button" class="sp-nav-btn" data-tab="inventaris" data-title="Inventaris Aset & QR Code" onclick="loadSarprasTab('inventaris')">
                <i class="bi bi-box-seam-fill"></i><span>Inventaris Aset</span>
            </button>
            <button type="button" class="sp-nav-btn" data-tab="ruangan" data-title="Ruangan, Bengkel & Lab" onclick="loadSarprasTab('ruangan')">
                <i class="bi bi-door-open-fill"></i><span>Ruangan &amp; Bengkel</span>
            </button>
            <button type="button" class="sp-nav-btn" data-tab="mutasi" data-title="Mutasi & Penghapusan Aset" onclick="loadSarprasTab('mutasi')">
                <i class="bi bi-arrow-left-right"></i><span>Mutasi &amp; Penghapusan</span>
            </button>

            <div class="sp-nav-sec">Operasional &amp; Perawatan</div>
            <button type="button" class="sp-nav-btn" data-tab="kerusakan" data-title="Laporan Kerusakan & Maintenance" onclick="loadSarprasTab('kerusakan')">
                <i class="bi bi-tools"></i><span>Laporan Kerusakan</span>
                <?php if ($cntTiketAktif > 0): ?>
                    <span class="badge bg-warning text-dark rounded-pill ms-auto"><?= $cntTiketAktif ?></span>
                <?php endif; ?>
            </button>
            <button type="button" class="sp-nav-btn" data-tab="peminjaman" data-title="Peminjaman Alat & Ruangan" onclick="loadSarprasTab('peminjaman')">
                <i class="bi bi-clipboard2-check-fill"></i><span>Peminjaman Alat</span>
                <?php if ($cntPinjamAktif > 0): ?>
                    <span class="badge bg-info text-dark rounded-pill ms-auto"><?= $cntPinjamAktif ?></span>
                <?php endif; ?>
            </button>
            <button type="button" class="sp-nav-btn" data-tab="pengadaan" data-title="Stok BHP & Usulan Pengadaan" onclick="loadSarprasTab('pengadaan')">
                <i class="bi bi-cart-check-fill"></i><span>BHP &amp; Pengadaan</span>
            </button>

            <div class="sp-nav-sec">Pelaporan</div>
            <button type="button" class="sp-nav-btn" data-tab="laporan" data-title="Laporan & Analisis Prioritas" onclick="loadSarprasTab('laporan')">
                <i class="bi bi-file-earmark-bar-graph-fill"></i><span>Laporan &amp; Analisis</span>
            </button>
            <a href="../pra_arkas/index.php" class="sp-nav-btn">
                <i class="bi bi-calculator-fill text-warning"></i><span>Pra-ARKAS (Anggaran)</span>
            </a>
            <a href="../pengumuman_kegiatan.php" class="sp-nav-btn">
                <i class="bi bi-megaphone-fill text-warning"></i><span>Pengumuman Kegiatan</span>
            </a>

            <div class="mt-auto pt-3 border-top border-white border-opacity-25 d-flex flex-column gap-1">
                <?php if ($isAdmin): ?>
                <a href="../admin.php" class="sp-nav-btn"><i class="bi bi-shield-lock-fill"></i><span>Dashboard Admin</span></a>
                <?php endif; ?>
                <?php if ($hasMultiRole): ?>
                <a href="../../pilih_role.php" class="sp-nav-btn"><i class="bi bi-arrow-repeat"></i><span>Ganti Role</span></a>
                <?php endif; ?>
                <a href="../../logout.php" class="sp-nav-btn text-warning" onclick="return confirm('Yakin ingin keluar?')"><i class="bi bi-box-arrow-right"></i><span>Keluar</span></a>
            </div>
        </nav>
    </aside>

    <!-- Main Area -->
    <div class="sp-main-wrap">
        <header class="sp-topbar">
            <div class="d-flex align-items-center gap-2">
                <button type="button" class="btn btn-sm btn-outline-secondary d-lg-none" onclick="toggleSpSidebar()"><i class="bi bi-list fs-5"></i></button>
                <div>
                    <div class="fw-bold text-dark" id="spTopbarTitle" style="font-size:1.02rem;">Ringkasan Sarana &amp; Prasarana</div>
                    <div class="small text-muted d-none d-sm-block">Bidang Sarana &amp; Prasarana &bull; SMKN 1 Cikampek</div>
                </div>
            </div>
            <?php
                require_once __DIR__ . '/../../includes/pengumuman_kegiatan_db.php';
                echo pengumuman_kegiatan_render_topbar_widget($conn, 'sarpras', '../pengumuman_kegiatan.php');
            ?>
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-3 py-2">
                    <i class="bi bi-person-badge-fill me-1"></i><?= htmlspecialchars($namaUser) ?>
                </span>
            </div>
        </header>

        <main class="sp-content">
            <div id="spToastBox" style="position:fixed; top:16px; right:16px; z-index:2000; max-width:360px;"></div>
            <div id="sarprasMain"></div>
        </main>
    </div>
</div>

<!-- Modal Cetak Label QR Code Inventaris -->
<div class="modal fade" id="spQrModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow rounded-4 overflow-hidden">
            <div class="modal-header bg-primary text-white">
                <h6 class="modal-title fw-bold"><i class="bi bi-qr-code me-1"></i>Label QR Aset</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center p-4">
                <div class="small fw-bold text-uppercase text-muted mb-2">SMKN 1 CIKAMPEK &bull; SARPRAS</div>
                <div id="spQrCanvasWrap" class="d-inline-block p-2 border rounded-3 bg-white mb-2"></div>
                <div class="fw-bold text-dark" id="spQrKode">-</div>
                <div class="small fw-semibold text-primary" id="spQrNama">-</div>
                <div class="small text-muted" id="spQrRuang">-</div>
            </div>
            <div class="modal-footer justify-content-center bg-light">
                <button type="button" class="btn btn-sm btn-primary rounded-pill px-3" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak Label</button>
                <button type="button" class="btn btn-sm btn-secondary rounded-pill px-3" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script src="../../assets/js/sarpras-spa.js?v=<?= @filemtime(__DIR__ . '/../../assets/js/sarpras-spa.js') ?: time() ?>"></script>
</body>
</html>
