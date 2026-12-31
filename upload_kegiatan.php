<?php
session_start();
include 'config/koneksi.php'; // pastikan ada koneksi DB

if (!isset($_SESSION['login_admin']) && (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin')) {
    header("Location: login.php");
    exit;
}

// Generate CSRF token if not exists
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$success = $error = "";

// Helper validasi & simpan upload gambar kegiatan
function uploadFotoKegiatan(array $file, string $targetDir, string &$err): ?string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $err = "Upload file gagal.";
        return null;
    }
    if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
        $err = "Ukuran file maksimal 5MB.";
        return null;
    }
    $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
    $allowedExt = ['jpg', 'jpeg', 'png', 'webp'];
    $allowedTypes = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];
    $imgType = @exif_imagetype($file['tmp_name']);
    if (!in_array($ext, $allowedExt, true) || !$imgType || !in_array($imgType, $allowedTypes, true)) {
        $err = "Format file harus berupa gambar valid (JPG, JPEG, PNG, atau WEBP).";
        return null;
    }
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0755, true);
    }
    $filename = "kegiatan_" . time() . "_" . bin2hex(random_bytes(4)) . "." . $ext;
    if (!move_uploaded_file($file['tmp_name'], $targetDir . $filename)) {
        $err = "Gagal menyimpan file upload.";
        return null;
    }
    return $filename;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Validate CSRF token
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string)$_POST['csrf_token'])) {
        $error = "Invalid CSRF token.";
    } else {
        $action = $_POST['action'] ?? '';
        $target_dir = "osis/";

        if ($action == 'tambah') {
            $judul = trim($_POST['judul'] ?? '');
            $deskripsi = trim($_POST['deskripsi'] ?? '');

            if (!empty($_FILES['foto']['name'])) {
                $filename = uploadFotoKegiatan($_FILES['foto'], $target_dir, $error);
                if ($filename !== null) {
                    $stmt = $conn->prepare("INSERT INTO kegiatan (judul, deskripsi, foto, created_at) VALUES (?, ?, ?, NOW())");
                    $stmt->bind_param("sss", $judul, $deskripsi, $filename);
                    if ($stmt->execute()) {
                        $success = "Kegiatan berhasil ditambahkan!";
                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                    } else {
                        $error = "Gagal menyimpan ke database.";
                    }
                    $stmt->close();
                }
            } else {
                $error = "Silakan pilih foto terlebih dahulu.";
            }
        } elseif ($action == 'edit') {
            $id = intval($_POST['id'] ?? 0);
            $judul = trim($_POST['judul'] ?? '');
            $deskripsi = trim($_POST['deskripsi'] ?? '');

            $stmtGet = $conn->prepare("SELECT foto FROM kegiatan WHERE id = ?");
            $stmtGet->bind_param("i", $id);
            $stmtGet->execute();
            $row = $stmtGet->get_result()->fetch_assoc();
            $stmtGet->close();
            $current_foto = $row['foto'] ?? '';
            $filename = $current_foto;

            if (!empty($_FILES['foto']['name'])) {
                $newFile = uploadFotoKegiatan($_FILES['foto'], $target_dir, $error);
                if ($newFile !== null) {
                    $filename = $newFile;
                    $safeOld = basename($current_foto);
                    if ($safeOld !== '' && file_exists($target_dir . $safeOld)) {
                        @unlink($target_dir . $safeOld);
                    }
                }
            }

            if (!$error) {
                $stmtUpd = $conn->prepare("UPDATE kegiatan SET judul = ?, deskripsi = ?, foto = ? WHERE id = ?");
                $stmtUpd->bind_param("sssi", $judul, $deskripsi, $filename, $id);
                if ($stmtUpd->execute()) {
                    $success = "Kegiatan berhasil diperbarui!";
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                } else {
                    $error = "Gagal memperbarui database.";
                }
                $stmtUpd->close();
            }
        } elseif ($action == 'hapus') {
            $id = intval($_POST['id'] ?? 0);
            $stmtGet = $conn->prepare("SELECT foto FROM kegiatan WHERE id = ?");
            $stmtGet->bind_param("i", $id);
            $stmtGet->execute();
            $row = $stmtGet->get_result()->fetch_assoc();
            $stmtGet->close();
            $foto = basename($row['foto'] ?? '');

            if ($foto !== '' && file_exists($target_dir . $foto)) {
                @unlink($target_dir . $foto);
            }

            $stmtDel = $conn->prepare("DELETE FROM kegiatan WHERE id = ?");
            $stmtDel->bind_param("i", $id);
            if ($stmtDel->execute()) {
                $success = "Kegiatan berhasil dihapus!";
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            } else {
                $error = "Gagal menghapus dari database.";
            }
            $stmtDel->close();
        } else {
            $error = "Aksi tidak valid.";
        }
    }
}

