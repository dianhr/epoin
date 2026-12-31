<?php
session_start();
require __DIR__ . '/../../config/koneksi.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    die('Koneksi database tidak tersedia. Pastikan path config/koneksi.php benar dan variabel $conn dibuat di sana.');
}

if (!isset($_SESSION['perpus_login'])) {
    header('Location: login.php');
    exit;
}

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) die('ID tidak valid');

$stmt = $conn->prepare('DELETE FROM peminjaman WHERE id_pinjam = ?');
$stmt->bind_param('i', $id);

$ok = $stmt->execute();
$err = $stmt->error ?? '';
$stmt->close();

if ($ok) {
    header('Location: index.php');
    exit;
}

die('Gagal hapus: ' . htmlspecialchars($err, ENT_QUOTES, 'UTF-8'));

