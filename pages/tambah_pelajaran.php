<?php
session_start();

// Cek autentikasi - lebih fleksibel
$is_admin = isset($_SESSION['level']) && $_SESSION['level'] == 'admin';

if (!$is_admin) {
    header("Location: ../login.php");
    exit;
}

include '../config/koneksi.php';

// Deteksi kolom kategori (kompatibilitas DB yang belum menjalankan migrasi)
$res_kol = $conn->query("SHOW COLUMNS FROM mapel LIKE 'kategori'");
$has_kategori_col = ($res_kol && $res_kol->num_rows > 0);

$error = "";
$success = "";

// Ambil data Jurusan
$jurusan_result = $conn->query("SELECT * FROM jurusan ORDER BY nama_jurusan");

// Proses tambah mapel
if (isset($_POST['submit'])) {
    $nama = trim($_POST['nama_mapel']);
    $id_jurusan = !empty($_POST['id_jurusan']) ? intval($_POST['id_jurusan']) : NULL;
    $kategori = in_array($_POST['kategori'] ?? '', ['umum', 'jurusan', 'pilihan'], true) ? $_POST['kategori'] : 'umum';

    if (!empty($nama)) {
        // Cek duplikat
        $cek = $conn->prepare("SELECT id_mapel FROM mapel WHERE nama_mapel = ?");
        $cek->bind_param("s", $nama);
        $cek->execute();
        $cek_result = $cek->get_result();
        
        if ($cek_result->num_rows > 0) {
            $error = "Mata pelajaran '$nama' sudah ada!";
        } else {
            if ($has_kategori_col) {
                $stmt = $conn->prepare("INSERT INTO mapel (nama_mapel, id_jurusan, kategori) VALUES (?, ?, ?)");
                // --- PERBAIKAN: Menggunakan tipe 's' untuk id_jurusan agar NULL dapat di-bind dengan benar ---
                $stmt->bind_param("sss", $nama, $id_jurusan, $kategori);
            } else {
                // Fallback bila kolom kategori belum ada di DB server ini
                $stmt = $conn->prepare("INSERT INTO mapel (nama_mapel, id_jurusan) VALUES (?, ?)");
                $stmt->bind_param("ss", $nama, $id_jurusan);
            }
            if ($stmt->execute()) {
                $success = "Mata pelajaran '$nama' berhasil ditambahkan! (ID: " . $stmt->insert_id . ")";
            } else {
                $error = "Gagal menyimpan data: " . $conn->error;
            }
            $stmt->close();
        }
        $cek->close();
    } else {
        $error = "Nama mata pelajaran tidak boleh kosong.";
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Tambah Mata Pelajaran</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<div class="container-fluid mt-4">
    <h3>Tambah Mata Pelajaran</h3>
    <a href="data_pelajaran.php" class="btn btn-secondary mb-3">← Kembali</a>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <?php if (!empty($success)): ?>
        <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <form method="POST">
        <div class="mb-3">
            <label for="nama_mapel" class="form-label">Nama Mata Pelajaran</label>
            <input type="text" name="nama_mapel" id="nama_mapel" class="form-control" required placeholder="Contoh: Matematika, Bahasa Indonesia, dll">
        </div>
        
        <div class="mb-3">
            <label for="id_jurusan" class="form-label">Jurusan (Opsional)</label>
            <select name="id_jurusan" id="id_jurusan" class="form-select">
                <option value="">-- Umum (Semua Jurusan) --</option>
                <?php while ($jurusan = $jurusan_result->fetch_assoc()): ?>
                <option value="<?= $jurusan['id_jurusan'] ?>">
                    <?= htmlspecialchars($jurusan['nama_jurusan']) ?>
                </option>
                <?php endwhile; ?>
            </select>
            <small class="text-muted">Jika dikosongkan, mapel akan muncul di semuajurusan</small>
        </div>

        <div class="mb-3">
            <label for="kategori" class="form-label">Kategori Mata Pelajaran</label>
            <select name="kategori" id="kategori" class="form-select">
                <option value="umum" selected>Mata Pelajaran Umum</option>
                <option value="jurusan">Mata Pelajaran Jurusan</option>
                <option value="pilihan">Mata Pelajaran Pilihan</option>
            </select>
            <small class="text-muted">Menentukan pengelompokan mapel pada rapor (cetak)</small>
        </div>
        
        <button type="submit" name="submit" class="btn btn-primary">Simpan</button>
    </form>
</div>
</body>
</html>
