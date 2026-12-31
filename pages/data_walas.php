<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header("Location: ../login.php");
    exit;
}

// Handle flash messages
$flash_message = '';
$flash_type = '';
if (isset($_SESSION['flash_message'])) {
    $flash_message = $_SESSION['flash_message'];
    $flash_type = $_SESSION['flash_type'] ?? 'info';
    unset($_SESSION['flash_message']);
    unset($_SESSION['flash_type']);
}

// Pagination
$limit = isset($_GET['limit']) ? min(max(1, (int)$_GET['limit']), 100) : 10;
$page  = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $limit;

// Total data wali kelas
$sql_total = "SELECT COUNT(*) AS total
              FROM tb_walas w
              JOIN tb_kelas k ON w.id_kelas = k.id_kelas
              JOIN guru g ON w.id_guru = g.id_guru";
$stmt_total = $conn->prepare($sql_total);
if ($stmt_total === false) {
    die("Query error: " . $conn->error);
}
$stmt_total->execute();
$totalData = (int)$stmt_total->get_result()->fetch_assoc()['total'];
$totalPages = max(1, (int)ceil($totalData / $limit));
$stmt_total->close();

// Ambil data wali kelas dengan join ke kelas & guru (paged)
$sql = "SELECT w.id_walas, k.nama_kelas, g.nama_guru
        FROM tb_walas w
        JOIN tb_kelas k ON w.id_kelas = k.id_kelas
        JOIN guru g ON w.id_guru = g.id_guru
        ORDER BY k.nama_kelas ASC
        LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);
if ($stmt === false) {
    die("Query error: " . $conn->error);
}
$stmt->bind_param('ii', $limit, $offset);
$stmt->execute();
$result = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Data Wali Kelas</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<style>
    /* Card warna berbeda tiap card (dashboard look) */
    .card-walas {
        margin-bottom: 1rem;
        transition: transform 0.2s;
    }
    .card-walas:hover { transform: scale(1.03); }

    .card-body .btn { width: 48%; }

    /* Responsive */
    @media (max-width: 768px) {
        .table-responsive { display: none; }
    }
    @media (min-width: 769px) {
        .card-walas { display: none; }
    }
</style>
</head>
<body class="bg-light">
<div class="container-fluid mt-4">
    <h3 class="mb-3">📋 Data Wali Kelas</h3>

    <?php if ($flash_message): ?>
        <div class="alert alert-<?= htmlspecialchars($flash_type) ?> alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($flash_message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Pagination controls -->
    <form method="GET" class="row g-2 align-items-center mb-3">
        <div class="col-auto">
            <label for="limit" class="form-label">Tampilkan:</label>
        </div>
        <div class="col-auto">
            <select name="limit" id="limit" class="form-select" style="width:auto" onchange="this.form.submit()">
                <?php foreach ([10, 25, 50, 100] as $opt): ?>
                    <option value="<?= $opt ?>" <?= $limit == $opt ? 'selected' : '' ?>><?= $opt ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <input type="hidden" name="page" value="1">
    </form>

    <div class="mb-3 d-flex flex-wrap gap-2">
        <a href="tambah_walas.php" class="btn btn-primary">+ Tambah Wali Kelas</a>
        <a href="../dashboard/admin.php" class="btn btn-secondary">⬅ Kembali</a>
    </div>

    <form action="bulk_walas_action.php" method="POST" id="bulkForm">
        <div class="mb-3">
            <button type="submit" name="hapus_terpilih" class="btn btn-danger" onclick="return confirm('Yakin ingin menghapus data wali kelas yang dipilih? Role guru terkait akan direset menjadi guru biasa.')">
                <i class="bi bi-trash-fill"></i> Hapus Terpilih
            </button>
        </div>
        <!-- TABEL UNTUK DESKTOP -->
        <div class="table-responsive">
            <table class="table table-bordered table-striped align-middle">
                <thead class="table-dark">
                    <tr>
                        <th><input type="checkbox" id="checkAll" class="form-check-input"></th>
                        <th>#</th>
                        <th>Nama Kelas</th>
                        <th>Nama Guru</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($result && $result->num_rows > 0): ?>
                        <?php $no = $offset + 1; while($row = $result->fetch_assoc()): ?>
                            <tr>
                                <td><input type="checkbox" name="ids[]" value="<?= $row['id_walas'] ?>" class="form-check-input walas-checkbox"></td>
                                <td><?= $no++ ?></td>
                                <td><?= htmlspecialchars($row['nama_kelas']) ?></td>
                                <td><?= htmlspecialchars($row['nama_guru']) ?></td>
                                <td>
                                    <a href="edit_walas.php?id=<?= $row['id_walas'] ?>" class="btn btn-sm btn-warning mb-1">✏ Edit</a>
                                    <a href="hapus_walas.php?id=<?= $row['id_walas'] ?>" onclick="return confirm('Yakin ingin menghapus data ini?')" class="btn btn-sm btn-danger mb-1">🗑 Hapus</a>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="5" class="text-center">Belum ada data wali kelas.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </form>

    <!-- Pagination links -->
    <?php
    $url_params = '&limit=' . $limit;
    ?>
    <nav aria-label="Page navigation" class="mt-3">
        <ul class="pagination justify-content-center">
            <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                <a class="page-link" href="?page=<?= $page - 1 ?><?= $url_params ?>" tabindex="-1" aria-disabled="<?= ($page <= 1) ? 'true' : 'false' ?>">Previous</a>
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
                <a class="page-link" href="?page=<?= $page + 1 ?><?= $url_params ?>" aria-disabled="<?= ($page >= $totalPages) ? 'true' : 'false' ?>">Next</a>
            </li>
        </ul>
    </nav>

    <div class="row">
        <?php if ($result && $result->num_rows > 0): ?>
            <?php $result->data_seek(0); while($row = $result->fetch_assoc()): ?>
                <div class="col-12 col-md-6 card-walas">
                    <div class="card card-walas border-primary shadow-sm">
                        <div class="card-body">
                            <h5 class="card-title text-primary"><?= htmlspecialchars($row['nama_kelas']) ?></h5>
                            <p class="card-text"><strong>Wali Kelas:</strong> <?= htmlspecialchars($row['nama_guru']) ?></p>
                            <div class="d-flex justify-content-between">
                                <a href="edit_walas.php?id=<?= $row['id_walas'] ?>" class="btn btn-warning btn-sm">✏ Edit</a>
                                <a href="hapus_walas.php?id=<?= $row['id_walas'] ?>" onclick="return confirm('Yakin ingin menghapus data ini?')" class="btn btn-danger btn-sm">🗑 Hapus</a>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endwhile; ?>
        <?php else: ?>
            <div class="col-12"><p class="text-center">Belum ada data wali kelas.</p></div>
        <?php endif; ?>
    </div>
</div>
<script>
document.getElementById('checkAll').addEventListener('change', function() {
    const checkboxes = document.querySelectorAll('.walas-checkbox');
    for (const checkbox of checkboxes) {
        checkbox.checked = this.checked;
    }
});
</script>
</body>
</html>
