<?php
session_start();
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}
include '../config/koneksi.php';

// Pastikan ada parameter id
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: data_guru.php?msg=invalid_id");
    exit;
}

$id_guru = (int) $_GET['id'];

// Hapus data guru
$stmt = $conn->prepare("DELETE FROM guru WHERE id_guru = ?");
$stmt->bind_param("i", $id_guru);

if ($stmt->execute()) {
    // Jika sukses hapus
    header("Location: data_guru.php?msg=deleted");
    exit;
} else {
    // Jika gagal hapus
    header("Location: data_guru.php?msg=error");
    exit;
}
