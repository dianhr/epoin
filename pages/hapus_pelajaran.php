<?php
include '../config/koneksi.php';
session_start();

if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header("Location: ../login.php");
    exit;
}

$id_mapel = $_GET['id'] ?? '';

if (!empty($id_mapel)) {
    $stmt = $conn->prepare("DELETE FROM mapel WHERE id_mapel = ?");
    $stmt->bind_param("i", $id_mapel);
    $stmt->execute();
    $stmt->close();
}

header("Location: data_pelajaran.php");
exit;
