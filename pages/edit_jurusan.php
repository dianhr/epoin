<?php
// File: pages/edit_jurusan.php
session_start();
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header("Location: ../login.php");
    exit;
}

include '../config/koneksi.php';

$id = $_GET['id'] ?? null;
$error = '';

if (!$id) {
    header("Location: data_jurusan.php");
    exit;
}

$stmt = $conn->prepare("SELECT * FROM jurusan WHERE id_jurusan = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();
$data = $result->fetch_assoc();
$stmt->close();

if (!$data) {
    header("Location: data_jurusan.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $nama = trim($_POST['nama_jurusan']);

    if ($nama != '') {
        $stmt = $conn->prepare("UPDATE jurusan SET nama_jurusan = ? WHERE id_jurusan = ?");
        $stmt->bind_param("si", $nama, $id);
        if ($stmt->execute()) {
            header("Location: data_jurusan.php");
            exit;
        } else {
            $error = "Gagal memperbarui jurusan.";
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
    <title>Edit Jurusan</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<div class="container mt-4">
    <h4>Edit Jurusan</h4>
    <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <form method="post">
        <div class="mb-3">
            <label>Nama Jurusan</label>
            <input type="text" name="nama_jurusan" class="form-control" value="<?= htmlspecialchars($data['nama_jurusan']) ?>" required>
        </div>
        <button type="submit" class="btn btn-primary">Update</button>
        <a href="data_jurusan.php" class="btn btn-secondary">Kembali</a>
    </form>
</div>
</body>
</html>
