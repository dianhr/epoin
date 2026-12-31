<?php
session_start();
include '../config/koneksi.php';

// Cek login
if (!isset($_SESSION['perpus_login'])) {
    header("Location: login.php");
    exit;
}

$nama = $_SESSION['nama_pustakawan'] ?? 'Pustakawan';
$level = $_SESSION['level_perpus'] ?? 'pustakawan';

// Statistik ringkas untuk tampilan desktop
$total_buku = 0;
$buku_tersedia = 0;
$sedang_dipinjam = 0;
$total_transaksi = 0;
$recent_pinjam = [];

if (isset($conn) && $conn instanceof mysqli) {
    if ($r = @$conn->query("SELECT COUNT(*) AS c FROM buku")) {
        $total_buku = (int)($r->fetch_assoc()['c'] ?? 0);
    }
    if ($r = @$conn->query("SELECT COUNT(*) AS c FROM buku WHERE status = 'tersedia' OR status IS NULL OR status = ''")) {
        $buku_tersedia = (int)($r->fetch_assoc()['c'] ?? 0);
    }
    if ($r = @$conn->query("SELECT COUNT(*) AS c FROM peminjaman WHERE status = 'dipinjam'")) {
        $sedang_dipinjam = (int)($r->fetch_assoc()['c'] ?? 0);
    }
    if ($r = @$conn->query("SELECT COUNT(*) AS c FROM peminjaman")) {
        $total_transaksi = (int)($r->fetch_assoc()['c'] ?? 0);
    }

    $qRecent = @$conn->query("
        SELECT p.id_pinjam, p.tanggal_pinjam, p.tanggal_kembali, p.status,
               s.nama_siswa, k.nama_kelas, b.judul AS judul_buku
        FROM peminjaman p
        LEFT JOIN tb_siswa s ON s.id_siswa = p.id_siswa
        LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
        LEFT JOIN buku b ON b.id_buku = p.id_buku
        ORDER BY p.id_pinjam DESC
        LIMIT 6
    ");
    if ($qRecent) {
        while ($row = $qRecent->fetch_assoc()) {
            $recent_pinjam[] = $row;
        }
    }
}

require_once __DIR__ . '/_layout.php';
perpus_render_layout_start('Dashboard Perpustakaan', 'dashboard', '');
?>

<div class="perpus-hero-banner">
    <div>
        <h2>Selamat datang, <?= htmlspecialchars($nama, ENT_QUOTES, 'UTF-8') ?></h2>
        <p>Pantau koleksi buku, transaksi peminjaman aktif, dan laporan perpustakaan dalam satu layar.</p>
    </div>
    <div class="d-none d-md-flex gap-2 flex-shrink-0">
        <a href="buku/tambah.php" class="btn btn-light btn-sm fw-semibold px-3 py-2 rounded-3">
            <i class="bi bi-plus-circle me-1 text-primary"></i> Tambah Buku
        </a>
        <a href="peminjaman/tambah.php" class="btn btn-warning btn-sm fw-semibold px-3 py-2 rounded-3 text-dark">
            <i class="bi bi-journal-plus me-1"></i> Peminjaman Baru
        </a>
    </div>
</div>

<!-- KPI Summary Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="perpus-stat-card">
            <div>
                <div class="perpus-stat-label">Total Koleksi Buku</div>
                <div class="perpus-stat-value"><?= number_format($total_buku) ?></div>
            </div>
            <div class="perpus-stat-icon" style="background:#eff6ff; color:#2563eb;">
                <i class="bi bi-book-half"></i>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="perpus-stat-card">
            <div>
                <div class="perpus-stat-label">Buku Tersedia</div>
                <div class="perpus-stat-value text-success"><?= number_format($buku_tersedia) ?></div>
            </div>
            <div class="perpus-stat-icon" style="background:#ecfdf5; color:#059669;">
                <i class="bi bi-check-circle-fill"></i>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="perpus-stat-card">
            <div>
                <div class="perpus-stat-label">Sedang Dipinjam</div>
                <div class="perpus-stat-value text-warning"><?= number_format($sedang_dipinjam) ?></div>
            </div>
            <div class="perpus-stat-icon" style="background:#fffbeb; color:#d97706;">
                <i class="bi bi-hourglass-split"></i>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="perpus-stat-card">
            <div>
                <div class="perpus-stat-label">Total Transaksi</div>
                <div class="perpus-stat-value"><?= number_format($total_transaksi) ?></div>
            </div>
            <div class="perpus-stat-icon" style="background:#f5f3ff; color:#7c3aed;">
                <i class="bi bi-arrow-left-right"></i>
            </div>
        </div>
    </div>
</div>

<!-- Quick Access Modules -->
<div class="d-flex align-items-center justify-content-between mb-3">
    <h5 class="fw-bold mb-0" style="font-size:16px;">Modul Utama</h5>
</div>
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-lg-4">
        <a href="buku/index.php" class="perpus-menu-card">
            <div class="perpus-stat-icon" style="background:#eff6ff; color:#2563eb;">
                <i class="bi bi-book-fill"></i>
            </div>
            <div>
                <h6>Kelola Buku</h6>
                <p>Tambah, edit, cari katalog, dan kelola stok serta cover buku perpustakaan.</p>
            </div>
        </a>
    </div>
    <div class="col-sm-6 col-lg-4">
        <a href="peminjaman/index.php" class="perpus-menu-card">
            <div class="perpus-stat-icon" style="background:#ecfdf5; color:#059669;">
                <i class="bi bi-journal-arrow-up"></i>
            </div>
            <div>
                <h6>Peminjaman</h6>
                <p>Catat transaksi peminjaman baru siswa dan cetak bukti peminjaman.</p>
            </div>
        </a>
    </div>
    <div class="col-sm-6 col-lg-4">
        <a href="pengembalian/index.php" class="perpus-menu-card">
            <div class="perpus-stat-icon" style="background:#fffbeb; color:#d97706;">
                <i class="bi bi-journal-check"></i>
            </div>
            <div>
                <h6>Pengembalian</h6>
                <p>Pantau buku yang masih dipinjam dan tandai pengembalian dengan cepat.</p>
            </div>
        </a>
    </div>
    <div class="col-sm-6 col-lg-4">
        <a href="laporan/index.php" class="perpus-menu-card">
            <div class="perpus-stat-icon" style="background:#f1f5f9; color:#0f172a;">
                <i class="bi bi-bar-chart-line-fill"></i>
            </div>
            <div>
                <h6>Laporan Perpustakaan</h6>
                <p>Lihat ringkasan statistik peminjaman harian, mingguan, bulanan, dan tahunan.</p>
            </div>
        </a>
    </div>
    <?php if ($level === 'admin_perpus'): ?>
    <div class="col-sm-6 col-lg-4">
        <a href="users/index.php" class="perpus-menu-card">
            <div class="perpus-stat-icon" style="background:#ecfeff; color:#0891b2;">
                <i class="bi bi-people-fill"></i>
            </div>
            <div>
                <h6>User Perpus</h6>
                <p>Kelola akun pustakawan, hak akses admin perpus, dan profil petugas.</p>
            </div>
        </a>
    </div>
    <?php endif; ?>
</div>

<!-- Aktivitas Peminjaman Terbaru -->
<div class="perpus-card">
    <div class="perpus-card-header">
        <h5><i class="bi bi-clock-history text-primary me-2"></i>Transaksi Peminjaman Terbaru</h5>
        <a href="peminjaman/index.php" class="btn btn-outline-primary btn-sm rounded-pill px-3">Lihat Semua</a>
    </div>
    <div class="table-responsive">
        <table class="table perpus-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Siswa</th>
                    <th>Kelas</th>
                    <th>Judul Buku</th>
                    <th>Tgl Pinjam</th>
                    <th>Tgl Kembali</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($recent_pinjam)): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">Belum ada data peminjaman terbaru.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($recent_pinjam as $rp): ?>
                        <tr>
                            <td class="fw-semibold text-muted">#<?= (int)$rp['id_pinjam'] ?></td>
                            <td class="fw-semibold"><?= htmlspecialchars($rp['nama_siswa'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($rp['nama_kelas'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($rp['judul_buku'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($rp['tanggal_pinjam'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($rp['tanggal_kembali'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                            <td>
                                <?php if (($rp['status'] ?? '') === 'dipinjam'): ?>
                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill px-3">Dipinjam</span>
                                <?php else: ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3"><?= htmlspecialchars(ucfirst($rp['status'] ?? 'dikembalikan'), ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php perpus_render_layout_end(); ?>
