<?php
session_start();
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header('Location: ../login.php');
    exit;
}
include '../../config/koneksi.php';

$id_user = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id_user <= 0) {
    header('Location: index.php?error=ID tidak valid');
    exit;
}

// Prevent self-delete
if ($_SESSION['id_user'] == $id_user) {
    header('Location: index.php?error=Tidak boleh menghapus akun sendiri');
    exit;
}

// Fetch to confirm
$stmt = $conn->prepare("SELECT nama_user FROM tb_user WHERE id_user = ?");
$stmt->bind_param("i", $id_user);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (!$user) {
    header('Location: index.php?error=User tidak ditemukan');
    exit;
}

// Delete
$delete_stmt = $conn->prepare("DELETE FROM tb_user WHERE id_user = ?");
$delete_stmt->bind_param("i", $id_user);

if ($delete_stmt->execute()) {
    $message = "User '" . htmlspecialchars($user['nama_user']) . "' berhasil dihapus.";
    header('Location: index.php?success=' . urlencode($message));
} else {
    header('Location: index.php?error=' . urlencode('Hapus gagal: ' . $conn->error));
}
exit;
?>

