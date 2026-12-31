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
        $query = mysqli_query($conn, "SELECT * FROM pustakawan WHERE username='$username' LIMIT 1");

        if (!$conn) {
            die('Database connection not initialized');
        }

        if (mysqli_num_rows($query) > 0) {
            $data = mysqli_fetch_assoc($query);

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
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Perpustakaan</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <style>
        :root{
            --bg1:#0b1220;
            --card: rgba(255,255,255,.08);
            --text:#eaf1ff;
            --muted: rgba(234,241,255,.72);
            --primary:#4f8cff;
            --primary2:#2e6bf6;
        }

        body{
            margin:0;
            font-family: system-ui, -apple-system, Segoe UI, Roboto, Helvetica, Arial, sans-serif;
            background: radial-gradient(900px 600px at 25% -10%, #20345a 0%, var(--bg1) 45%, #070b14 100%);
            min-height:100vh;
            color: var(--text);
        }

        .phone-shell{
            max-width: 430px;
            margin: 14px auto;
            padding: 0 14px;
        }

        .topbar{
            position: sticky;
            top: 0;
            z-index: 5;
            padding: 10px 0;
        }

        .brand{
            display:flex;
            align-items:center;
            gap: 10px;
        }

        .logo{
            width: 44px;
            height: 44px;
            border-radius: 16px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary2) 100%);
            display:flex;
            align-items:center;
            justify-content:center;
            font-weight:900;
        }

        .title{ margin:0; font-size:16px; font-weight:800; }
        .subtitle{ margin:2px 0 0 0; font-size:12px; color: var(--muted); }

        .glass-card{
            margin-top: 10px;
            background: var(--card);
            border: 1px solid rgba(255,255,255,.10);
            border-radius: 20px;
            padding: 16px;
            box-shadow: 0 12px 38px rgba(0,0,0,.25);
            backdrop-filter: blur(10px);
        }

        .field-label{
            color: var(--muted);
            font-size: 12px;
            margin-bottom: 6px;
            font-weight: 700;
        }

        .form-control{
            background: rgba(255,255,255,.06);
            color: var(--text);
            border: 1px solid rgba(255,255,255,.14);
            border-radius: 14px;
            padding: 12px 14px;
        }

        .form-control::placeholder{ color: rgba(234,241,255,.45); }

        .form-control:focus{
            box-shadow: 0 0 0 .25rem rgba(79,140,255,.25);
            border-color: rgba(79,140,255,.6);
            background: rgba(255,255,255,.08);
            color: var(--text);
        }

        .btn-primary{
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary2) 100%);
            border: 0;
            padding: 12px 14px;
            border-radius: 14px;
            font-weight: 800;
        }

        .alert-danger{
            background: rgba(255, 90, 106, .16);
            border: 1px solid rgba(255, 90, 106, .35);
            color: var(--text);
            border-radius: 16px;
            padding: 12px 14px;
        }

        .hint{
            color: var(--muted);
            font-size: 12px;
            margin-top: 10px;
            line-height: 1.35;
        }

        @media (min-width: 500px){
            .phone-shell{ margin-top: 18px; }
        }
    </style>
</head>
<body>
<div class="phone-shell">

    <div class="topbar">
        <div class="brand">
            <div class="logo">P</div>
            <div>
                <p class="title">Login Perpustakaan</p>
                <p class="subtitle">Akses cepat dari HP</p>
            </div>
        </div>
    </div>

    <div class="glass-card">
        <?php if($error): ?>
            <div class="alert alert-danger mb-3"><?= $error ?></div>
        <?php endif; ?>

        <form method="POST" autocomplete="off">

            <div class="mb-3">
                <div class="field-label">Username</div>
                <input type="text" name="username" class="form-control" required placeholder="Masukkan username" inputmode="text">
            </div>

            <div class="mb-3">
                <div class="field-label">Password</div>
                <input type="password" name="password" class="form-control" required placeholder="Masukkan password" autocomplete="current-password">
            </div>

            <button type="submit" class="btn btn-primary w-100" style="margin-top:6px;">
                Login
            </button>

            <div class="hint">
                Jika Anda sudah login sebelumnya, halaman ini akan otomatis diarahkan ke dashboard.
            </div>

        </form>
    </div>
</div>

</body>
</html>

