<?php
session_start();
include '../config/koneksi.php';

// Check if user is logged in as guru or walas
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['guru', 'walas'])) {
    header("Location: ../login.php");
    exit;
}


$id_guru = $_SESSION['id_guru'];

// Fetch siswa for autocomplete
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

    // Insert into data_pkl
    $stmt = $conn->prepare("INSERT INTO data_pkl (id_siswa, id_guru, id_perusahaan, mulai, akhir, nilai_pkl) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("iiisss", $id_siswa, $id_guru, $id_perusahaan, $mulai, $akhir, $nilai_pkl);
    if ($stmt->execute()) {
        echo "<script>alert('Data PKL berhasil ditambahkan'); window.location='create_rapot_pkl.php';</script>";
    } else {
        echo "<script>alert('Gagal menambahkan data PKL');</script>";
    }
    $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah PKL</title>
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
            <h4 class="mb-0"><i class="fas fa-plus-circle"></i> Tambah Data PKL</h4>
        </div>
        <div class="card-body">
            <form method="POST">
                <div class="mb-3">
                    <label for="siswa_search" class="form-label">Siswa</label>
                    <input type="text" id="siswa_search" class="form-control" placeholder="Ketik untuk mencari nama siswa..." required autocomplete="off">
                    <input type="hidden" name="id_siswa" id="id_siswa">
                    <div id="siswa_suggestions" class="list-group position-absolute" style="z-index: 1000; max-height: 200px; overflow-y: auto;"></div>
                </div>
                <div class="mb-3">
                    <label for="perusahaan_search" class="form-label">Perusahaan</label>
                    <input type="text" id="perusahaan_search" class="form-control" placeholder="Ketik untuk mencari nama perusahaan..." required autocomplete="off">
                    <input type="hidden" name="id_perusahaan" id="id_perusahaan">
                    <div id="perusahaan_suggestions" class="list-group position-absolute" style="z-index: 1000; max-height: 200px; overflow-y: auto;"></div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="mulai" class="form-label">Tanggal Mulai</label>
                        <input type="date" name="mulai" id="mulai" class="form-control" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="akhir" class="form-label">Tanggal Akhir</label>
                        <input type="date" name="akhir" id="akhir" class="form-control" required>
                    </div>
                </div>
                <div class="mb-3">
                    <label for="nilai_pkl" class="form-label">Nilai PKL</label>
                    <input type="text" name="nilai_pkl" id="nilai_pkl" class="form-control" placeholder="Masukkan nilai (opsional)">
                </div>
                <div class="d-flex justify-content-between mt-4">
                    <a href="create_rapot_pkl.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Kembali</a>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Tambah Data</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="tambah_pkl_autocomplete.js"></script>
</body>
</html>
