<?php
session_start();
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}
include '../config/koneksi.php';

$limit  = isset($_GET['limit']) ? min(max(1, (int)$_GET['limit']), 100) : 10;
$page   = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$search = isset($_GET['search']) ? trim((string)$_GET['search']) : '';
$offset = ($page - 1) * $limit;

// Total poin
if ($search !== '') {
    $searchLike = "%{$search}%";
    $sql_total = "SELECT COUNT(*) AS total FROM poin WHERE keterangan LIKE ?";
    $stmt_total = $conn->prepare($sql_total);
    if ($stmt_total === false) {
        die("Error preparing total query: " . htmlspecialchars($conn->error));
    }
    $stmt_total->bind_param('s', $searchLike);
} else {
    $sql_total = "SELECT COUNT(*) AS total FROM poin";
    $stmt_total = $conn->prepare($sql_total);
    if ($stmt_total === false) {
        die("Error preparing total query: " . htmlspecialchars($conn->error));
    }
}
$stmt_total->execute();
$totalData = (int)$stmt_total->get_result()->fetch_assoc()['total'];
$totalPages = max(1, (int)ceil($totalData / $limit));
$stmt_total->close();

// Data poin per halaman
if ($search !== '') {
    $sql_data = "SELECT * FROM poin WHERE keterangan LIKE ? ORDER BY id_poin DESC LIMIT ? OFFSET ?";
    $stmt_data = $conn->prepare($sql_data);
    if ($stmt_data === false) {
        die("Error preparing data query: " . htmlspecialchars($conn->error));
    }
    $stmt_data->bind_param('sii', $searchLike, $limit, $offset);
} else {
    $sql_data = "SELECT * FROM poin ORDER BY id_poin DESC LIMIT ? OFFSET ?";
    $stmt_data = $conn->prepare($sql_data);
    if ($stmt_data === false) {
        die("Error preparing data query: " . htmlspecialchars($conn->error));
    }
    $stmt_data->bind_param('ii', $limit, $offset);
}
$stmt_data->execute();
$result = $stmt_data->get_result();
$poin_rows = [];
if ($result) {
    while ($r = $result->fetch_assoc()) {
        $poin_rows[] = $r;
    }
}
$stmt_data->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Data Poin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .page-header { display: flex; align-items: center; justify-content: space-between; gap: 1rem; }
        .dashboard-link { white-space: nowrap; }
        .card-poin { margin-bottom: 1rem; transition: transform 0.2s; }
        .card-poin:hover { transform: scale(1.01); }
        .card-poin .card-title { line-height: 1.35; font-size: 1rem; overflow-wrap: anywhere; }
        .poin-actions { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .5rem; }
        .poin-actions .btn { width: 100%; min-height: 42px; display: inline-flex; align-items: center; justify-content: center; white-space: normal; }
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
            .card-poin { transform: none; }
            .card-poin .card-body { padding: 1rem; }
            .pagination { flex-wrap: wrap; gap: 4px; }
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
        <h3 class="mb-0">⭐ Data Poin</h3>
        <a href="../dashboard/admin.php" class="btn btn-secondary dashboard-link" aria-label="Kembali ke Dashboard Admin">Kembali ke Dashboard</a>
    </div>

    <!-- Filter & Search -->
    <form method="GET" class="row g-2 align-items-center mb-3">
        <div class="col-auto">
            <label for="limit" class="form-label mb-0">Tampilkan:</label>
        </div>
        <div class="col-auto">
            <select name="limit" id="limit" class="form-select" onchange="this.form.submit()">
                <?php foreach ([10, 25, 50, 100] as $opt): ?>
                    <option value="<?= $opt ?>" <?= $limit == $opt ? 'selected' : '' ?>><?= $opt ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12 col-md-auto ms-md-auto">
            <input type="text" name="search" class="form-control" placeholder="Cari keterangan poin..."
                   value="<?= htmlspecialchars($search) ?>" onkeydown="if(event.key==='Enter'){this.form.submit()}">
        </div>
        <div class="col-12 col-md-auto d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-fill">Cari</button>
            <?php if ($search !== ''): ?>
                <a href="data_poin.php?limit=<?= $limit ?>" class="btn btn-outline-secondary flex-fill">Reset</a>
            <?php endif; ?>
        </div>
        <input type="hidden" name="page" value="1">
    </form>

    <!-- Toolbar Mobile -->
    <div class="mb-3 mobile-toolbar">
        <a href="tambah_poin.php" class="btn btn-success">➕ Tambah Poin</a>
    </div>

    <!-- Toolbar Desktop -->
    <div class="mb-3 d-flex justify-content-between align-items-center desktop-toolbar">
        <a href="tambah_poin.php" class="btn btn-success">➕ Tambah Poin</a>
        <span class="text-muted small">Total: <strong><?= number_format($totalData) ?></strong> data poin</span>
    </div>

    <!-- TABEL UNTUK DESKTOP -->
    <div class="table-responsive table-responsive-desktop">
        <table class="table table-bordered table-striped bg-white align-middle">
            <thead class="table-light">
                <tr>
                    <th style="width: 60px;">No</th>
                    <th>Keterangan</th>
                    <th style="width: 110px;">Poin</th>
                    <th class="col-aksi">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($poin_rows)): ?>
                    <?php $no = $offset + 1; foreach ($poin_rows as $row): ?>
                    <tr>
                        <td><?= $no++ ?></td>
                        <td><?= htmlspecialchars($row['keterangan']) ?></td>
                        <td><span class="badge bg-primary fs-6"><?= htmlspecialchars($row['poin']) ?></span></td>
                        <td class="col-aksi">
                            <div class="aksi-row">
                                <a href="edit_poin.php?id=<?= (int)$row['id_poin'] ?>" class="btn btn-sm btn-primary">Edit</a>
                                <a href="hapus_poin.php?id=<?= (int)$row['id_poin'] ?>" class="btn btn-sm btn-danger"
                                   onclick="return confirm('Yakin ingin menghapus data poin ini?')">Hapus</a>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="4" class="text-center">Belum ada data poin.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- CARD UNTUK MOBILE (mengikuti gaya data_guru.php) -->
    <div class="row mobile-cards-wrap">
        <div class="col-12 mb-2 text-muted small">
            Total: <strong><?= number_format($totalData) ?></strong> data poin (Halaman <?= $page ?> / <?= $totalPages ?>)
        </div>
        <?php if (!empty($poin_rows)): ?>
            <?php $noCard = $offset + 1; foreach ($poin_rows as $row): ?>
            <div class="col-12 col-md-6">
                <div class="card card-poin border-primary shadow-sm">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <h5 class="card-title text-primary mb-0"><?= htmlspecialchars($row['keterangan']) ?></h5>
                            <span class="badge bg-primary flex-shrink-0"><?= htmlspecialchars($row['poin']) ?> Poin</span>
                        </div>
                        <p class="card-text small text-muted mb-0">No. #<?= $noCard++ ?></p>
                        <div class="poin-actions mt-3">
                            <a href="edit_poin.php?id=<?= (int)$row['id_poin'] ?>" class="btn btn-primary btn-sm">Edit Data</a>
                            <a href="hapus_poin.php?id=<?= (int)$row['id_poin'] ?>" class="btn btn-danger btn-sm"
                               onclick="return confirm('Yakin ingin menghapus data poin ini?')">Hapus</a>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="col-12"><p class="text-center text-muted py-3">Belum ada data poin.</p></div>
        <?php endif; ?>
    </div>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
    <nav aria-label="Page navigation" class="mt-3">
        <ul class="pagination justify-content-center">
            <?php $url_params = '&limit=' . $limit . ($search !== '' ? '&search=' . urlencode($search) : ''); ?>
            <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                <a class="page-link" href="?page=<?= $page - 1 ?><?= $url_params ?>" tabindex="-1" aria-disabled="<?= ($page <= 1) ? 'true' : 'false' ?>">&laquo;</a>
            </li>

            <?php
            $num_links_to_show = 5;
            $side_links = floor($num_links_to_show / 2);
            $start_page = $page - $side_links;
            $end_page = $page + $side_links;

            if ($start_page < 1) {
                $start_page = 1;
                $end_page = $num_links_to_show;
                if ($end_page > $totalPages) $end_page = $totalPages;
            }
            if ($end_page > $totalPages) {
                $end_page = $totalPages;
                $start_page = $totalPages - $num_links_to_show + 1;
                if ($start_page < 1) $start_page = 1;
            }
            ?>

            <?php if ($start_page > 1): ?>
                <li class="page-item"><a class="page-link" href="?page=1<?= $url_params ?>">1</a></li>
                <?php if ($start_page > 2): ?>
                    <li class="page-item disabled"><span class="page-link">...</span></li>
                <?php endif; ?>
            <?php endif; ?>

            <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                    <a class="page-link" href="?page=<?= $i ?><?= $url_params ?>"><?= $i ?></a>
                </li>
            <?php endfor; ?>

            <?php if ($end_page < $totalPages): ?>
                <?php if ($end_page < $totalPages - 1): ?>
                    <li class="page-item disabled"><span class="page-link">...</span></li>
                <?php endif; ?>
                <li class="page-item"><a class="page-link" href="?page=<?= $totalPages ?><?= $url_params ?>"><?= $totalPages ?></a></li>
            <?php endif; ?>

            <li class="page-item <?= ($page >= $totalPages) ? 'disabled' : '' ?>">
                <a class="page-link" href="?page=<?= $page + 1 ?><?= $url_params ?>" aria-disabled="<?= ($page >= $totalPages) ? 'true' : 'false' ?>">&raquo;</a>
            </li>
        </ul>
    </nav>
    <?php endif; ?>
</div>
</body>
</html>

