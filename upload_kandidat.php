<?php
session_start();
include 'config/koneksi.php';

// Hanya admin yang diizinkan mengelola kandidat
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header('Location: login.php');
    exit;
}

// CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = "";
$allowedKategoriMap = [
    'osis' => 'kandidat_osis/',
    'mpk'  => 'kandidat_mpk/',
];

function safeUnlinkKandidat(string $relPath): bool {
    if ($relPath === '') return true;
    $real = realpath(__DIR__ . '/' . ltrim($relPath, '/\\'));
    if (!$real) return true;
    foreach (['kandidat_osis', 'kandidat_mpk'] as $dir) {
        $base = realpath(__DIR__ . '/' . $dir);
        if ($base && strpos($real, $base . DIRECTORY_SEPARATOR) === 0 && is_file($real)) {
            return @unlink($real);
        }
    }
    return false;
}

// Tambah Kandidat
if (isset($_POST['action']) && $_POST['action'] == 'tambah') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string)$_POST['csrf_token'])) {
        $message = "❌ Token CSRF tidak valid.";
    } else {
        $nama = trim($_POST['nama_kandidat'] ?? '');
        $kategoriRaw = strtolower(trim($_POST['kategori'] ?? ''));
        if (!isset($allowedKategoriMap[$kategoriRaw])) {
            $message = "❌ Kategori tidak valid.";
        } else {
            $kategori = strtoupper($kategoriRaw);
            $targetDir = $allowedKategoriMap[$kategoriRaw];
            $foto = "";

            $uploadSuccess = true;
            if (!empty($_FILES['foto']['name'])) {
                if (!is_dir($targetDir)) {
                    if (!mkdir($targetDir, 0755, true)) {
                        $message = "❌ Gagal membuat direktori upload.";
                        $uploadSuccess = false;
                    }
                }

                $imageFileType = strtolower(pathinfo($_FILES["foto"]["name"], PATHINFO_EXTENSION));
                $allowedTypes = ['jpg', 'jpeg', 'png', 'webp'];
                $imgType = @exif_imagetype($_FILES["foto"]["tmp_name"]);
                $allowedMime = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];
                $fileName = time() . "_" . bin2hex(random_bytes(4)) . "." . $imageFileType;
                $targetFile = $targetDir . $fileName;

                if ($uploadSuccess && in_array($imageFileType, $allowedTypes, true) && $imgType && in_array($imgType, $allowedMime, true) && $_FILES["foto"]["size"] <= 5*1024*1024) {
                    if (move_uploaded_file($_FILES["foto"]["tmp_name"], $targetFile)) {
                        $foto = $targetFile;
                    } else {
                        $message = "❌ Gagal memindahkan file foto ke direktori tujuan.";
                        $uploadSuccess = false;
                    }
                } else {
                    $message = "❌ Format file tidak didukung atau ukuran file terlalu besar.";
                    $uploadSuccess = false;
                }
            }

            $stmt = $conn->prepare("INSERT INTO tb_kandidat (nama_kandidat, foto, kategori) VALUES (?, ?, ?)");
            $stmt->bind_param("sss", $nama, $foto, $kategori);
            $stmt->execute();
            if ($stmt->affected_rows > 0) {
                $message = "✅ Kandidat berhasil ditambahkan!";
                if (!$uploadSuccess && !empty($_FILES['foto']['name'])) {
                    $message .= " (Peringatan: Upload foto gagal.)";
                }
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            } else {
                $message = "❌ Gagal menambahkan kandidat.";
            }
            $stmt->close();
        }
    }
}

