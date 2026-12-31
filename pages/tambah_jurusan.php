<?php
// File: pages/tambah_jurusan.php
session_start();
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header("Location: ../login.php");
    exit;
}

include '../config/koneksi.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $nama = trim($_POST['nama_jurusan']);

    if ($nama != '') {
        $stmt = $conn->prepare("INSERT INTO jurusan (nama_jurusan) VALUES (?)");
        $stmt->bind_param("s", $nama);
        if ($stmt->execute()) {
            header("Location: data_jurusan.php");
            exit;
        } else {
            $error = "Gagal menambahkan jurusan.";
        }
        $stmt->close();
    } else {
        $error = "Nama jurusan tidak boleh kosong.";
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Tambah Jurusan</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<div class="container-fluid mt-4">
    <h4>Tambah Jurusan</h4>
    <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <form method="post">
        <div class="mb-3">
            <label>Nama Jurusan</label>
            <input type="text" name="nama_jurusan" class="form-control" required>
        </div>
        <button type="submit" class="btn btn-primary">Simpan</button>
        <a href="data_jurusan.php" class="btn btn-secondary">Kembali</a>
    </form>
</div>
</body>
</html>
