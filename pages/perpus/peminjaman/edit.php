<?php
session_start();
require __DIR__ . '/../../config/koneksi.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    die('Koneksi database tidak tersedia. Pastikan path config/koneksi.php benar dan variabel $conn dibuat di sana.');
}

if (!isset($_SESSION['perpus_login'])) {
    header('Location: login.php');
    exit;
}

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) die('ID tidak valid');

$err = '';
$book = [];

// Kerangka; sesuaikan kolom tabel `peminjaman`.
$stmt = $conn->prepare('SELECT * FROM peminjaman WHERE id_pinjam = ? LIMIT 1');
$stmt->bind_param('i', $id);

$stmt->execute();
$res = $stmt->get_result();
$row = $res ? $res->fetch_assoc() : null;
$stmt->close();

if (!$row) die('Data tidak ditemukan');
$book = $row;

function h($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Peminjaman</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body style="background:#f5f5f5;">
<nav class="navbar navbar-dark bg-dark">
    <div class="container-fluid">
        <span class="navbar-brand">Edit Peminjaman</span>
        <div>
            <a href="index.php" class="btn btn-secondary btn-sm">Kembali</a>
        </div>
    </div>
</nav>
<div class="container mt-4">
    <div class="card shadow">
        <div class="card-body">
            <div class="alert alert-info mb-3">
                Form edit belum disesuaikan dengan struktur tabel `peminjaman`.
            </div>

            <form method="POST">
                <div class="col-md-12">
                    <div class="alert alert-secondary">
                        Data saat ini: <pre class="mb-0"><?= h(print_r($book, true)) ?></pre>
                    </div>
                </div>
                <div class="d-flex gap-2">
                    <button class="btn btn-primary" type="submit" disabled>Simpan (belum)</button>
                    <a href="index.php" class="btn btn-secondary">Batal</a>
                </div>
            </form>
        </div>
    </div>
</div>
</body>
</html>