// Edit Kandidat
if (isset($_POST['action']) && $_POST['action'] == 'edit') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string)$_POST['csrf_token'])) {
        $message = "❌ Token CSRF tidak valid.";
    } else {
        $id = (int)($_POST['id_kandidat'] ?? 0);
        $nama = trim($_POST['nama_kandidat'] ?? '');
        $kategoriRaw = strtolower(trim($_POST['kategori'] ?? ''));

        if (!isset($allowedKategoriMap[$kategoriRaw])) {
            $message = "❌ Kategori tidak valid.";
        } else {
            $kategori = strtoupper($kategoriRaw);
            $targetDir = $allowedKategoriMap[$kategoriRaw];

            // Ambil path foto lama dari database (bukan dari $_POST)
            $stmtOld = $conn->prepare("SELECT foto FROM tb_kandidat WHERE id_kandidat = ?");
            $stmtOld->bind_param("i", $id);
            $stmtOld->execute();
            $oldRow = $stmtOld->get_result()->fetch_assoc();
            $stmtOld->close();
            $foto = $oldRow['foto'] ?? '';

            $uploadSuccess = true;
            $unlinkSuccess = true;

            if (!empty($_FILES['foto']['name'])) {
                if (!is_dir($targetDir)) {
                    if (!mkdir($targetDir, 0755, true)) {
                        $message = "❌ Gagal membuat direktori upload.";
                        $uploadSuccess = false;
                    }
                }

                $imageFileType = strtolower(pathinfo($_FILES["foto"]["name"], PATHINFO_EXTENSION));
                $allowedTypes = ['jpg', 'jpeg', 'png', 'webp'];
                $imgType = @exif_imagetype($_FILES["foto"]["tmp_name"]);
                $allowedMime = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];
                $fileName = time() . "_" . bin2hex(random_bytes(4)) . "." . $imageFileType;
                $targetFile = $targetDir . $fileName;

                if ($uploadSuccess && in_array($imageFileType, $allowedTypes, true) && $imgType && in_array($imgType, $allowedMime, true) && $_FILES["foto"]["size"] <= 5*1024*1024) {
                    if (move_uploaded_file($_FILES["foto"]["tmp_name"], $targetFile)) {
                        if (!empty($foto)) {
                            $unlinkSuccess = safeUnlinkKandidat($foto);
                        }
                        $foto = $targetFile;
                    } else {
                        $message = "❌ Gagal memindahkan file foto ke direktori tujuan.";
                        $uploadSuccess = false;
                    }
                } else {
                    $message = "❌ Format file tidak didukung atau ukuran file terlalu besar.";
                    $uploadSuccess = false;
                }
            }

            $stmt = $conn->prepare("UPDATE tb_kandidat SET nama_kandidat=?, foto=?, kategori=? WHERE id_kandidat=?");
            $stmt->bind_param("sssi", $nama, $foto, $kategori, $id);
            $stmt->execute();
            if ($stmt->affected_rows > 0) {
                $message = "✅ Kandidat berhasil diedit!";
                if (!$uploadSuccess && !empty($_FILES['foto']['name'])) {
                    $message .= " (Peringatan: Upload foto baru gagal, foto lama tetap digunakan.)";
                }
                if (!$unlinkSuccess && !empty($_FILES['foto']['name'])) {
                    $message .= " (Peringatan: Foto lama gagal dihapus dari server.)";
                }
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            } else {
                $message = "❌ Gagal mengedit kandidat.";
            }
            $stmt->close();
        }
    }
}

// Hapus Kandidat
if (isset($_POST['action']) && $_POST['action'] == 'hapus') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string)$_POST['csrf_token'])) {
        $message = "❌ Token CSRF tidak valid.";
    } else {
        $id = (int)($_POST['id_kandidat'] ?? 0);

        $getFoto = $conn->prepare("SELECT foto FROM tb_kandidat WHERE id_kandidat=?");
        $getFoto->bind_param("i", $id);
        $getFoto->execute();
        $res = $getFoto->get_result()->fetch_assoc();
        $getFoto->close();
        $unlinkSuccess = true;
        if ($res && !empty($res['foto'])) {
            $unlinkSuccess = safeUnlinkKandidat($res['foto']);
        }

        $stmt = $conn->prepare("DELETE FROM tb_kandidat WHERE id_kandidat=?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        if ($stmt->affected_rows > 0) {
            $message = "✅ Kandidat berhasil dihapus!";
            if (!$unlinkSuccess) {
                $message .= " (Peringatan: File foto gagal dihapus dari server.)";
            }
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        } else {
            $message = "❌ Gagal menghapus kandidat.";
        }
        $stmt->close();
    }
}

