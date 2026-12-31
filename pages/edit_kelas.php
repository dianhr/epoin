<?php
include '../config/koneksi.php';
session_start();

if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header("Location: ../login.php");
    exit;
}

// Ambil data kelas berdasarkan ID
if (!isset($_GET['id']) || empty($_GET['id'])) {
    header("Location: data_kelas.php");
    exit;
}

$id = intval($_GET['id']);
$query = $conn->query("SELECT * FROM tb_kelas WHERE id_kelas = $id");
$kelas = $query->fetch_assoc();

if (!$kelas) {
    echo "Data kelas tidak ditemukan.";
    exit;
}

// Update data kelas
if (isset($_POST['update'])) {
    $nama_kelas = trim($_POST['nama_kelas']);
    $conn->query("UPDATE tb_kelas SET nama_kelas = '$nama_kelas' WHERE id_kelas = $id");
    header("Location: data_kelas.php");
    exit;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Edit Kelas</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<div class="container-fluid mt-4">
    <h3>Edit Kelas</h3>
    <form method="POST">
        <div class="mb-3">
            <label for="nama_kelas" class="form-label">Nama Kelas</label>
            <input type="text" class="form-control" id="nama_kelas" name="nama_kelas" value="<?= htmlspecialchars($kelas['nama_kelas']) ?>" required>
        </div>
        <button type="submit" name="update" class="btn btn-primary">Simpan Perubahan</button>
        <a href="data_kelas.php" class="btn btn-secondary">Kembali</a>
    </form>
</div>
</body>
</html>
