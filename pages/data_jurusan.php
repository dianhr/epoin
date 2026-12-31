<?php
// File: pages/data_jurusan.php
session_start();
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header("Location: ../login.php");
    exit;
}

include '../config/koneksi.php';

// Ambil data jurusan
$search = isset($_GET['search']) ? trim((string)$_GET['search']) : '';
$jurusan_rows = [];
if ($search !== '') {
    $searchLike = "%{$search}%";
    $stmt = $conn->prepare("SELECT * FROM jurusan WHERE nama_jurusan LIKE ? ORDER BY nama_jurusan ASC");
    $stmt->bind_param('s', $searchLike);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) $jurusan_rows[] = $r;
    $stmt->close();
} else {
    $res = $conn->query("SELECT * FROM jurusan ORDER BY nama_jurusan ASC");
    if ($res) {
        while ($r = $res->fetch_assoc()) $jurusan_rows[] = $r;
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Data Jurusan</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .page-header { display: flex; align-items: center; justify-content: space-between; gap: 1rem; }
        .dashboard-link { white-space: nowrap; }
        .card-jurusan { margin-bottom: 1rem; transition: transform 0.2s; }
        .card-jurusan:hover { transform: scale(1.01); }
        .card-jurusan .card-title { line-height: 1.3; overflow-wrap: anywhere; }
        .jurusan-actions { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .5rem; }
        .jurusan-actions .btn { width: 100%; min-height: 42px; display: inline-flex; align-items: center; justify-content: center; white-space: normal; }
        .col-aksi { white-space: nowrap; width: 1%; min-width: 150px; }
        .aksi-row { display: inline-flex; flex-wrap: nowrap; align-items: center; gap: 6px; white-space: nowrap; }

        @media (max-width: 768px) {
            .table-responsive-desktop { display: none; }
            .desktop-toolbar { display: none !important; }
            .container-fluid { margin-top: 1rem !important; padding-left: .75rem !important; padding-right: .75rem !important; }
            .page-header { align-items: stretch; flex-direction: column; }
            .dashboard-link { width: 100%; }
            .mobile-toolbar { display: grid !important; grid-template-columns: 1fr; gap: .5rem !important; }
            .mobile-toolbar .btn { width: 100%; min-height: 42px; display: inline-flex; align-items: center; justify-content: center; }
            .card-jurusan { transform: none; }
            .card-jurusan .card-body { padding: 1rem; }
        }
        @media (min-width: 769px) {
            .mobile-cards-wrap { display: none; }
            .mobile-toolbar { display: none !important; }
        }
    </style>
</head>
<body class="bg-light">
<div class="container-fluid mt-4 px-4 pb-5">
    <div class="page-header mb-3">
        <h3 class="mb-0">🎓 Data Jurusan</h3>
        <a href="../dashboard/admin.php" class="btn btn-secondary dashboard-link" aria-label="Kembali ke Dashboard Admin">Kembali ke Dashboard</a>
    </div>

    <!-- Pencarian -->
    <form method="GET" class="row g-2 align-items-center mb-3">
        <div class="col-12 col-md-auto ms-md-auto">
            <input type="text" name="search" class="form-control" placeholder="Cari nama jurusan..."
                   value="<?= htmlspecialchars($search) ?>" onkeydown="if(event.key==='Enter'){this.form.submit()}">
        </div>
        <div class="col-12 col-md-auto d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-fill">Cari</button>
            <?php if ($search !== ''): ?>
                <a href="data_jurusan.php" class="btn btn-outline-secondary flex-fill">Reset</a>
            <?php endif; ?>
        </div>
    </form>

    <!-- Toolbar Mobile -->
    <div class="mb-3 mobile-toolbar">
        <a href="tambah_jurusan.php" class="btn btn-success">➕ Tambah Jurusan</a>
    </div>

    <!-- Toolbar Desktop -->
    <div class="mb-3 d-flex justify-content-between align-items-center desktop-toolbar">
        <a href="tambah_jurusan.php" class="btn btn-success">➕ Tambah Jurusan</a>
        <span class="text-muted small">Total: <strong><?= count($jurusan_rows) ?></strong> jurusan</span>
    </div>

    <!-- TABEL UNTUK DESKTOP -->
    <div class="table-responsive table-responsive-desktop">
        <table class="table table-bordered table-striped table-hover bg-white align-middle">
            <thead class="table-light">
                <tr>
                    <th style="width: 60px;">No</th>
                    <th>Nama Jurusan</th>
                    <th class="col-aksi">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!empty($jurusan_rows)): ?>
                <?php $no = 1; foreach ($jurusan_rows as $row): ?>
                    <tr>
                        <td><?= $no++; ?></td>
                        <td><?= htmlspecialchars($row['nama_jurusan']); ?></td>
                        <td class="col-aksi">
                            <div class="aksi-row">
                                <a href="edit_jurusan.php?id=<?= (int)$row['id_jurusan']; ?>" class="btn btn-primary btn-sm">Edit</a>
                                <a href="hapus_jurusan.php?id=<?= (int)$row['id_jurusan']; ?>" class="btn btn-danger btn-sm" onclick="return confirm('Yakin ingin menghapus jurusan ini?')">Hapus</a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="3" class="text-center">Belum ada data jurusan.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- CARD UNTUK MOBILE (mengikuti gaya data_guru.php) -->
    <div class="row mobile-cards-wrap">
        <div class="col-12 mb-2 text-muted small">
            Total: <strong><?= count($jurusan_rows) ?></strong> jurusan
        </div>
        <?php if (!empty($jurusan_rows)): ?>
            <?php $noCard = 1; foreach ($jurusan_rows as $row): ?>
                <div class="col-12 col-md-6">
                    <div class="card card-jurusan border-primary shadow-sm">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                <h5 class="card-title text-primary mb-0"><?= htmlspecialchars($row['nama_jurusan']); ?></h5>
                                <span class="badge bg-light text-muted border">#<?= $noCard++; ?></span>
                            </div>
                            <div class="jurusan-actions mt-3">
                                <a href="edit_jurusan.php?id=<?= (int)$row['id_jurusan']; ?>" class="btn btn-primary btn-sm">Edit Data</a>
                                <a href="hapus_jurusan.php?id=<?= (int)$row['id_jurusan']; ?>" class="btn btn-danger btn-sm" onclick="return confirm('Yakin ingin menghapus jurusan ini?')">Hapus</a>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="col-12"><p class="text-center text-muted py-3">Belum ada data jurusan.</p></div>
        <?php endif; ?>
    </div>
</div>
</body>
</html>
