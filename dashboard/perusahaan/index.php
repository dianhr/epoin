<?php
// dashboard/perusahaan/index.php
include '../../config/koneksi.php';

$query = mysqli_query($conn, "
    SELECT p.id_perusahaan, p.nama_perusahaan, p.alamat, p.pembimbing_industri,
           COUNT(dp.id_siswa) as jml_siswa
    FROM perusahaan p
    LEFT JOIN data_pkl dp ON dp.id_perusahaan = p.id_perusahaan
    GROUP BY p.id_perusahaan, p.nama_perusahaan, p.alamat, p.pembimbing_industri
    ORDER BY p.nama_perusahaan ASC
");
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Manajemen Perusahaan</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
</head>
<body class="bg-light">

<!-- Navbar -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
  <div class="container-fluid">
    <a class="navbar-brand" href="../pkl.php">Dashboard PKL</a>
    <div class="collapse navbar-collapse">
      <ul class="navbar-nav me-auto mb-2 mb-lg-0">
        <li class="nav-item">
          <a class="nav-link active" href="index.php">Manajemen Perusahaan</a>
        </li>
        <li class="nav-item">
          <a class="nav-link" href="../pkl.php">← Kembali ke Dashboard</a>
        </li>
      </ul>
    </div>
  </div>
</nav>

<div class="container mt-4">
    <h2>🏢 Manajemen Perusahaan</h2>
    <a href="tambah.php" class="btn btn-primary mb-3">+ Tambah Perusahaan</a>

    <table class="table table-bordered table-striped">
        <thead class="table-dark">
            <tr>
                <th>No</th>
                <th>Nama Perusahaan</th>
                <th>Alamat</th>
                <th>Pembimbing Industri</th>
                <th>Jumlah Siswa PKL</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
        <?php $no=1; while($row = mysqli_fetch_assoc($query)): ?>
            <tr>
                <td><?= $no++ ?></td>
                <td><?= htmlspecialchars($row['nama_perusahaan']) ?></td>
                <td><?= htmlspecialchars($row['alamat']) ?></td>
                <td><?= htmlspecialchars($row['pembimbing_industri']) ?></td>
                <td><?= $row['jml_siswa'] ?></td>
                <td>
                    <a href="edit.php?id=<?= $row['id_perusahaan'] ?>" class="btn btn-warning btn-sm">Edit</a>
                    <a href="hapus.php?id=<?= $row['id_perusahaan'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Hapus perusahaan ini?')">Hapus</a>
                </td>
            </tr>
        <?php endwhile; ?>
        </tbody>
    </table>
</div>

</body>
</html>
