<?php
session_start();
include '../../config/koneksi.php';

// Cek apakah admin sudah login
if (!isset($_SESSION['id_user'])) {
    header("Location: login_osis.php");
    exit();
}

// CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Periksa kolom yang ada di tb_admin
$check_cols = $conn->query("SHOW COLUMNS FROM tb_admin");
$available_cols = [];
while ($col = $check_cols->fetch_assoc()) {
    $available_cols[] = $col['Field'];
}
$has_nama_admin = in_array('nama_admin', $available_cols);
$has_level = in_array('level', $available_cols);

// Proses Tambah User
if (isset($_POST['tambah_user'])) {
    if ($_POST['csrf_token'] !== $_SESSION['csrf_token']) die("CSRF token tidak valid");
    
    $username = trim($_POST['username']);
    $password = password_hash(trim($_POST['password']), PASSWORD_DEFAULT);

    // Cek apakah kolom nama_admin dan level ada di tabel
    $check_cols = $conn->query("SHOW COLUMNS FROM tb_admin");
    $cols = [];
    while ($col = $check_cols->fetch_assoc()) $cols[] = $col['Field'];
    
    if (in_array('nama_admin', $cols) && in_array('level', $cols)) {
        // Jika kolom lengkap, gunakan query lengkap
        $nama_admin = trim($_POST['nama_admin']);
        $level = $_POST['level'];
        $stmt = $conn->prepare("INSERT INTO tb_admin (username, password, nama_admin, level) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssss", $username, $password, $nama_admin, $level);
    } else {
        // Jika kolom belum ditambahkan, gunakan query minimal
        $stmt = $conn->prepare("INSERT INTO tb_admin (username, password) VALUES (?, ?)");
        $stmt->bind_param("ss", $username, $password);
    }
    
    $stmt->execute();
    $stmt->close();
    
    header("Location: manajemen_user.php?success=add");
    exit();
}

// Proses Edit User
if (isset($_POST['edit_user'])) {
    if ($_POST['csrf_token'] !== $_SESSION['csrf_token']) die("CSRF token tidak valid");
    
    $id_admin = $_POST['id_admin'];
    $username = trim($_POST['username']);
    
    // Cek kolom yang ada
    $check_cols = $conn->query("SHOW COLUMNS FROM tb_admin");
    $cols = [];
    while ($col = $check_cols->fetch_assoc()) $cols[] = $col['Field'];
    
    // Jika password diisi
    if (!empty($_POST['password'])) {
        $password = password_hash(trim($_POST['password']), PASSWORD_DEFAULT);
        if (in_array('nama_admin', $cols) && in_array('level', $cols)) {
            $nama_admin = trim($_POST['nama_admin']);
            $level = $_POST['level'];
            $stmt = $conn->prepare("UPDATE tb_admin SET username=?, nama_admin=?, password=?, level=? WHERE id_admin=?");
            $stmt->bind_param("ssssi", $username, $nama_admin, $password, $level, $id_admin);
        } else {
            $stmt = $conn->prepare("UPDATE tb_admin SET username=?, password=? WHERE id_admin=?");
            $stmt->bind_param("ssi", $username, $password, $id_admin);
        }
    } else {
        if (in_array('nama_admin', $cols) && in_array('level', $cols)) {
            $nama_admin = trim($_POST['nama_admin']);
            $level = $_POST['level'];
            $stmt = $conn->prepare("UPDATE tb_admin SET username=?, nama_admin=?, level=? WHERE id_admin=?");
            $stmt->bind_param("sssi", $username, $nama_admin, $level, $id_admin);
        } else {
            $stmt = $conn->prepare("UPDATE tb_admin SET username=? WHERE id_admin=?");
            $stmt->bind_param("si", $username, $id_admin);
        }
    }
    $stmt->execute();
    $stmt->close();
    
    header("Location: manajemen_user.php?success=edit");
    exit();
}

// Proses Hapus User
if (isset($_POST['hapus_user'])) {
    if ($_POST['csrf_token'] !== $_SESSION['csrf_token']) die("CSRF token tidak valid");
    
    $id_admin = $_POST['id_admin'];
    // Jangan hapus admin_osis sendiri (id_admin=1)
    if ($id_admin != 1) {
        $stmt = $conn->prepare("DELETE FROM tb_admin WHERE id_admin=?");
        $stmt->bind_param("i", $id_admin);
        $stmt->execute();
        $stmt->close();
    }
    
    header("Location: manajemen_user.php?success=delete");
    exit();
}

