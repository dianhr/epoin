<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header("Location: ../login.php");
    exit;
}

// --- TAHAP 2: PROSES FORM (METHOD POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_guru = isset($_POST['id_guru']) ? (int)$_POST['id_guru'] : 0;
    $id_kelas = isset($_POST['id_kelas']) ? (int)$_POST['id_kelas'] : 0;

    if (!$id_guru || !$id_kelas) {
        echo "<script>alert('ID Guru atau ID Kelas tidak valid'); window.history.back();</script>";
        exit;
    }

    // Cek lagi untuk keamanan: apakah kelas sudah punya walas
    $cekKelas = $conn->prepare("SELECT id_walas FROM tb_walas WHERE id_kelas = ?");
    $cekKelas->bind_param("i", $id_kelas);
    $cekKelas->execute();
    if ($cekKelas->get_result()->num_rows > 0) {
        echo "<script>alert('Kelas ini sudah memiliki wali kelas! Silakan pilih kelas lain.'); window.history.back();</script>";
        exit;
    }
    $cekKelas->close();

    // Ambil data guru (nama & nip)
    $stmtGuru = $conn->prepare("SELECT nama_guru, nip FROM guru WHERE id_guru = ?");
    $stmtGuru->bind_param("i", $id_guru);
    $stmtGuru->execute();
    $resultGuru = $stmtGuru->get_result();
    if ($guru = $resultGuru->fetch_assoc()) {
        $nama_guru = $guru['nama_guru'];
        $email     = $guru['nip']; // NIP dianggap username login
    } else {
        echo "<script>alert('Guru tidak ditemukan'); window.location='data_guru.php';</script>";
        exit;
    }
    $stmtGuru->close();

    $conn->begin_transaction();
    try {
        // Insert ke tb_walas
        $stmtInsertWalas = $conn->prepare("INSERT INTO tb_walas (id_kelas, id_guru) VALUES (?, ?)");
        $stmtInsertWalas->bind_param("ii", $id_kelas, $id_guru);
        $stmtInsertWalas->execute();
        $stmtInsertWalas->close();

        // Cek apakah akun user untuk guru ini sudah ada, jika ya UPDATE levelnya menjadi 'walas'
        $cekUser = $conn->prepare("SELECT id_user, level FROM tb_user WHERE id_guru = ? LIMIT 1");
        $cekUser->bind_param("i", $id_guru);
        $cekUser->execute();
        $resultUser = $cekUser->get_result();
        
        if ($user = $resultUser->fetch_assoc()) {
            // Jika akun sudah ada, pastikan levelnya tetap 'walas' (hanya 1 role)
            $updateUser = $conn->prepare("UPDATE tb_user SET id_kelas = ?, level = 'walas' WHERE id_user = ?");
            $updateUser->bind_param("ii", $id_kelas, $user['id_user']);
            $updateUser->execute();
            $updateUser->close();
        } else {
            // Jika belum ada akun, buat akun baru dengan level 'walas' (hanya 1 role)
            $password = "123456";
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $stmtInsertUser = $conn->prepare("INSERT INTO tb_user (username, password, nama_user, level, id_guru, id_kelas) VALUES (?, ?, ?, 'walas', ?, ?)");
            $stmtInsertUser->bind_param("sssii", $email, $hashed_password, $nama_guru, $id_guru, $id_kelas);
            $stmtInsertUser->execute();
            $stmtInsertUser->close();
        }
        $cekUser->close();
        $conn->commit();
        echo "<script>alert('Guru berhasil dijadikan wali kelas dan akun walas telah dibuat/diupdate! Password (default): 123456'); window.location='data_guru.php';</script>";
    } catch (Exception $e) {
        $conn->rollback();
        echo "<script>alert('Terjadi kesalahan: " . $e->getMessage() . "'); window.location='data_guru.php';</script>";
    }
    exit;
}

// --- TAHAP 1: TAMPILKAN FORM (METHOD GET) ---
// Ambil ID guru dari URL
$id_guru = isset($_GET['id_guru']) ? (int)$_GET['id_guru'] : 0;
if (!$id_guru) {
    echo "<script>alert('ID Guru tidak valid'); window.location='data_guru.php';</script>";
    exit;
}

// Hapus pengecekan agar guru bisa di-set sebagai walas meskipun sudah memiliki role guru
// Cukup cek apakah kelas yang dipilih sudah punya walas (tidak perlu cek guru sudah jadi walas di kelas lain)

// Ambil data guru
$stmtGuru = $conn->prepare("SELECT nama_guru, nip FROM guru WHERE id_guru = ?");
$stmtGuru->bind_param("i", $id_guru);
$stmtGuru->execute();
$resultGuru = $stmtGuru->get_result();
if (!($guru = $resultGuru->fetch_assoc())) {
    echo "<script>alert('Guru tidak ditemukan'); window.location='data_guru.php';</script>";
    exit;
}
$stmtGuru->close();

// Ambil daftar kelas yang belum punya walas
/* --- PERBAIKAN: Menggunakan LEFT JOIN untuk query yang lebih aman --- */
$kelasList = $conn->query("
    SELECT k.id_kelas, k.nama_kelas 
    FROM tb_kelas k 
    LEFT JOIN tb_walas w ON k.id_kelas = w.id_kelas 
    WHERE w.id_kelas IS NULL ORDER BY k.nama_kelas ASC");
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Set Wali Kelas</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<div class="container mt-5">
    <h3 class="mb-4">Set Wali Kelas</h3>
    <div class="card">
        <div class="card-header">
            Pilih Kelas untuk Wali Kelas
        </div>
        <div class="card-body">
            <p>Anda akan menjadikan <strong><?= htmlspecialchars($guru['nama_guru']) ?></strong> sebagai wali kelas.</p>
            <form method="POST">
                <input type="hidden" name="id_guru" value="<?= $id_guru ?>">
                <div class="mb-3">
                    <label for="id_kelas" class="form-label">Pilih Kelas yang Tersedia</label>
                    <select name="id_kelas" id="id_kelas" class="form-select" required>
                        <option value="">-- Pilih Kelas --</option>
                        <?php if ($kelasList && $kelasList->num_rows > 0): ?>
                            <?php while ($kelas = $kelasList->fetch_assoc()): ?>
                                <option value="<?= $kelas['id_kelas'] ?>"><?= htmlspecialchars($kelas['nama_kelas']) ?></option>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <option value="" disabled>Tidak ada kelas yang tersedia</option>
                        <?php endif; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary" <?= ($kelasList->num_rows == 0) ? 'disabled' : '' ?>>Jadikan Wali Kelas</button>
                <a href="data_guru.php" class="btn btn-secondary">Batal</a>
            </form>
        </div>
    </div>
</div>
</body>
</html>