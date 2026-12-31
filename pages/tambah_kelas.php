<?php
// File: pages/tambah_kelas.php
session_start();
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header("Location: ../login.php");
    exit;
}

include '../config/koneksi.php';

// Ambil data jurusan untuk dropdown
$jurusan = $conn->query("SELECT * FROM jurusan");

// Simpan data
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $nama_kelas = trim($_POST['nama_kelas']);
    $id_jurusan = $_POST['id_jurusan'] ?? null;

    if (!empty($nama_kelas)) {
        $stmt = $conn->prepare("INSERT INTO tb_kelas (nama_kelas, id_jurusan) VALUES (?, ?)");
        $stmt->bind_param("si", $nama_kelas, $id_jurusan);
        if ($stmt->execute()) {
            header("Location: data_kelas.php");
            exit;
        } else {
            $error = "Gagal menyimpan data.";
        }
    } else {
        $error = "Nama kelas tidak boleh kosong.";
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Tambah Kelas</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<div class="container-fluid mt-4">
    <h4>Tambah Kelas</h4>
    <?php if (isset($error)) : ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <form method="post">
        <div class="mb-3">
            <label for="nama_kelas" class="form-label">Nama Kelas</label>
            <input type="text" class="form-control" name="nama_kelas" required>
        </div>
        <div class="mb-3">
            <label for="id_jurusan" class="form-label">Jurusan</label>
            <select class="form-select" name="id_jurusan" required>
                <option value="">-- Pilih Jurusan --</option>
                <?php while ($row = $jurusan->fetch_assoc()): ?>
                    <option value="<?= $row['id_jurusan']; ?>"><?= htmlspecialchars($row['nama_jurusan']); ?></option>
                <?php endwhile; ?>
            </select>
        </div>
        <button type="submit" class="btn btn-primary">Simpan</button>
        <a href="data_kelas.php" class="btn btn-secondary">Kembali</a>
    </form>
</div>
</body>
</html>
