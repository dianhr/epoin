<?php
include '../config/koneksi.php';
session_start();

if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header("Location: ../login.php");
    exit;
}

// Pastikan ada ID kelas yang dikirim
if (isset($_GET['id'])) {
    $id = intval($_GET['id']);

    // Hapus kelas
    $conn->query("DELETE FROM tb_kelas WHERE id_kelas = $id");
}

// Kembali ke halaman data kelas
header("Location: data_kelas.php");
exit;
