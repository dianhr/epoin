<?php
session_start();
include '../../config/koneksi.php';

if (!isset($_SESSION['perpus_login'])) {
    header('Location: ../login.php');
    exit;
}

if ($_SESSION['level_perpus'] != 'admin_perpus') {
    die('Akses ditolak');
}

$error = "";
$success = "";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    $nama = trim($_POST['nama']);
    $username = trim($_POST['username']);
    $password = trim($_POST['password']);
    $level = $_POST['level'];

    // cek username
    $cek = mysqli_query($conn, "SELECT * FROM pustakawan WHERE username='$username'");

    if ($cek && mysqli_num_rows($cek) > 0) {
        $error = 'Username sudah digunakan!';
    } else {
        $password_hash = password_hash($password, PASSWORD_DEFAULT);

        mysqli_query($conn, "
            INSERT INTO pustakawan
            (nama, username, password, level)
            VALUES
            ('$nama','$username','$password_hash','$level')
        ");

        $success = 'User berhasil ditambahkan!';
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Tambah User Perpus</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>

<div class="container mt-5">

    <div class="card shadow">

        <div class="card-header">
            <h4>Tambah User Perpustakaan</h4>
        </div>

        <div class="card-body">

            <?php if($error): ?>
                <div class="alert alert-danger">
                    <?= $error ?>
                </div>
            <?php endif; ?>

            <?php if($success): ?>
                <div class="alert alert-success">
                    <?= $success ?>
                </div>
            <?php endif; ?>

            <form method="POST">

                <div class="mb-3">
                    <label>Nama</label>
                    <input type="text" name="nama" class="form-control" required>
                </div>

                <div class="mb-3">
                    <label>Username</label>
                    <input type="text" name="username" class="form-control" required>
                </div>

                <div class="mb-3">
                    <label>Password</label>
                    <input type="password" name="password" class="form-control" required>
                </div>

                <div class="mb-3">
                    <label>Level</label>
                    <select name="level" class="form-control" required>
                        <option value="pustakawan">Pustakawan</option>
                        <option value="admin_perpus">Admin Perpus</option>
                    </select>
                </div>

                <button type="submit" class="btn btn-primary">
                    Simpan
                </button>

                <a href="../dashboard.php" class="btn btn-secondary">
                    Kembali
                </a>

            </form>

        </div>

    </div>

</div>

</body>
</html>

