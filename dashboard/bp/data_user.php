<?php
include '../config/koneksi.php';

// Ambil parameter
$limit = isset($_GET['limit']) ? max(1, (int)$_GET['limit']) : 10;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$level_filter = isset($_GET['level']) ? trim($_GET['level']) : '';
$offset = ($page - 1) * $limit;

// Hitung total user (dengan filter pencarian)
$sqlCount = "SELECT COUNT(*) as total FROM tb_user WHERE nama_user LIKE ? OR username LIKE ?";
$stmtCount = $conn->prepare($sqlCount);
$searchLike = "%{$search}%";
$stmtCount->bind_param("ss", $searchLike, $searchLike);
$stmtCount->execute();
$totalUser = $stmtCount->get_result()->fetch_assoc()['total'];
$totalPages = ceil($totalUser / $limit);

// Ambil data user
$sqlData = "SELECT * FROM tb_user WHERE nama_user LIKE ? OR username LIKE ? ORDER BY nama_user ASC LIMIT ? OFFSET ?";
$stmtData = $conn->prepare($sqlData);
$stmtData->bind_param("ssii", $searchLike, $searchLike, $limit, $offset);
$stmtData->execute();
$result = $stmtData->get_result();
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Data User</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
    .card-user { margin-bottom: 1rem; transition: transform 0.2s; }
    .card-user:hover { transform: scale(1.02); }
    .card-body .btn { width: 32%; }

    @media (max-width: 768px) {
        .table-responsive { display: none; }
    }
    @media (min-width: 769px) {
        .card-user { display: none; }
    }
</style>
</head>
<body>
<div class="container mt-4">
    <h3 class="mb-3">📋 Data User</h3>

    <!-- Filter & Search -->
    <form method="GET" class="row g-2 align-items-center mb-3">
        <div class="col-auto">
            <label for="limit" class="form-label">Tampilkan:</label>
        </div>
        <div class="col-auto">
            <select name="limit" id="limit" class="form-select" onchange="this.form.submit()">
                <?php foreach ([10,25,50,100] as $opt): ?>
                    <option value="<?= $opt ?>" <?= $limit==$opt?'selected':'' ?>><?= $opt ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-auto">
            <label for="level" class="form-label">Filter Level:</label>
        </div>
        <div class="col-auto">
            <select name="level" id="level" class="form-select" onchange="this.form.submit()">
                <option value="">Semua Level</option>
                <option value="admin" <?= $level_filter=='admin'?'selected':'' ?>>Admin</option>
                <option value="piket" <?= $level_filter=='piket'?'selected':'' ?>>Piket</option>
                <option value="guru" <?= $level_filter=='guru'?'selected':'' ?>>Guru</option>
                <option value="siswa" <?= $level_filter=='siswa'?'selected':'' ?>>Siswa</option>
                <option value="km" <?= $level_filter=='km'?'selected':'' ?>>KM</option>
                <option value="walas" <?= $level_filter=='walas'?'selected':'' ?>>Walas</option>
                <option value="bk" <?= $level_filter=='bk'?'selected':'' ?>>BK</option>
            </select>
        </div>
        <div class="col-auto ms-auto">
            <input type="text" name="search" class="form-control" placeholder="Cari nama user atau username..."
                   value="<?= htmlspecialchars($search) ?>" onkeydown="if(event.key==='Enter'){this.form.submit()}">
        </div>
        <div class="col-auto">
            <button type="submit" class="btn btn-primary">Cari</button>
        </div>
    </form>

    <div class="mb-3 d-flex flex-wrap gap-2">
        <a href="tambah_user.php" class="btn btn-success">Tambah User</a>
        <a href="../dashboard/admin.php" class="btn btn-secondary">Kembali</a>
    </div>

    <!-- TABEL UNTUK DESKTOP -->
    <div class="table-responsive">
        <table class="table table-bordered table-striped">
            <thead class="table-light">
                <tr>
                    <th>No</th>
                    <th>Nama User</th>
                    <th>Username</th>
                    <th>Level</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if($result->num_rows>0): ?>
                    <?php $no=$offset+1; while($row=$result->fetch_assoc()): ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td><?= htmlspecialchars($row['nama_user']) ?></td>
                            <td><?= htmlspecialchars($row['username']) ?></td>
                            <td><?= htmlspecialchars($row['level']) ?></td>
                            <td>
                                <a href="edit_user.php?id=<?= $row['id_user'] ?>" class="btn btn-sm btn-primary mb-1">Edit</a>
                                <a href="hapus_user.php?id=<?= $row['id_user'] ?>" class="btn btn-sm btn-danger mb-1" onclick="return confirm('Yakin ingin menghapus user ini?')">Hapus</a>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="5" class="text-center">Belum ada data user.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- CARD UNTUK MOBILE -->
    <div class="row">
        <?php if($result->num_rows>0): $result->data_seek(0); while($row=$result->fetch_assoc()): ?>
            <div class="col-12 col-md-6">
                <div class="card card-user border-primary shadow-sm">
                    <div class="card-body">
                        <h5 class="card-title text-primary"><?= htmlspecialchars($row['nama_user']) ?></h5>
                        <p class="card-text"><strong>Username:</strong> <?= htmlspecialchars($row['username']) ?></p>
                        <p class="card-text"><strong>Level:</strong> <?= htmlspecialchars($row['level']) ?></p>
                        <div class="d-flex flex-wrap gap-1">
                            <a href="edit_user.php?id=<?= $row['id_user'] ?>" class="btn btn-primary btn-sm">Edit</a>
                            <a href="hapus_user.php?id=<?= $row['id_user'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Yakin ingin menghapus user ini?')">Hapus</a>
                        </div>
                    </div>
                </div>
            </div>
        <?php endwhile; else: ?>
            <div class="col-12"><p class="text-center">Belum ada data user.</p></div>
        <?php endif; ?>
    </div>

    <!-- Pagination -->
    <?php if($totalPages>1): ?>
    <nav>
        <ul class="pagination justify-content-center">
            <?php
            $start = max(1, $page-2);
            $end = min($totalPages, $page+2);

            $paginationParams = http_build_query([
                'limit' => $limit,
                'search' => $search,
                'level' => $level_filter
            ]);

            if($page>1) echo '<li class="page-item"><a class="page-link" href="?page='.($page-1).'&'.$paginationParams.'">&laquo;</a></li>';

            for($i=$start;$i<=$end;$i++){
                echo '<li class="page-item '.($i==$page?'active':'').'"><a class="page-link" href="?page='.$i.'&'.$paginationParams.'">'.$i.'</a></li>';
            }

            if($page<$totalPages) echo '<li class="page-item"><a class="page-link" href="?page='.($page+1).'&'.$paginationParams.'">&raquo;</a></li>';
            ?>
        </ul>
    </nav>
    <?php endif; ?>
</div>
</body>
</html>
