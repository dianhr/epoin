<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header("Location: ../login.php");
    exit;
}

// Proses simpan
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $id_kelas = $_POST['id_kelas'];
    $id_guru  = $_POST['id_guru'];

    // Cek apakah wali kelas untuk kelas ini sudah ada
    $cek = $conn->prepare("SELECT id_walas FROM tb_walas WHERE id_kelas = ?");
    $cek->bind_param("i", $id_kelas);
    $cek->execute();
    $result = $cek->get_result();

    if ($result->num_rows > 0) {
        $error = "Kelas ini sudah memiliki wali kelas!";
    } else {
        // Insert ke tb_walas
        $stmt = $conn->prepare("INSERT INTO tb_walas (id_kelas, id_guru) VALUES (?, ?)");
        $stmt->bind_param("ii", $id_kelas, $id_guru);

        if ($stmt->execute()) {
            // Buat user walas di tb_user
            $guruStmt = $conn->prepare("SELECT nama_guru FROM guru WHERE id_guru = ?");
            $guruStmt->bind_param("i", $id_guru);
            $guruStmt->execute();
            $guru = $guruStmt->get_result()->fetch_assoc();
            $guruStmt->close();
            $username = strtolower(str_replace(' ', '', $guru['nama_guru'])); // username = nama guru tanpa spasi
            $password_plain = "123456"; // default password
            $password_hashed = password_hash($password_plain, PASSWORD_DEFAULT);

            // Cek apakah user guru sudah ada
            $cekUser = $conn->prepare("SELECT id_user FROM tb_user WHERE id_guru = ?");
            $cekUser->bind_param("i", $id_guru);
            $cekUser->execute();
            $userResult = $cekUser->get_result();

            if ($userResult->num_rows == 0) {
                // Insert user baru
                $insertUser = $conn->prepare("INSERT INTO tb_user (username, password, nama_user, level, id_guru) 
                                              VALUES (?, ?, ?, 'walas', ?)");
                $insertUser->bind_param("sssi", $username, $password_hashed, $guru['nama_guru'], $id_guru);
                if (!$insertUser->execute()) {
                    $error = "Gagal membuat akun user untuk guru: " . $conn->error;
                }
            } else {
                // Update level user lama menjadi walas
                $updateUser = $conn->prepare("UPDATE tb_user SET level = 'walas' WHERE id_guru = ?");
                $updateUser->bind_param("i", $id_guru);
                $updateUser->execute();
            }

            $success = "Wali kelas berhasil ditambahkan!";
        } else {
            $error = "Gagal menambahkan wali kelas: " . $conn->error;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Tambah Wali Kelas</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<div class="container mt-5">
    <h3 class="mb-4">➕ Tambah Wali Kelas</h3>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?= $error ?></div>
    <?php elseif (!empty($success)): ?>
        <div class="alert alert-success"><?= $success ?></div>
    <?php endif; ?>

    <form method="POST">
        <div class="mb-3">
            <label for="id_kelas" class="form-label">Pilih Kelas</label>
            <select name="id_kelas" id="id_kelas" class="form-select" required>
                <option value="">-- Pilih Kelas --</option>
                <?php
                $kelas = $conn->query("SELECT * FROM tb_kelas ORDER BY nama_kelas ASC");
                while ($row = $kelas->fetch_assoc()) {
                    echo "<option value='{$row['id_kelas']}'>{$row['nama_kelas']}</option>";
                }
                ?>
            </select>
        </div>

        <div class="mb-3">
            <label for="id_guru" class="form-label">Pilih Guru</label>
            <select name="id_guru" id="id_guru" class="form-select" required>
                <option value="">-- Pilih Guru --</option>
                <?php
                $guru = $conn->query("SELECT * FROM guru ORDER BY nama_guru ASC");
                while ($row = $guru->fetch_assoc()) {
                    echo "<option value='{$row['id_guru']}'>{$row['nama_guru']}</option>";
                }
                ?>
            </select>
        </div>

        <button type="submit" class="btn btn-primary">Simpan</button>
        <a href="data_walas.php" class="btn btn-secondary">Kembali</a>
    </form>
</div>
</body>
</html>
