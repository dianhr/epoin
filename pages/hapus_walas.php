<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header("Location: ../login.php");
    exit;
}

// Ambil ID dari URL
$id_walas = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id_walas > 0) {
    // Hapus data
    $stmt = $conn->prepare("DELETE FROM tb_walas WHERE id_walas = ?");
    $stmt->bind_param("i", $id_walas);

    if ($stmt->execute()) {
        echo "<script>alert('Data berhasil dihapus');window.location='data_walas.php';</script>";
    } else {
        echo "<script>alert('Gagal menghapus data: " . $conn->error . "');window.location='data_walas.php';</script>";
    }
} else {
    echo "<script>alert('ID tidak valid');window.location='data_walas.php';</script>";
}
