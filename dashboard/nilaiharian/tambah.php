<?php
session_start();
include '../../config/koneksi.php';

// Cek apakah user sudah login dan levelnya admin/guru/walas
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['admin', 'guru', 'walas'])) {
    header('Location: ../login.php');
    exit;
}

// Cek apakah tabel nilai_harian ada, jika belum buat dulu
$check_table = mysqli_query($conn, "SHOW TABLES LIKE 'nilai_harian'");
if (mysqli_num_rows($check_table) == 0) {
    $create_table = "CREATE TABLE nilai_harian (
        id INT AUTO_INCREMENT PRIMARY KEY,
        id_siswa INT NOT NULL,
        id_mapel INT NOT NULL,
        id_guru INT NOT NULL,
        tanggal DATE NOT NULL,
        nilai DECIMAL(5,2) NOT NULL,
        keterangan TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (id_siswa) REFERENCES siswa(id_siswa),
        FOREIGN KEY (id_mapel) REFERENCES pelajaran(id_mapel),
        FOREIGN KEY (id_guru) REFERENCES guru(id_guru)
    )";
    mysqli_query($conn, $create_table);
}

// Proses form tambah
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_siswa = intval($_POST['id_siswa']);
    $id_mapel = intval($_POST['id_mapel']);
    $id_guru = intval($_SESSION['id_guru'] ?? ($_POST['id_guru'] ?? 0));
    $tanggal = $_POST['tanggal'];
    $jenis_nilai = trim((string)($_POST['jenis_nilai'] ?? 'Tugas'));
    if (!in_array($jenis_nilai, ['Tugas', 'Ulangan', 'Praktik'], true)) {
        $jenis_nilai = 'Tugas';
    }
    $nilai = floatval($_POST['nilai']);
    $keterangan = trim((string)($_POST['keterangan'] ?? ''));

    if ($nilai < 0 || $nilai > 100) {
        $error = "Nilai harus berada antara 0 sampai 100.";
    } else {
        $query = "INSERT INTO nilai_harian (id_siswa, id_mapel, id_guru, tanggal, jenis_nilai, nilai, keterangan) 
                  VALUES (?, ?, ?, ?, ?, ?, ?)";
        $stmt = mysqli_prepare($conn, $query);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "iiissds", $id_siswa, $id_mapel, $id_guru, $tanggal, $jenis_nilai, $nilai, $keterangan);
        }
        
        if ($stmt && mysqli_stmt_execute($stmt)) {
            $_SESSION['success'] = "Nilai harian berhasil ditambahkan";
            header('Location: index.php');
            exit;
        } else {
            $error = "Gagal menambahkan nilai: " . mysqli_error($conn);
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
<title>Tambah Nilai Harian</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Tambah Nilai Harian</h2>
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
                                    <option value="<?= $siswa['id_siswa'] ?>"><?= htmlspecialchars($siswa['nama_siswa']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Mata Pelajaran</label>
                            <select name="id_mapel" class="form-select" required>
                                <option value="">Pilih Mata Pelajaran</option>
                                <?php foreach ($mapel_list as $mapel): ?>
                                    <option value="<?= $mapel['id_mapel'] ?>"><?= htmlspecialchars($mapel['nama_mapel']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php if ($_SESSION['level'] === 'admin'): ?>
                        <div class="mb-3">
                            <label class="form-label">Guru</label>
                            <select name="id_guru" class="form-select" required>
                                <option value="">Pilih Guru</option>
                                <?php foreach ($guru_list as $guru): ?>
                                    <option value="<?= $guru['id_guru'] ?>"><?= htmlspecialchars($guru['nama_guru']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>
                        <div class="mb-3">
                            <label class="form-label">Tanggal</label>
                            <input type="date" name="tanggal" class="form-control" required value="<?= date('Y-m-d') ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Nilai</label>
                            <input type="number" name="nilai" class="form-control" min="0" max="100" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Keterangan</label>
                            <textarea name="keterangan" class="form-control" rows="3"></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary w-100">Simpan Nilai</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>