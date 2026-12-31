<?php
include 'config/koneksi.php';

// Password yang ingin digunakan
$username = 'admin_osis';
$password = 'password123'; // Ganti dengan password yang Anda inginkan
$level = 'admin';

// Hash password dengan bcrypt
$hashed_password = password_hash($password, PASSWORD_DEFAULT);

// Cek apakah user sudah ada
$cek = $conn->query("SELECT * FROM tb_admin WHERE username = '$username'");
if ($cek->num_rows > 0) {
    echo "User admin_osis sudah terdaftar!";
} else {
    // Insert ke database
    $stmt = $conn->prepare("INSERT INTO tb_admin (username, password, level) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $username, $hashed_password, $level);
    
    if ($stmt->execute()) {
        echo "✅ Admin OSIS berhasil ditambahkan!<br>";
        echo "Username: admin_osis<br>";
        echo "Password: $password<br>";
        // Hapus file ini setelah digunakan
        unlink(__FILE__);
        echo "<br><strong>File ini akan dihapus otomatis untuk keamanan.</strong>";
    } else {
        echo "❌ Gagal menambahkan: " . $conn->error;
    }
}
?>