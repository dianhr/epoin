<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header("Location: ../login.php");
    exit;
}

// Ambil ID guru dari URL
$id_guru = isset($_GET['id_guru']) ? (int)$_GET['id_guru'] : 0;
if (!$id_guru) {
    echo "<script>alert('ID Guru tidak valid'); window.location='data_guru.php';</script>";
    exit;
}

// Cek apakah guru sudah memiliki akun guru
$cekGuru = $conn->prepare("SELECT * FROM tb_user WHERE id_guru = ? AND level = 'guru'");
$cekGuru->bind_param("i", $id_guru);
$cekGuru->execute();
$cekGuru->store_result();
if ($cekGuru->num_rows > 0) {
    echo "<script>alert('Guru ini sudah memiliki akun guru!'); window.location='data_guru.php';</script>";
    exit;
}
$cekGuru->close();

// Ambil data guru (nama & nip)
$stmtGuru = $conn->prepare("SELECT nama_guru, nip FROM guru WHERE id_guru = ?");
$stmtGuru->bind_param("i", $id_guru);
$stmtGuru->execute();
$resultGuru = $stmtGuru->get_result();
if ($guru = $resultGuru->fetch_assoc()) {
    $nama_guru = $guru['nama_guru'];
    $nip = $guru['nip'];
    if (empty($nip)) {
        echo "<script>alert('NIP guru kosong, tidak dapat membuat akun!'); window.location='data_guru.php';</script>";
        exit;
    }
} else {
    echo "<script>alert('Guru tidak ditemukan'); window.location='data_guru.php';</script>";
    exit;
}
$stmtGuru->close();

// Insert ke tb_user (guru)
$password = "123456"; // default password
$hashed_password = password_hash($password, PASSWORD_DEFAULT);
$stmtInsertUser = $conn->prepare("INSERT INTO tb_user (username, password, nama_user, level, id_guru, id_kelas) VALUES (?, ?, ?, 'guru', ?, NULL)");
$stmtInsertUser->bind_param("sssi", $nip, $hashed_password, $nama_guru, $id_guru);
$stmtInsertUser->execute();
$stmtInsertUser->close();

echo "<script>alert('Akun guru berhasil dibuat! Username: $nip, Password (default): 123456'); window.location='data_guru.php';</script>";
?>
