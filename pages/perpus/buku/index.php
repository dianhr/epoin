<?php
session_start();
include __DIR__ . '/../../config/koneksi.php';

if (!isset($_SESSION['perpus_login'])) {
    header('Location: ../login.php');
    exit;
}

$q = trim($_GET['q'] ?? '');

$where = '';
$params = [];

if ($q !== '') {
    // sesuai struktur db: judul/pengarang/penerbit/kode
    $where = 'WHERE (judul LIKE ? OR pengarang LIKE ? OR penerbit LIKE ? OR kode_buku LIKE ?)';
    $like = "%{$q}%";
    $params = [$like, $like, $like, $like];
}

$sql = 'SELECT * FROM buku ' . $where . ' ORDER BY id_buku DESC';
$rows = [];

$stmt = $conn->prepare($sql);
if ($stmt) {
    if ($where !== '') {
        $stmt->bind_param('ssss', $params[0], $params[1], $params[2], $params[3]);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $rows[] = $r;
        }
    }
    $stmt->close();
}

function h($v)
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function statusBadge($status)
{
    $status = (string)$status;
    if ($status === 'dipinjam') {
        return '<span class="badge bg-warning">dipinjam</span>';
    }
    if ($status === 'rusak') {
        return '<span class="badge bg-danger">rusak</span>';
    }
    if ($status === 'hilang') {
        return '<span class="badge bg-secondary">hilang</span>';
    }
    return '<span class="badge bg-success">tersedia</span>';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Buku - Perpustakaan</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background:#f5f5f5; }
        .cover-thumb{width:60px;height:auto;border-radius:8px;border:1px solid #eee;background:#fff;object-fit:cover;}
    </style>
</head>
<body>
<nav class="navbar navbar-dark bg-dark">
    <div class="container-fluid">
        <span class="navbar-brand">Kelola Buku</span>
        <div>
            <a href="../dashboard.php" class="btn btn-secondary btn-sm">Dashboard</a>
            <a href="../logout.php" class="btn btn-danger btn-sm">Logout</a>
        </div>
    </div>
</nav>

<div class="container mt-4">
    <div class="card shadow">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Daftar Buku</h5>
            <div class="d-flex gap-2">
                <form class="d-flex gap-2" method="GET">
                    <input class="form-control form-control-sm" style="width:240px" name="q" value="<?= h($q) ?>" placeholder="Cari kode/judul/pengarang/penerbit">
                    <button class="btn btn-outline-light btn-sm" type="submit">Cari</button>
                </form>
                <a href="tambah.php" class="btn btn-primary btn-sm">+ Tambah</a>
            </div>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-striped align-middle">
                    <thead class="table-dark">
                    <tr>
                        <th style="width:70px">No</th>
                        <th style="width:90px">Cover</th>
                        <th>Kode</th>
                        <th>Judul</th>
                        <th>Pengarang</th>
                        <th>Penerbit</th>
                        <th style="width:100px">Tahun</th>
                        <th style="width:110px">Stok</th>
                        <th style="width:140px">Status</th>
                        <th style="width:180px">Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (count($rows) === 0): ?>
                        <tr>
                            <td colspan="10" class="text-center">Tidak ada data buku</td>
                        </tr>
                    <?php else: ?>
                        <?php $no = 1; foreach ($rows as $r): ?>
                            <tr>
                                <td><?= $no++ ?></td>
                                <td class="text-center">
                                    <?php if (!empty($r['cover'])): ?>
                                        <img class="cover-thumb" src="../uploads/buku/<?= h($r['cover']) ?>" alt="cover">
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= h($r['kode_buku'] ?? '') ?></td>
                                <td><?= h($r['judul'] ?? '') ?></td>
                                <td><?= h($r['pengarang'] ?? '') ?></td>
                                <td><?= h($r['penerbit'] ?? '') ?></td>
                                <td><?= h($r['tahun_terbit'] ?? '') ?></td>
                                <td><?= (int)($r['stok'] ?? 0) ?></td>
                                <td><?= statusBadge($r['status'] ?? 'tersedia') ?></td>
                                <td>
                                    <a class="btn btn-warning btn-sm" href="edit.php?id=<?= h($r['id_buku']) ?>">Edit</a>
                                    <a class="btn btn-danger btn-sm" href="hapus.php?id=<?= h($r['id_buku']) ?>" onclick="return confirm('Yakin hapus buku ini?')">Hapus</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
</body>
</html>

