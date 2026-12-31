<?php
session_start();
include '../../config/koneksi.php';

// Cek login dan role
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['walas', 'admin'])) {
    header('Location: ../../login.php');
    exit;
}

$selected_tahun = isset($_GET['tahun_pelajaran']) ? $_GET['tahun_pelajaran'] : '';
$selected_semester = isset($_GET['semester']) ? (int)$_GET['semester'] : 1;
$selected_kelas = isset($_GET['kelas']) ? (int)$_GET['kelas'] : 0;

// Redirect jika parameter tidak lengkap
if (empty($selected_tahun) || $selected_kelas == 0) {
    header('Location: index.php?msg=Pilih tahun pelajaran dan kelas terlebih dahulu');
    exit;
}

// Ambil semua siswa di kelas ini
$siswa_list = [];
$kelas_nama = '';
$kelas_stmt = $conn->prepare("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = ?");
$kelas_stmt->bind_param("i", $selected_kelas);
$kelas_stmt->execute();
$kelas_result = $kelas_stmt->get_result();
$kelas_data = $kelas_result->fetch_assoc();
$kelas_nama = $kelas_data['nama_kelas'];

// Ambil semua siswa
$siswa_sql = "SELECT s.id_siswa, s.nama_siswa FROM tb_siswa s 
              WHERE s.id_kelas = ? ORDER BY s.nama_siswa";
$siswa_stmt = $conn->prepare($siswa_sql);
$siswa_stmt->bind_param("i", $selected_kelas);
$siswa_stmt->execute();
$siswa_result = $siswa_stmt->get_result();
while ($row = $siswa_result->fetch_assoc()) {
    $siswa_list[] = $row;
}

$is_walas_view = in_array($_SESSION['level'] ?? '', ['walas', 'guru'], true);
$currentPage   = 'cetak_semua_rapor.php';
$guruBase      = '../../guru/';
$rootBase      = '../../';
$nama_nav_user = $_SESSION['nama_user'] ?? 'Wali Kelas';
if ($is_walas_view && !empty($_SESSION['id_guru'])) {
    $stGN = $conn->prepare("SELECT nama_guru FROM guru WHERE id_guru = ? LIMIT 1");
    if ($stGN) {
        $stGN->bind_param("i", $_SESSION['id_guru']);
        $stGN->execute();
        if ($rGN = $stGN->get_result()->fetch_assoc()) $nama_nav_user = $rGN['nama_guru'];
        $stGN->close();
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Semua Rapor - <?= htmlspecialchars($kelas_nama) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <?php if ($is_walas_view): ?>
    <link href="../../assets/css/style-guru.css?v=<?= filemtime(__DIR__ . '/../../assets/css/style-guru.css') ?>" rel="stylesheet">
    <?php endif; ?>
    <style>
        .loading {
            display: none;
        }
        .progress {
            display: none;
        }
    </style>
</head>
<body class="<?= $is_walas_view ? 'guru-dashboard-page' : '' ?>">
<?php if ($is_walas_view): ?>
    <nav class="navbar-fb d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center flex-grow-1">
            <button class="mobile-menu-btn me-2" id="sidebarToggleButton" type="button" aria-label="Buka menu navigasi" aria-controls="sidebar" aria-expanded="false" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <div class="welcome-text">
                <i class="fas fa-print me-2"></i>
                <?= htmlspecialchars($nama_nav_user) ?>
                <span class="welcome-role ms-2 badge bg-primary">Cetak Semua Rapor</span>
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="../../logout.php" class="nav-icon" title="Logout" aria-label="Keluar"><i class="fas fa-sign-out-alt"></i></a>
        </div>
    </nav>

    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

    <div class="container-fb">
        <div class="sidebar" id="sidebar">
            <?php include __DIR__ . '/../../guru/_sidebar.php'; ?>
        </div>
        <div class="flex-grow-1" style="min-width: 0;">
            <div class="group-card">
<?php else: ?>
    <!-- Navbar Seragam untuk Semua Halaman Rapor (Admin) -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary mb-4">
        <div class="container">
            <a class="navbar-brand" href="index.php">e-Rapor</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link active" href="index.php">
                            <i class="bi bi-house-door"></i> Kembali ke Daftar Rapor
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
<?php endif; ?>
        <div class="card">
            <div class="card-header">
                <h2>Cetak Semua Rapor Kelas: <?= htmlspecialchars($kelas_nama) ?></h2>
                <p>Tahun Pelajaran: <?= $selected_tahun ?> | Semester: <?= $selected_semester ?></p>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <p>Jumlah siswa: <?= count($siswa_list) ?></p>
                    <button id="startCetak" class="btn btn-primary">Mulai Cetak Semua</button>
                    <a href="index.php" class="btn btn-secondary">Kembali</a>
                </div>

                <div class="progress mb-3">
                    <div class="progress-bar" role="progressbar" style="width: 0%" id="progressBar">0%</div>
                </div>

                <div id="loading" class="loading">
                    <div class="alert alert-info">Sedang membuka tab cetak untuk semua siswa...</div>
                </div>

                <ul id="daftarSiswa" class="list-group">
                    <?php foreach ($siswa_list as $index => $siswa): ?>
                    <li class="list-group-item" id="siswa-<?= $siswa['id_siswa'] ?>">
                        <?= $index+1 ?>. <?= htmlspecialchars($siswa['nama_siswa']) ?> - <span class="status">Menunggu</span>
                        <a href="cetak.php?id_siswa=<?= $siswa['id_siswa'] ?>&tahun_pelajaran=<?= $selected_tahun ?>&semester=<?= $selected_semester ?>&kelas=<?= $selected_kelas ?>" target="_blank" class="btn btn-sm btn-info float-end">Cetak Manual</a>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.getElementById('startCetak').addEventListener('click', function() {
            const siswaList = <?= json_encode($siswa_list) ?>;
            const total = siswaList.length;
            let selesai = 0;
            
            document.querySelector('.progress').style.display = 'block';
            document.getElementById('loading').style.display = 'block';
            
            // Buka tab satu per satu dengan delay untuk menghindari popup blocker
            let index = 0;
            const interval = setInterval(() => {
                if (index < total) {
                    const siswa = siswaList[index];
                    const url = `cetak.php?id_siswa=${siswa.id_siswa}&tahun_pelajaran=<?= $selected_tahun ?>&semester=<?= $selected_semester ?>&kelas=<?= $selected_kelas ?>`;
                    
                    // Buka tab baru
                    window.open(url, '_blank');
                    
                    // Update status
                    document.querySelector(`#siswa-${siswa.id_siswa} .status`).textContent = 'Dibuka';
                    document.querySelector(`#siswa-${siswa.id_siswa}`).classList.add('list-group-item-success');
                    
                    // Update progress
                    selesai++;
                    const persentase = (selesai / total) * 100;
                    document.getElementById('progressBar').style.width = persentase + '%';
                    document.getElementById('progressBar').textContent = Math.round(persentase) + '%';
                    
                    index++;
                } else {
                    clearInterval(interval);
                    document.getElementById('loading').innerHTML = '<div class="alert alert-success">Semua tab cetak telah dibuka! Silakan cetak masing-masing tab.</div>';
                }
            }, 1500); // Delay 1.5 detik antar tab
        });
    </script>
<?php if ($is_walas_view): ?>
            </div>
        </div>
    </div>
<?php else: ?>
    </div>
<?php endif; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>