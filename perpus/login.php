<?php
session_start();
include __DIR__ . '/../config/koneksi.php';

// Jika sudah login
if (isset($_SESSION['perpus_login'])) {
    header("Location: dashboard.php");
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } else {
        if (!$conn) {
            die('Database connection not initialized');
        }

        $stmt = $conn->prepare("SELECT * FROM pustakawan WHERE username = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('s', $username);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res && $res->num_rows > 0) {
                $data = $res->fetch_assoc();
                if (password_verify($password, $data['password'])) {
                    $_SESSION['perpus_login'] = true;
                    $_SESSION['id_pustakawan'] = $data['id_pustakawan'];
                    $_SESSION['nama_pustakawan'] = $data['nama'];
                    $_SESSION['level_perpus'] = $data['level'];

                    header("Location: dashboard.php");
                    exit;
                } else {
                    $error = "Password salah!";
                }
            } else {
                $error = "Username tidak ditemukan!";
            }
            $stmt->close();
        } else {
            $error = "Gagal memproses autentikasi.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Perpustakaan - SMKN 1 Cikampek</title>
    <meta name="theme-color" content="#0f172a">
    <link rel="manifest" href="manifest.webmanifest">
    <link rel="icon" type="image/png" href="assets/icons/icon-192.png">
    <link rel="apple-touch-icon" href="assets/icons/icon-192.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            background:
                radial-gradient(850px 500px at 15% 10%, rgba(37, 99, 235, 0.32), transparent 60%),
                radial-gradient(700px 500px at 90% 95%, rgba(245, 158, 11, 0.16), transparent 60%),
                linear-gradient(155deg, #0b1324 0%, #070d1a 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px 16px;
        }
        .login-wrapper {
            width: 100%;
            max-width: 940px;
            background: #ffffff;
            border-radius: 24px;
            overflow: hidden;
            box-shadow: 0 28px 65px rgba(0, 0, 0, 0.45);
            display: grid;
            grid-template-columns: 1.05fr 1fr;
        }
        .login-visual {
            background: linear-gradient(150deg, #0f172a 0%, #1e3a8a 60%, #2563eb 100%);
            color: #fff;
            padding: 44px 38px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: relative;
        }
        .visual-brand {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .visual-logo {
            width: 46px;
            height: 46px;
            border-radius: 14px;
            background: rgba(255, 255, 255, 0.16);
            border: 1px solid rgba(255, 255, 255, 0.24);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
        }
        .visual-title { font-size: 26px; font-weight: 800; line-height: 1.2; margin: 28px 0 12px; }
        .visual-desc { font-size: 14px; color: rgba(226, 232, 240, 0.88); line-height: 1.6; margin-bottom: 24px; }
        .visual-list { list-style: none; padding: 0; margin: 0; display: grid; gap: 10px; }
        .visual-list li {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 13.5px;
            color: #e2e8f0;
        }
        .visual-list i {
            width: 26px;
            height: 26px;
            border-radius: 8px;
            background: rgba(255, 255, 255, 0.15);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #fbbf24;
        }
        .login-form-side {
            padding: 44px 40px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            background: #ffffff;
        }
        .login-form-side h3 {
            font-size: 22px;
            font-weight: 800;
            color: #0f172a;
            margin: 0 0 6px;
        }
        .login-form-side .subtitle {
            font-size: 13.5px;
            color: #64748b;
            margin-bottom: 24px;
        }
        .form-label {
            font-size: 13px;
            font-weight: 600;
            color: #334155;
        }
        .input-group-text {
            background: #f8fafc;
            border-color: #cbd5e1;
            color: #64748b;
        }
        .form-control {
            border-color: #cbd5e1;
            padding: 11px 14px;
            font-size: 14px;
        }
        .form-control:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 0.2rem rgba(37, 99, 235, 0.15);
        }
        .btn-login {
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            border: none;
            padding: 12px;
            border-radius: 12px;
            font-weight: 700;
            font-size: 14.5px;
            color: #fff;
            box-shadow: 0 8px 20px rgba(37, 99, 235, 0.28);
            transition: all 0.2s ease;
        }
        .btn-login:hover {
            transform: translateY(-1px);
            box-shadow: 0 10px 24px rgba(37, 99, 235, 0.36);
            color: #fff;
        }
        @media (max-width: 767.98px) {
            .login-wrapper { grid-template-columns: 1fr; max-width: 440px; }
            .login-visual { padding: 26px 24px; }
            .visual-title { font-size: 20px; margin: 16px 0 8px; }
            .visual-list { display: none; }
            .login-form-side { padding: 28px 24px; }
        }
    </style>
</head>
<body>
    <div class="login-wrapper">
        <div class="login-visual">
            <div>
                <div class="visual-brand">
                    <div class="visual-logo"><i class="bi bi-book-half"></i></div>
                    <div>
                        <div class="fw-bold" style="font-size:15px;">E-PERPUS <span class="text-warning">SMK</span></div>
                        <div style="font-size:12px; color:#cbd5e1;">SMKN 1 Cikampek</div>
                    </div>
                </div>

                <h2 class="visual-title">Portal Pustakawan &amp; Sirkulasi Buku</h2>
                <p class="visual-desc">
                    Masuk ke dashboard untuk mengelola katalog buku, transaksi peminjaman siswa, pengembalian, serta laporan perpustakaan secara terpusat.
                </p>

                <ul class="visual-list">
                    <li><i class="bi bi-check2"></i> Manajemen katalog &amp; stok buku real-time</li>
                    <li><i class="bi bi-check2"></i> Cetak bukti peminjaman &amp; kontrol pengembalian</li>
                    <li><i class="bi bi-check2"></i> Rekap laporan harian hingga tahunan</li>
                </ul>
            </div>

            <div class="mt-4 pt-3" style="border-top: 1px solid rgba(255,255,255,.15); font-size: 12px; color: rgba(226,232,240,.75);">
                &copy; <?= date('Y') ?> Perpustakaan SMKN 1 Cikampek
            </div>
        </div>

        <div class="login-form-side">
            <h3>Selamat Datang</h3>
            <p class="subtitle">Silakan masuk menggunakan akun pustakawan Anda.</p>

            <?php if ($error): ?>
                <div class="alert alert-danger py-2 px-3 d-flex align-items-center gap-2" role="alert" style="font-size:13.5px; border-radius:12px;">
                    <i class="bi bi-exclamation-triangle-fill"></i>
                    <span><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" autocomplete="off">
                <div class="mb-3">
                    <label class="form-label" for="username">Username</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-person"></i></span>
                        <input type="text" id="username" name="username" class="form-control" required placeholder="Masukkan username" autofocus>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label" for="password">Password</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-lock"></i></span>
                        <input type="password" id="password" name="password" class="form-control" required placeholder="Masukkan password" autocomplete="current-password">
                        <button class="btn btn-outline-secondary" type="button" id="togglePwd" aria-label="Tampilkan password" style="border-color:#cbd5e1;">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-login w-100">
                    <i class="bi bi-box-arrow-in-right me-1"></i> Masuk ke Dashboard
                </button>
            </form>

            <div class="text-center mt-4">
                <a href="index.php" class="text-decoration-none text-muted" style="font-size:13px;">
                    <i class="bi bi-arrow-left me-1"></i> Kembali ke Halaman Depan
                </a>
            </div>
        </div>
    </div>

    <script>
    document.getElementById('togglePwd')?.addEventListener('click', function () {
        const input = document.getElementById('password');
        const icon = this.querySelector('i');
        if (input.type === 'password') {
            input.type = 'text';
            icon.className = 'bi bi-eye-slash';
        } else {
            input.type = 'password';
            icon.className = 'bi bi-eye';
        }
    });
    </script>
</body>
</html>
