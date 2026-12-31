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

function h($v){
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

$daily = [];
$weekly = [];
$monthly = [];
$yearly = [];

try {
    $res = $conn->query("SELECT tanggal_pinjam, COUNT(*) AS total FROM peminjaman GROUP BY tanggal_pinjam ORDER BY tanggal_pinjam DESC LIMIT 31");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $daily[] = $row;
        }
    }

    $res = $conn->query("SELECT YEARWEEK(tanggal_pinjam, 1) AS tahun_minggu, MIN(tanggal_pinjam) AS start_date, MAX(tanggal_pinjam) AS end_date, COUNT(*) AS total FROM peminjaman GROUP BY tahun_minggu ORDER BY tahun_minggu DESC LIMIT 12");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $weekly[] = $row;
        }
    }

    $res = $conn->query("SELECT DATE_FORMAT(tanggal_pinjam, '%Y-%m') AS tahun_bulan, COUNT(*) AS total FROM peminjaman GROUP BY tahun_bulan ORDER BY tahun_bulan DESC LIMIT 24");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $monthly[] = $row;
        }
    }

    $res = $conn->query("SELECT YEAR(tanggal_pinjam) AS tahun, COUNT(*) AS total FROM peminjaman GROUP BY tahun ORDER BY tahun DESC");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $yearly[] = $row;
        }
    }
} catch (Throwable $e) {
    $err = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Peminjaman</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body style="background:#f5f5f5;">
<nav class="navbar navbar-dark bg-dark">
    <div class="container-fluid">
        <span class="navbar-brand">Laporan Perpustakaan</span>
        <div>
            <a href="../dashboard.php" class="btn btn-secondary btn-sm">Dashboard</a>
            <a href="../logout.php" class="btn btn-danger btn-sm ms-2">Logout</a>
        </div>
    </div>
</nav>

<div class="container mt-4">
    <?php if ($err): ?>
        <div class="alert alert-warning">Perlu penyesuaian: <?= h($err) ?></div>
    <?php endif; ?>

    <div class="mb-3">
        <h4 class="mb-0">Total buku yang dipinjam siswa</h4>
        <div class="text-muted">Sumber: tabel <code>peminjaman</code>. Kolom: <code>tanggal_pinjam</code>.</div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-6">
            <div class="card shadow">
                <div class="card-header">Harian (terbaru)</div>
                <div class="card-body">
                    <?php if (empty($daily)): ?>
                        <div class="text-center text-muted">Belum ada data</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-bordered align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Tanggal</th>
                                        <th style="width:120px">Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($daily as $d): ?>
                                    <tr>
                                        <td><?= h($d['tanggal_pinjam']) ?></td>
                                        <td><?= h($d['total']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="card shadow">
                <div class="card-header">Mingguan (12 periode terakhir)</div>
                <div class="card-body">
                    <?php if (empty($weekly)): ?>
                        <div class="text-center text-muted">Belum ada data</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-bordered align-middle mb-0">
                                <thead class="table-light">
                                <tr>
                                    <th>Tahun-Minggu</th>
                                    <th>Range</th>
                                    <th style="width:120px">Total</th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($weekly as $w): ?>
                                    <tr>
                                        <td><?= h($w['tahun_minggu']) ?></td>
                                        <td class="text-muted"><?= h($w['start_date']) ?> s/d <?= h($w['end_date']) ?></td>
                                        <td><?= h($w['total']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="card shadow">
                <div class="card-header">Bulanan (24 periode terakhir)</div>
                <div class="card-body">
                    <?php if (empty($monthly)): ?>
                        <div class="text-center text-muted">Belum ada data</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-bordered align-middle mb-0">
                                <thead class="table-light">
                                <tr>
                                    <th>Bulan</th>
                                    <th style="width:120px">Total</th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($monthly as $m): ?>
                                    <tr>
                                        <td><?= h($m['tahun_bulan']) ?></td>
                                        <td><?= h($m['total']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="card shadow">
                <div class="card-header">Tahunan</div>
                <div class="card-body">
                    <?php if (empty($yearly)): ?>
                        <div class="text-center text-muted">Belum ada data</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-bordered align-middle mb-0">
                                <thead class="table-light">
                                <tr>
                                    <th>Tahun</th>
                                    <th style="width:120px">Total</th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($yearly as $y): ?>
                                    <tr>
                                        <td><?= h($y['tahun']) ?></td>
                                        <td><?= h($y['total']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>

