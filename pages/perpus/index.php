<?php
session_start();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Perpustakaan</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root{
            --bg1:#0b1220;
            --bg2:#121a2b;
            --card: rgba(255,255,255,.08);
            --text:#eaf1ff;
            --muted: rgba(234,241,255,.72);
            --primary:#4f8cff;
            --primary2:#2e6bf6;
            --success:#2ec87a;
        }
        body{
            margin:0;
            min-height:100vh;
            color: var(--text);
            font-family: system-ui, -apple-system, Segoe UI, Roboto, Helvetica, Arial, sans-serif;
            background: radial-gradient(900px 600px at 20% -10%, #20345a 0%, var(--bg1) 45%, #070b14 100%);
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
            justify-content:space-between;
            gap:10px;
        }
        .logo{
            width: 44px;
            height: 44px;
            border-radius: 16px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary2) 100%);
            display:flex;
            align-items:center;
            justify-content:center;
            font-weight: 900;
            flex: 0 0 auto;
        }
        .brand h1{font-size:16px;margin:0;font-weight:900;}
        .brand p{margin:2px 0 0 0;font-size:12px;color:var(--muted);} 

        .glass{
            background: var(--card);
            border: 1px solid rgba(255,255,255,.10);
            border-radius: 20px;
            padding: 16px;
            box-shadow: 0 12px 38px rgba(0,0,0,.25);
            backdrop-filter: blur(10px);
        }

        .hero-card{ padding: 18px; margin-top: 10px; }
        .hero-title{font-size:18px;font-weight:900;margin:0;}
        .hero-sub{color:var(--muted);font-size:13px;margin-top:8px;line-height:1.45;}

        .action-btn{
            display:flex;
            align-items:center;
            justify-content:space-between;
            width:100%;
            text-decoration:none;
            color: var(--text);
            background: rgba(255,255,255,.06);
            border: 1px solid rgba(255,255,255,.12);
            border-radius: 18px;
            padding: 14px 14px;
        }
        .action-btn:hover{ background: rgba(255,255,255,.09); }

        .action-left{
            display:flex; align-items:center; gap:12px;
        }
        .action-icon{
            width: 40px; height: 40px; border-radius: 14px;
            background: rgba(79,140,255,.18);
            border: 1px solid rgba(79,140,255,.35);
            display:flex; align-items:center; justify-content:center;
            font-size: 18px;
        }
        .action-text b{display:block;font-size:14px; font-weight:900;}
        .action-text span{display:block; font-size:12px; color: var(--muted); margin-top:2px;}

        .primary-btn{
            border: 0;
            border-radius: 18px;
            font-weight: 900;
            padding: 14px 14px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary2) 100%);
        }

        .footer-note{color:var(--muted); font-size:12px; margin-top: 12px; line-height:1.45; text-align:center;}

        .list{margin-top:14px; display:grid; gap:10px;}
        .bullet{
            display:flex; gap:10px; align-items:flex-start;
            padding: 12px 12px;
            border-radius: 16px;
            background: rgba(255,255,255,.05);
            border: 1px solid rgba(255,255,255,.10);
        }
        .dot{
            width: 26px; height: 26px; border-radius: 10px;
            background: rgba(46,200,122,.18);
            border: 1px solid rgba(46,200,122,.35);
            display:flex; align-items:center; justify-content:center;
            font-weight: 900;
            flex: 0 0 auto;
        }
        .bullet b{display:block;font-size:13px;font-weight:900;}
        .bullet span{display:block;font-size:12px;color:var(--muted);margin-top:2px;line-height:1.4;}
    </style>
</head>
<body>
    <div class="phone-shell">
        <div class="topbar">
            <div class="brand">
                <div style="display:flex;align-items:center;gap:12px;">
                    <div class="logo">P</div>
                    <div>
                        <h1>Perpustakaan Sekolah</h1>
                        <p>Aplikasi kelola buku & transaksi</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="glass hero-card">
            <p class="hero-title">Kelola perpustakaan lebih cepat dari HP</p>
            <div class="hero-sub">
                Tambah buku, kelola peminjaman & pengembalian, serta laporan perpustakaan.
                Semua dengan tampilan mobile-first.
            </div>

            <div class="list">
                <div class="bullet">
                    <div class="dot">1</div>
                    <div>
                        <b>Tambah / input buku</b>
                        <span>Input data buku dengan form responsif (mobile).</span>
                    </div>
                </div>
                <div class="bullet">
                    <div class="dot">2</div>
                    <div>
                        <b>Peminjaman & pengembalian</b>
                        <span>Alur transaksi tersimpan dan mudah dipantau.</span>
                    </div>
                </div>
                <div class="bullet">
                    <div class="dot">3</div>
                    <div>
                        <b>Laporan perpustakaan</b>
                        <span>Rekap dan ringkasan untuk kebutuhan administrasi.</span>
                    </div>
                </div>
            </div>

            <div class="mt-4" style="display:grid;gap:10px;">
                <a class="action-btn" href="login.php">
                    <div class="action-left">
                        <div class="action-icon">🔑</div>
                        <div class="action-text">
                            <b>Masuk / Login</b>
                            <span>Untuk akses dashboard perpustakaan</span>
                        </div>
                    </div>
                    <div style="color: rgba(234,241,255,.7); font-weight:900;">›</div>
                </a>

                <a class="action-btn" href="tambah.php" style="border-color: rgba(79,140,255,.35); background: rgba(79,140,255,.10);">
                    <div class="action-left">
                        <div class="action-icon" style="background: rgba(79,140,255,.22);">📘</div>
                        <div class="action-text">
                            <b>Tambah Buku (Tanpa Login)</b>
                            <span>Input cepat via form mobile</span>
                        </div>
                    </div>
                    <div style="color: rgba(234,241,255,.7); font-weight:900;">›</div>
                </a>

                <div class="footer-note">
                    Gunakan koneksi internet stabil untuk upload cover.
                </div>
            </div>
        </div>

    </div>
</body>
</html>

