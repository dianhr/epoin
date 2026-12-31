<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') { http_response_code(403); exit('Akses ditolak. Khusus administrator.'); }

include 'config/koneksi.php';

// Data untuk admin OSIS baru
$username = 'admin_osis';
$password_plain = 'osis2025_secure';  // Ubah password ini sesuai keinginan Anda
$nama_user = 'Admin OSIS';
$level = 'admin';

// Hash password
$password_hashed = password_hash($password_plain, PASSWORD_DEFAULT);

// Cek apakah user sudah ada
$stmt_check = $conn->prepare("SELECT id_user FROM tb_user WHERE username = ?");
$stmt_check->bind_param("s", $username);
$stmt_check->execute();
$result_check = $stmt_check->get_result();

if ($result_check->num_rows > 0) {
    $message = "❌ User '{$username}' sudah ada di database.";
    $status = 'danger';
} else {
    // Insert user baru
    $stmt_insert = $conn->prepare("INSERT INTO tb_user (username, password, nama_user, level) VALUES (?, ?, ?, ?)");
    $stmt_insert->bind_param("ssss", $username, $password_hashed, $nama_user, $level);
    
    if ($stmt_insert->execute()) {
        $message = "✅ User Admin OSIS berhasil dibuat!<br><strong>Username:</strong> {$username}<br><strong>Password:</strong> {$password_plain}<br><strong>Level:</strong> Admin";
        $status = 'success';
    } else {
        $message = "❌ Gagal membuat user: " . $conn->error;
        $status = 'danger';
    }
    $stmt_insert->close();
}
$stmt_check->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Buat Admin OSIS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); min-height: 100vh; display: flex; align-items: center; }
        .container { max-width: 600px; }
        .card { border-radius: 15px; box-shadow: 0 10px 30px rgba(0,0,0,0.2); }
    </style>
</head>
<body>
<div class="container">
    <div class="card">
        <div class="card-header bg-primary text-white" style="border-radius: 15px 15px 0 0;">
            <h3 class="mb-0">Pembuatan User Admin OSIS</h3>
        </div>
        <div class="card-body">
            <div class="alert alert-<?= $status ?>" role="alert">
                <?= $message ?>
            </div>

            <?php if ($status === 'success'): ?>
                <div class="alert alert-info">
                    <strong>📌 Langkah Selanjutnya:</strong>
                    <ol>
                        <li>Buka halaman login: <a href="pages/osis/index.php" target="_blank">Portal OSIS</a></li>
                        <li>Klik "Masuk sebagai Pengurus Organisasi"</li>
                        <li>Masukkan username dan password di atas</li>
                        <li>Anda akan masuk ke Admin Dashboard OSIS</li>
                    </ol>
                </div>
                
                <div class="card bg-light">
                    <div class="card-body">
                        <strong>📋 Informasi Login:</strong>
                        <table class="table table-sm mt-2">
                            <tr><td><strong>Username:</strong></td><td><code><?= $username ?></code></td></tr>
                            <tr><td><strong>Password:</strong></td><td><code><?= $password_plain ?></code></td></tr>
                            <tr><td><strong>Level:</strong></td><td><?= $level ?></td></tr>
                            <tr><td><strong>Akses:</strong></td><td>Admin OSIS & MPK Recap</td></tr>
                        </table>
                    </div>
                </div>

                <div class="alert alert-warning mt-3">
                    <strong>⚠️ Penting:</strong> Setelah login pertama kali, disarankan untuk mengubah password di halaman profil.
                </div>
            <?php endif; ?>

            <a href="pages/osis/index.php" class="btn btn-primary w-100 mt-3">
                <i class="bi bi-arrow-left"></i> Kembali ke Portal OSIS
            </a>
        </div>
    </div>
</div>
</body>
</html>
