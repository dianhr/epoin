<?php
include '../config/koneksi.php';

$message = '';
$messageType = '';

if (isset($_GET['id'])) {
    $id_user = (int)$_GET['id'];

    // Cek apakah user ada
    $stmt = $conn->prepare("SELECT nama_user, username FROM tb_user WHERE id_user = ?");
    $stmt->bind_param("i", $id_user);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $user = $result->fetch_assoc();
        $nama_user = $user['nama_user'];
        $username = $user['username'];

        // Hapus user
        $stmt = $conn->prepare("DELETE FROM tb_user WHERE id_user = ?");
        $stmt->bind_param("i", $id_user);

        if ($stmt->execute()) {
            $message = "User '{$nama_user}' (username: {$username}) berhasil dihapus!";
            $messageType = 'success';
        } else {
            $message = 'Gagal menghapus user: ' . $conn->error;
            $messageType = 'danger';
        }
    } else {
        $message = 'User tidak ditemukan!';
        $messageType = 'warning';
    }
    $stmt->close();
} else {
    $message = 'ID user tidak valid!';
    $messageType = 'danger';
}

// Redirect kembali ke data_user.php dengan pesan
header('Location: data_user.php?message=' . urlencode($message) . '&type=' . $messageType);
exit;
?>
