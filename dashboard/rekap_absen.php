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

$stmtUser = $conn->prepare("SELECT u.nama_user, u.username, w.id_walas 
                            FROM tb_user u
                            LEFT JOIN tb_walas w ON u.id_guru = w.id_guru
                            WHERE u.id_user = ?");
$stmtUser->bind_param("i", $id_user);
$stmtUser->execute();
$resultUser = $stmtUser->get_result();
$user = $resultUser->fetch_assoc();
$stmtUser->close();

// Ambil kelas yang diwalasi
$kelas = [];
if (!empty($user['id_walas'])) {
    $stmtKelas = $conn->prepare("SELECT k.id_kelas, k.nama_kelas 
                                 FROM tb_kelas k
                                 JOIN tb_walas w ON k.id_kelas = w.id_kelas
                                 WHERE w.id_walas = ?");
    $stmtKelas->bind_param("i", $user['id_walas']);
    $stmtKelas->execute();
    $resultKelas = $stmtKelas->get_result();
    while ($row = $resultKelas->fetch_assoc()) {
        $kelas[] = $row;
    }
    $stmtKelas->close();
}

// Ambil data absensi hari ini
$tanggal_hari_ini = date('Y-m-d');
$kelas_absen = [];
if (!empty($kelas)) {
    $in_clause = implode(',', array_column($kelas, 'id_kelas'));
    $query = "SELECT DISTINCT k.id_kelas 
              FROM absensi a
              JOIN tb_siswa s ON a.id_siswa = s.id_siswa
              JOIN tb_kelas k ON s.id_kelas = k.id_kelas
              WHERE a.tanggal = '$tanggal_hari_ini' AND k.id_kelas IN ($in_clause)";
    $result = $conn->query($query);
    while ($row = $result->fetch_assoc()) {
        $kelas_absen[] = $row['id_kelas'];
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Dashboard Wali Kelas - Rekap Absensi</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
</head>
<body class="container py-4">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3>Selamat datang, <?= htmlspecialchars($user['nama_user']) ?> (Wali Kelas)</h3>
        <a href="../logout.php" class="btn btn-secondary btn-sm">Logout</a>
    </div>

    <?php if (!empty($kelas)): ?>
        <h5>Daftar Kelas yang Anda Walasi:</h5>
        <table class="table table-bordered table-striped">
            <thead class="table-dark">
                <tr>
                    <th style="width:60px">#</th>
                    <th>Nama Kelas</th>
                    <th style="width:120px">Status Absen Hari Ini</th>
                    <th style="width:150px">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php $no=1; foreach ($kelas as $k): ?>
                <?php $sudah_absen = in_array($k['id_kelas'], $kelas_absen); ?>
                <tr>
                    <td><?= $no++; ?></td>
                    <td><?= htmlspecialchars($k['nama_kelas']) ?></td>
                    <td class="text-center">
                        <input type="checkbox" <?= $sudah_absen ? 'checked' : '' ?> disabled>
                        <?= $sudah_absen ? '<span class="text-success">Sudah</span>' : '<span class="text-danger">Belum</span>' ?>
                    </td>
                    <td>
                        <a href="kelas_siswa.php?id_kelas=<?= $k['id_kelas'] ?>" class="btn btn-sm btn-primary">
                            Lihat Siswa
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <div class="alert alert-warning">Belum ada kelas yang Anda walasi. Hubungi admin.</div>
    <?php endif; ?>

</body>
</html>
