
<?php
session_start();
include '../../config/koneksi.php';
require_once __DIR__ . '/../../includes/nilai_policy_helper.php';

// Cek login dan role (hanya guru dan admin yang bisa edit)
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['guru', 'admin'])) {
    header('Location: ../../login.php');
    exit;
}

$id_leger = isset($_GET['id_leger']) ? (int)$_GET['id_leger'] : 0;
$tahun_pelajaran = isset($_GET['tahun_pelajaran']) ? $_GET['tahun_pelajaran'] : '';
$semester = isset($_GET['semester']) ? (int)$_GET['semester'] : 1;

// Cek tahun ajaran aktif - hanya bisa edit tahun yang aktif
$tahun_aktif = $conn->query("SELECT tahun_pelajaran FROM tb_tahun_ajaran WHERE is_active = 1 LIMIT 1")->fetch_assoc();
if ($tahun_pelajaran != $tahun_aktif['tahun_pelajaran']) {
    header('Location: index.php?msg=Tahun pelajaran tidak aktif');
    exit;
}

// Ambil data nilai yang akan diedit
$nilai = $conn->query("SELECT * FROM tb_leger_nilai WHERE id_leger = $id_leger")->fetch_assoc();

if (!$nilai) {
    header('Location: index.php?msg=Data tidak ditemukan');
    exit;
}

// Proses update nilai
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $nilai_baru = $_POST['nilai'];
    $nilai_lama_log = $nilai['nilai'] ?? null;
    
    $update = $conn->prepare("UPDATE tb_leger_nilai SET nilai = ? WHERE id_leger = ?");
    $update->bind_param('di', $nilai_baru, $id_leger);
    
    if ($update->execute()) {
        nilai_policy_log_change(
            $conn,
            (int)$nilai['id_siswa'],
            (int)$nilai['id_pelajaran'],
            (int)$nilai['semester'],
            (string)$nilai['tahun_pelajaran'],
            $nilai_lama_log,
            $nilai_baru,
            'dashboard/rapor/edit.php'
        );
        header('Location: index.php?'.$_SERVER['QUERY_STRING'].'&msg=Nilai berhasil diupdate');
        exit;
    } else {
        $error = "Gagal update nilai: " . $conn->error;
    }
}

// Ambil data siswa dan mapel
$siswa = $conn->query("SELECT nama_siswa FROM tb_siswa WHERE id_siswa = " . $nilai['id_siswa'])->fetch_assoc();
$mapel = $conn->query("SELECT nama_mapel FROM mapel WHERE id_mapel = " . $nilai['id_pelajaran'])->fetch_assoc();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Nilai Rapor</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
</head>
<body>
        <!-- Navbar Seragam untuk Semua Halaman Rapor -->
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
    <div class="container-fluid mt-4">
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
        <div class="row justify-content-center">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h4>Edit Nilai Rapor</h4>
                    </div>
                    <div class="card-body">
                        <?php if (isset($error)): ?>
                        <div class="alert alert-danger"><?= $error ?></div>
                        <?php endif; ?>
                        
                        <div class="mb-3">
                            <p><strong>Nama Siswa:</strong> <?= $siswa['nama_siswa'] ?></p>
                            <p><strong>Mata Pelajaran:</strong> <?= $mapel['nama_mapel'] ?></p>
                            <p><strong>Tahun Pelajaran:</strong> <?= $tahun_pelajaran ?></p>
                            <p><strong>Semester:</strong> <?= $semester ?></p>
                        </div>

                        <form method="POST">
                            <div class="mb-3">
                                <label class="form-label">Nilai</label>
                                <input type="number" step="0.01" min="0" max="100" name="nilai" class="form-control" value="<?= $nilai['nilai'] ?>" required>
                            </div>
                            <div class="d-flex gap-2">
                                <button type="submit" class="btn btn-primary">Simpan</button>
                                <a href="index.php?<?= http_build_query(['tahun_pelajaran'=>$tahun_pelajaran,'semester'=>$semester]) ?>" class="btn btn-secondary">Batal</a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>