<?php
session_start();
include '../config/koneksi.php';

// Check if user is logged in (allow admin, walas, and guru)
$allowed_levels = ['admin', 'walas', 'guru'];
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], $allowed_levels)) {
    header("Location: ../login.php");
    exit;
}

// Include app config if it exists
if (file_exists('../config/app_config.php')) { include '../config/app_config.php'; }
$currentPage = basename($_SERVER['SCRIPT_NAME']);

$id_guru = $_SESSION['id_guru'];
$user_level = $_SESSION['level'];

// Fetch PKL data: admin/walas can see all, guru only sees their own
if ($user_level === 'admin' || $user_level === 'walas') {
    // Admin dan walas bisa lihat semua data PKL
    $query = "SELECT dp.id_pkl, dp.id_siswa, s.nama_siswa, k.nama_kelas, p.nama_perusahaan, dp.mulai, dp.akhir, g.nama_guru as guru_pembimbing, dp.nilai_pkl
              FROM data_pkl dp
              JOIN tb_siswa s ON dp.id_siswa = s.id_siswa
              LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
              JOIN perusahaan p ON dp.id_perusahaan = p.id_perusahaan
              JOIN guru g ON dp.id_guru = g.id_guru";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $result = $stmt->get_result();
} else {
    // Guru hanya bisa lihat data PKL yang menjadi bimbingannya
    $query = "SELECT dp.id_pkl, dp.id_siswa, s.nama_siswa, k.nama_kelas, p.nama_perusahaan, dp.mulai, dp.akhir, g.nama_guru as guru_pembimbing, dp.nilai_pkl
              FROM data_pkl dp
              JOIN tb_siswa s ON dp.id_siswa = s.id_siswa
              LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
              JOIN perusahaan p ON dp.id_perusahaan = p.id_perusahaan
              JOIN guru g ON dp.id_guru = g.id_guru
              WHERE dp.id_guru = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $id_guru);
    $stmt->execute();
    $result = $stmt->get_result();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rapot PKL - E-Poin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style-guru.css?v=<?= filemtime(__DIR__ . '/../assets/css/style-guru.css') ?>" rel="stylesheet">
</head>
<body>
    <nav class="navbar-fb d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center">
            <button class="mobile-menu-btn me-2" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <div class="welcome-text">
                <i class="fas fa-file-contract me-2"></i>
                Rapot PKL
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="../logout.php" class="nav-icon" title="Logout"><i class="fas fa-sign-out-alt"></i></a>
        </div>
    </nav>

    <!-- Sidebar Overlay -->
    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

    <div class="container-fb">
        <div class="sidebar" id="sidebar">
            <?php include '_sidebar.php'; ?>
        </div>

        <div class="flex-grow-1 d-flex flex-column">
            <div class="group-card">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h4 class="mb-0"><i class="fas fa-file-contract"></i> Data Bimbingan PKL</h4>
                    <a href="tambah_pkl.php" class="btn btn-primary"><i class="fas fa-plus-circle"></i> Tambah Data PKL</a>
                </div>
                <p class="card-text text-muted">Berikut adalah daftar siswa yang Anda bimbing dalam kegiatan Praktik Kerja Lapangan (PKL).</p>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover table-striped">
                        <thead class="table-dark text-center">
                            <tr>
                                <th>Siswa</th>
                                <th>Perusahaan</th>
                                <th>Waktu PKL</th>
                                <th>Guru Pembimbing</th>
                                <th>Nilai</th>
                                <th style="width: 120px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($result->num_rows > 0): ?>
                                <?php while ($row = $result->fetch_assoc()): ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo htmlspecialchars($row['nama_siswa']); ?></strong><br />
                                            <small class="text-muted"><?php echo htmlspecialchars($row['nama_kelas'] ?? '-'); ?></small>
                                        </td>
                                        <td><?php echo htmlspecialchars($row['nama_perusahaan']); ?></td>
                                        <td class="text-center"><?php echo htmlspecialchars(date('d M Y', strtotime($row['mulai'])) . ' s/d ' . date('d M Y', strtotime($row['akhir']))); ?></td>
                                        <td><?php echo htmlspecialchars($row['guru_pembimbing']); ?></td>
                                        <td class="text-center fw-bold"><?= htmlspecialchars($row['nilai_pkl'] ?? '-') ?></td>
                                        <td class="text-center">
                                            <div class="btn-group">
                                                <a href="edit_pkl.php?id_pkl=<?= $row['id_pkl'] ?>" class="btn btn-sm btn-warning" title="Edit"><i class="fas fa-edit"></i></a>
                                                <a href="cetak_pkl.php?id_pkl=<?= $row['id_pkl'] ?>" class="btn btn-sm btn-info" target="_blank" title="Cetak"><i class="fas fa-print"></i></a>
                                                <a href="hapus_pkl.php?id_pkl=<?= $row['id_pkl'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Yakin ingin menghapus data PKL ini?')" title="Hapus"><i class="fas fa-trash"></i></a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-4">Belum ada data PKL yang Anda bimbing.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Footer -->
            <footer class="text-center mt-3 py-3">
                <i class="fas fa-school me-2"></i>
                E-Poin - Sistem Informasi Akademik &copy; <?php echo date('Y'); ?>
            </footer>
        </div>
    </div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
    function toggleSidebar() {
        document.getElementById('sidebar').classList.toggle('active');
        document.getElementById('sidebarOverlay').classList.toggle('active');
    }
    
    function closeSidebar() {
        document.getElementById('sidebar').classList.remove('active');
        document.getElementById('sidebarOverlay').classList.remove('active');
    }
</script>
<script src="../assets/js/guru-sidebar.js?v=<?= filemtime(__DIR__ . '/../assets/js/guru-sidebar.js') ?>"></script>
</body>
</html>