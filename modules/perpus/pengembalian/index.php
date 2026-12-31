<?php
session_start();
require __DIR__ . '/../../config/koneksi.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    die('Koneksi database tidak tersedia. Pastikan path config/koneksi.php benar dan variabel $conn dibuat di sana.');
}

if (!isset($_SESSION['perpus_login'])) {
    header('Location: ../login.php');
    exit;
}

$err = '';

// Return pengembalian
if (isset($_GET['id']) && (int)$_GET['id'] > 0) {
    $id_pinjam = (int)$_GET['id'];

    // Update status peminjaman -> dikembalikan
    $stmt = $conn->prepare('UPDATE peminjaman SET status = ? WHERE id_pinjam = ?');
    $status = 'dikembalikan';
    $stmt->bind_param('si', $status, $id_pinjam);

    if ($stmt->execute()) {
        header('Location: index.php?ok=1');
        exit;
    } else {
        $err = 'Gagal mengubah status pengembalian: ' . $conn->error;
    }

    $stmt->close();
}

// Ambil daftar peminjaman yang masih dipinjam
$items = [];
try {
    $sql = "
        SELECT p.id_pinjam, p.id_siswa, p.id_pustakawan, p.tanggal_pinjam, p.tanggal_kembali, p.status,
               s.nama_siswa, pk.nama AS nama_pustakawan
        FROM peminjaman p
        LEFT JOIN tb_siswa s ON s.id_siswa = p.id_siswa
        LEFT JOIN pustakawan pk ON pk.id_pustakawan = p.id_pustakawan
        WHERE p.status = 'dipinjam'
        ORDER BY p.id_pinjam DESC
    ";
    $res = $conn->query($sql);

    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $items[] = $row;
        }
    } else {
        $err = 'Query gagal: ' . $conn->error;
    }
} catch (Throwable $e) {
    $err = $e->getMessage();
}

function h($v){
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengembalian Buku</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body style="background:#f5f5f5;">
<nav class="navbar navbar-dark bg-dark">
    <div class="container-fluid">
        <span class="navbar-brand">Pengembalian</span>
        <div>
            <a href="../dashboard.php" class="btn btn-secondary btn-sm">Dashboard</a>
            <a href="../logout.php" class="btn btn-danger btn-sm ms-2">Logout</a>
        </div>
    </div>
</nav>

<div class="container mt-4">
    <?php if (!empty($_GET['ok'])): ?>
        <div class="alert alert-success">Status pengembalian berhasil diperbarui.</div>
    <?php endif; ?>

    <?php if($err): ?>
        <div class="alert alert-warning"><?= h($err) ?></div>
    <?php endif; ?>

    <div class="card shadow">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="mb-0">Daftar Peminjaman (dipinjam)</h5>
                <a href="../peminjaman/index.php" class="btn btn-primary btn-sm">Kelola Peminjaman</a>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered table-striped align-middle">
                    <thead class="table-dark">
                        <tr>
                            <th style="width:70px">No</th>
                            <th>ID Pinjam</th>
                            <th>Siswa</th>
                            <th>Pustakawan</th>
                            <th>Tanggal Pinjam</th>
                            <th>Tanggal Kembali</th>
                            <th>Status</th>
                            <th style="width:160px">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($items)): ?>
                            <tr><td colspan="8" class="text-center">Tidak ada data peminjaman dipinjam.</td></tr>
                        <?php else: ?>
                            <?php $no=1; foreach($items as $it): ?>
                                <tr>
                                    <td><?= $no++ ?></td>
                                    <td><?= h($it['id_pinjam']) ?></td>
                                    <td><?= h($it['nama_siswa'] ?? $it['id_siswa']) ?></td>
                                    <td><?= h($it['nama_pustakawan'] ?? $it['id_pustakawan']) ?></td>
                                    <td><?= h($it['tanggal_pinjam']) ?></td>
                                    <td><?= h($it['tanggal_kembali']) ?></td>
                                    <td>
                                        <span class="badge bg-warning">dipinjam</span>
                                    </td>
                                    <td>
                                        <a class="btn btn-success btn-sm"
                                           href="index.php?id=<?= h($it['id_pinjam']) ?>"
                                           onclick="return confirm('Tandai pengembalian untuk ID pinjam ini?')">
                                            Tandai Dikembalikan
                                        </a>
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

