<?php
session_start();
include '../config/koneksi.php';

// Proteksi role walas
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'walas') {
    header("Location: ../login.php");
    exit;
}

// Ambil ID siswa & kelas dari URL
$id_siswa = isset($_GET['id_siswa']) ? (int)$_GET['id_siswa'] : 0;
$id_kelas = isset($_GET['id_kelas']) ? (int)$_GET['id_kelas'] : 0;
if (!$id_siswa || !$id_kelas) {
    echo "<script>alert('Parameter tidak valid'); window.location='kelas_siswa.php?id_kelas=$id_kelas';</script>";
    exit;
}

// Ambil data siswa
$stmtSiswa = $conn->prepare("SELECT nama_siswa FROM tb_siswa WHERE id_siswa = ?");
$stmtSiswa->bind_param("i", $id_siswa);
$stmtSiswa->execute();
$resultSiswa = $stmtSiswa->get_result();
if ($siswa = $resultSiswa->fetch_assoc()) {
    $nama_siswa = $siswa['nama_siswa'];
} else {
    echo "<script>alert('Siswa tidak ditemukan'); window.location='kelas_siswa.php?id_kelas=$id_kelas';</script>";
    exit;
}
$stmtSiswa->close();

// Tanggal absensi
$tanggal = date('Y-m-d');

// Proses submit form
if (isset($_POST['submit'])) {
    $status = $_POST['status'] ?? 'hadir';

    // Cek apakah sudah ada absensi hari ini
    $stmtCheck = $conn->prepare("SELECT * FROM absensi WHERE id_siswa = ? AND tanggal = ?");
    $stmtCheck->bind_param("is", $id_siswa, $tanggal);
    $stmtCheck->execute();
    $stmtCheck->store_result();

    if ($stmtCheck->num_rows > 0) {
        // Update
        $stmtUpdate = $conn->prepare("UPDATE absensi SET status = ? WHERE id_siswa = ? AND tanggal = ?");
        $stmtUpdate->bind_param("sis", $status, $id_siswa, $tanggal);
        $stmtUpdate->execute();
        $stmtUpdate->close();
        $msg = "Absensi berhasil diupdate.";
    } else {
        // Insert
        $stmtInsert = $conn->prepare("INSERT INTO absensi (id_siswa, tanggal, status) VALUES (?, ?, ?)");
        $stmtInsert->bind_param("iss", $id_siswa, $tanggal, $status);
        $stmtInsert->execute();
        $stmtInsert->close();
        $msg = "Absensi berhasil disimpan.";
    }
    $stmtCheck->close();

    echo "<script>alert('$msg'); window.location='kelas_siswa.php?id_kelas=$id_kelas';</script>";
    exit;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Absensi <?= htmlspecialchars($nama_siswa) ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
</head>
<body class="container py-4">
    <h3>Absensi Siswa: <?= htmlspecialchars($nama_siswa) ?> (<?= $tanggal ?>)</h3>
    <form method="POST" class="mt-3">
        <div class="mb-3">
            <label>Status Absensi:</label><br>
            <?php 
            $options = ['hadir'=>'Hadir', 'izin'=>'Izin', 'sakit'=>'Sakit'];
            foreach($options as $val => $label):
                // cek status hari ini
                $checked = '';
                $stmtCek = $conn->prepare("SELECT status FROM absensi WHERE id_siswa = ? AND tanggal = ?");
                $stmtCek->bind_param("is", $id_siswa, $tanggal);
                $stmtCek->execute();
                $res = $stmtCek->get_result();
                if ($row = $res->fetch_assoc()) {
                    if ($row['status'] == $val) $checked = 'checked';
                } elseif ($val == 'hadir') {
                    $checked = 'checked'; // default hadir
                }
                $stmtCek->close();
            ?>
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="radio" name="status" value="<?= $val ?>" <?= $checked ?>>
                    <label class="form-check-label"><?= $label ?></label>
                </div>
            <?php endforeach; ?>
        </div>
        <button type="submit" name="submit" class="btn btn-primary">Simpan</button>
        <a href="kelas_siswa.php?id_kelas=<?= $id_kelas ?>" class="btn btn-secondary">Kembali</a>
    </form>
</body>
</html>
