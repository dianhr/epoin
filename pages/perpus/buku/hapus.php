<?php
session_start();
include __DIR__ . '/../../config/koneksi.php';

if (!isset($_SESSION['perpus_login'])) {
    header('Location: ../login.php');
    exit;
}

$id_buku = (int)($_GET['id'] ?? 0);
if ($id_buku <= 0) {
    die('ID buku tidak valid');
}

$stmt = $conn->prepare('DELETE FROM buku WHERE id_buku = ?');
$stmt->bind_param('i', $id_buku);
$ok = $stmt->execute();
$err = $stmt->error ?? '';
$stmt->close();

if ($ok) {
    header('Location: index.php');
    exit;
}

die('Gagal menghapus buku: ' . htmlspecialchars($err, ENT_QUOTES, 'UTF-8'));

