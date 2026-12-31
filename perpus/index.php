<?php
session_start();
@include __DIR__ . '/../config/koneksi.php';

$stat_buku = 0;
$stat_tersedia = 0;
$stat_dipinjam = 0;

if (isset($conn) && $conn instanceof mysqli) {
    if ($r = @$conn->query("SELECT COUNT(*) AS total FROM buku")) {
        $stat_buku = (int)($r->fetch_assoc()['total'] ?? 0);
    }
    if ($r = @$conn->query("SELECT COUNT(*) AS total FROM buku WHERE status = 'tersedia' OR status IS NULL OR status = ''")) {
        $stat_tersedia = (int)($r->fetch_assoc()['total'] ?? 0);
    }
    if ($r = @$conn->query("SELECT COUNT(*) AS total FROM peminjaman WHERE status = 'dipinjam'")) {
        $stat_dipinjam = (int)($r->fetch_assoc()['total'] ?? 0);
    }
}
$is_logged_in = !empty($_SESSION['perpus_login']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Perpustakaan Digital - SMKN 1 Cikampek</title>
    <meta name="theme-color" content="#0f172a">
    <link rel="manifest" href="manifest.webmanifest">
    <link rel="icon" type="image/png" href="assets/icons/icon-192.png">
    <link rel="apple-touch-icon" href="assets/icons/icon-192.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root {
            --bg-dark: #070d1a;
            --surface: rgba(255, 255, 255, 0.06);
            --surface-border: rgba(255, 255, 255, 0.12);
            --text: #f1f5f9;
            --muted: #94a3b8;
            --primary: #3b82f6;
            --primary-dark: #1d4ed8;
            --accent: #f59e0b;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            color: var(--text);
            font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            background:
                radial-gradient(900px 520px at 12% -5%, rgba(37, 99, 235, 0.34), transparent 60%),
                radial-gradient(750px 520px at 92% 105%, rgba(245, 158, 11, 0.18), transparent 60%),
                linear-gradient(160deg, #0b1324 0%, #070d1a 100%);
            display: flex;
            flex-direction: column;
        }
        .landing-nav {
            max-width: 1180px;
            width: 100%;
            margin: 0 auto;
            padding: 20px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
        }
        .brand-wrap {
            display: flex;
            align-items: center;
            gap: 12px;
            text-decoration: none;
            color: #fff;
        }
        .brand-icon {
            width: 48px;
            height: 48px;
            border-radius: 14px;
            background: rgba(255, 255, 255, 0.95);
            padding: 4px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 8px 22px rgba(37, 99, 235, 0.28);
            overflow: hidden;
            flex-shrink: 0;
        }
        .brand-icon img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            display: block;
        }
        .brand-title { font-size: 17px; font-weight: 800; margin: 0; letter-spacing: 0.2px; }
        .brand-title span { color: #fbbf24; }
        .brand-sub { font-size: 12px; color: var(--muted); margin: 0; }

        .landing-main {
            flex: 1;
            display: flex;
            align-items: center;
            max-width: 1180px;
            width: 100%;
            margin: 0 auto;
            padding: 16px 24px 44px;
        }
        .hero-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 14px;
            border-radius: 999px;
            background: rgba(59, 130, 246, 0.16);
            border: 1px solid rgba(59, 130, 246, 0.36);
            color: #93c5fd;
            font-size: 12.5px;
            font-weight: 600;
            margin-bottom: 18px;
        }
        .hero-heading {
            font-size: clamp(2rem, 3.6vw, 3rem);
            font-weight: 800;
            line-height: 1.15;
            margin: 0 0 16px;
            letter-spacing: -0.02em;
        }
        .hero-heading span {
            background: linear-gradient(90deg, #60a5fa, #fbbf24);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        .hero-desc {
            font-size: 15.5px;
            color: #cbd5e1;
            line-height: 1.65;
            max-width: 560px;
            margin-bottom: 26px;
        }
        .mini-stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 26px;
        }
        .mini-stat {
            background: var(--surface);
            border: 1px solid var(--surface-border);
            border-radius: 16px;
            padding: 14px 16px;
            backdrop-filter: blur(10px);
        }
        .mini-stat-num { font-size: 24px; font-weight: 800; color: #fff; line-height: 1.1; }
        .mini-stat-lbl { font-size: 12px; color: var(--muted); margin-top: 4px; }

        .feature-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
        }
        .feature-item {
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 14px;
            padding: 14px;
        }
        .feature-item i {
            font-size: 18px;
            color: #60a5fa;
            margin-bottom: 8px;
            display: inline-block;
        }
        .feature-item h6 { font-size: 13.5px; font-weight: 700; margin: 0 0 4px; color: #fff; }
        .feature-item p { font-size: 12px; color: var(--muted); margin: 0; line-height: 1.45; }

        .portal-panel {
            background: rgba(15, 23, 42, 0.72);
            border: 1px solid rgba(148, 163, 184, 0.22);
            border-radius: 24px;
            padding: 28px;
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.42);
            backdrop-filter: blur(16px);
        }
        .portal-panel h5 { font-size: 18px; font-weight: 800; margin: 0 0 6px; }
        .portal-panel .sub { font-size: 13px; color: var(--muted); margin-bottom: 20px; }

        .action-tile {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            padding: 16px 18px;
            border-radius: 16px;
            text-decoration: none;
            color: #fff;
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid rgba(255, 255, 255, 0.12);
            transition: all 0.2s ease;
            margin-bottom: 12px;
        }
        .action-tile:hover {
            transform: translateY(-2px);
            background: rgba(59, 130, 246, 0.18);
            border-color: rgba(96, 165, 250, 0.5);
            color: #fff;
        }
        .action-tile.primary-tile {
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            border-color: rgba(147, 197, 253, 0.4);
            box-shadow: 0 10px 24px rgba(37, 99, 235, 0.35);
        }
        .action-tile.primary-tile:hover {
            background: linear-gradient(135deg, #3b82f6, #2563eb);
        }
        .tile-icon {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.14);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            flex-shrink: 0;
        }
        .tile-text b { display: block; font-size: 14.5px; font-weight: 700; }
        .tile-text span { display: block; font-size: 12px; color: rgba(241, 245, 249, 0.78); margin-top: 2px; }

        .landing-footer {
            text-align: center;
            padding: 16px 24px;
            font-size: 12.5px;
            color: #64748b;
            border-top: 1px solid rgba(255, 255, 255, 0.06);
        }

        @media (max-width: 767.98px) {
            .feature-grid { grid-template-columns: 1fr; }
            .mini-stats { grid-template-columns: repeat(3, 1fr); }
            .portal-panel { padding: 20px; }
        }
    </style>
