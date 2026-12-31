<?php
session_start();
include '../../config/koneksi.php';

// Cek apakah user sudah login dan levelnya admin/guru/walas
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['admin', 'guru', 'walas'])) {
    header('Location: ../login.php');
    exit;
}

// Cek apakah tabel nilai_harian ada, jika tidak redirect
$check_table = mysqli_query($conn, "SHOW TABLES LIKE 'nilai_harian'");
if (mysqli_num_rows($check_table) == 0) {
    $_SESSION['error'] = "Tabel nilai_harian belum tersedia";
    header('Location: index.php');
    exit;
}

// Cek apakah ada id yang dikirim
if (!isset($_GET['id'])) {
    header('Location: index.php');
    exit;
}

$id = intval($_GET['id']);

// Ambil data nilai yang akan diedit
$query = "SELECT * FROM nilai_harian WHERE id_nilai = ?";
$stmt = mysqli_prepare($conn, $query);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $nilai = mysqli_fetch_assoc($result);
} else {
    $nilai = null;
}

if (!$nilai) {
    header('Location: index.php');
    exit;
}

// Proses form edit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_siswa = $_POST['id_siswa'];
    $id_mapel = $_POST['id_mapel'];
    $id_guru = $_SESSION['id_guru'] ?? $_POST['id_guru'];
    $tanggal = $_POST['tanggal'];
    $nilai_val = floatval($_POST['nilai']);
    $keterangan = trim((string)($_POST['keterangan'] ?? ''));

    if ($nilai_val < 0 || $nilai_val > 100) {
        $error = "Nilai harus berada antara 0 sampai 100.";
    } else {
        $update_query = "UPDATE nilai_harian SET id_siswa=?, id_mapel=?, id_guru=?, tanggal=?, nilai=?, keterangan=? WHERE id_nilai=?";
        $stmt = mysqli_prepare($conn, $update_query);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "iiisdsi", $id_siswa, $id_mapel, $id_guru, $tanggal, $nilai_val, $keterangan, $id);
            if (mysqli_stmt_execute($stmt)) {
                $_SESSION['success'] = "Nilai harian berhasil diperbarui";
                header('Location: index.php');
                exit;
            } else {
                $error = "Gagal memperbarui nilai: " . mysqli_error($conn);
            }
        } else {
            $error = "Gagal mempersiapkan query: " . mysqli_error($conn);
        }
    }
}

// Ambil data untuk dropdown dengan pengecekan error (gunakan tabel yang benar: tb_siswa, mapel, guru)
$siswa_list = [];
$result_siswa = mysqli_query($conn, "SELECT * FROM tb_siswa ORDER BY nama_siswa");
if ($result_siswa) {
    $siswa_list = mysqli_fetch_all($result_siswa, MYSQLI_ASSOC);
}

$mapel_list = [];
$result_mapel = mysqli_query($conn, "SELECT * FROM mapel ORDER BY nama_mapel");
if ($result_mapel) {
    $mapel_list = mysqli_fetch_all($result_mapel, MYSQLI_ASSOC);
}

$guru_list = [];
$result_guru = mysqli_query($conn, "SELECT * FROM guru ORDER BY nama_guru");
if ($result_guru) {
    $guru_list = mysqli_fetch_all($result_guru, MYSQLI_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Edit Nilai Harian</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Edit Nilai Harian</h2>
        <a href="index.php" class="btn btn-secondary">Kembali</a>
    </div>

    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card">
                <div class="card-body">
                    <?php if (isset($error)): ?>
                        <div class="alert alert-danger"><?= $error ?></div>
                    <?php endif; ?>
                    <form method="POST">
                        <div class="mb-3">
                            <label class="form-label">Siswa</label>
                            <select name="id_siswa" class="form-select" required>
                                <option value="">Pilih Siswa</option>
                                <?php foreach ($siswa_list as $siswa): ?>
                                    <option value="<?= $siswa['id_siswa'] ?>" <?= $nilai['id_siswa'] == $siswa['id_siswa'] ? 'selected' : '' ?>><?= htmlspecialchars($siswa['nama_siswa']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Mata Pelajaran</label>
                            <select name="id_mapel" class="form-select" required>
                                <option value="">Pilih Mata Pelajaran</option>
                                <?php foreach ($mapel_list as $mapel): ?>
                                    <option value="<?= $mapel['id_mapel'] ?>" <?= $nilai['id_mapel'] == $mapel['id_mapel'] ? 'selected' : '' ?>><?= htmlspecialchars($mapel['nama_mapel']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php if ($_SESSION['level'] === 'admin'): ?>
                        <div class="mb-3">
                            <label class="form-label">Guru</label>
                            <select name="id_guru" class="form-select" required>
                                <option value="">Pilih Guru</option>
                                <?php foreach ($guru_list as $guru): ?>
                                    <option value="<?= $guru['id_guru'] ?>" <?= $nilai['id_guru'] == $guru['id_guru'] ? 'selected' : '' ?>><?= htmlspecialchars($guru['nama_guru']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>
                        <div class="mb-3">
                            <label class="form-label">Tanggal</label>
                            <input type="date" name="tanggal" class="form-control" required value="<?= htmlspecialchars($nilai['tanggal']) ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Nilai</label>
                            <input type="number" name="nilai" class="form-control" min="0" max="100" required value="<?= htmlspecialchars($nilai['nilai']) ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Keterangan</label>
                            <textarea name="keterangan" class="form-control" rows="3"><?= htmlspecialchars($nilai['keterangan']) ?></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary w-100">Perbarui Nilai</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>