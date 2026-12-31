<?php
include '../config/koneksi.php';
session_start();

// Proteksi: hanya admin yang bisa mengakses
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header('Location: ../login.php');
    exit;
}

if (isset($_GET['id_guru'])) {
    $id_guru = (int)$_GET['id_guru'];
    
    // Cek apakah guru sudah terdaftar sebagai kajur aktif
    $check_kajur = "SELECT id_kajur FROM tb_kajur WHERE id_guru = ? AND status = 'aktif'";
    $stmt_check = $conn->prepare($check_kajur);
    $stmt_check->bind_param("i", $id_guru);
    $stmt_check->execute();
    $sudah_jadi_kajur = $stmt_check->get_result()->num_rows > 0;
    
    if ($sudah_jadi_kajur) {
        header('Location: data_guru.php?message=Guru ini sudah terdaftar sebagai Kajur aktif!');
        exit;
    }
    
    // Tambahkan ke tabel tb_kajur sebagai kajur baru
    $insert_kajur = "INSERT INTO tb_kajur (id_guru, tanggal_menjabat, status) VALUES (?, CURDATE(), 'aktif')";
    $stmt_insert = $conn->prepare($insert_kajur);
    $stmt_insert->bind_param("i", $id_guru);
    
    if ($stmt_insert->execute()) {
        header('Location: data_guru.php?message=Berhasil menetapkan guru sebagai Kajur aktif!');
    } else {
        header('Location: data_guru.php?message=Gagal menetapkan guru sebagai Kajur: ' . $conn->error);
    }
    exit;
} else {
    header('Location: data_guru.php?message=ID Guru tidak valid!');
    exit;
}
?>