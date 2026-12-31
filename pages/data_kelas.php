<?php
// File: pages/data_kelas.php
session_start();
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header("Location: ../login.php");
    exit;
}

include '../config/koneksi.php';

// Pagination & Search
$limit  = isset($_GET['limit']) ? min(max(1, (int)$_GET['limit']), 100) : 10;
$page   = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$search = isset($_GET['search']) ? trim((string)$_GET['search']) : '';
$offset = ($page - 1) * $limit;

// Total data
if ($search !== '') {
    $searchLike = "%{$search}%";
    $sql_total = "SELECT COUNT(*) AS total
                  FROM tb_kelas
                  LEFT JOIN jurusan ON tb_kelas.id_jurusan = jurusan.id_jurusan
                  WHERE tb_kelas.nama_kelas LIKE ? OR jurusan.nama_jurusan LIKE ?";
    $stmt_total = $conn->prepare($sql_total);
    $stmt_total->bind_param('ss', $searchLike, $searchLike);
} else {
    $sql_total = "SELECT COUNT(*) AS total
                  FROM tb_kelas
                  LEFT JOIN jurusan ON tb_kelas.id_jurusan = jurusan.id_jurusan";
    $stmt_total = $conn->prepare($sql_total);
}
$stmt_total->execute();
$totalData = (int)$stmt_total->get_result()->fetch_assoc()['total'];
$totalPages = max(1, (int)ceil($totalData / $limit));
$stmt_total->close();

