<?php
session_start();
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}
include '../config/koneksi.php';

// Cek apakah parameter ID ada
if (!isset($_GET['id'])) {
    header("Location: data_poin.php?error=noid");
    exit();
}

$id_poin = $_GET['id'];

// Validasi ID harus angka
if (!is_numeric($id_poin)) {
    header("Location: data_poin.php?error=invalidid");
    exit();
}

// Cek apakah data poin ada sebelum dihapus
$check_query = "SELECT * FROM poin WHERE id_poin = ?";
$check_stmt = $conn->prepare($check_query);
$check_stmt->bind_param("i", $id_poin);
$check_stmt->execute();
$result = $check_stmt->get_result();

if ($result->num_rows === 0) {
    header("Location: data_poin.php?error=notfound");
    exit();
}

// Proses penghapusan data
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Jika konfirmasi diterima
    if (isset($_POST['confirm_delete'])) {
        $delete_query = "DELETE FROM poin WHERE id_poin = ?";
        $delete_stmt = $conn->prepare($delete_query);
        $delete_stmt->bind_param("i", $id_poin);
        
        if ($delete_stmt->execute()) {
            header("Location: data_poin.php?success=deleted");
            exit();
        } else {
            $error = "Gagal menghapus data: " . $conn->error;
        }
    } else {
        // Jika batal, kembalikan ke halaman data poin
        header("Location: data_poin.php");
        exit();
    }
}

// Ambil data poin untuk ditampilkan di konfirmasi
$poin_data = $result->fetch_assoc();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Hapus Data Poin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>        .confirmation-box {
            border: 1px solid #ddd;
            border-radius: 5px;
            padding: 20px;
            margin-bottom: 20px;
            background-color: #f9f9f9;
        }
    </style>
</head>
<body>
<div class="container-fluid mt-4">
    <h3>Konfirmasi Hapus Data Poin</h3>
    
    <?php if (isset($error)): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    
    <div class="confirmation-box">
        <h5>Anda yakin ingin menghapus data berikut?</h5>
        <p><strong>Keterangan:</strong> <?= htmlspecialchars($poin_data['keterangan']) ?></p>
        <p><strong>Poin:</strong> <?= htmlspecialchars($poin_data['poin']) ?></p>
    </div>
    
    <form method="POST" action="">
        <div class="d-flex justify-content-between">
            <button type="submit" name="confirm_delete" class="btn btn-danger">Ya, Hapus</button>
            <a href="data_poin.php" class="btn btn-secondary">Batal</a>
        </div>
    </form>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>