<?php
session_start();

// 1. Cek autentikasi dan otorisasi
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header('Location: ../../login.php');
    exit;
}

include '../../config/koneksi.php';

// 2. Validasi ID user dari URL
$id_user = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id_user <= 0) {
    header('Location: index.php?error=' . urlencode('ID user tidak valid.'));
    exit;
}

// 3. Mencegah admin mereset password akunnya sendiri
if (isset($_SESSION['id_user']) && $_SESSION['id_user'] == $id_user) {
    header('Location: index.php?error=' . urlencode('Tidak dapat mereset password akun sendiri. Gunakan fitur "Lupa Password".'));
    exit;
}

// 4. Siapkan password baru
$default_password = '123456';
$hashed_password = password_hash($default_password, PASSWORD_DEFAULT);

// 5. Update password menggunakan prepared statement
$stmt = $conn->prepare("UPDATE tb_user SET password = ? WHERE id_user = ?");
if ($stmt) {
    $stmt->bind_param("si", $hashed_password, $id_user);
    if ($stmt->execute()) {
        $message = "Password untuk user ID #{$id_user} berhasil direset ke '{$default_password}'.";
        header('Location: index.php?success=' . urlencode($message));
    } else {
        header('Location: index.php?error=' . urlencode('Gagal mereset password: ' . $stmt->error));
    }
    $stmt->close();
} else {
    header('Location: index.php?error=' . urlencode('Gagal mempersiapkan query: ' . $conn->error));
}

$conn->close();
exit;