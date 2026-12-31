<?php
// dashboard/pkl.php
include '../config/koneksi.php';

// Hitung total siswa PKL
$totalSiswa = mysqli_fetch_assoc(mysqli_query($conn, "
    SELECT COUNT(DISTINCT id_siswa) as jml FROM data_pkl
"))['jml'];

// Hitung total perusahaan
$totalPerusahaan = mysqli_fetch_assoc(mysqli_query($conn, "
    SELECT COUNT(DISTINCT id_perusahaan) as jml FROM data_pkl
"))['jml'];

// Hitung total guru pembimbing
$totalGuru = mysqli_fetch_assoc(mysqli_query($conn, "
    SELECT COUNT(DISTINCT id_guru) as jml FROM data_pkl
"))['jml'];

// Ambil data PKL terbaru (limit 10)
$dataTerbaru = mysqli_query($conn, "
    SELECT dp.id_pkl, s.nama_siswa, g.nama_guru, p.nama_perusahaan, dp.mulai, dp.akhir
    FROM data_pkl dp
    JOIN tb_siswa s ON dp.id_siswa = s.id_siswa
    JOIN guru g ON dp.id_guru = g.id_guru
    JOIN perusahaan p ON dp.id_perusahaan = p.id_perusahaan
    ORDER BY dp.id_pkl DESC
    LIMIT 10
");
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Dashboard PKL</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
</head>
<body class="bg-light">

<!-- Navbar -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
  <div class="container-fluid">
    <a class="navbar-brand" href="pkl.php">Dashboard PKL</a>
    <div class="collapse navbar-collapse">
      <ul class="navbar-nav me-auto mb-2 mb-lg-0">
        <li class="nav-item">
          <a class="nav-link" href="perusahaan/index.php">Manajemen Perusahaan</a>
        </li>
        <li class="nav-item">
          <a class="nav-link" href="perusahaan/siswa/index.php">Manajemen Siswa</a>
        </li>
      </ul>
    </div>
  </div>
</nav>

<div class="container mt-4">
    <h2 class="mb-4">📊 Dashboard PKL</h2>

    <div class="row text-center mb-4">
        <div class="col-md-4">
            <div class="card shadow-sm">
                <div class="card-body">
                    <h5>Total Siswa PKL</h5>
                    <h3><?= $totalSiswa ?></h3>
                    <a href="perusahaan/siswa/index.php" class="btn btn-sm btn-outline-light mt-2">Kelola Siswa</a>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card shadow-sm">
                <div class="card-body">
                    <h5>Total Perusahaan</h5>
                    <h3><?= $totalPerusahaan ?></h3>
                    <a href="perusahaan/index.php" class="btn btn-sm btn-outline-light mt-2">Kelola Perusahaan</a>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card shadow-sm">
                <div class="card-body">
                    <h5>Total Guru Pembimbing</h5>
                    <h3><?= $totalGuru ?></h3>
                </div>
            </div>
        </div>
    </div>

    <h4>📋 Data PKL Terbaru</h4>
    <table class="table table-striped table-bordered">
        <thead class="table-dark">
            <tr>
                <th>No</th>
                <th>Nama Siswa</th>
                <th>Guru Pembimbing</th>
                <th>Perusahaan</th>
                <th>Mulai</th>
                <th>Akhir</th>
            </tr>
        </thead>
        <tbody>
        <?php $no=1; while($row = mysqli_fetch_assoc($dataTerbaru)): ?>
            <tr>
                <td><?= $no++ ?></td>
                <td><?= htmlspecialchars($row['nama_siswa']) ?></td>
                <td><?= htmlspecialchars($row['nama_guru']) ?></td>
                <td><?= htmlspecialchars($row['nama_perusahaan']) ?></td>
                <td><?= $row['mulai'] ?></td>
                <td><?= $row['akhir'] ?></td>
            </tr>
        <?php endwhile; ?>
        </tbody>
    </table>
</div>
</body>
</html>
