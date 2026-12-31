<?php
session_start();
include '../../config/koneksi.php';

// ================= SECURITY HEADERS =================
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");

// ================= RATE LIMITING =================
$max_attempts = 5;
$lockout_time = 900; // 15 minutes

if (!isset($_SESSION['login_attempts'])) {
    $_SESSION['login_attempts'] = 0;
    $_SESSION['last_attempt'] = time();
}

if ($_SESSION['login_attempts'] >= $max_attempts) {
    if (time() - $_SESSION['last_attempt'] < $lockout_time) {
        $remaining_time = $lockout_time - (time() - $_SESSION['last_attempt']);
        $error = "Terlalu banyak percobaan login. Coba lagi dalam " . ceil($remaining_time / 60) . " menit.";
    } else {
        $_SESSION['login_attempts'] = 0;
    }
}

// ================= LOGIN PROSES =================
$error = null;

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = isset($_POST['username']) ? trim($_POST['username']) : '';
    $password = isset($_POST['password']) ? trim($_POST['password']) : '';

    if (!empty($username) && !empty($password)) {
        // Bisa login dengan admin atau operator
        $stmt = $conn->prepare("SELECT * FROM tb_admin WHERE username = ?");
        if ($stmt) {
            $stmt->bind_param("s", $username);
            $stmt->execute();
            $result = $stmt->get_result();
            $user = $result->fetch_assoc();
            $stmt->close();
            
            if ($user && password_verify($password, $user['password'])) {
                // Cek level akses
                $allowed_levels = ['admin', 'operator'];
                $user_level = $user['level'] ?? 'admin';
                if (!in_array($user_level, $allowed_levels)) {
                    $error = "Akun Anda tidak memiliki akses ke halaman ini.";
                    $_SESSION['login_attempts']++;
                    $_SESSION['last_attempt'] = time();
                } else {
                    // Regenerate session ID for security
                    session_regenerate_id(true);
                    $_SESSION['id_user'] = $user['id_admin'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['user_level'] = $user_level;
                    $_SESSION['login_attempts'] = 0;
                    header("Location: admin_dashboard.php");
                    exit();
                }
            } else {
                $error = "Username atau password salah!";
                $_SESSION['login_attempts']++;
                $_SESSION['last_attempt'] = time();
            }
        } else {
            $error = "Kesalahan sistem. Coba lagi nanti.";
        }
    } else {
        $error = "Username dan password harus diisi.";
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Admin OSIS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #00796b, #004d40);
        }
        .login-container {
            max-width: 450px;
            width: 100%;
            padding: 20px;
        }
        .login-box {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 15px;
            padding: 40px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        }
        .login-title {
            color: #00796b;
            font-weight: bold;
            text-align: center;
            margin-bottom: 30px;
            font-size: 1.8rem;
        }
        .form-control {
            border-radius: 10px;
            border: 1px solid #ddd;
            padding: 12px 15px;
            font-size: 1rem;
        }
        .form-control:focus {
            border-color: #00796b;
            box-shadow: 0 0 0 0.2rem rgba(0, 121, 107, 0.15);
        }
        .btn-login {
            background: linear-gradient(135deg, #00796b, #004d40);
            border: none;
            border-radius: 10px;
            padding: 12px;
            font-weight: 600;
            font-size: 1rem;
            width: 100%;
            color: white;
        }
        .btn-login:hover {
            background: linear-gradient(135deg, #004d40, #003d35);
            color: white;
        }
        .back-link {
            text-align: center;
            margin-top: 20px;
        }
        .back-link a {
            color: #00796b;
            text-decoration: none;
            font-weight: 600;
        }
        .back-link a:hover {
            text-decoration: underline;
        }
        .alert {
            border-radius: 10px;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-box">
            <h2 class="login-title">🔐 Login Admin OSIS</h2>

            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="bi bi-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <form method="POST" action="">
                <div class="mb-3">
                    <label for="username" class="form-label">Username</label>
                    <input type="text" class="form-control" id="username" name="username" required autofocus>
                    <small class="text-muted">Username default: <code>admin_osis</code></small>
                </div>

                <div class="mb-4">
                    <label for="password" class="form-label">Password</label>
                    <input type="password" class="form-control" id="password" name="password" required>
                </div>

                <button type="submit" class="btn btn-login">Masuk</button>
            </form>

            <div class="back-link">
                <a href="index.php">← Kembali ke Portal</a>
            </div>

            <div class="alert alert-info mt-3">
                <strong>ℹ️ Info:</strong><br>
                Halaman ini khusus untuk admin OSIS. Jika Anda bukan admin OSIS, silakan kembali ke portal dan pilih opsi lain.
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>