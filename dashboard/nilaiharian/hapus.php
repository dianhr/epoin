<?php
session_start();
include '../../config/koneksi.php';

// Cek apakah user sudah login dan levelnya admin/guru/walas
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['admin', 'guru', 'walas'])) {
    header('Location: ../login.php');
    exit;
}

// Cek apakah ada id yang dikirim
if (isset($_GET['id'])) {
    // Cek apakah tabel nilai_harian ada
    $check_table = mysqli_query($conn, "SHOW TABLES LIKE 'nilai_harian'");
    if (mysqli_num_rows($check_table) > 0) {
        $id = intval($_GET['id']);
        
        // Hapus data dari database
        $query = "DELETE FROM nilai_harian WHERE id_nilai = ?";
        $stmt = mysqli_prepare($conn, $query);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "i", $id);
            if (mysqli_stmt_execute($stmt)) {
                $_SESSION['success'] = "Nilai harian berhasil dihapus";
            } else {
                $_SESSION['error'] = "Gagal menghapus nilai: " . mysqli_error($conn);
            }
        } else {
            $_SESSION['error'] = "Gagal mempersiapkan query: " . mysqli_error($conn);
        }
    } else {
        $_SESSION['error'] = "Tabel nilai_harian belum tersedia";
    }
}

header('Location: index.php');
exit;
?>