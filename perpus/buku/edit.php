<?php
session_start();
include __DIR__ . '/../../config/koneksi.php';

if (!isset($_SESSION['perpus_login'])) {
    header('Location: ../login.php');
    exit;
}

$id_buku = (int)($_GET['id'] ?? 0);
if ($id_buku <= 0) {
    die('ID buku tidak valid');
}

$error = '';
$success = '';

$stmt = $conn->prepare('SELECT * FROM buku WHERE id_buku = ? LIMIT 1');
$stmt->bind_param('i', $id_buku);
$stmt->execute();
$res = $stmt->get_result();
$book = $res ? $res->fetch_assoc() : null;
$stmt->close();

if (!$book) {
    die('Data buku tidak ditemukan');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $kode_buku = trim($_POST['kode_buku'] ?? '');
    $judul = trim($_POST['judul'] ?? '');
    $pengarang = trim($_POST['pengarang'] ?? '');
    $penerbit = trim($_POST['penerbit'] ?? '');
    $tahun_terbit = trim($_POST['tahun_terbit'] ?? '');
    $stok = (int)($_POST['stok'] ?? 0);
    $lokasi_rak = trim($_POST['lokasi_rak'] ?? '');
    $status = trim($_POST['status'] ?? 'tersedia');

    $cover = $book['cover'] ?? null;
    if (!empty($_FILES['cover']['name'])) {
        $ext = strtolower(pathinfo($_FILES['cover']['name'], PATHINFO_EXTENSION));
        $allowed = ['png', 'jpg', 'jpeg', 'webp'];
        if (in_array($ext, $allowed, true)) {
            $dir = __DIR__ . '/../uploads/buku/';
            if (!is_dir($dir)) mkdir($dir, 0777, true);
            $filename = 'cover_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            $target = $dir . $filename;
            if (move_uploaded_file($_FILES['cover']['tmp_name'], $target)) {
                $cover = $filename;
            }
        }
    }

    if ($judul === '' || $pengarang === '' || $tahun_terbit === '') {
        $error = 'Judul, Pengarang, dan Tahun Terbit wajib diisi.';
    } else {
        $tersedia = $stok;

        $stmt2 = $conn->prepare('UPDATE buku SET kode_buku=?, judul=?, pengarang=?, penerbit=?, tahun_terbit=?, stok=?, tersedia=?, lokasi_rak=?, cover=?, status=? WHERE id_buku=?');
        if ($stmt2) {
            $stmt2->bind_param(
                'sssssiisssi',
                $kode_buku,
                $judul,
                $pengarang,
                $penerbit,
                $tahun_terbit,
                $stok,
                $tersedia,
                $lokasi_rak,
                $cover,
                $status,
                $id_buku
            );

            if ($stmt2->execute()) {
                $success = 'Buku berhasil diperbarui.';
                $book = array_merge($book, [
                    'kode_buku' => $kode_buku,
                    'judul' => $judul,
                    'pengarang' => $pengarang,
                    'penerbit' => $penerbit,
                    'tahun_terbit' => $tahun_terbit,
                    'stok' => $stok,
                    'tersedia' => $tersedia,
                    'lokasi_rak' => $lokasi_rak,
                    'cover' => $cover,
                    'status' => $status
                ]);
            } else {
                $error = 'Gagal update buku: ' . $stmt2->error;
            }
            $stmt2->close();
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
    <title>Edit Buku</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body style="background:#f5f5f5;">
<nav class="navbar navbar-dark bg-dark">
    <div class="container-fluid">
        <span class="navbar-brand">Edit Buku</span>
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
                        <input class="form-control" name="kode_buku" value="<?= h($_POST['kode_buku'] ?? $book['kode_buku'] ?? '') ?>">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label">Judul</label>
                        <input class="form-control" name="judul" required value="<?= h($_POST['judul'] ?? $book['judul'] ?? '') ?>">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Pengarang</label>
                        <input class="form-control" name="pengarang" required value="<?= h($_POST['pengarang'] ?? $book['pengarang'] ?? '') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Penerbit</label>
                        <input class="form-control" name="penerbit" value="<?= h($_POST['penerbit'] ?? $book['penerbit'] ?? '') ?>">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Tahun Terbit</label>
                        <input class="form-control" name="tahun_terbit" required value="<?= h($_POST['tahun_terbit'] ?? $book['tahun_terbit'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Stok</label>
                        <input class="form-control" type="number" min="0" name="stok" value="<?= h($_POST['stok'] ?? ($book['stok'] ?? 0)) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Lokasi Rak</label>
                        <input class="form-control" name="lokasi_rak" value="<?= h($_POST['lokasi_rak'] ?? $book['lokasi_rak'] ?? '') ?>">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Status</label>
                        <select class="form-select" name="status" required>
                            <?php
                            $st = $_POST['status'] ?? ($book['status'] ?? 'tersedia');
                            foreach (['tersedia','dipinjam','rusak','hilang'] as $opt):
                                $sel = ($st === $opt) ? 'selected' : '';
                                echo "<option value=\"{$opt}\" {$sel}>{$opt}</option>";
                            endforeach;
                            ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Cover (opsional)</label>
                        <?php if (!empty($book['cover'])): ?>
                            <div class="mb-2">
                                <img src="../uploads/buku/<?= h($book['cover']) ?>" alt="cover" style="width:80px;height:auto;border-radius:6px;">
                            </div>
                        <?php endif; ?>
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

