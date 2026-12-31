<?php
session_start();
include __DIR__ . '/../../config/koneksi.php';

if (!isset($_SESSION['perpus_login'])) {
    header('Location: ../login.php');
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $kode_buku = trim($_POST['kode_buku'] ?? '');
    $judul = trim($_POST['judul'] ?? '');
    $pengarang = trim($_POST['pengarang'] ?? '');
    $penerbit = trim($_POST['penerbit'] ?? '');
    $tahun_terbit = trim($_POST['tahun_terbit'] ?? '');
    $stok = (int)($_POST['stok'] ?? 0);
    $lokasi_rak = trim($_POST['lokasi_rak'] ?? '');
    $status = trim($_POST['status'] ?? 'tersedia');

    // cover upload
    $cover = null;
    if (!empty($_FILES['cover']['name']) && ($_FILES['cover']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['cover']['name'], PATHINFO_EXTENSION));
        $allowed = ['png', 'jpg', 'jpeg', 'webp'];
        $allowedTypes = [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP];
        $imgType = @exif_imagetype($_FILES['cover']['tmp_name']);
        if (($_FILES['cover']['size'] ?? 0) <= 5 * 1024 * 1024 && in_array($ext, $allowed, true) && $imgType && in_array($imgType, $allowedTypes, true)) {
            $dir = __DIR__ . '/../uploads/buku/';
            if (!is_dir($dir)) mkdir($dir, 0755, true);
            $filename = 'cover_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            $target = $dir . $filename;
            if (move_uploaded_file($_FILES['cover']['tmp_name'], $target)) {
                $cover = $filename;
            }
        }
    }

    if ($judul === '' || $pengarang === '' || $tahun_terbit === '') {
        $error = 'Judul, Pengarang, dan Tahun Terbit wajib diisi.';
    } elseif ($status === '') {
        $error = 'Status buku wajib diisi.';
    } else {
        // tersedia otomatis dari stok jika status tersedia
        $tersedia = $stok;

        $stmt = $conn->prepare('INSERT INTO buku (kode_buku, judul, pengarang, penerbit, tahun_terbit, stok, tersedia, lokasi_rak, cover, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        if ($stmt) {
            $stmt->bind_param(
                'sssssiisss',
                $kode_buku,
                $judul,
                $pengarang,
                $penerbit,
                $tahun_terbit,
                $stok,
                $tersedia,
                $lokasi_rak,
                $cover,
                $status
            );

            if ($stmt->execute()) {
                $success = 'Buku berhasil ditambahkan.';
            } else {
                $error = 'Gagal menambahkan buku: ' . $stmt->error;
            }

            $stmt->close();
        } else {
            $error = 'Prepare statement gagal. Cek struktur tabel `buku`.';
        }
    }
}

function h($v)
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Buku</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body style="background:#f5f5f5;">
<nav class="navbar navbar-dark bg-dark">
    <div class="container-fluid">
        <span class="navbar-brand">Tambah Buku</span>
        <div>
            <a href="index.php" class="btn btn-secondary btn-sm">Kembali</a>
        </div>
    </div>
</nav>

<div class="container mt-4">
    <div class="card shadow">
        <div class="card-body">
            <?php if ($error): ?>
                <div class="alert alert-danger"><?= h($error) ?></div>
            <?php endif; ?>
            <?php if ($success): ?>
                <div class="alert alert-success"><?= h($success) ?></div>
            <?php endif; ?>

            <form method="POST" enctype="multipart/form-data">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Kode Buku</label>
                        <input class="form-control" name="kode_buku" value="<?= h($_POST['kode_buku'] ?? '') ?>">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label">Judul</label>
                        <input class="form-control" name="judul" required value="<?= h($_POST['judul'] ?? '') ?>">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Pengarang</label>
                        <input class="form-control" name="pengarang" required value="<?= h($_POST['pengarang'] ?? '') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Penerbit</label>
                        <input class="form-control" name="penerbit" value="<?= h($_POST['penerbit'] ?? '') ?>">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Tahun Terbit</label>
                        <input class="form-control" name="tahun_terbit" required value="<?= h($_POST['tahun_terbit'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Stok</label>
                        <input class="form-control" type="number" min="0" name="stok" value="<?= h($_POST['stok'] ?? 0) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Lokasi Rak</label>
                        <input class="form-control" name="lokasi_rak" value="<?= h($_POST['lokasi_rak'] ?? '') ?>">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Status</label>
                        <select class="form-select" name="status" required>
                            <?php
                            $st = $_POST['status'] ?? 'tersedia';
                            foreach (['tersedia','dipinjam','rusak','hilang'] as $opt):
                                $sel = ($st === $opt) ? 'selected' : '';
                                echo "<option value=\"{$opt}\" {$sel}>{$opt}</option>";
                            endforeach;
                            ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Cover (opsional)</label>
                        <input class="form-control" type="file" name="cover" accept="image/*">
                    </div>
                </div>

                <div class="mt-4 d-flex gap-2">
                    <button type="submit" class="btn btn-primary">Simpan</button>
                    <a href="index.php" class="btn btn-secondary">Batal</a>
                </div>
            </form>
        </div>
    </div>
</div>
</body>
</html>

