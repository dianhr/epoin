<?php
include '../config/koneksi.php';

// Deteksi kolom kategori (kompatibilitas DB yang belum menjalankan migrasi)
$res_kol = $conn->query("SHOW COLUMNS FROM mapel LIKE 'kategori'");
$has_kategori_col = ($res_kol && $res_kol->num_rows > 0);
session_start();

if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header("Location: ../login.php");
    exit;
}

$id_mapel = $_GET['id'] ?? '';
$error = '';

if (empty($id_mapel)) {
    header("Location: data_pelajaran.php");
    exit;
}

// Ambil data mapel
$stmt = $conn->prepare("SELECT * FROM mapel WHERE id_mapel = ?");
$stmt->bind_param("i", $id_mapel);
$stmt->execute();
$result = $stmt->get_result();
$mapel = $result->fetch_assoc();
$stmt->close();

if (!$mapel) {
    header("Location: data_pelajaran.php");
    exit;
}

// Ambil data Jurusan
$jurusan_result = $conn->query("SELECT * FROM jurusan ORDER BY nama_jurusan");

// Proses update
if (isset($_POST['submit'])) {
    $nama = trim($_POST['nama_mapel']);
    $id_jurusan = !empty($_POST['id_jurusan']) ? intval($_POST['id_jurusan']) : NULL;
    $kategori = in_array($_POST['kategori'] ?? '', ['umum', 'jurusan', 'pilihan'], true) ? $_POST['kategori'] : 'umum';
    
    if (!empty($nama)) {
        if ($has_kategori_col) {
            $stmt = $conn->prepare("UPDATE mapel SET nama_mapel = ?, id_jurusan = ?, kategori = ? WHERE id_mapel = ?");
            // --- PERBAIKAN: Menggunakan tipe 's' untuk id_jurusan agar NULL dapat di-bind dengan benar ---
            $stmt->bind_param("sssi", $nama, $id_jurusan, $kategori, $id_mapel);
        } else {
            // Fallback bila kolom kategori belum ada di DB server ini
            $stmt = $conn->prepare("UPDATE mapel SET nama_mapel = ?, id_jurusan = ? WHERE id_mapel = ?");
            $stmt->bind_param("ssi", $nama, $id_jurusan, $id_mapel);
        }
        if ($stmt->execute()) {
            header("Location: data_pelajaran.php");
            exit;
        } else {
            $error = "Gagal memperbarui data: " . $conn->error;
        }
        $stmt->close();
    } else {
        $error = "Nama mata pelajaran tidak boleh kosong.";
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Edit Mata Pelajaran</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<div class="container-fluid mt-4">
    <h3>Edit Mata Pelajaran</h3>
    <a href="data_pelajaran.php" class="btn btn-secondary mb-3">← Kembali</a>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST">
        <div class="mb-3">
            <label for="nama_mapel" class="form-label">Nama Mata Pelajaran</label>
            <input type="text" name="nama_mapel" id="nama_mapel" class="form-control" value="<?= htmlspecialchars($mapel['nama_mapel']) ?>" required>
        </div>
        
        <div class="mb-3">
            <label for="id_jurusan" class="form-label">Jurusan (Opsional)</label>
            <select name="id_jurusan" id="id_jurusan" class="form-select">
                <option value="">-- Umum (Semua Jurusan) --</option>
                <?php while ($jurusan = $jurusan_result->fetch_assoc()): ?>
                <option value="<?= $jurusan['id_jurusan'] ?>" <?= $mapel['id_jurusan'] == $jurusan['id_jurusan'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($jurusan['nama_jurusan']) ?>
                </option>
                <?php endwhile; ?>
            </select>
            <small class="text-muted">Jika dikosongkan, mapel akan muncul di semua jurisdiksi</small>
        </div>

        <div class="mb-3">
            <label for="kategori" class="form-label">Kategori Mata Pelajaran</label>
            <select name="kategori" id="kategori" class="form-select">
                <?php
                $kategori_sekarang = in_array($mapel['kategori'] ?? '', ['umum', 'jurusan', 'pilihan'], true) ? $mapel['kategori'] : 'umum';
                $opsi_kategori = ['umum' => 'Mata Pelajaran Umum', 'jurusan' => 'Mata Pelajaran Jurusan', 'pilihan' => 'Mata Pelajaran Pilihan'];
                foreach ($opsi_kategori as $nilai => $label): ?>
                <option value="<?= $nilai ?>" <?= $kategori_sekarang === $nilai ? 'selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
            <small class="text-muted">Menentukan pengelompokan mapel pada rapor (cetak)</small>
        </div>
        
        <button type="submit" name="submit" class="btn btn-primary">Simpan Perubahan</button>
    </form>
</div>
</body>
</html>
