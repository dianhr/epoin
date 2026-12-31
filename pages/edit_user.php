<?php
include '../config/koneksi.php';

$message = '';
$messageType = '';
$user = null;

if (isset($_GET['id'])) {
    $id_user = (int)$_GET['id'];
    $stmt = $conn->prepare("SELECT * FROM tb_user WHERE id_user = ?");
    $stmt->bind_param("i", $id_user);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();

    if (!$user) {
        header('Location: data_user.php');
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $id_user = (int)$_POST['id_user'];
    $nama_user = trim($_POST['nama_user']);
    $username = trim($_POST['username']);
    $level = $_POST['level'];
    $password = trim($_POST['password']);

    // Validasi input
    if (empty($nama_user) || empty($username) || empty($level)) {
        $message = 'Nama user, username, dan level harus diisi!';
        $messageType = 'danger';
    } else {
        // Cek apakah username sudah digunakan oleh user lain
        $stmt = $conn->prepare("SELECT id_user FROM tb_user WHERE username = ? AND id_user != ?");
        $stmt->bind_param("si", $username, $id_user);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            $message = 'Username sudah digunakan!';
            $messageType = 'danger';
        } else {
            if (!empty($password)) {
                // Update dengan password baru
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE tb_user SET nama_user = ?, username = ?, password = ?, level = ? WHERE id_user = ?");
                $stmt->bind_param("ssssi", $nama_user, $username, $hashedPassword, $level, $id_user);
            } else {
                // Update tanpa password
                $stmt = $conn->prepare("UPDATE tb_user SET nama_user = ?, username = ?, level = ? WHERE id_user = ?");
                $stmt->bind_param("sssi", $nama_user, $username, $level, $id_user);
            }

            if ($stmt->execute()) {
                $message = 'User berhasil diupdate!';
                $messageType = 'success';
                // Refresh data user
                $stmt = $conn->prepare("SELECT * FROM tb_user WHERE id_user = ?");
                $stmt->bind_param("i", $id_user);
                $stmt->execute();
                $result = $stmt->get_result();
                $user = $result->fetch_assoc();
            } else {
                $message = 'Gagal mengupdate user: ' . $conn->error;
                $messageType = 'danger';
            }
        }
        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Edit User</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<div class="container-fluid mt-4">
    <h3 class="mb-3">✏️ Edit User</h3>

    <?php if ($message): ?>
        <div class="alert alert-<?= $messageType ?> alert-dismissible fade show" role="alert">
            <?= $message ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($user): ?>
    <div class="card">
        <div class="card-body">
            <form method="POST">
                <input type="hidden" name="id_user" value="<?= $user['id_user'] ?>">
                <div class="mb-3">
                    <label for="nama_user" class="form-label">Nama User</label>
                    <input type="text" class="form-control" id="nama_user" name="nama_user" value="<?= htmlspecialchars($user['nama_user']) ?>" required>
                </div>
                <div class="mb-3">
                    <label for="username" class="form-label">Username</label>
                    <input type="text" class="form-control" id="username" name="username" value="<?= htmlspecialchars($user['username']) ?>" required>
                </div>
                <div class="mb-3">
                    <label for="password" class="form-label">Password Baru (kosongkan jika tidak ingin mengubah)</label>
                    <input type="password" class="form-control" id="password" name="password">
                </div>
                <div class="mb-3">
                    <label for="level" class="form-label">Level</label>
                    <select class="form-select" id="level" name="level" required>
                        <option value="">Pilih Level</option>
                        <option value="admin" <?= $user['level'] == 'admin' ? 'selected' : '' ?>>Admin</option>
                        <option value="piket" <?= $user['level'] == 'piket' ? 'selected' : '' ?>>Piket</option>
                        <option value="guru" <?= $user['level'] == 'guru' ? 'selected' : '' ?>>Guru</option>
                        <option value="siswa" <?= $user['level'] == 'siswa' ? 'selected' : '' ?>>Siswa</option>
                        <option value="km" <?= $user['level'] == 'km' ? 'selected' : '' ?>>KM</option>
                        <option value="walas" <?= $user['level'] == 'walas' ? 'selected' : '' ?>>Walas</option>
                        <option value="sarpras" <?= $user['level'] == 'sarpras' ? 'selected' : '' ?>>Sarana &amp; Prasarana</option>
                    </select>
                </div>
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-success">Update</button>
                    <a href="data_user.php" class="btn btn-secondary">Kembali</a>
                </div>
            </form>
        </div>
    </div>
    <?php else: ?>
        <div class="alert alert-danger">User tidak ditemukan.</div>
        <a href="data_user.php" class="btn btn-secondary">Kembali</a>
    <?php endif; ?>
</div>
</body>
</html>
