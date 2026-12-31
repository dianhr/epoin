<?php
session_start();
require __DIR__ . '/../../config/koneksi.php';

if (!isset($_SESSION['perpus_login'])) {
    header('Location: ../login.php');
    exit;
}

if ($_SESSION['level_perpus'] != 'admin_perpus') {
    die('Akses ditolak');
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    die('ID tidak valid');
}

// Ambil data user
$stmt = $conn->prepare('SELECT id_pustakawan, nama, username, level, foto FROM pustakawan WHERE id_pustakawan = ? LIMIT 1');
$stmt->bind_param('i', $id);
$stmt->execute();
$res = $stmt->get_result();
$data = $res ? $res->fetch_assoc() : null;
$stmt->close();

if (!$data) {
    die('User tidak ditemukan');
}

$err = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama = trim($_POST['nama']);
    $username = trim($_POST['username']);
    $level = $_POST['level'];

    $password = trim($_POST['password']);

    // Cek username jika berubah
    if ($username !== $data['username']) {
        $cek = $conn->prepare('SELECT id_pustakawan FROM pustakawan WHERE username = ? LIMIT 1');
        $cek->bind_param('s', $username);
        $cek->execute();
        $cekRes = $cek->get_result();
        if ($cekRes && $cekRes->num_rows > 0) {
            $err = 'Username sudah digunakan!';
        }
        $cek->close();
    }

    if ($err === '') {
        if ($password !== '') {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $up = $conn->prepare('UPDATE pustakawan SET nama = ?, username = ?, password = ?, level = ? WHERE id_pustakawan = ?');
            $up->bind_param('ssssi', $nama, $username, $hash, $level, $id);
            $up->execute();
            $up->close();
        } else {
            $up = $conn->prepare('UPDATE pustakawan SET nama = ?, username = ?, level = ? WHERE id_pustakawan = ?');
            $up->bind_param('ssii', $nama, $username, $level, $id);
            // NOTE: binding 'i' for both values; one is level is string. Correct type string for level.
            $up->close();

            // Fix binding types properly
            $up = $conn->prepare('UPDATE pustakawan SET nama = ?, username = ?, level = ? WHERE id_pustakawan = ?');
            $up->bind_param('sssi', $nama, $username, $level, $id);
            $up->execute();
            $up->close();
        }

        $success = 'User berhasil diperbarui!';

        // refresh data
        $stmt = $conn->prepare('SELECT id_pustakawan, nama, username, level, foto FROM pustakawan WHERE id_pustakawan = ? LIMIT 1');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $res = $stmt->get_result();
        $data = $res ? $res->fetch_assoc() : $data;
        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Edit User Perpus</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<div class="container mt-5">
    <div class="card shadow">
        <div class="card-header">
            <h4>Edit User Perpustakaan</h4>
        </div>
        <div class="card-body">
            <?php if($err): ?>
                <div class="alert alert-danger"><?= htmlspecialchars($err) ?></div>
            <?php endif; ?>
            <?php if($success): ?>
                <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
            <?php endif; ?>

            <form method="POST">
                <div class="mb-3">
                    <label>Nama</label>
                    <input type="text" name="nama" class="form-control" value="<?= htmlspecialchars($data['nama']) ?>" required>
                </div>
                <div class="mb-3">
                    <label>Username</label>
                    <input type="text" name="username" class="form-control" value="<?= htmlspecialchars($data['username']) ?>" required>
                </div>
                <div class="mb-3">
                    <label>Password (kosongkan jika tidak ganti)</label>
                    <input type="password" name="password" class="form-control" >
                </div>
                <div class="mb-3">
                    <label>Level</label>
                    <select name="level" class="form-control" required>
                        <option value="pustakawan" <?= $data['level']==='pustakawan'?'selected':'' ?>>Pustakawan</option>
                        <option value="admin_perpus" <?= $data['level']==='admin_perpus'?'selected':'' ?>>Admin Perpus</option>
                    </select>
                </div>

                <button type="submit" class="btn btn-primary">Simpan</button>
                <a href="index.php" class="btn btn-secondary">Kembali</a>
            </form>
        </div>
    </div>
</div>
</body>
</html>

