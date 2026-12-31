<?php
session_start();
include '../../config/koneksi.php';

// Cek apakah user sudah login ke halaman admin OSIS
if (!isset($_SESSION['id_user']) || !isset($_SESSION['user_level'])) {
    $lvl_cek = strtolower(trim((string)($_SESSION['level'] ?? '')));
    $allowed_bridge = ['admin', 'admin_osis', 'kesiswaan', 'wakasek_kesiswaan', 'wakasek kesiswaan', 'waka_kesiswaan'];
    if (isset($_SESSION['login_admin']) || in_array($lvl_cek, $allowed_bridge, true)) {
        $_SESSION['id_user'] = $_SESSION['id_user'] ?? $_SESSION['id_admin'] ?? 1;
        $_SESSION['user_level'] = 'admin';
    } else {
        header("Location: login_osis.php");
        exit;
    }
}

// CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = "";

// Buat folder uploads jika belum ada
$upload_dir = '../../uploads/kandidat/';
if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

// Handle tambah/edit kandidat
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $message = "❌ Token CSRF tidak valid.";
    } else {
        $action = $_POST['action'];
        
        if ($action === 'add') {
            // Tambah kandidat baru
            $nama_kandidat = trim($_POST['nama_kandidat']);
            $kategori = trim($_POST['kategori']);
            $foto = '';
            
            // Handle upload foto
            if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
                $file_tmp = $_FILES['foto']['tmp_name'];
                $file_name = time() . '_' . basename($_FILES['foto']['name']);
                $file_path = $upload_dir . $file_name;
                $file_ext = strtolower(pathinfo($file_path, PATHINFO_EXTENSION));
                
                // Cek ekstensi file yang diizinkan
                $allowed_ext = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                if (in_array($file_ext, $allowed_ext)) {
                    if (move_uploaded_file($file_tmp, $file_path)) {
                        $foto = 'uploads/kandidat/' . $file_name;
                    } else {
                        $message = "❌ Gagal mengupload foto.";
                    }
                } else {
                    $message = "❌ Format file tidak didukung. Hanya JPG, JPEG, PNG, GIF, WEBP yang diizinkan.";
                }
            }
            
            if (empty($nama_kandidat) || empty($kategori)) {
                $message = "❌ Nama kandidat dan kategori harus diisi.";
            } else {
                $allowed_categories = ['OSIS', 'MPK', 'SATGAS'];
                if (!in_array($kategori, $allowed_categories)) {
                    $message = "❌ Kategori tidak valid.";
                } else {
                    $stmt = $conn->prepare("INSERT INTO tb_kandidat (nama_kandidat, kategori, foto) VALUES (?, ?, ?)");
                    $stmt->bind_param("sss", $nama_kandidat, $kategori, $foto);
                    if ($stmt->execute()) {
                        $message = "✅ Kandidat berhasil ditambahkan!";
                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                    } else {
                        $message = "❌ Gagal menambahkan kandidat: " . $stmt->error;
                    }
                    $stmt->close();
                }
            }
        } elseif ($action === 'edit') {
            // Edit kandidat
            $id_kandidat = intval($_POST['id_kandidat']);
            $nama_kandidat = trim($_POST['nama_kandidat']);
            $kategori = trim($_POST['kategori']);
            
            // Ambil data lama
            $stmt = $conn->prepare("SELECT foto FROM tb_kandidat WHERE id_kandidat = ?");
            $stmt->bind_param("i", $id_kandidat);
            $stmt->execute();
            $result = $stmt->get_result();
            $old_data = $result->fetch_assoc();
            $foto = $old_data['foto'];
            $stmt->close();
            
            // Handle upload foto baru jika ada
            if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
                $file_tmp = $_FILES['foto']['tmp_name'];
                $file_name = time() . '_' . basename($_FILES['foto']['name']);
                $file_path = $upload_dir . $file_name;
                $file_ext = strtolower(pathinfo($file_path, PATHINFO_EXTENSION));
                
                // Cek ekstensi file yang diizinkan
                $allowed_ext = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                if (in_array($file_ext, $allowed_ext)) {
                    if (move_uploaded_file($file_tmp, $file_path)) {
                        // Hapus foto lama jika ada
                        if (!empty($old_data['foto']) && file_exists('../../' . $old_data['foto'])) {
                            unlink('../../' . $old_data['foto']);
                        }
                        $foto = 'uploads/kandidat/' . $file_name;
                    } else {
                        $message = "❌ Gagal mengupload foto.";
                    }
                } else {
                    $message = "❌ Format file tidak didukung. Hanya JPG, JPEG, PNG, GIF, WEBP yang diizinkan.";
                }
            }
            
            if (empty($nama_kandidat) || empty($kategori)) {
                $message = "❌ Nama kandidat dan kategori harus diisi.";
            } else {
                $allowed_categories = ['OSIS', 'MPK', 'SATGAS'];
                if (!in_array($kategori, $allowed_categories)) {
                    $message = "❌ Kategori tidak valid.";
                } else {
                    $stmt = $conn->prepare("UPDATE tb_kandidat SET nama_kandidat = ?, kategori = ?, foto = ? WHERE id_kandidat = ?");
                    $stmt->bind_param("sssi", $nama_kandidat, $kategori, $foto, $id_kandidat);
                    if ($stmt->execute()) {
                        $message = "✅ Kandidat berhasil diperbarui!";
                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                    } else {
                        $message = "❌ Gagal memperbarui kandidat: " . $stmt->error;
                    }
                    $stmt->close();
                }
            }
        } elseif ($action === 'delete') {
            // Hapus kandidat
            $id_kandidat = intval($_POST['id_kandidat']);
            
            // Ambil foto sebelum menghapus
            $stmt = $conn->prepare("SELECT foto FROM tb_kandidat WHERE id_kandidat = ?");
            $stmt->bind_param("i", $id_kandidat);
            $stmt->execute();
            $result = $stmt->get_result();
            $data = $result->fetch_assoc();
            $stmt->close();
            
            // Hapus file foto jika ada
            if (!empty($data['foto']) && file_exists('../../' . $data['foto'])) {
                unlink('../../' . $data['foto']);
            }
            
            // Hapus dari database
            $stmt = $conn->prepare("DELETE FROM tb_kandidat WHERE id_kandidat = ?");
            $stmt->bind_param("i", $id_kandidat);
            if ($stmt->execute()) {
                $message = "✅ Kandidat berhasil dihapus!";
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            } else {
                $message = "❌ Gagal menghapus kandidat: " . $stmt->error;
            }
            $stmt->close();
        }
    }
}