// Ambil data kelas dan jurusannya (paged)
if ($search !== '') {
    $sql = "SELECT tb_kelas.*, jurusan.nama_jurusan
            FROM tb_kelas
            LEFT JOIN jurusan ON tb_kelas.id_jurusan = jurusan.id_jurusan
            WHERE tb_kelas.nama_kelas LIKE ? OR jurusan.nama_jurusan LIKE ?
            ORDER BY tb_kelas.nama_kelas ASC
            LIMIT ? OFFSET ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ssii', $searchLike, $searchLike, $limit, $offset);
} else {
    $sql = "SELECT tb_kelas.*, jurusan.nama_jurusan
            FROM tb_kelas
            LEFT JOIN jurusan ON tb_kelas.id_jurusan = jurusan.id_jurusan
            ORDER BY tb_kelas.nama_kelas ASC
            LIMIT ? OFFSET ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ii', $limit, $offset);
}
$stmt->execute();
$result = $stmt->get_result();
if (!$result) {
    die("Query error: " . $conn->error);
}
$kelas_rows = [];
while ($r = $result->fetch_assoc()) {
    $kelas_rows[] = $r;
}
$stmt->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Data Kelas</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .page-header { display: flex; align-items: center; justify-content: space-between; gap: 1rem; }
        .dashboard-link { white-space: nowrap; }
        .card-kelas { margin-bottom: 1rem; transition: transform 0.2s; }
        .card-kelas:hover { transform: scale(1.01); }
        .card-kelas .card-title { line-height: 1.3; }
        .card-kelas .card-text { margin-bottom: .35rem; overflow-wrap: anywhere; }
        .kelas-actions { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .5rem; }
        .kelas-actions .btn { width: 100%; min-height: 42px; display: inline-flex; align-items: center; justify-content: center; white-space: normal; }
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
            .card-kelas { transform: none; }
            .card-kelas .card-body { padding: 1rem; }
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
        <h3 class="mb-0">🏫 Data Kelas</h3>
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
            <input type="text" name="search" class="form-control" placeholder="Cari kelas atau jurusan..."
                   value="<?= htmlspecialchars($search) ?>" onkeydown="if(event.key==='Enter'){this.form.submit()}">
        </div>
        <div class="col-12 col-md-auto d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-fill">Cari</button>
            <?php if ($search !== ''): ?>
                <a href="data_kelas.php?limit=<?= $limit ?>" class="btn btn-outline-secondary flex-fill">Reset</a>
            <?php endif; ?>
        </div>
        <input type="hidden" name="page" value="1">
    </form>

    <!-- Toolbar Mobile -->
    <div class="mb-3 mobile-toolbar">
        <a href="tambah_kelas.php" class="btn btn-success">➕ Tambah Kelas</a>
    </div>

    <!-- Toolbar Desktop -->
    <div class="mb-3 d-flex justify-content-between align-items-center desktop-toolbar">
        <a href="tambah_kelas.php" class="btn btn-success">➕ Tambah Kelas</a>
        <span class="text-muted small">Total: <strong><?= number_format($totalData) ?></strong> kelas</span>
    </div>

    <!-- TABEL UNTUK DESKTOP -->
    <div class="table-responsive table-responsive-desktop">
        <table class="table table-bordered table-striped bg-white align-middle">
            <thead class="table-light">
                <tr>
                    <th style="width: 60px;">No</th>
                    <th>Nama Kelas</th>
                    <th>Jurusan</th>
                    <th class="col-aksi">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($kelas_rows)): ?>
                    <?php $no = $offset + 1; ?>
                    <?php foreach ($kelas_rows as $row): ?>
                        <tr>
                            <td><?= $no++; ?></td>
                            <td><?= htmlspecialchars($row['nama_kelas']); ?></td>
                            <td><?= htmlspecialchars($row['nama_jurusan'] ?? '-'); ?></td>
                            <td class="col-aksi">
                                <div class="aksi-row">
                                    <a href="edit_kelas.php?id=<?= (int)$row['id_kelas']; ?>" class="btn btn-sm btn-primary">Edit</a>
                                    <a href="hapus_kelas.php?id=<?= (int)$row['id_kelas']; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Yakin hapus kelas <?= htmlspecialchars(addslashes($row['nama_kelas']), ENT_QUOTES, 'UTF-8'); ?>?')">Hapus</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="4" class="text-center">Belum ada data kelas.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- CARD UNTUK MOBILE (mengikuti gaya data_guru.php) -->
    <div class="row mobile-cards-wrap">
        <div class="col-12 mb-2 text-muted small">
            Total: <strong><?= number_format($totalData) ?></strong> kelas (Halaman <?= $page ?> / <?= $totalPages ?>)
        </div>
        <?php if (!empty($kelas_rows)): ?>
            <?php $noCard = $offset + 1; ?>
            <?php foreach ($kelas_rows as $row): ?>
                <div class="col-12 col-md-6">
                    <div class="card card-kelas border-primary shadow-sm">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                <h5 class="card-title text-primary mb-0"><?= htmlspecialchars($row['nama_kelas']); ?></h5>
                                <span class="badge bg-light text-muted border">#<?= $noCard++; ?></span>
                            </div>
                            <p class="card-text"><strong>Jurusan:</strong> <?= htmlspecialchars($row['nama_jurusan'] ?? '-'); ?></p>
                            <div class="kelas-actions mt-3">
                                <a href="edit_kelas.php?id=<?= (int)$row['id_kelas']; ?>" class="btn btn-primary btn-sm">Edit Data</a>
                                <a href="hapus_kelas.php?id=<?= (int)$row['id_kelas']; ?>" class="btn btn-danger btn-sm" onclick="return confirm('Yakin hapus kelas <?= htmlspecialchars(addslashes($row['nama_kelas']), ENT_QUOTES, 'UTF-8'); ?>?')">Hapus</a>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="col-12"><p class="text-center text-muted py-3">Belum ada data kelas.</p></div>
        <?php endif; ?>
    </div>

    <!-- Pagination links -->
    <?php if ($totalPages > 1): ?>
    <?php
    $url_params = '&limit=' . $limit . ($search !== '' ? '&search=' . urlencode($search) : '');
    ?>
    <nav aria-label="Page navigation" class="mt-3">
        <ul class="pagination justify-content-center">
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
                $end_page = min($totalPages, $num_links_to_show);
            }
            if ($end_page > $totalPages) {
                $end_page = $totalPages;
                $start_page = max(1, $totalPages - $num_links_to_show + 1);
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