// Fetch all kegiatan for listing
$result = mysqli_query($conn, "SELECT * FROM kegiatan ORDER BY created_at DESC");
$kegiatan = [];
while ($row = mysqli_fetch_assoc($result)) {
    $kegiatan[] = $row;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Upload Kegiatan</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-5">
    <h2 class="mb-4">Upload Foto Kegiatan</h2>

    <?php if ($success): ?>
        <div class="alert alert-success"><?= $success ?></div>
    <?php elseif ($error): ?>
        <div class="alert alert-danger"><?= $error ?></div>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
        <input type="hidden" name="action" value="tambah">
        <div class="mb-3">
            <label class="form-label">Judul Kegiatan</label>
            <input type="text" name="judul" class="form-control" required>
        </div>
        <div class="mb-3">
            <label class="form-label">Deskripsi</label>
            <textarea name="deskripsi" class="form-control"></textarea>
        </div>
        <div class="mb-3">
            <label class="form-label">Upload Foto</label>
            <input type="file" name="foto" class="form-control" accept="image/*" required>
        </div>
        <button type="submit" class="btn btn-primary">Simpan</button>
        <a href="kesiswaan.php" class="btn btn-secondary">Kembali</a>
    </form>

    <h3 class="mt-5">Daftar Kegiatan</h3>
    <table class="table table-striped">
        <thead>
            <tr>
                <th>Foto</th>
                <th>Judul</th>
                <th>Deskripsi</th>
                <th>Tanggal</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($kegiatan as $row): ?>
            <tr>
                <td><img src="osis/<?php echo $row['foto']; ?>" alt="Foto" width="100"></td>
                <td><?php echo htmlspecialchars($row['judul']); ?></td>
                <td><?php echo htmlspecialchars($row['deskripsi']); ?></td>
                <td><?php echo $row['created_at']; ?></td>
                <td>
                    <button class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#editModal<?php echo $row['id']; ?>">Edit</button>
                    <button class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#deleteModal<?php echo $row['id']; ?>">Hapus</button>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <?php foreach ($kegiatan as $row): ?>
    <!-- Edit Modal -->
    <div class="modal fade" id="editModal<?php echo $row['id']; ?>" tabindex="-1" aria-labelledby="editModalLabel<?php echo $row['id']; ?>" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="post" enctype="multipart/form-data">
                    <div class="modal-header">
                        <h5 class="modal-title" id="editModalLabel<?php echo $row['id']; ?>">Edit Kegiatan</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        <input type="hidden" name="action" value="edit">
                        <input type="hidden" name="id" value="<?php echo $row['id']; ?>">
                        <div class="mb-3">
                            <label class="form-label">Judul Kegiatan</label>
                            <input type="text" name="judul" class="form-control" value="<?php echo htmlspecialchars($row['judul']); ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Deskripsi</label>
                            <textarea name="deskripsi" class="form-control"><?php echo htmlspecialchars($row['deskripsi']); ?></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Foto Saat Ini</label><br>
                            <img src="osis/<?php echo $row['foto']; ?>" alt="Foto" width="100"><br>
                            <label class="form-label">Upload Foto Baru (Opsional)</label>
                            <input type="file" name="foto" class="form-control" accept="image/*">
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

    <!-- Delete Modal -->
    <div class="modal fade" id="deleteModal<?php echo $row['id']; ?>" tabindex="-1" aria-labelledby="deleteModalLabel<?php echo $row['id']; ?>" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="post">
                    <div class="modal-header">
                        <h5 class="modal-title" id="deleteModalLabel<?php echo $row['id']; ?>">Hapus Kegiatan</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p>Apakah Anda yakin ingin menghapus kegiatan "<?php echo htmlspecialchars($row['judul']); ?>"?</p>
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        <input type="hidden" name="action" value="hapus">
                        <input type="hidden" name="id" value="<?php echo $row['id']; ?>">
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-danger">Hapus</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