</head>
<body>
    <header class="landing-nav">
        <a href="index.php" class="brand-wrap">
            <div class="brand-icon"><img src="../assets/logo.png" alt="Logo SMKN 1 Cikampek"></div>
            <div>
                <p class="brand-title">E-PERPUS <span>SMK</span></p>
                <p class="brand-sub">SMKN 1 Cikampek &bull; Portal Perpustakaan</p>
            </div>
        </a>
        <div class="d-flex align-items-center gap-2">
            <button type="button" id="btnInstallTop" class="btn btn-warning btn-sm px-3 rounded-pill fw-semibold text-dark" onclick="triggerPerpusInstall()">
                <i class="bi bi-download me-1"></i> Install Aplikasi
            </button>
            <?php if ($is_logged_in): ?>
                <a href="dashboard.php" class="btn btn-primary btn-sm px-3 rounded-pill fw-semibold">
                    <i class="bi bi-speedometer2 me-1"></i> Dashboard
                </a>
            <?php else: ?>
                <a href="login.php" class="btn btn-outline-light btn-sm px-3 rounded-pill fw-semibold">
                    <i class="bi bi-box-arrow-in-right me-1"></i> Masuk
                </a>
            <?php endif; ?>
        </div>
    </header>

    <main class="landing-main">
        <div class="row g-4 align-items-center w-100">
            <div class="col-lg-7">
                <div class="hero-badge">
                    <i class="bi bi-stars"></i> Sistem Manajemen Perpustakaan Digital
                </div>
                <h1 class="hero-heading">
                    Kelola Koleksi &amp; Sirkulasi Buku <span>Lebih Modern &amp; Cepat</span>
                </h1>
                <p class="hero-desc">
                    Platform terintegrasi untuk katalog buku, pencatatan peminjaman &amp; pengembalian siswa, hingga rekap laporan perpustakaan — nyaman diakses dari laptop maupun perangkat mobile.
                </p>

                <div class="mini-stats">
                    <div class="mini-stat">
                        <div class="mini-stat-num"><?= number_format($stat_buku) ?></div>
                        <div class="mini-stat-lbl">Total Koleksi Buku</div>
                    </div>
                    <div class="mini-stat">
                        <div class="mini-stat-num text-success"><?= number_format($stat_tersedia) ?></div>
                        <div class="mini-stat-lbl">Buku Tersedia</div>
                    </div>
                    <div class="mini-stat">
                        <div class="mini-stat-num text-warning"><?= number_format($stat_dipinjam) ?></div>
                        <div class="mini-stat-lbl">Sedang Dipinjam</div>
                    </div>
                </div>

                <div class="feature-grid">
                    <div class="feature-item">
                        <i class="bi bi-journal-richtext"></i>
                        <h6>Katalog Terstruktur</h6>
                        <p>Pencarian cepat kode, judul, pengarang, penerbit, dan cover buku.</p>
                    </div>
                    <div class="feature-item">
                        <i class="bi bi-arrow-left-right"></i>
                        <h6>Sirkulasi Real-Time</h6>
                        <p>Peminjaman, cetak bukti transaksi, dan konfirmasi pengembalian.</p>
                    </div>
                    <div class="feature-item">
                        <i class="bi bi-bar-chart-steps"></i>
                        <h6>Laporan Otomatis</h6>
                        <p>Rekap harian, mingguan, bulanan, dan tahunan siap administrasi.</p>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="portal-panel">
                    <h5>Akses Portal Perpustakaan</h5>
                    <p class="sub">Pilih menu di bawah untuk mulai mengelola perpustakaan.</p>

                    <a href="<?= $is_logged_in ? 'dashboard.php' : 'login.php' ?>" class="action-tile primary-tile">
                        <div class="d-flex align-items-center gap-3">
                            <div class="tile-icon"><i class="bi bi-shield-lock-fill"></i></div>
                            <div class="tile-text">
                                <b><?= $is_logged_in ? 'Buka Dashboard Pustakawan' : 'Masuk / Login Pustakawan' ?></b>
                                <span>Akses penuh katalog, sirkulasi &amp; laporan</span>
                            </div>
                        </div>
                        <i class="bi bi-arrow-right fs-5"></i>
                    </a>

                    <a href="tambah.php" class="action-tile">
                        <div class="d-flex align-items-center gap-3">
                            <div class="tile-icon"><i class="bi bi-book-fill text-info"></i></div>
                            <div class="tile-text">
                                <b>Input Cepat Buku</b>
                                <span>Tambah koleksi buku baru tanpa login</span>
                            </div>
                        </div>
                        <i class="bi bi-chevron-right"></i>
                    </a>

                    <button type="button" id="tileInstallApp" class="action-tile w-100 text-start" onclick="triggerPerpusInstall()" style="border-color: rgba(245, 158, 11, 0.4); background: rgba(245, 158, 11, 0.12);">
                        <div class="d-flex align-items-center gap-3">
                            <div class="tile-icon" style="background: rgba(245, 158, 11, 0.22);"><i class="bi bi-windows text-warning"></i></div>
                            <div class="tile-text">
                                <b id="tileInstallTitle">Install Aplikasi (Windows / HP)</b>
                                <span id="tileInstallSub">Pasang di desktop Windows atau layar utama HP</span>
                            </div>
                        </div>
                        <i class="bi bi-download text-warning"></i>
                    </button>

                    <div class="mt-3 p-3 rounded-3" style="background: rgba(255,255,255,.04); border: 1px dashed rgba(148,163,184,.25); font-size: 12.5px; color: #94a3b8;">
                        <i class="bi bi-info-circle text-warning me-1"></i>
                        Pastikan koneksi stabil saat mengunggah gambar cover buku.
                    </div>
                </div>
            </div>
        </div>
    </main>

    <footer class="landing-footer">
        &copy; <?= date('Y') ?> Perpustakaan SMKN 1 Cikampek &bull; Bagian dari Ekosistem E-Poin
    </footer>

    <!-- Modal Panduan Install Manual (fallback jika browser belum memicu prompt otomatis) -->
    <div class="modal fade" id="installGuideModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content bg-dark text-light border border-secondary rounded-4">
                <div class="modal-header border-secondary">
                    <h5 class="modal-title fw-bold"><i class="bi bi-download text-warning me-2"></i>Cara Install E-Perpus SMK</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body" style="font-size: 14px; line-height: 1.6;">
                    <div class="mb-3">
                        <div class="fw-bold text-warning mb-1"><i class="bi bi-windows me-1"></i> Di Laptop / PC Windows (Chrome / Edge):</div>
                        <ol class="mb-0 ps-3 text-light-emphasis" style="color:#cbd5e1 !important;">
                            <li>Klik ikon <b>Install</b> (<i class="bi bi-box-arrow-in-down"></i> / layar + panah) di ujung kanan kolom alamat browser.</li>
                            <li>Atau klik menu titik tiga (<b>⋮</b>) &rarr; <b>Save and share / Apps</b> &rarr; <b>Install E-Perpus SMKN 1 Cikampek</b>.</li>
                            <li>Klik <b>Install</b> — pintasan aplikasi akan muncul di Desktop &amp; Start Menu Windows.</li>
                        </ol>
                    </div>
                    <div>
                        <div class="fw-bold text-info mb-1"><i class="bi bi-phone me-1"></i> Di HP Android / iPhone:</div>
                        <ol class="mb-0 ps-3" style="color:#cbd5e1;">
                            <li><b>Android (Chrome):</b> Klik menu <b>⋮</b> &rarr; <b>Install app / Tambahkan ke layar utama</b>.</li>
                            <li><b>iPhone (Safari):</b> Klik tombol <b>Share</b> &rarr; <b>Add to Home Screen</b>.</li>
                        </ol>
                    </div>
                </div>
                <div class="modal-footer border-secondary">
                    <button type="button" class="btn btn-primary btn-sm px-4 rounded-pill" data-bs-dismiss="modal">Mengerti</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    (function () {
        let deferredPrompt = null;
        const btnTop = document.getElementById('btnInstallTop');
        const tileTitle = document.getElementById('tileInstallTitle');
        const tileSub = document.getElementById('tileInstallSub');

        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function () {
                navigator.serviceWorker.register('./sw.js', { scope: './' }).catch(function () {});
            });
        }

        function markInstalled() {
            if (btnTop) {
                btnTop.className = 'btn btn-success btn-sm px-3 rounded-pill fw-semibold';
                btnTop.innerHTML = '<i class="bi bi-check-circle-fill me-1"></i> Terinstall';
                btnTop.disabled = true;
            }
            if (tileTitle) tileTitle.textContent = 'Aplikasi Sudah Terinstall';
            if (tileSub) tileSub.textContent = 'Anda sedang menjalankan E-Perpus dalam mode aplikasi';
        }

        const isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
        if (isStandalone) {
            markInstalled();
        }

        window.addEventListener('beforeinstallprompt', function (e) {
            e.preventDefault();
            deferredPrompt = e;
            if (tileSub) tileSub.textContent = 'Siap dipasang — klik untuk install langsung ke perangkat';
        });

        window.addEventListener('appinstalled', function () {
            deferredPrompt = null;
            markInstalled();
        });

        window.triggerPerpusInstall = async function () {
            if (isStandalone) return;
            if (deferredPrompt) {
                deferredPrompt.prompt();
                try {
                    const choice = await deferredPrompt.userChoice;
                    if (choice && choice.outcome === 'accepted') {
                        markInstalled();
                    }
                } catch (err) {}
                deferredPrompt = null;
            } else {
                const modalEl = document.getElementById('installGuideModal');
                if (modalEl && window.bootstrap) {
                    new bootstrap.Modal(modalEl).show();
                } else {
                    alert('Untuk menginstall di Windows (Chrome/Edge): klik ikon Install di kanan address bar, atau menu (⋮) > Apps > Install E-Perpus SMK.');
                }
            }
        };
    })();
    </script>
</body>
</html>
