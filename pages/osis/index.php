<?php
// Halaman ini berfungsi sebagai gerbang utama untuk modul pemilihan OSIS.
// Menyediakan navigasi bagi siswa untuk memilih dan bagi admin untuk melihat hasil.
session_start();

// Arahkan pengguna jika sudah login
if (isset($_SESSION['login_siswa'])) {
    header("Location: dashboard.php");
    exit;
}
// Arahkan admin OSIS ke dashboard jika sudah login
if (isset($_SESSION['login_admin']) && $_SESSION['username'] === 'admin_osis') {
    header("Location: admin_dashboard.php");
    exit;
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Portal Pemilihan OSIS, MPK & Satgas</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body {
            background: linear-gradient(135deg, #00796b, #004d40);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
            color: #333;
        }
        .container {
            max-width: 800px;
            width: 100%;
            background: rgba(255, 255, 255, 0.98);
            border-radius: 20px;
            padding: 40px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
            text-align: center;
        }
        h1 {
            color: #004d40;
            margin-bottom: 15px;
            font-size: 2.5rem;
        }
        .subtitle {
            color: #555;
            margin-bottom: 40px;
            font-size: 1.1rem;
            line-height: 1.6;
        }
        .card-container {
            display: flex;
            gap: 30px;
            justify-content: center;
        }
        .card {
            background: #fff;
            border-radius: 15px;
            padding: 30px;
            width: 300px;
            text-decoration: none;
            color: inherit;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            transition: transform 0.3s, box-shadow 0.3s;
        }
        .card:hover {
            transform: translateY(-10px);
            box-shadow: 0 15px 25px rgba(0,0,0,0.15);
        }
        .card h2 { color: #00796b; margin-bottom: 10px; }
        .card p { color: #666; font-size: 0.95rem; }
        @media (max-width: 768px) {
            .card-container { flex-direction: column; align-items: center; }
            h1 { font-size: 2rem; }
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Portal Pemilihan Online</h1>
        <p class="subtitle">Selamat datang di sistem pemilihan OSIS, MPK, dan Satgas. <br>Silakan pilih peran Anda untuk melanjutkan.</p>
        <div class="card-container">
            <a href="../../login_siswa.php" class="card">
                <h2>Masuk sebagai Siswa</h2>
                <p>Gunakan hak pilih Anda untuk memilih kandidat terbaik.</p>
            </a>
            <a href="login_osis.php" class="card">
                <h2>Masuk sebagai Pengurus Organisasi</h2>
                <p>Akses rekapitulasi dan kelola data pemilihan.</p>
            </a>
        </div>
    </div>
</body>
</html>