<?php
// dashboard/siswa/index.php
include '../../../config/koneksi.php';

// Query utama siswa + data PKL + perusahaan + guru
$sql = "
    SELECT s.id_siswa, s.nama_siswa,
           p.nama_perusahaan, p.pembimbing_industri,
           g.nama_guru AS guru_pembimbing,
           d.mulai, d.akhir
    FROM data_pkl d
    LEFT JOIN tb_siswa s ON d.id_siswa = s.id_siswa
    LEFT JOIN perusahaan p ON d.id_perusahaan = p.id_perusahaan
    LEFT JOIN tb_guru g ON d.id_guru = g.id_guru
    ORDER BY s.nama_siswa ASC
";

$result = mysqli_query($conn, $sql) or die("Query error: " . mysqli_error($conn));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Data PKL Siswa</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
</head>
<body class="bg-light">

<!-- Navbar -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
  <div class="container-fluid">
    <a class="navbar-brand" href="../../pkl.php">Dashboard PKL</a>
    <div class="collapse navbar-collapse">
      <ul class="navbar-nav me-auto mb-2 mb-lg-0">
        <li class="nav-item">
          <a class="nav-link active" href="index.php">Data Siswa PKL</a>
        </li>
      </ul>
    </div>
  </div>
</nav>

<div class="container mt-4">
    <h2>👨‍🎓 Data Siswa PKL</h2>

    <a href="tambah.php" class="btn btn-primary mb-3">+ Tambah Data PKL</a>

    <table class="table table-bordered table-striped">
        <thead class="table-dark">
            <tr>
                <th>No</th>
                <th>Nama Siswa</th>
                <th>Perusahaan</th>
                <th>Pembimbing Industri</th>
                <th>Guru Pembimbing</th>
                <th>Mulai PKL</th>
                <th>Akhir PKL</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
        <?php if (mysqli_num_rows($result) > 0): ?>
            <?php $no=1; while($row = mysqli_fetch_assoc($result)): ?>
                <tr>
                    <td><?= $no++ ?></td>
                    <td><?= htmlspecialchars($row['nama_siswa']) ?></td>
                    <td><?= htmlspecialchars($row['nama_perusahaan'] ?? '-') ?></td>
                    <td><?= htmlspecialchars($row['pembimbing_industri'] ?? '-') ?></td>
                    <td><?= htmlspecialchars($row['guru_pembimbing'] ?? '-') ?></td>
                    <td><?= htmlspecialchars($row['mulai'] ?? '-') ?></td>
                    <td><?= htmlspecialchars($row['akhir'] ?? '-') ?></td>
                    <td>
                        <a href="edit.php?id=<?= $row['id_siswa'] ?>" class="btn btn-warning btn-sm">Edit</a>
                        <a href="hapus.php?id=<?= $row['id_siswa'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Hapus data PKL ini?')">Hapus</a>
                    </td>
                </tr>
            <?php endwhile; ?>
        <?php else: ?>
            <tr>
                <td colspan="8" class="text-center">Belum ada data PKL siswa</td>
            </tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

</body>
</html>