// Ambil semua data user
$result = $conn->query("SELECT * FROM tb_admin ORDER BY id_admin ASC");
$users = $result->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen User - Admin OSIS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #f8f9fa;
            margin: 0;
            padding: 0;
        }
        .sidebar {
            width: 250px;
            height: 100vh;
            background: #2c3e50;
            position: fixed;
            left: 0;
            top: 0;
            padding: 20px 0;
            color: white;
            z-index: 1000;
        }
        .sidebar .nav-item {
            display: block;
            padding: 12px 25px;
            color: #bdc3c7;
            text-decoration: none;
            transition: all 0.3s;
        }
        .sidebar .nav-item:hover, .sidebar .nav-item.active {
            background: #34495e;
            color: white;
            border-left: 4px solid #3498db;
        }
        .sidebar .logout {
            position: absolute;
            bottom: 20px;
            width: 100%;
            background: #e74c3c;
            color: white;
            text-align: center;
        }
        .main-content {
            margin-left: 250px;
            padding: 30px;
        }
        .page-header {
            margin-bottom: 30px;
        }
        .card {
            border: none;
            border-radius: 10px;
            box-shadow: 0 0 15px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }
        .btn-primary {
            background: #3498db;
            border: none;
        }
        .btn-primary:hover {
            background: #2980b9;
        }
        .alert {
            border-radius: 8px;
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <div style="padding: 0 25px; margin-bottom: 30px;">
            <h3><i class="fas fa-shield-alt"></i> Admin OSIS</h3>
        </div>
        <nav class="nav-group">
            <a href="admin_dashboard.php" class="nav-item">Dashboard</a>
            <a href="manajemen_kandidat.php" class="nav-item">Manajemen Kandidat</a>
            <a href="manajemen_user.php" class="nav-item active">Manajemen User</a>
            <a href="rekap_pemilihan.php" class="nav-item">Rekap Pemilihan</a>
        </nav>
        <a href="../../logout.php" class="nav-item logout"><i class="fas fa-sign-out-alt"></i> Logout</a>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="page-header d-flex justify-content-between align-items-center">
            <div>
                <h1>Manajemen User Admin</h1>
                <p class="text-muted">Kelola akun admin yang bisa mengakses sistem pemilihan</p>
            </div>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#tambahUserModal">
                <i class="fas fa-user-plus"></i> Tambah User Baru
            </button>
        </div>

        <?php if (isset($_GET['success'])): ?>
            <div class="alert alert-success" role="alert">
                <i class="fas fa-check-circle"></i>
                <?php
                    if ($_GET['success'] == 'add') echo "User berhasil ditambahkan!";
                    elseif ($_GET['success'] == 'edit') echo "User berhasil diperbarui!";
                    elseif ($_GET['success'] == 'delete') echo "User berhasil dihapus!";
                ?>
            </div>
        <?php endif; ?>

        <!-- Tabel Daftar User -->
        <div class="card">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-striped table-bordered">
                        <thead class="table-dark">
                            <tr>
                                <th>No</th>
                                <th>Nama Admin</th>
                                <th>Username</th>
                                <th>Level</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $no = 1; foreach ($users as $user): ?>
                            <tr>
                                <td><?= $no++ ?></td>
                                <td><?= $has_nama_admin ? htmlspecialchars($user['nama_admin'] ?? 'Admin') : htmlspecialchars($user['username']) ?></td>
                                <td><?= htmlspecialchars($user['username']) ?></td>
                                <td>
                                    <?php if ($has_level): ?>
                                        <span class="badge <?= $user['level'] == 'admin' ? 'bg-danger' : 'bg-warning' ?>">
                                            <?= ucfirst($user['level'] ?? 'operator') ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Admin</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <button class="btn btn-sm btn-warning edit-btn" 
                                        data-id="<?= $user['id_admin'] ?>"
                                        data-nama="<?= $has_nama_admin ? htmlspecialchars($user['nama_admin'] ?? 'Admin') : htmlspecialchars($user['username']) ?>"
                                        data-username="<?= htmlspecialchars($user['username']) ?>"
                                        data-level="<?= $has_level ? ($user['level'] ?? 'operator') : 'admin' ?>"
                                        data-bs-toggle="modal" data-bs-target="#editUserModal">
                                        <i class="fas fa-edit"></i> Edit
                                    </button>
                                    <?php if ($user['id_admin'] != 1): // Jangan tampilkan hapus untuk admin utama ?>
                                    <button class="btn btn-sm btn-danger hapus-btn"
                                        data-id="<?= $user['id_admin'] ?>"
                                        data-bs-toggle="modal" data-bs-target="#hapusUserModal">
                                        <i class="fas fa-trash"></i> Hapus
                                    </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Tambah User -->
    <div class="modal fade" id="tambahUserModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <div class="modal-header">
                        <h5 class="modal-title">Tambah User Admin Baru</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Nama Lengkap</label>
                            <input type="text" name="nama_admin" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Username</label>
                            <input type="text" name="username" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Password</label>
                            <input type="password" name="password" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Level Akses</label>
                            <select name="level" class="form-select" required>
                                <option value="operator">Operator (Bisa lihat data)</option>
                                <option value="admin">Admin (Akses penuh)</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" name="tambah_user" class="btn btn-primary">Simpan User</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Edit User -->
    <div class="modal fade" id="editUserModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="id_admin" id="edit_id">
                    <div class="modal-header">
                        <h5 class="modal-title">Edit Data User</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Nama Lengkap</label>
                            <input type="text" name="nama_admin" id="edit_nama" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Username</label>
                            <input type="text" name="username" id="edit_username" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Password (Kosongkan jika tidak ingin diubah)</label>
                            <input type="password" name="password" class="form-control">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Level Akses</label>
                            <select name="level" id="edit_level" class="form-select" required>
                                <option value="operator">Operator (Bisa lihat data)</option>
                                <option value="admin">Admin (Akses penuh)</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" name="edit_user" class="btn btn-primary">Update User</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Hapus User -->
    <div class="modal fade" id="hapusUserModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="id_admin" id="hapus_id">
                    <div class="modal-header">
                        <h5 class="modal-title">Konfirmasi Hapus User</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <p class="text-danger">⚠️ Anda yakin ingin menghapus user ini? Tindakan ini tidak bisa dibatalkan!</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" name="hapus_user" class="btn btn-danger">Hapus User</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Script untuk mengisi data di modal edit
        document.querySelectorAll('.edit-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                document.getElementById('edit_id').value = this.dataset.id;
                document.getElementById('edit_nama').value = this.dataset.nama;
                document.getElementById('edit_username').value = this.dataset.username;
                document.getElementById('edit_level').value = this.dataset.level;
            });
        });

        // Script untuk mengisi data di modal hapus
        document.querySelectorAll('.hapus-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                document.getElementById('hapus_id').value = this.dataset.id;
            });
        });

        // Auto close alert setelah 3 detik
        setTimeout(() => {
            document.querySelector('.alert')?.remove();
        }, 3000);
    </script>
</body>
</html>