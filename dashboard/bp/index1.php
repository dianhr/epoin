<?php
session_start();
include '../../config/koneksi.php';

// Proteksi role: hanya BK atau Admin
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['bk', 'admin'])) {
    header("Location: ../../login.php");
    exit;
}

$nama_user = $_SESSION['nama_user'] ?? 'Pengguna';

// ===================== FILTER =====================
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$filterKelas = isset($_GET['kelas']) ? (int)$_GET['kelas'] : 0;
$limit = 25;

// ===================== DATA STATS =====================
// 1. Total Siswa
$total_siswa_query = $conn->query("SELECT COUNT(*) as total FROM tb_siswa");
$total_siswa = $total_siswa_query->fetch_assoc()['total'] ?? 0;

// 2. Perlu Intervensi (poin > 20 ATAU alfa >= 5 hari berturut-turut)
$intervensi_query = "
    SELECT id_siswa FROM poin GROUP BY id_siswa HAVING SUM(poin) > 20
    UNION
    SELECT id_siswa FROM (
        SELECT id_siswa, DATE_SUB(tanggal, INTERVAL ROW_NUMBER() OVER (PARTITION BY id_siswa ORDER BY tanggal) DAY) as date_group
        FROM absensi
        WHERE status = 'Alfa'
    ) as sub
    GROUP BY id_siswa, date_group
    HAVING COUNT(*) >= 5
";
$res_intervensi = $conn->query($intervensi_query);
$intervensi_ids = [];
if ($res_intervensi) {
    while ($row = $res_intervensi->fetch_assoc()) {
        $intervensi_ids[] = $row['id_siswa'];
    }
} else {
    // Fallback jika query window function gagal (misal: MySQL versi lama)
    $res_intervensi_fallback = $conn->query("SELECT id_siswa FROM poin GROUP BY id_siswa HAVING SUM(poin) > 20");
    if ($res_intervensi_fallback) {
        while ($row = $res_intervensi_fallback->fetch_assoc()) {
            $intervensi_ids[] = $row['id_siswa'];
        }
    }
}
$jumlah_intervensi = count(array_unique($intervensi_ids));

// 3. Perlu Perhatian (0 < poin <= 20 ATAU alfa >= 3 hari berturut-turut)
$perhatian_query = "
    SELECT id_siswa FROM poin GROUP BY id_siswa HAVING SUM(poin) > 0 AND SUM(poin) <= 20
    UNION
    SELECT id_siswa FROM (
        SELECT id_siswa, DATE_SUB(tanggal, INTERVAL ROW_NUMBER() OVER (PARTITION BY id_siswa ORDER BY tanggal) DAY) as date_group
        FROM absensi
        WHERE status = 'Alfa'
    ) as sub
    GROUP BY id_siswa, date_group
    HAVING COUNT(*) >= 3
";
$res_perhatian = $conn->query($perhatian_query);
$perhatian_ids = [];
if ($res_perhatian) {
    while ($row = $res_perhatian->fetch_assoc()) {
        // Jangan masukkan jika sudah masuk kategori intervensi
        if (!in_array($row['id_siswa'], $intervensi_ids)) {
            $perhatian_ids[] = $row['id_siswa'];
        }
    }
}
$jumlah_perhatian = count(array_unique($perhatian_ids));

// 4. Kondisi Normal
$jumlah_normal = $total_siswa - $jumlah_intervensi - $jumlah_perhatian;

$stats = ['total_siswa' => $total_siswa, 'perlu_perhatian' => $jumlah_perhatian, 'perlu_intervensi' => $jumlah_intervensi, 'kondisi_normal' => $jumlah_normal];

// ===================== DAFTAR KELAS =====================
$kelasOptions = [];
$resK = $conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas ASC");
if ($resK) {
    while ($row = $resK->fetch_assoc()) {
        $kelasOptions[] = $row;
    }
}

// ===================== DATA SISWA BERMASALAH =====================
$siswaBermasalah = [];
$sql = "
    SELECT
        s.id_siswa,
        s.nama_siswa,
        k.nama_kelas,
        COALESCE(p.total_poin, 0) AS poin_pelanggaran,
        COALESCE(a.alfa, 0) AS total_alfa,
        COALESCE(a.izin, 0) AS total_izin,
        COALESCE(a.sakit, 0) AS total_sakit,
        (COALESCE(p.total_poin, 0) + (COALESCE(a.alfa, 0) * 2) + COALESCE(a.izin, 0)) AS total_poin_gabungan
    FROM tb_siswa s
    JOIN tb_kelas k ON s.id_kelas = k.id_kelas
    LEFT JOIN (
        SELECT id_siswa, SUM(poin) AS total_poin
        FROM poin
        GROUP BY id_siswa
    ) p ON s.id_siswa = p.id_siswa
    LEFT JOIN (
        SELECT id_siswa,
            SUM(CASE WHEN status = 'Alfa' THEN 1 ELSE 0 END) as alfa,
            SUM(CASE WHEN status = 'Izin' THEN 1 ELSE 0 END) as izin,
            SUM(CASE WHEN status = 'Sakit' THEN 1 ELSE 0 END) as sakit
        FROM absensi
        GROUP BY id_siswa
    ) a ON s.id_siswa = a.id_siswa
    WHERE (COALESCE(p.total_poin, 0) > 0 OR COALESCE(a.alfa, 0) > 0)
";

$params = [];
$types = '';