// Ambil semua kandidat
$result = mysqli_query($conn, "SELECT * FROM tb_kandidat ORDER BY created_at DESC");
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Manajemen Kandidat</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<div class="container mt-5">
    <h2 class="text-center text-success mb-4">Manajemen Kandidat</h2>
    <a href="kesiswaan.php" style="display: inline-block; margin-bottom: 20px; padding: 8px 16px; background: #6c757d; color: #fff; text-decoration: none; border-radius: 5px;">Kembali ke Admin Panel</a>

    <?php if ($message): ?>
        <div class="alert alert-info text-center"><?= $message ?></div>
    <?php endif; ?>

    <!-- Form Tambah -->
    <div class="card mb-4">
        <div class="card-header bg-success text-white">Tambah Kandidat</div>
        <div class="card-body">
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token']; ?>">
                <input type="hidden" name="action" value="tambah">
                <div class="mb-3">
                    <input type="text" name="nama_kandidat" class="form-control" placeholder="Nama Kandidat" required>
                </div>
                <div class="mb-3">
                    <select name="kategori" class="form-control" required>
                        <option value="">-- Pilih Kategori --</option>
                        <option value="OSIS">OSIS</option>
                        <option value="MPK">MPK</option>
                        <option value="SATGAS">SATGAS</option>
                    </select>
                </div>
                <div class="mb-3">
                    <input type="file" name="foto" class="form-control" accept="image/*" required>
                </div>
                <button type="submit" class="btn btn-success w-100">Tambah</button>
            </form>
        </div>
    </div>

    <!-- Tabel Kandidat -->
    <div class="card">
        <div class="card-header bg-primary text-white">Daftar Kandidat</div>
        <div class="card-body">
            <table class="table table-bordered text-center align-middle">
                <thead>
                    <tr>
                        <th>Foto</th>
                        <th>Nama</th>
                        <th>Kategori</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php while($row = mysqli_fetch_assoc($result)): ?>
                    <tr>
                        <td><img src="<?= $row['foto'] ?>" width="80" class="rounded"></td>
                        <td><?= htmlspecialchars($row['nama_kandidat']) ?></td>
                        <td><?= $row['kategori'] ?></td>
                        <td>
                            <button class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#editModal<?= $row['id_kandidat'] ?>">Edit</button>
                            <button class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#hapusModal<?= $row['id_kandidat'] ?>">Hapus</button>
                        </td>
                    </tr>

                    <!-- Modal Edit -->
                    <div class="modal fade" id="editModal<?= $row['id_kandidat'] ?>" tabindex="-1">
                      <div class="modal-dialog">
                        <div class="modal-content">
                          <form method="POST" enctype="multipart/form-data" action="upload_kandidat.php">
                            <div class="modal-header bg-warning">
                              <h5 class="modal-title">Edit Kandidat</h5>
                              <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                              <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token']; ?>">
                              <input type="hidden" name="action" value="edit">
                              <input type="hidden" name="id_kandidat" value="<?= $row['id_kandidat'] ?>">
                              <input type="hidden" name="foto_lama" value="<?= $row['foto'] ?>">
                              <div class="mb-3">
                                  <label>Nama</label>
                                  <input type="text" name="nama_kandidat" value="<?= htmlspecialchars($row['nama_kandidat']) ?>" class="form-control" required>
                              </div>
                              <div class="mb-3">
                                  <label>Kategori</label>
                                  <select name="kategori" class="form-control">
                                      <option value="OSIS" <?= $row['kategori']=='OSIS'?'selected':'' ?>>OSIS</option>
                                      <option value="MPK" <?= $row['kategori']=='MPK'?'selected':'' ?>>MPK</option>
                                      <option value="SATGAS" <?= $row['kategori']=='SATGAS'?'selected':'' ?>>SATGAS</option>
                                  </select>
                              </div>
                              <div class="mb-3">
                                  <label>Foto Baru (Opsional)</label>
                                  <input type="file" name="foto" class="form-control">
                                  <img src="<?= $row['foto'] ?>" width="100" class="mt-2 rounded">
                              </div>
                            </div>
                            <div class="modal-footer">
                              <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                              <button type="submit" class="btn btn-warning">Simpan Perubahan</button>
                            </div>
                          </form>
                        </div>
                      </div>
                    </div>

                    <!-- Modal Hapus -->
                    <div class="modal fade" id="hapusModal<?= $row['id_kandidat'] ?>" tabindex="-1">
                      <div class="modal-dialog">
                        <div class="modal-content">
                          <form method="POST" action="upload_kandidat.php">
                            <div class="modal-header bg-danger text-white">
                              <h5 class="modal-title">Hapus Kandidat</h5>
                              <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                              <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token']; ?>">
                              <input type="hidden" name="action" value="hapus">
                              <input type="hidden" name="id_kandidat" value="<?= $row['id_kandidat'] ?>">
                              Apakah Anda yakin ingin menghapus <b><?= htmlspecialchars($row['nama_kandidat']) ?></b>?
                            </div>
                            <div class="modal-footer">
                              <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                              <button type="submit" class="btn btn-danger">Ya, Hapus</button>
                            </div>
                          </form>
                        </div>
                      </div>
                    </div>

                <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
