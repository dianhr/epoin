<?php
session_start();
require __DIR__ . '/../../config/koneksi.php';

// Cek login
if (!isset($_SESSION['perpus_login'])) {
    header("Location: ../login.php");
    exit;
}

// Hanya admin perpus
if ($_SESSION['level_perpus'] != 'admin_perpus') {
    die("Akses ditolak!");
}

$query = mysqli_query($conn, "
    SELECT *
    FROM pustakawan
    ORDER BY id_pustakawan DESC
");

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Data User Perpustakaan</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <style>
        body{
            background:#f5f5f5;
        }

        .table img{
            width:50px;
            height:50px;
            object-fit:cover;
            border-radius:50%;
        }
    </style>
</head>
<body>

<nav class="navbar navbar-dark bg-dark">
    <div class="container-fluid">

        <span class="navbar-brand">
            Data User Perpustakaan
        </span>

        <div>
            <a href="../dashboard.php" class="btn btn-secondary btn-sm">
                Dashboard
            </a>

            <a href="../logout.php" class="btn btn-danger btn-sm">
                Logout
            </a>
        </div>

    </div>
</nav>

<div class="container mt-4">

    <div class="card shadow">

        <div class="card-header d-flex justify-content-between align-items-center">

            <h5 class="mb-0">
                Daftar User Perpus
            </h5>

            <a href="tambah.php" class="btn btn-primary btn-sm">
                + Tambah User
            </a>

        </div>

        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-bordered table-striped align-middle">

                    <thead class="table-dark">
                        <tr>
                            <th width="60">No</th>
                            <th>Foto</th>
                            <th>Nama</th>
                            <th>Username</th>
                            <th>Level</th>
                            <th width="180">Aksi</th>
                        </tr>
                    </thead>

                    <tbody>
                    <?php
                    $no = 1;

                    // Karena $query adalah mysqli_result, mysqli_num_rows bisa dipakai.
                    $hasRows = ($query && mysqli_num_rows($query) > 0);

                    if ($hasRows):
                        while($data = mysqli_fetch_assoc($query)):
                            ?>
                            <tr>
                                <td><?= $no++ ?></td>

                                <td class="text-center">
                                    <?php if(!empty($data['foto'])): ?>
                                        <img src="../../uploads/pustakawan/<?= $data['foto'] ?>" alt="">
                                    <?php else: ?>
                                        <img src="https://ui-avatars.com/api/?name=<?= urlencode($data['nama']) ?>&background=random" alt="">
                                    <?php endif; ?>
                                </td>

                                <td><?= htmlspecialchars($data['nama']) ?></td>
                                <td><?= htmlspecialchars($data['username']) ?></td>

                                <td>
                                    <?php if($data['level'] == 'admin_perpus'): ?>
                                        <span class="badge bg-danger">Admin Perpus</span>
                                    <?php else: ?>
                                        <span class="badge bg-primary">Pustakawan</span>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <a href="edit.php?id=<?= $data['id_pustakawan'] ?>" class="btn btn-warning btn-sm">Edit</a>

                                    <?php if($data['id_pustakawan'] != $_SESSION['id_pustakawan']): ?>
                                        <a href="hapus.php?id=<?= $data['id_pustakawan'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Yakin ingin menghapus user ini?')">Hapus</a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="text-center">Tidak ada data user.</td>
                        </tr>
                    <?php endif; ?>
                    </tbody>

                </table>

            </div>

        </div>

    </div>

</div>

</body>
</html>