if ($search) {
    $sql .= " AND s.nama_siswa LIKE ?";
    $params[] = "%$search%";
    $types .= 's';
}
if ($filterKelas) {
    $sql .= " AND s.id_kelas = ?";
    $params[] = $filterKelas;
    $types .= 'i';
}

$sql .= " ORDER BY total_poin_gabungan DESC LIMIT ?";
$params[] = $limit;
$types .= 'i';

$stmt = $conn->prepare($sql);
if ($stmt) {
    if (!empty($types)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $siswaBermasalah[] = $row;
    }
    $stmt->close();
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Dashboard Bimbingan Konseling (BK)</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        .stats-card i { font-size: 3rem; opacity: 0.3; }
        .stats-card .display-4 { font-weight: 700; }
    </style>
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm">
    <div class="container-fluid">
        <a class="navbar-brand" href="index.php"><i class="bi bi-heart-pulse-fill"></i> Dashboard BK</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#bkNavbar" aria-controls="bkNavbar" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="bkNavbar">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <li class="nav-item">
                    <a class="nav-link" href="input_catatan.php"><i class="bi bi-pencil-square"></i> Input Catatan</a>
                </li>
            </ul>
            <div class="d-flex align-items-center">
                <span class="navbar-text me-3 d-none d-lg-inline">
                    Selamat datang, <?= htmlspecialchars($nama_user) ?>
                </span>
                <a href="../../logout.php" class="btn btn-danger btn-sm"><i class="bi bi-box-arrow-right"></i> Logout</a>
            </div>
        </div>
    </div>
</nav>

<div class="container mt-4">
    
    <!-- STATS CARDS -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card stats-card text-white bg-primary">
                <div class="card-body d-flex justify-content-between align-items-center">
                    <div>
                        <h5 class="card-title">Total Siswa</h5>
                        <p class="display-4"><?= number_format($stats['total_siswa'] ?? 0) ?></p>
                    </div>
                    <i class="bi bi-people-fill"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stats-card text-white bg-success">
                <div class="card-body d-flex justify-content-between align-items-center">
                    <div>
                        <h5 class="card-title">Kondisi Normal</h5>
                        <p class="display-4"><?= number_format($stats['kondisi_normal'] ?? 0) ?></p>
                    </div>
                    <i class="bi bi-person-check-fill"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stats-card text-white bg-warning">
                <div class="card-body d-flex justify-content-between align-items-center">
                    <div>
                        <h5 class="card-title">Perlu Perhatian</h5>
                        <p class="display-4"><?= number_format($stats['perlu_perhatian'] ?? 0) ?></p>
                    </div>
                    <i class="bi bi-person-exclamation"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stats-card text-white bg-danger">
                <div class="card-body d-flex justify-content-between align-items-center">
                    <div>
                        <h5 class="card-title">Perlu Intervensi</h5>
                        <p class="display-4"><?= number_format($stats['perlu_intervensi'] ?? 0) ?></p>
                    </div>
                    <i class="bi bi-person-x-fill"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- MAIN CONTENT -->
    <div class="card">
        <div class="card-header">
            <h4 class="mb-0"><i class="bi bi-people-fill"></i> Daftar Siswa dengan Poin Tertinggi</h4>
        </div>
        <div class="card-body">
            <!-- Filter Form -->
            <form method="GET" class="row g-3 mb-3">
                <div class="col-md-6">
                    <input type="text" name="search" class="form-control" placeholder="Cari nama siswa..." value="<?= htmlspecialchars($search) ?>">
                </div>
                <div class="col-md-4">
                    <select name="kelas" class="form-select">
                        <option value="0">Semua Kelas</option>
                        <?php foreach ($kelasOptions as $k): ?>
                            <option value="<?= $k['id_kelas'] ?>" <?= $filterKelas == $k['id_kelas'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($k['nama_kelas']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100"><i class="bi bi-search"></i> Cari</button>
                </div>
            </form>

            <!-- Table -->
            <div class="table-responsive">
                <table class="table table-striped table-hover">
                    <thead class="table-dark">
                        <tr>
                            <th>No</th>
                            <th>Nama Siswa</th>
                            <th>Kelas</th>
                            <th class="text-center">Total Poin</th>
                            <th class="text-center">Detail Poin</th>
                            <th class="text-center">Detail Absensi</th>
                            <th class="text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($siswaBermasalah)): ?>
                            <tr><td colspan="7" class="text-center py-4">Tidak ada data siswa yang perlu ditangani.</td></tr>
                        <?php else: ?>
                            <?php $no = 1; foreach ($siswaBermasalah as $s): ?>
                            <tr>
                                <td><?= $no++ ?></td>
                                <td><?= htmlspecialchars($s['nama_siswa']) ?></td>
                                <td><?= htmlspecialchars($s['nama_kelas']) ?></td>
                                <td class="text-center fw-bold fs-5">
                                    <span class="badge bg-dark"><?= $s['total_poin_gabungan'] ?></span>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-danger">Pelanggaran: <?= $s['poin_pelanggaran'] ?></span>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-warning text-dark">Izin: <?= $s['total_izin'] ?></span>
                                    <span class="badge bg-info">Sakit: <?= $s['total_sakit'] ?></span>
                                    <span class="badge bg-danger">Alfa: <?= $s['total_alfa'] ?></span>
                                </td>
                                <td class="text-center">
                                    <a href="detail_siswa.php?id=<?= $s['id_siswa'] ?>" class="btn btn-sm btn-outline-primary">
                                        <i class="bi bi-eye-fill"></i> Lihat Detail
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

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>