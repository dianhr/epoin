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
    
    // 1. Hapus user record dari tb_user (jika ada)
    $delete_user = "DELETE FROM tb_user WHERE id_guru = ?";
    $stmt_user = $conn->prepare($delete_user);
    $stmt_user->bind_param("i", $id_guru);
    $stmt_user->execute();
    
    // 2. Ubah status kajur menjadi tidak aktif di tb_kajur (jika ada)
    $update_kajur = "UPDATE tb_kajur SET status = 'tidak_aktif' WHERE id_guru = ? AND status = 'aktif'";
    $stmt_kajur = $conn->prepare($update_kajur);
    $stmt_kajur->bind_param("i", $id_guru);
    $stmt_kajur->execute();

    if ($stmt_user->execute() || $stmt_kajur->execute()) {
        header("Location: data_guru.php?message=Role berhasil direset!");
        exit;
    } else {
        header("Location: data_guru.php?error=Gagal reset role");
        exit;
    }
} else {
    header("Location: data_guru.php");
    exit;
}
?>