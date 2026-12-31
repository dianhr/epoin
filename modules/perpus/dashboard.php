<?php
session_start();
include '../config/koneksi.php';

// Cek login
if (!isset($_SESSION['perpus_login'])) {
    header("Location: login.php");
    exit;
}

$nama = $_SESSION['nama_pustakawan'];
$level = $_SESSION['level_perpus'];
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Dashboard Perpustakaan</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <style>
        body{
            background:#f5f5f5;
        }

        .card-menu{
            transition:0.3s;
        }

        .card-menu:hover{
            transform:translateY(-5px);
        }
    </style>
</head>
<body>

<nav class="navbar navbar-dark bg-dark">
    <div class="container-fluid">

        <span class="navbar-brand">
            Dashboard Perpustakaan
        </span>

        <div class="text-white">
            <?= $nama ?> (<?= $level ?>)

            <a href="logout.php" class="btn btn-danger btn-sm ms-3">
                Logout
            </a>
        </div>

    </div>
</nav>

<div class="container mt-4">

    <div class="alert alert-success">
        Selamat datang,
        <strong><?= $nama ?></strong>
    </div>

    <div class="row g-3">

        <div class="col-md-3">
            <div class="card card-menu shadow-sm">
                <div class="card-body text-center">
                    <h5>Buku</h5>

                    <a href="buku/index.php" class="btn btn-primary btn-sm">
                        Kelola
                    </a>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card card-menu shadow-sm">
                <div class="card-body text-center">
                    <h5>Peminjaman</h5>

                    <a href="peminjaman/index.php" class="btn btn-success btn-sm">
                        Kelola
                    </a>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card card-menu shadow-sm">
                <div class="card-body text-center">
                    <h5>Pengembalian</h5>

                    <a href="pengembalian/index.php" class="btn btn-warning btn-sm">
                        Kelola
                    </a>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card card-menu shadow-sm">
                <div class="card-body text-center">
                    <h5>Laporan</h5>

                    <a href="laporan/index.php" class="btn btn-dark btn-sm">
                        Kelola
                    </a>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card card-menu shadow-sm">
                <div class="card-body text-center">
                    <h5>User Perpus</h5>

                    <a href="users/index.php" class="btn btn-info btn-sm">
                        CRUD
                    </a>
                </div>
            </div>
        </div>


    </div>

</div>

</body>
</html>