// Ambil semua kandidat
$query = "SELECT * FROM tb_kandidat ORDER BY kategori, nama_kandidat ASC";
$result = $conn->query($query);
$kandidat_list = [];
if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $kandidat_list[] = $row;
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Manajemen Kandidat - Admin OSIS</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.min.css">
<style>
* { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
body { background: #eafaf7; min-height: 100vh; display: flex; }
.sidebar {
    width: 260px; background: linear-gradient(180deg, #0b6e63 0%, #0a4d46 100%);
    color: #fff; padding: 24px 18px; display: flex; flex-direction: column; gap: 20px; height: 100vh; overflow-y: auto;
}
.brand { font-size: 1.4rem; font-weight: 700; margin-bottom: 12px; }
.nav-group { display: flex; flex-direction: column; gap: 10px; }
.nav-item {
    display: block; padding: 12px 14px; border-radius: 10px; text-decoration: none; color: #fff;
    background: rgba(255,255,255,0.08); font-weight: 600; transition: 0.2s ease;
}
.nav-item:hover, .nav-item.active { background: rgba(255,255,255,0.18); }
.nav-item.logout { background: #d95b5b; margin-top: auto; }
.main { flex: 1; padding: 30px; overflow-y: auto; }
.topbar {
    background: #fff; border-radius: 16px; padding: 22px 28px; box-shadow: 0 8px 24px rgba(15, 39, 40, 0.08);
    margin-bottom: 24px;
}
.topbar h1 { margin: 0; color: #0d544d; font-size: 2rem; }
.topbar p { margin: 8px 0 0; color: #5b6b6a; }
.card {
    background: #fff; border-radius: 16px; padding: 24px; box-shadow: 0 8px 24px rgba(15, 39, 40, 0.08);
    margin-bottom: 20px;
}
.form-label { font-weight: 600; color: #0d544d; }
.btn-primary { background-color: #0b6e63; border-color: #0b6e63; }
.btn-primary:hover { background-color: #0a4d46; border-color: #0a4d46; }
.btn-danger { background-color: #dc3545; border-color: #dc3545; }
.btn-warning { background-color: #ffc107; border-color: #ffc107; color: #000; }
.btn-warning:hover { background-color: #e0a800; border-color: #d39e00; color: #000; }
.table { width: 100%; border-collapse: collapse; }
th { background: #f5f5f5; color: #0d544d; font-weight: 600; padding: 12px; text-align: left; }
td { padding: 12px; border-bottom: 1px solid #eee; }
tr:hover { background: #f9f9f9; }
.badge { padding: 6px 12px; border-radius: 20px; font-size: 0.85rem; }
.badge-osis { background-color: #0d6efd; color: #fff; }
.badge-mpk { background-color: #198754; color: #fff; }
.badge-satgas { background-color: #fd7e14; color: #fff; }
@media (max-width: 768px) {
    body { flex-direction: column; }
    .sidebar { width: 100%; height: auto; }
    .main { padding: 18px; }
}
</style>
</head>
<body>
    <aside class="sidebar">
        <div class="brand">OSIS Admin</div>
        <nav class="nav-group">
              <a href="admin_dashboard.php" class="nav-item">Dashboard</a>
              <a href="manajemen_kandidat.php" class="nav-item active">Manajemen Kandidat</a>
              <a href="manajemen_user.php" class="nav-item">Manajemen User</a>
              <a href="rekap_pemilihan.php" class="nav-item">Rekap Pemilihan</a>
          </nav>
        <a href="../../logout.php" class="nav-item logout">Logout</a>
    </aside>

    <main class="main">
        <div class="topbar">
            <h1>Manajemen Kandidat</h1>
            <p>Kelola kandidat OSIS, MPK, dan Satgas</p>
        </div>

        <?php if ($message): ?>
            <div class="alert <?= strpos($message, '✅') !== false ? 'alert-success' : 'alert-danger' ?>" role="alert">
                <?= $message ?>
            </div>
        <?php endif; ?>

        <!-- Form Tambah Kandidat -->
        <div class="card">
            <h3 class="mb-4" style="color: #0d544d;"><i class="bi bi-plus-circle"></i> Tambah Kandidat Baru</h3>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <input type="hidden" name="action" value="add">
                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Nama Kandidat</label>
                        <input type="text" name="nama_kandidat" class="form-control" required placeholder="Masukkan nama kandidat">
                    </div>
                    <div class="col-md-3 mb-3">
                        <label class="form-label">Kategori</label>
                        <select name="kategori" class="form-control" required>
                            <option value="">Pilih kategori</option>
                            <option value="OSIS">OSIS</option>
                            <option value="MPK">MPK</option>
                            <option value="SATGAS">SATGAS</option>
                        </select>
                    </div>
                    <div class="col-md-3 mb-3">
                        <label class="form-label">Upload Foto (opsional)</label>
                        <input type="file" name="foto" class="form-control" accept="image/*">
                        <small class="text-muted">JPG, PNG, GIF, WEBP (max 5MB)</small>
                    </div>
                    <div class="col-md-2 mb-3 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary w-100">Tambah</button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Daftar Kandidat -->
        <div class="card">
            <h3 class="mb-4" style="color: #0d544d;"><i class="bi bi-list-ul"></i> Daftar Kandidat</h3>
            <?php if (!empty($kandidat_list)): ?>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Nama Kandidat</th>
                            <th>Kategori</th>
                            <th>Foto</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $no = 1; foreach ($kandidat_list as $kandidat): ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td><strong><?= htmlspecialchars($kandidat['nama_kandidat']) ?></strong></td>
                            <td>
                                <span class="badge <?= $kandidat['kategori'] === 'OSIS' ? 'badge-osis' : ($kandidat['kategori'] === 'MPK' ? 'badge-mpk' : 'badge-satgas') ?>">
                                    <?= htmlspecialchars($kandidat['kategori']) ?>
                                </span>
                            </td>
                            <td>
                                <?php if (!empty($kandidat['foto'])): ?>
                                    <img src="../../<?= htmlspecialchars($kandidat['foto']) ?>" alt="Foto" style="width: 50px; height: 50px; object-fit: cover; border-radius: 50%;">
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <button class="btn btn-warning btn-sm me-2" data-bs-toggle="modal" data-bs-target="#editModal<?= $kandidat['id_kandidat'] ?>">
                                    <i class="bi bi-pencil"></i> Edit
                                </button>
                                <form method="POST" style="display: inline;" onsubmit="return confirm('Yakin hapus kandidat ini?');">
                                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id_kandidat" value="<?= $kandidat['id_kandidat'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">
                                        <i class="bi bi-trash"></i> Hapus
                                    </button>
                                </form>
                            </td>
                        </tr>

                        <!-- Modal Edit -->
                        <div class="modal fade" id="editModal<?= $kandidat['id_kandidat'] ?>" tabindex="-1" aria-labelledby="editModalLabel" aria-hidden="true">
                            <div class="modal-dialog">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title" id="editModalLabel">Edit Kandidat</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                    </div>
                                    <form method="POST" enctype="multipart/form-data">
                                        <div class="modal-body">
                                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                            <input type="hidden" name="action" value="edit">
                                            <input type="hidden" name="id_kandidat" value="<?= $kandidat['id_kandidat'] ?>">
                                            <div class="mb-3">
                                                <label class="form-label">Nama Kandidat</label>
                                                <input type="text" name="nama_kandidat" class="form-control" value="<?= htmlspecialchars($kandidat['nama_kandidat']) ?>" required>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Kategori</label>
                                                <select name="kategori" class="form-control" required>
                                                    <option value="OSIS" <?= $kandidat['kategori'] === 'OSIS' ? 'selected' : '' ?>>OSIS</option>
                                                    <option value="MPK" <?= $kandidat['kategori'] === 'MPK' ? 'selected' : '' ?>>MPK</option>
                                                    <option value="SATGAS" <?= $kandidat['kategori'] === 'SATGAS' ? 'selected' : '' ?>>SATGAS</option>
                                                </select>
                                            </div>
                                            <?php if (!empty($kandidat['foto'])): ?>
                                            <div class="mb-3">
                                                <label class="form-label">Foto Saat Ini</label>
                                                <br>
                                                <img src="../../<?= htmlspecialchars($kandidat['foto']) ?>" alt="Foto" style="width: 100px; height: 100px; object-fit: cover; border-radius: 50%;">
                                            </div>
                                            <?php endif; ?>
                                            <div class="mb-3">
                                                <label class="form-label">Upload Foto Baru (opsional)</label>
                                                <input type="file" name="foto" class="form-control" accept="image/*">
                                                <small class="text-muted">Biarkan kosong jika tidak ingin mengubah foto. JPG, PNG, GIF, WEBP (max 5MB)</small>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                                            <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
                <p class="text-center text-muted">Belum ada kandidat yang terdaftar.</p>
            <?php endif; ?>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>