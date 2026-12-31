<?php
session_start();
include '../../config/koneksi.php';
// Hanya admin yang bisa akses
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header("Location: ../../login.php");
    exit;
}

$message = '';
$message_type = '';

// Handle Tambah Role Baru
if (isset($_POST['tambah_role'])) {
    $nama_role = trim(strtolower(str_replace(' ', '_', $_POST['nama_role'])));
    $label_role = trim($_POST['label_role']);
    
    if (empty($nama_role) || empty($label_role)) {
        $message = "Semua field harus diisi!";
        $message_type = "danger";
    } else {
        // Cek apakah nama_role sudah ada
        $cek = $conn->query("SELECT id_role FROM tb_role WHERE nama_role = '$nama_role'");
        if ($cek->num_rows > 0) {
            $message = "Role '$nama_role' sudah ada!";
            $message_type = "danger";
        } else {
            $stmt = $conn->prepare("INSERT INTO tb_role (nama_role, label_role) VALUES (?, ?)");
            $stmt->bind_param("ss", $nama_role, $label_role);
            if ($stmt->execute()) {
                $message = "Role berhasil ditambahkan!";
                $message_type = "success";
            } else {
                $message = "Gagal tambah role: " . $conn->error;
                $message_type = "danger";
            }
            $stmt->close();
        }
    }
}

// Handle Edit Role
if (isset($_POST['edit_role'])) {
    $id_role = intval($_POST['id_role']);
    $nama_role = trim(strtolower(str_replace(' ', '_', $_POST['nama_role'])));
    $label_role = trim($_POST['label_role']);
    
    $stmt = $conn->prepare("UPDATE tb_role SET nama_role = ?, label_role = ? WHERE id_role = ?");
    $stmt->bind_param("ssi", $nama_role, $label_role, $id_role);
    if ($stmt->execute()) {
        $message = "Role berhasil diupdate!";
        $message_type = "success";
    } else {
        $message = "Gagal update role: " . $conn->error;
        $message_type = "danger";
    }
    $stmt->close();
}

// Handle Hapus Role
if (isset($_POST['hapus_role'])) {
    $id_role = intval($_POST['id_role']);
    $stmt = $conn->prepare("DELETE FROM tb_role WHERE id_role = ?");
    $stmt->bind_param("i", $id_role);
    if ($stmt->execute()) {
        $message = "Role berhasil dihapus!";
        $message_type = "success";
    } else {
        $message = "Gagal hapus role: " . $conn->error;
        $message_type = "danger";
    }
    $stmt->close();
}

// Ambil semua role dari tabel tb_role
$roles = $conn->query("SELECT * FROM tb_role ORDER BY id_role ASC");
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Manajemen Role - Dashboard Admin</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
<style>
    body { background-color: #f0f2f5; }
</style>
</head>
<body>
<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Manajemen Role (Level User)</h2>
        <a href="../admin.php" class="btn btn-secondary">Kembali ke Dashboard</a>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-<?= $message_type ?> mb-4"><?= $message ?></div>
    <?php endif; ?>

    <div class="row">
        <!-- Form Tambah Role Baru -->
        <div class="col-md-4 mb-4">
            <div class="card">
                <div class="card-header">
                    <h5>Tambah Role Baru</h5>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <div class="mb-3">
                            <label class="form-label">Nama Role (format: nama_role)</label>
                            <input type="text" class="form-control" name="nama_role" placeholder="contoh: kepsek" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Label Role (untuk tampilan)</label>
                            <input type="text" class="form-control" name="label_role" placeholder="contoh: Kepala Sekolah" required>
                        </div>
                        <button type="submit" name="tambah_role" class="btn btn-primary w-100">Tambah Role</button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Tabel Daftar Role -->
        <div class="col-md-8">
            <div class="card">
                <div class="card-header">
                    <h5>Daftar Semua Role</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped table-bordered">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Nama Role</th>
                                    <th>Label Role</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($role = $roles->fetch_assoc()): ?>
                                <tr>
                                    <td><?= $role['id_role'] ?></td>
                                    <td><code><?= htmlspecialchars($role['nama_role']) ?></code></td>
                                    <td><?= htmlspecialchars($role['label_role']) ?></td>
                                    <td>
                                        <!-- Button Edit -->
                                        <button class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#editModal<?= $role['id_role'] ?>">
                                            <i class="bi bi-pencil"></i> Edit
                                        </button>
                                        <!-- Button Hapus -->
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Yakin hapus role ini?')">
                                            <input type="hidden" name="id_role" value="<?= $role['id_role'] ?>">
                                            <button type="submit" name="hapus_role" class="btn btn-danger btn-sm">
                                                <i class="bi bi-trash"></i> Hapus
                                            </button>
                                        </form>

                                        <!-- Modal Edit -->
                                        <div class="modal fade" id="editModal<?= $role['id_role'] ?>" tabindex="-1">
                                            <div class="modal-dialog">
                                                <div class="modal-content">
                                                    <div class="modal-header">
                                                        <h5 class="modal-title">Edit Role</h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                    </div>
                                                    <form method="POST">
                                                        <div class="modal-body">
                                                            <input type="hidden" name="id_role" value="<?= $role['id_role'] ?>">
                                                            <div class="mb-3">
                                                                <label class="form-label">Nama Role</label>
                                                                <input type="text" class="form-control" name="nama_role" value="<?= htmlspecialchars($role['nama_role']) ?>" required>
                                                            </div>
                                                            <div class="mb-3">
                                                                <label class="form-label">Label Role</label>
                                                                <input type="text" class="form-control" name="label_role" value="<?= htmlspecialchars($role['label_role']) ?>" required>
                                                            </div>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                                                            <button type="submit" name="edit_role" class="btn btn-primary">Simpan Perubahan</button>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>