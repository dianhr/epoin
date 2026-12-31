<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') { http_response_code(403); exit('Akses ditolak. Khusus administrator.'); }

include 'config/koneksi.php';

// Cek apakah kolom nama_admin sudah ada
$result = $conn->query("SHOW COLUMNS FROM tb_admin LIKE 'nama_admin'");
if ($result->num_rows == 0) {
    // Tambahkan kolom nama_admin
    $conn->query("ALTER TABLE tb_admin ADD COLUMN nama_admin VARCHAR(255) AFTER username");
    // Update data user yang sudah ada dengan nama default
    $conn->query("UPDATE tb_admin SET nama_admin = 'Super Admin' WHERE id_admin = 1");
    echo "✅ Berhasil menambahkan kolom nama_admin ke tabel tb_admin!";
} else {
    echo "ℹ️ Kolom nama_admin sudah ada.";
}

// Tambahkan kolom level jika belum ada
$result = $conn->query("SHOW COLUMNS FROM tb_admin LIKE 'level'");
if ($result->num_rows == 0) {
    $conn->query("ALTER TABLE tb_admin ADD COLUMN level ENUM('admin','operator') DEFAULT 'operator' AFTER nama_admin");
    $conn->query("UPDATE tb_admin SET level = 'admin' WHERE id_admin = 1");
    echo "<br>✅ Berhasil menambahkan kolom level ke tabel tb_admin!";
} else {
    echo "<br>ℹ️ Kolom level sudah ada.";
}
?>
<p><a href="pages/osis/manajemen_user.php">Kembali ke Manajemen User</a></p>