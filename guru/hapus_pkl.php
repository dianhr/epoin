<?php
session_start();
include '../config/koneksi.php';

// Check if user is logged in as guru
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'guru') {
    header("Location: ../login.php");
    exit;
}

$id_guru = $_SESSION['id_guru'];

if (!isset($_GET['id_pkl'])) {
    header("Location: create_rapot_pkl.php");
    exit;
}

$id_pkl = $_GET['id_pkl'];

// Delete PKL data, ensure it belongs to this guru
$stmt = $conn->prepare("DELETE FROM data_pkl WHERE id_pkl = ? AND id_guru = ?");
$stmt->bind_param("ii", $id_pkl, $id_guru);
if ($stmt->execute()) {
    echo "<script>alert('Data PKL berhasil dihapus'); window.location='create_rapot_pkl.php';</script>";
} else {
    echo "<script>alert('Gagal menghapus data PKL'); window.location='create_rapot_pkl.php';</script>";
}
$stmt->close();
?>
