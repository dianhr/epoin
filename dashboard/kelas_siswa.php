<?php
session_start();
include '../config/koneksi.php';

// Proteksi role: hanya walas
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'walas') {
    header("Location: ../login.php");
    exit;
}

// Ambil data user walas
$id_user = $_SESSION['id_user'] ?? 0;
$stmtUser = $conn->prepare("
    SELECT u.nama_user, u.username, w.id_walas, w.id_kelas
    FROM tb_user u
    LEFT JOIN tb_walas w ON u.id_guru = w.id_guru
    WHERE u.id_user = ?
");
$stmtUser->bind_param("i", $id_user);
$stmtUser->execute();
$resultUser = $stmtUser->get_result();
$user = $resultUser->fetch_assoc();
$stmtUser->close();

// Pastikan walas punya kelas
$id_kelas = $user['id_kelas'] ?? 0;
if (!$id_kelas) {
    die("<div class='alert alert-warning'>Data kelas tidak ditemukan untuk akun walas ini.</div>");
}

// Ambil tanggal filter
$tanggal = isset($_GET['tanggal']) ? $_GET['tanggal'] : date('Y-m-d');

// Ambil siswa di kelas
$stmtSiswa = $conn->prepare("
    SELECT s.id_siswa, s.nama_siswa, s.nis
    FROM tb_siswa s
    WHERE s.id_kelas = ?
    ORDER BY s.nama_siswa ASC
");
$stmtSiswa->bind_param("i", $id_kelas);
$stmtSiswa->execute();
$resultSiswa = $stmtSiswa->get_result();
$siswa = [];
while ($row = $resultSiswa->fetch_assoc()) {
    $siswa[] = $row;
}
$stmtSiswa->close();

// Ambil nama kelas
$stmtKelas = $conn->prepare("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = ?");
$stmtKelas->bind_param("i", $id_kelas);
$stmtKelas->execute();
$nama_kelas = $stmtKelas->get_result()->fetch_assoc()['nama_kelas'];
$stmtKelas->close();

// Ambil status absensi siswa sesuai tanggal
$absensi = [];
$stmtAbsen = $conn->prepare("
    SELECT id_siswa, status 
    FROM absensi 
    WHERE id_siswa IN (SELECT id_siswa FROM tb_siswa WHERE id_kelas = ?) 
    AND tanggal = ?
");
$stmtAbsen->bind_param("is", $id_kelas, $tanggal);
$stmtAbsen->execute();
$resultAbsen = $stmtAbsen->get_result();
while ($row = $resultAbsen->fetch_assoc()) {
    $absensi[$row['id_siswa']] = $row['status'];
}
$stmtAbsen->close();

// Ambil rekap kumulatif absensi semua siswa
$rekap = [];
$stmtRekap = $conn->prepare("
    SELECT id_siswa, status, COUNT(*) as jumlah
    FROM absensi
    WHERE id_siswa IN (SELECT id_siswa FROM tb_siswa WHERE id_kelas = ?)
    GROUP BY id_siswa, status
");
$stmtRekap->bind_param("i", $id_kelas);
$stmtRekap->execute();
$resultRekap = $stmtRekap->get_result();
while ($row = $resultRekap->fetch_assoc()) {
    $rekap[$row['id_siswa']][$row['status']] = $row['jumlah'];
}
$stmtRekap->close();
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Siswa Kelas <?= htmlspecialchars($nama_kelas) ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
.status-icon { margin-right: 5px; }
@media (max-width: 768px) {
    /* Hide table on small devices */
    .table-responsive { display: none; }
    .card-siswa { margin-bottom: 1rem; }
}
@media (min-width: 769px) {
    /* Hide cards on large devices */
    .card-siswa { display: none; }
}
</style>
</head>
<body>
    
<div class="container mt-4">
    <h3>Kelas: <?= htmlspecialchars($nama_kelas) ?></h3>
    <p>Selamat datang, <?= htmlspecialchars($user['nama_user']) ?> (Wali Kelas)</p>
     
    
    <div class="d-flex mb-3">
    <!-- Tombol Kembali -->
    <a href="walas.php" class="btn btn-secondary btn-sm me-2">⬅ Kembali</a>

    <!-- Form Filter Tanggal -->
    <form class="row g-2 me-2" method="GET">
        <div class="col-auto">
            <input type="date" name="tanggal" value="<?= htmlspecialchars($tanggal) ?>" class="form-control" onchange="this.form.submit()">
        </div>
    </form>

    <!-- Tombol Export Excel -->
    <form method="POST" action="kelas_siswa_export.php">
        <input type="hidden" name="id_kelas" value="<?= $id_kelas ?>">
        <input type="hidden" name="tanggal" value="<?= htmlspecialchars($tanggal) ?>">
        <button type="submit" class="btn btn-success btn-sm">📥 Export Excel</button>
    </form>
</div>


    <!-- TABEL UNTUK LAPTOP / DESKTOP -->
    <div class="table-responsive">
    <table class="table table-bordered table-striped">
        <thead class="table-light">
            <tr>
                <th>No</th>
                <th>Nama / NIS</th>
                <th>Status Hari Ini</th>
                <th>Rekap Kumulatif</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
        <?php if (!empty($siswa)): ?>
            <?php $no = 1; foreach ($siswa as $row): ?>
            <tr>
                <td><?= $no++ ?></td>
                <td><?= htmlspecialchars($row['nama_siswa']) ?> <br><small><?= htmlspecialchars($row['nis']) ?></small></td>
                <td>
                    <?php 
                    if(isset($absensi[$row['id_siswa']])){
                        $status = $absensi[$row['id_siswa']];
                        switch($status){
                            case 'Hadir': $badgeClass='bg-success'; $icon='✅'; break;
                            case 'Izin': $badgeClass='bg-warning text-dark'; $icon='✋'; break;
                            case 'Sakit': $badgeClass='bg-primary text-white'; $icon='💊'; break;
                            case 'Alfa': $badgeClass='bg-danger text-white'; $icon='❌'; break;
                            default: $badgeClass='bg-secondary'; $icon=''; 
                        }
                        echo "<span class='badge $badgeClass'><span class='status-icon'>$icon</span>$status</span>";
                    } else {
                        echo "<span class='badge bg-secondary'>Belum Absen</span>";
                    }
                    ?>
                </td>
                <td>
                    <span class="text-success">H: <?= $rekap[$row['id_siswa']]['Hadir'] ?? 0 ?></span>,
                    <span class="text-warning">I: <?= $rekap[$row['id_siswa']]['Izin'] ?? 0 ?></span>,
                    <span class="text-primary">S: <?= $rekap[$row['id_siswa']]['Sakit'] ?? 0 ?></span>,
                    <span class="text-danger">A: <?= $rekap[$row['id_siswa']]['Alfa'] ?? 0 ?></span>
                </td>
                <td>
                    <a href="absensi_siswa.php?id_siswa=<?= $row['id_siswa'] ?>" class="btn btn-sm btn-primary">Absensi</a>
                    <a href="poin_siswa.php?id_siswa=<?= $row['id_siswa'] ?>" class="btn btn-sm btn-warning">Poin</a>
                    <a href="rekap_absen.php?id_siswa=<?= $row['id_siswa'] ?>" class="btn btn-sm btn-info">Rekap</a>
                </td>
            </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr><td colspan="5" class="text-center">Belum ada siswa di kelas ini.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    </div>

    <!-- CARD UNTUK MOBILE / HP -->
    <?php foreach($siswa as $row): ?>
    <div class="card card-siswa">
        <div class="card-body">
            <h5 class="card-title"><?= htmlspecialchars($row['nama_siswa']) ?> <small class="text-muted">(<?= htmlspecialchars($row['nis']) ?>)</small></h5>
            <p>
                Status Hari Ini: 
                <?php 
                if(isset($absensi[$row['id_siswa']])){
                    $status = $absensi[$row['id_siswa']];
                    switch($status){
                        case 'Hadir': $badgeClass='bg-success'; $icon='✅'; break;
                        case 'Izin': $badgeClass='bg-warning text-dark'; $icon='✋'; break;
                        case 'Sakit': $badgeClass='bg-primary text-white'; $icon='💊'; break;
                        case 'Alfa': $badgeClass='bg-danger text-white'; $icon='❌'; break;
                        default: $badgeClass='bg-secondary'; $icon=''; 
                    }
                    echo "<span class='badge $badgeClass'><span class='status-icon'>$icon</span>$status</span>";
                } else {
                    echo "<span class='badge bg-secondary'>Belum Absen</span>";
                }
                ?>
            </p>
            <p>
                Rekap: 
                <span class="text-success">H: <?= $rekap[$row['id_siswa']]['Hadir'] ?? 0 ?></span>,
                <span class="text-warning">I: <?= $rekap[$row['id_siswa']]['Izin'] ?? 0 ?></span>,
                <span class="text-primary">S: <?= $rekap[$row['id_siswa']]['Sakit'] ?? 0 ?></span>,
                <span class="text-danger">A: <?= $rekap[$row['id_siswa']]['Alfa'] ?? 0 ?></span>
            </p>
            <a href="absensi_siswa.php?id_siswa=<?= $row['id_siswa'] ?>" class="btn btn-sm btn-primary">Absensi</a>
            <a href="poin_siswa.php?id_siswa=<?= $row['id_siswa'] ?>" class="btn btn-sm btn-warning">Poin</a>
            <a href="rekap_absen.php?id_siswa=<?= $row['id_siswa'] ?>" class="btn btn-sm btn-info">Rekap</a>
        </div>
    </div>
    <?php endforeach; ?>

</div>
</body>
</html>
