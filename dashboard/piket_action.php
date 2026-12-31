<?php
session_start();
include '../config/koneksi.php';

// Cek autentikasi admin
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header('HTTP/1.1 403 Forbidden');
    exit('Akses ditolak.');
}

if (!isset($_GET['action']) || !isset($_GET['id_siswa'])) {
    header('Location: manage_piket.php');
    exit;
}

$action = $_GET['action'];
$id_siswa = (int)$_GET['id_siswa'];
$message = '';
$message_type = 'danger';

if ($id_siswa > 0) {
    if ($action === 'hide') {
        // Gunakan INSERT IGNORE untuk menghindari error jika data sudah ada
        $stmt = $conn->prepare("INSERT IGNORE INTO piket_hidden_siswa (id_siswa) VALUES (?)");
        $stmt->bind_param("i", $id_siswa);
        if ($stmt->execute()) {
            $message = 'Siswa berhasil disembunyikan dari daftar Top 10.';
            $message_type = 'success';
        } else {
            $message = 'Gagal menyembunyikan siswa: ' . $conn->error;
        }
        $stmt->close();
    } elseif ($action === 'show') {
        $stmt = $conn->prepare("DELETE FROM piket_hidden_siswa WHERE id_siswa = ?");
        $stmt->bind_param("i", $id_siswa);
        if ($stmt->execute()) {
            $message = 'Siswa berhasil ditampilkan kembali.';
            $message_type = 'success';
        } else {
            $message = 'Gagal menampilkan siswa: ' . $conn->error;
        }
        $stmt->close();
    }
} else {
    $message = 'ID Siswa tidak valid.';
}

// Simpan pesan di session dan redirect
$_SESSION['piket_message'] = $message;
$_SESSION['piket_message_type'] = $message_type;
header('Location: manage_piket.php');
exit;