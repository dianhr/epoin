<?php
session_start();
require __DIR__ . '/../../config/koneksi.php';

// fallback jika config/koneksi.php tidak menyediakan $conn
if (!isset($conn) || !($conn instanceof mysqli)) {
    die('Koneksi database tidak tersedia. Pastikan path config/koneksi.php benar dan variabel $conn dibuat di sana.');
}

if (!isset($_SESSION['perpus_login'])) {
    header('Location: login.php');
    exit;
}

// NOTE: Struktur tabel peminjaman tidak ada di repo yang terbaca saat ini.
// File ini dibuat sebagai kerangka agar menu tidak error.

$table = 'peminjaman';
$idField = 'id_pinjam';

$items = [];
$err = '';

// Ambil langsung data peminjaman.
// Jika tabel/kolom belum sesuai, error akan ditampilkan agar tidak false-negative.
try {
    // Ambil data peminjaman.
    // Jika tb_siswa memiliki kolom kelas/nama_siswa, maka tabel bisa menampilkan nama & kelas.
    // Jika struktur berbeda, query join bisa gagal, maka kita fallback ke SELECT tanpa JOIN.
    $sql = "
        SELECT 
            p.id_pinjam,
            p.id_siswa,
            s.nama_siswa,
            k.nama_kelas,
            pk.nama AS nama_pustakawan,
            p.tanggal_pinjam,
            p.tanggal_kembali,
            p.status,
            b.judul AS judul_buku
        FROM peminjaman p
        LEFT JOIN tb_siswa s ON s.id_siswa = p.id_siswa
        LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
        LEFT JOIN pustakawan pk ON pk.id_pustakawan = p.id_pustakawan
        LEFT JOIN buku b ON b.id_buku = p.id_buku
        ORDER BY p.{$idField} DESC
    ";

    $stmt2 = $conn->prepare($sql);
    if ($stmt2 === false) {
        throw new RuntimeException('Query daftar peminjaman gagal dipersiapkan (mungkin kolom tb_siswa tidak cocok).');
    }

    $stmt2->execute();
    $r2 = $stmt2->get_result();
    while ($row = $r2->fetch_assoc()) {
        $items[] = $row;
    }
    $stmt2->close();
} catch (Throwable $e) {
    // fallback query tanpa join
    try {
        $items = [];
        $sql2 = "SELECT * FROM peminjaman ORDER BY {$idField} DESC";
        $stmt2 = $conn->prepare($sql2);
        $stmt2->execute();
        $r2 = $stmt2->get_result();
        while ($row = $r2->fetch_assoc()) {
            $items[] = $row;
        }
        $stmt2->close();
        $err = 'Relasi tb_siswa tidak dapat digunakan (fallback). Detail: ' . $e->getMessage();
    } catch (Throwable $e2) {
        $err = $e2->getMessage();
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
    <title>Kelola Peminjaman</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body style="background:#f5f5f5;">
<nav class="navbar navbar-dark bg-dark">
    <div class="container-fluid">
        <span class="navbar-brand">Kelola Peminjaman</span>
        <div>
            <a href="../dashboard.php" class="btn btn-secondary btn-sm">Dashboard</a>
            <a href="../logout.php" class="btn btn-danger btn-sm">Logout</a>
        </div>
    </div>
</nav>

<div class="container mt-4">
    <?php if(!empty($_GET['ok'])): ?>
        <div class="alert alert-success">Peminjaman berhasil ditambahkan.</div>
    <?php endif; ?>

    <?php if($err): ?>
        <div class="alert alert-warning">Perlu penyesuaian: <?= h($err) ?></div>
    <?php endif; ?>

    <?php if(!empty($items) && isset($items[0]['id_siswa']) && !isset($items[0]['nama_siswa'])): ?>
        <div class="alert alert-info">Catatan: kolom nama_siswa belum tersedia, tabel masih menampilkan id.</div>
    <?php endif; ?>

    <div class="card shadow">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="mb-0">Daftar Peminjaman</h5>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()">Cetak</button>
                    <a href="tambah.php" class="btn btn-primary btn-sm">+ Tambah</a>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered table-striped align-middle">
                    <thead class="table-dark">
                    <tr>
                        <th style="width:70px">No</th>
                        <?php if (!empty($items)): ?>
                            <?php foreach (array_keys($items[0]) as $col): ?>
                                <?php if ($col === $idField || $col === 'id_siswa') continue; ?>
                                <?php if ($col === 'id_pinjam') continue; ?>
                                <th><?= h($col) ?></th>
                            <?php endforeach; ?>
                            <th style="width:160px">Aksi</th>
                        <?php else: ?>
                            <th>Data</th>
                        <?php endif; ?>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($items)): ?>
                        <tr><td colspan="2" class="text-center">Tidak ada data</td></tr>
                    <?php else: ?>
                        <?php $no=1; foreach($items as $it): ?>
                            <tr>
                                <td><?= $no++ ?></td>
                                <?php foreach ($it as $k => $v): ?>
                                    <?php if ($k === $idField || $k === 'id_siswa' || $k === 'id_pinjam') continue; ?>
                                    <td><?= h($v) ?></td>
                                <?php endforeach; ?>

                                <td>
                                    <?php
                                        $idPinjamRow = $it[$idField] ?? '';
                                        $namaRow = $it['nama_siswa'] ?? ($it['nama'] ?? $it['id_siswa'] ?? '');
                                        $kelasRow = $it['nama_kelas'] ?? '';
                                        $tanggalPinjamRow = $it['tanggal_pinjam'] ?? '';
                                        $judulBukuRow = $it['judul_buku'] ?? ($it['judul'] ?? ($it['nama_buku'] ?? ''));
                                        if ($judulBukuRow === null || $judulBukuRow === '') { $judulBukuRow = '-'; }
                                    ?>

                                    <div class="aksi-cell d-flex gap-2 flex-nowrap align-items-center overflow-auto" style="max-width: 520px;">
                                        <a class="btn btn-success btn-sm" href="print_bukti.php?id_pinjam=<?= h($idPinjamRow) ?>" target="_blank">Cetak Bukti</a>
                                        <button type="button" class="btn btn-info btn-sm"
                                                onclick="alert('FORM DETAIL PEMINJAMAN\n\nNama: <?= addslashes(h($namaRow)) ?>\nKelas: <?= addslashes(h($kelasRow)) ?>\nTanggal Pinjam: <?= addslashes(h($tanggalPinjamRow)) ?>\nJudul Buku: <?= addslashes(h($judulBukuRow)) ?>');">
                                            Detail
                                        </button>
                                        <a class="btn btn-warning btn-sm" href="edit.php?id=<?= h($idPinjamRow) ?>">Edit</a>
                                        <a class="btn btn-danger btn-sm" href="hapus.php?id=<?= h($idPinjamRow) ?>" onclick="return confirm('Yakin hapus?')">Hapus</a>
                                    </div>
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

<style>
    @media print {
        nav, .navbar, .btn, .d-flex.gap-2, a.btn { display: none !important; }
        body { background: #fff !important; }
        .card { box-shadow: none !important; }
        .table { color: #000; }
    }

    /* Pastikan tombol aksi tetap 1 baris rapi */
    .aksi-cell {
        white-space: nowrap;
    }
    .aksi-cell .btn {
        flex: 0 0 auto;
    }
</style>
</body>
</html>

