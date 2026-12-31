<?php
session_start();
$_SESSION['login_admin'] = true; // Bypass login untuk testing
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistem Kesiswaan Epoin 2025</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); min-height: 100vh; font-family: 'Arial', sans-serif; }
        .hero { background: rgba(255,255,255,0.1); backdrop-filter: blur(10px); border-radius: 20px; box-shadow: 0 8px 32px rgba(0,0,0,0.1); }
        .card { border: none; border-radius: 15px; box-shadow: 0 4px 20px rgba(0,0,0,0.1); transition: transform 0.3s; }
        .card:hover { transform: translateY(-5px); }
        .btn-primary { background: linear-gradient(45deg, #007BFF, #0056b3); border: none; border-radius: 10px; padding: 12px 30px; font-weight: bold; }
        .btn-primary:hover { background: linear-gradient(45deg, #0056b3, #004494); transform: scale(1.05); }
        footer { background: rgba(0,0,0,0.1); color: white; text-align: center; padding: 20px; }
    </style>
</head>
<body>
    <div class="container-fluid py-5">
        <!-- Hero Section -->
        <div class="row justify-content-center">
            <div class="col-lg-8 text-center hero p-5 mb-5">
                <h1 class="display-4 text-white fw-bold mb-4">Selamat Datang di Sistem Kesiswaan</h1>
                <p class="lead text-white-50 mb-4">Kelola pemilihan OSIS dan MPK dengan mudah. Akses fitur utama untuk mengelola kandidat dan rekapitulasi suara.</p>
                <img src="assets/login.jpeg" alt="Epoin 2025" class="img-fluid rounded mx-auto d-block mb-3" style="max-height: 200px; object-fit: cover;">
            </div>
        </div>

        <!-- Features Section -->
        <div class="row justify-content-center">
            <div class="col-lg-10">
                <div class="row g-4">
                    <!-- Upload Kandidat Card -->
                    <div class="col-md-3">
                        <div class="card h-100 text-center">
                            <div class="card-body">
                                <i class="fas fa-user-plus fa-3x text-primary mb-3"></i>
                                <h5 class="card-title">Upload Kandidat</h5>
                                <p class="card-text">Tambahkan dan kelola data kandidat untuk pemilihan OSIS dan MPK dengan fitur upload foto dan edit.</p>
                                <a href="upload_kandidat.php" class="btn btn-primary">Akses Sekarang</a>
                            </div>
                        </div>
                    </div>

                    <!-- Rekap Suara Card -->
                    <div class="col-md-3">
                        <div class="card h-100 text-center">
                            <div class="card-body">
                                <i class="fas fa-chart-bar fa-3x text-success mb-3"></i>
                                <h5 class="card-title">Rekap Suara</h5>
                                <p class="card-text">Lihat rekapitulasi suara pemilihan secara real-time, termasuk persentase dan total pemilih untuk OSIS & MPK.</p>
                                <a href="rekap_suara.php" class="btn btn-primary">Lihat Rekap</a>
                            </div>
                        </div>
                    </div>

                    <!-- Pemilihan Card -->
                    <div class="col-md-3">
                        <div class="card h-100 text-center">
                            <div class="card-body">
                                <i class="fas fa-vote-yea fa-3x text-info mb-3"></i>
                                <h5 class="card-title">Pemilihan</h5>
                                <p class="card-text">Akses dashboard siswa untuk memulai pemilihan, monitor proses voting OSIS dan MPK secara langsung.</p>
                                <a href="pages/osis/dashboard.php" class="btn btn-primary">Mulai Pemilihan</a>
                            </div>
                        </div>
                    </div>

                    <!-- Rekap Pemilihan Card -->
                    <div class="col-md-3">
                        <div class="card h-100 text-center">
                            <div class="card-body">
                                <i class="fas fa-list fa-3x text-warning mb-3"></i>
                                <h5 class="card-title">Rekap Pemilihan</h5>
                                <p class="card-text">Lihat rekapitulasi lengkap pemilihan, termasuk data siswa dan pilihan mereka untuk OSIS & MPK.</p>
                                <a href="rekap_pemilihan.php" class="btn btn-primary">Lihat Rekap Pemilihan</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Logout Section -->
        <div class="row justify-content-center mt-5">
            <div class="col-md-4 text-center">
                <a href="logout.php" class="btn btn-outline-light btn-lg">Logout</a>
            </div>
        </div>
    </div>

    <footer class="mt-auto">
        <p>&copy; 2025 Sistem Kesiswaan Epoin. Semua hak dilindungi.</p>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://kit.fontawesome.com/your-fontawesome-kit.js" crossorigin="anonymous"></script> <!-- Ganti dengan kit Font Awesome Anda jika ada -->
</body>
</html>