<?php
session_start();
include '../config/koneksi.php';

// Check if user is logged in as guru or walas
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['guru', 'walas'])) {
    header("Location: ../login.php");
    exit;
}

$id_guru = $_SESSION['id_guru'];

if (!isset($_GET['id_pkl'])) {
    header("Location: create_rapot_pkl.php");
    exit;
}

$id_pkl = $_GET['id_pkl'];

// Fetch existing PKL data
$stmt = $conn->prepare("SELECT * FROM data_pkl WHERE id_pkl = ? AND id_guru = ?");
$stmt->bind_param("ii", $id_pkl, $id_guru);
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows == 0) {
    header("Location: create_rapot_pkl.php");
    exit;
}
$pkl = $result->fetch_assoc();
$stmt->close();

// Fetch siswa for dropdown
$querySiswa = "SELECT id_siswa, nama_siswa FROM tb_siswa ORDER BY nama_siswa";
$resultSiswa = $conn->query($querySiswa);

// Fetch perusahaan for dropdown
$queryPerusahaan = "SELECT id_perusahaan, nama_perusahaan FROM perusahaan ORDER BY nama_perusahaan";
$resultPerusahaan = $conn->query($queryPerusahaan);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $id_siswa = $_POST['id_siswa'];
    $id_perusahaan = $_POST['id_perusahaan'];
    $mulai = $_POST['mulai'];
    $akhir = $_POST['akhir'];
    $nilai_pkl = $_POST['nilai_pkl'];

    // Update data_pkl
    $stmt = $conn->prepare("UPDATE data_pkl SET id_siswa = ?, id_perusahaan = ?, mulai = ?, akhir = ?, nilai_pkl = ? WHERE id_pkl = ? AND id_guru = ?");
    $stmt->bind_param("iisssii", $id_siswa, $id_perusahaan, $mulai, $akhir, $nilai_pkl, $id_pkl, $id_guru);
    if ($stmt->execute()) {
        echo "<script>alert('Data PKL berhasil diperbarui'); window.location='create_rapot_pkl.php';</script>";
    } else {
        echo "<script>alert('Gagal memperbarui data PKL');</script>";
    }
    $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit PKL</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-dark bg-primary">
    <div class="container-fluid">
        <a class="navbar-brand" href="index.php"><i class="fas fa-school"></i> Dashboard Guru</a>
        <div class="ms-auto">
            <a href="../logout.php" class="btn btn-outline-light">Logout <i class="fas fa-sign-out-alt"></i></a>
        </div>
    </div>
</nav>

<div class="container py-5">
    <div class="card shadow-sm">
        <div class="card-header bg-primary text-white">
            <h4 class="mb-0"><i class="fas fa-edit"></i> Edit Data PKL</h4>
        </div>
        <div class="card-body">
            <form method="POST">
                <div class="mb-3">
                    <label for="id_siswa" class="form-label">Siswa</label>
                    <select name="id_siswa" id="id_siswa" class="form-select" required>
                        <option value="">Pilih Siswa</option>
                        <?php while ($siswa = $resultSiswa->fetch_assoc()): ?>
                            <option value="<?= $siswa['id_siswa'] ?>" <?= $siswa['id_siswa'] == $pkl['id_siswa'] ? 'selected' : '' ?>><?= htmlspecialchars($siswa['nama_siswa']) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label for="id_perusahaan" class="form-label">Perusahaan</label>
                    <select name="id_perusahaan" id="id_perusahaan" class="form-select" required>
                        <option value="">Pilih Perusahaan</option>
                        <?php while ($perusahaan = $resultPerusahaan->fetch_assoc()): ?>
                            <option value="<?= $perusahaan['id_perusahaan'] ?>" <?= $perusahaan['id_perusahaan'] == $pkl['id_perusahaan'] ? 'selected' : '' ?>><?= htmlspecialchars($perusahaan['nama_perusahaan']) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="mulai" class="form-label">Tanggal Mulai</label>
                        <input type="date" name="mulai" id="mulai" class="form-control" value="<?= htmlspecialchars($pkl['mulai']) ?>" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="akhir" class="form-label">Tanggal Akhir</label>
                        <input type="date" name="akhir" id="akhir" class="form-control" value="<?= htmlspecialchars($pkl['akhir']) ?>" required>
                    </div>
                </div>
                <div class="mb-3">
                    <label for="nilai_pkl" class="form-label">Nilai PKL</label>
                    <input type="text" name="nilai_pkl" id="nilai_pkl" class="form-control" value="<?= htmlspecialchars($pkl['nilai_pkl'] ?? '') ?>" placeholder="Masukkan nilai (opsional)">
                </div>
                <div class="d-flex justify-content-between mt-4">
                    <a href="create_rapot_pkl.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Kembali</a>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Perbarui Data</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
