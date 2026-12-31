<?php
session_start();
include '../config/koneksi.php';

// Proteksi role: hanya walas
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'walas') {
    header("Location: ../login.php");
    exit;
}

// Ambil id_siswa dari parameter
$id_siswa = isset($_GET['id_siswa']) ? (int)$_GET['id_siswa'] : 0;
if (!$id_siswa) die("ID siswa tidak valid.");

// Ambil data siswa
$stmtSiswa = $conn->prepare("SELECT s.nama_siswa, s.nis, s.id_kelas, k.nama_kelas 
                             FROM tb_siswa s
                             JOIN tb_kelas k ON s.id_kelas = k.id_kelas
                             WHERE s.id_siswa = ?");
$stmtSiswa->bind_param("i", $id_siswa);
$stmtSiswa->execute();
$siswa = $stmtSiswa->get_result()->fetch_assoc();
$stmtSiswa->close();
if (!$siswa) die("Data siswa tidak ditemukan.");

// Ambil tanggal (default hari ini)
$tanggal = isset($_POST['tanggal']) ? $_POST['tanggal'] : date('Y-m-d');

// Simpan absensi jika submit
if (isset($_POST['status'])) {
    $status = $_POST['status'];
    $stmtCheck = $conn->prepare("SELECT * FROM absensi WHERE id_siswa=? AND tanggal=?");
    $stmtCheck->bind_param("is", $id_siswa, $tanggal);
    $stmtCheck->execute();
    $stmtCheck->store_result();
    if ($stmtCheck->num_rows>0) {
        $stmtUpdate = $conn->prepare("UPDATE absensi SET status=? WHERE id_siswa=? AND tanggal=?");
        $stmtUpdate->bind_param("sis", $status, $id_siswa, $tanggal);
        $stmtUpdate->execute();
        $stmtUpdate->close();
        $msg="Absensi diperbarui.";
    } else {
        $stmtInsert = $conn->prepare("INSERT INTO absensi(id_siswa,tanggal,status) VALUES(?,?,?)");
        $stmtInsert->bind_param("iss", $id_siswa, $tanggal, $status);
        $stmtInsert->execute();
        $stmtInsert->close();
        $msg="Absensi berhasil disimpan.";
    }
    $stmtCheck->close();
}

// Ambil status hari ini jika ada
$stmtStatus = $conn->prepare("SELECT status FROM absensi WHERE id_siswa=? AND tanggal=?");
$stmtStatus->bind_param("is",$id_siswa,$tanggal);
$stmtStatus->execute();
$current_status = $stmtStatus->get_result()->fetch_assoc()['status'] ?? '';
$stmtStatus->close();

// Warna tombol
$status_colors = [
    'Hadir'=>'success',
    'Izin'=>'warning',
    'Sakit'=>'primary',
    'Alfa'=>'danger'
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Absensi <?= htmlspecialchars($siswa['nama_siswa']) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
.btn-status { min-width: 90px; margin: 5px 0; font-weight: bold; }
</style>
</head>
<body>
<div class="container py-3">

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4>Absensi Siswa</h4>
        <a href="kelas_siswa.php?id_kelas=<?= $siswa['id_kelas'] ?>" class="btn btn-secondary btn-sm">⬅ Kembali</a>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <h5 class="card-title"><?= htmlspecialchars($siswa['nama_siswa']) ?> (<?= htmlspecialchars($siswa['nis']) ?>)</h5>
            <p class="card-text">Kelas: <?= htmlspecialchars($siswa['nama_kelas']) ?></p>
        </div>
    </div>

    <?php if(isset($msg)): ?>
        <div class="alert alert-success"><?= $msg ?></div>
    <?php endif; ?>

    <form method="POST">
        <div class="mb-3">
            <label for="tanggal" class="form-label">Tanggal</label>
            <input type="date" id="tanggal" name="tanggal" class="form-control" value="<?= htmlspecialchars($tanggal) ?>" required>
        </div>

        <div class="d-grid gap-2">
            <?php foreach($status_colors as $key=>$color): ?>
                <button type="submit" name="status" value="<?= $key ?>" 
                    class="btn btn-<?= $color ?> btn-status <?= $current_status==$key?'active':'' ?>">
                    <?= $key ?>
                </button>
            <?php endforeach; ?>
        </div>
    </form>

</div>
</body>
</html>
