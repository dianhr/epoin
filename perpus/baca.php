<?php
/**
 * Pembaca Flipbook 3D Interaktif — ePerpus Digital SMKN 1 Cikampek
 * Menggunakan PDF.js + StPageFlip (client-side lazy render, responsif Desktop & HP)
 */
session_start();
date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/flipbook_db.php';
flipbook_ensure_table($conn);

// Cek login (semua role E-Poin atau siswa yang sedang login)
$is_logged_in = !empty($_SESSION['id_user']) || !empty($_SESSION['login_siswa']) || !empty($_SESSION['perpus_login']);
if (!$is_logged_in) {
    header('Location: ../login.php');
    exit;
}

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(404);
    die('Flipbook tidak ditemukan.');
}

$fb = null;
if ($st = $conn->prepare("SELECT * FROM perpus_flipbook WHERE id = ? LIMIT 1")) {
    $st->bind_param('i', $id);
    if ($st->execute()) {
        $fb = $st->get_result()->fetch_assoc();
    }
    $st->close();
}

if (!$fb) {
    http_response_code(404);
    die('Data flipbook tidak ditemukan.');
}

// Role checks
$sess_level = strtolower(trim((string)($_SESSION['level'] ?? '')));
$sess_roles = [];
if ($sess_level !== '') $sess_roles[] = $sess_level;
if (!empty($_SESSION['roles']) && is_array($_SESSION['roles'])) {
    foreach ($_SESSION['roles'] as $r) {
        $rn = strtolower(trim((string)$r));
        if ($rn !== '') $sess_roles[] = $rn;
    }
}
$is_perpus_staff = !empty(array_intersect($sess_roles, ['admin', 'admin_perpus', 'pustakawan', 'perpus'])) || !empty($_SESSION['perpus_login']);
$is_author_guru  = ($fb['created_by_role'] === 'guru' && !empty($_SESSION['id_guru']) && (int)$fb['created_by_id'] === (int)$_SESSION['id_guru']);

// Jika belum approved, hanya pustakawan/admin atau guru pembuat yang boleh preview
if ($fb['status'] !== 'approved' && !$is_perpus_staff && !$is_author_guru) {
    http_response_code(403);
    die('Flipbook ini sedang menunggu persetujuan pustakawan.');
}

// Tambah counter views jika status approved
if ($fb['status'] === 'approved') {
    if ($stV = @$conn->prepare("UPDATE perpus_flipbook SET views = views + 1 WHERE id = ?")) {
        $stV->bind_param('i', $id);
        $stV->execute();
        $stV->close();
    }
    $fb['views'] = (int)$fb['views'] + 1;
}

$pdfFile = basename((string)$fb['file_pdf']);
$pdfUrl  = 'uploads/flipbook/' . rawurlencode($pdfFile);
if (!is_file(__DIR__ . '/uploads/flipbook/' . $pdfFile)) {
    http_response_code(404);
    die('File PDF flipbook tidak ditemukan di server.');
}

$canDownload = ((int)$fb['allow_download'] === 1) || $is_perpus_staff || $is_author_guru;
$backUrl = !empty($_SESSION['login_siswa']) ? '../pages/osis/dashboard.php?menu=eperpus'
    : ($is_perpus_staff ? 'index.php?tab=flipbook' : '../guru/flipbook.php');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($fb['judul'], ENT_QUOTES, 'UTF-8') ?> — Flipbook ePerpus</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        html, body {
            margin: 0;
            padding: 0;
            height: 100%;
            background: radial-gradient(circle at 50% 20%, #163832 0%, #0a1f1c 60%, #05110f 100%);
            color: #f1f5f9;
            font-family: 'Plus Jakarta Sans', system-ui, sans-serif;
            overflow: hidden;
            display: flex;
            flex-direction: column;
        }
        .fb-topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 10px 16px;
            background: rgba(5, 22, 18, 0.85);
            backdrop-filter: blur(10px);
            border-bottom: 1px solid rgba(255,255,255,0.1);
            z-index: 30;
        }
        .fb-title-wrap { min-width: 0; flex: 1; }
        .fb-title {
            font-size: 0.96rem;
            font-weight: 800;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .fb-sub {
            font-size: 0.74rem;
            color: #94a3b8;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .fb-btn {
            border: 1px solid rgba(255,255,255,0.16);
            background: rgba(255,255,255,0.08);
            color: #fff;
            border-radius: 10px;
            padding: 6px 12px;
            font-size: 0.82rem;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
            transition: all 0.16s ease;
        }
        .fb-btn:hover { background: rgba(255,255,255,0.18); color: #fff; }
        .fb-btn-amber {
            background: linear-gradient(135deg, #f59e0b, #d97706);
            border-color: transparent;
            color: #fff;
        }
        .fb-stage {
            flex: 1;
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
            overflow: auto;
        }
        #flipbookHost {
            transition: transform 0.2s ease;
            transform-origin: center center;
        }
        .fb-page {
            background: #fff;
            overflow: hidden;
            box-shadow: 0 12px 32px rgba(0,0,0,0.45);
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
        }
        .fb-page canvas {
            width: 100%;
            height: 100%;
            display: block;
            object-fit: contain;
        }
        .fb-page-loading {
            color: #64748b;
            font-size: 0.8rem;
            font-weight: 600;
        }
        .fb-bottombar {
            display: flex;
            align-items: center;
            justify-content: center;
            flex-wrap: wrap;
            gap: 8px;
            padding: 10px 14px;
            background: rgba(5, 22, 18, 0.9);
            border-top: 1px solid rgba(255,255,255,0.1);
            z-index: 30;
        }
        .fb-page-input {
            width: 54px;
            text-align: center;
            background: rgba(255,255,255,0.1);
            border: 1px solid rgba(255,255,255,0.2);
            color: #fff;
            border-radius: 8px;
            padding: 4px 6px;
            font-weight: 700;
            font-size: 0.84rem;
        }
        .fb-loader-overlay {
            position: absolute;
            inset: 0;
            background: rgba(5, 17, 15, 0.88);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 10px;
            z-index: 40;
        }
        .fb-spinner {
            width: 42px;
            height: 42px;
            border: 4px solid rgba(255,255,255,0.15);
            border-top-color: #f59e0b;
            border-radius: 50%;
            animation: fbSpin 0.8s linear infinite;
        }
        @keyframes fbSpin { to { transform: rotate(360deg); } }
        .fb-status-pill {
            padding: 3px 10px;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 700;
            background: rgba(245, 158, 11, 0.2);
            color: #fde68a;
            border: 1px solid rgba(245, 158, 11, 0.4);
        }
        @media (max-width: 640px) {
            .fb-hide-sm { display: none !important; }
            .fb-topbar { padding: 8px 10px; }
            .fb-stage { padding: 8px; }
        }
    </style>
</head>
<body>
    <header class="fb-topbar">
        <a href="<?= htmlspecialchars($backUrl, ENT_QUOTES, 'UTF-8') ?>" class="fb-btn">
            <i class="bi bi-arrow-left"></i><span class="fb-hide-sm">Kembali</span>
        </a>
        <div class="fb-title-wrap">
            <div class="fb-title">
                <?= htmlspecialchars($fb['judul'], ENT_QUOTES, 'UTF-8') ?>
                <?php if ($fb['status'] !== 'approved'): ?>
                    <span class="fb-status-pill ms-1">Preview (<?= strtoupper(htmlspecialchars($fb['status'])) ?>)</span>
                <?php endif; ?>
            </div>
            <div class="fb-sub">
                <?= htmlspecialchars($fb['kategori']) ?> &bull;
                <?= htmlspecialchars($fb['pengarang'] ?: $fb['created_by_name']) ?> &bull;
                <i class="bi bi-eye"></i> <?= number_format((int)$fb['views']) ?>x dibaca
            </div>
        </div>
        <div style="display:flex; gap:6px; flex-shrink:0;">
            <?php if ($canDownload): ?>
                <a href="<?= htmlspecialchars($pdfUrl, ENT_QUOTES, 'UTF-8') ?>" download class="fb-btn fb-btn-amber" title="Unduh PDF">
                    <i class="bi bi-download"></i><span class="fb-hide-sm">PDF</span>
                </a>
            <?php endif; ?>
            <button type="button" class="fb-btn" id="btnSound" title="Suara Balik Halaman">
                <i class="bi bi-volume-up-fill"></i>
            </button>
            <button type="button" class="fb-btn" id="btnFullscreen" title="Layar Penuh">
                <i class="bi bi-arrows-fullscreen"></i>
            </button>
        </div>
    </header>

    <main class="fb-stage" id="fbStage">
        <div class="fb-loader-overlay" id="fbLoader">
            <div class="fb-spinner"></div>
            <div style="font-weight:700; font-size:0.9rem;">Memuat Flipbook 3D...</div>
            <div style="font-size:0.78rem; color:#94a3b8;" id="fbLoadInfo">Mengunduh dokumen PDF</div>
        </div>
        <div id="flipbookHost"></div>
    </main>

    <footer class="fb-bottombar">
        <button type="button" class="fb-btn" id="btnPrev"><i class="bi bi-chevron-left"></i><span class="fb-hide-sm">Sebelumnya</span></button>
        <div style="display:inline-flex; align-items:center; gap:6px; font-size:0.84rem;">
            <span>Hal</span>
            <input type="number" id="inpPage" class="fb-page-input" min="1" value="1">
            <span>/ <strong id="lblTotal">-</strong></span>
        </div>
        <button type="button" class="fb-btn" id="btnNext"><span class="fb-hide-sm">Berikutnya</span><i class="bi bi-chevron-right"></i></button>
        <span style="width:1px; height:22px; background:rgba(255,255,255,0.15); margin:0 4px;"></span>
        <button type="button" class="fb-btn" id="btnZoomOut" title="Perkecil"><i class="bi bi-zoom-out"></i></button>
        <button type="button" class="fb-btn" id="btnZoomReset" title="Reset Zoom"><span id="lblZoom">100%</span></button>
        <button type="button" class="fb-btn" id="btnZoomIn" title="Perbesar"><i class="bi bi-zoom-in"></i></button>
    </footer>

    <!-- PDF.js & StPageFlip -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/page-flip@2.0.7/dist/js/page-flip.browser.min.js"></script>
    <script>
    (function () {
        'use strict';
        const PDF_URL = <?= json_encode($pdfUrl) ?>;
        pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';

        const host     = document.getElementById('flipbookHost');
        const loader   = document.getElementById('fbLoader');
        const loadInfo = document.getElementById('fbLoadInfo');
        const inpPage  = document.getElementById('inpPage');
        const lblTotal = document.getElementById('lblTotal');
        const lblZoom  = document.getElementById('lblZoom');
        const btnSound = document.getElementById('btnSound');

        let pdfDoc   = null;
        let pageFlip = null;
        let rendered = new Set();
        let soundOn  = true;
        let zoom     = 1;

        function playFlipSound() {
            if (!soundOn) return;
            try {
                const ctx = new (window.AudioContext || window.webkitAudioContext)();
                const dur = 0.09;
                const buf = ctx.createBuffer(1, ctx.sampleRate * dur, ctx.sampleRate);
                const data = buf.getChannelData(0);
                for (let i = 0; i < data.length; i++) {
                    const env = Math.sin((i / data.length) * Math.PI);
                    data[i] = (Math.random() * 2 - 1) * env * 0.12;
                }
                const src = ctx.createBufferSource();
                src.buffer = buf;
                const filt = ctx.createBiquadFilter();
                filt.type = 'bandpass';
                filt.frequency.value = 1800;
                src.connect(filt);
                filt.connect(ctx.destination);
                src.start();
            } catch (_) {}
        }

        async function renderPdfPage(pageNum) {
            if (!pdfDoc || pageNum < 1 || pageNum > pdfDoc.numPages || rendered.has(pageNum)) return;
            rendered.add(pageNum);
            const pageEl = document.getElementById('fbPage_' + pageNum);
            if (!pageEl) return;
            try {
                const page = await pdfDoc.getPage(pageNum);
                const vp = page.getViewport({ scale: 1.6 });
                const canvas = document.createElement('canvas');
                canvas.width = vp.width;
                canvas.height = vp.height;
                const ctx = canvas.getContext('2d');
                await page.render({ canvasContext: ctx, viewport: vp }).promise;
                pageEl.innerHTML = '';
                pageEl.appendChild(canvas);
            } catch (e) {
                pageEl.innerHTML = '<div class="fb-page-loading">Gagal memuat hal ' + pageNum + '</div>';
            }
        }

        function preloadAround(idxZeroBased) {
            const p = idxZeroBased + 1;
            [p - 1, p, p + 1, p + 2, p + 3].forEach(n => renderPdfPage(n));
        }

        async function init() {
            try {
                pdfDoc = await pdfjsLib.getDocument(PDF_URL).promise;
                const total = pdfDoc.numPages;
                lblTotal.textContent = total;
                inpPage.max = total;
                loadInfo.textContent = 'Menyiapkan ' + total + ' halaman...';

                // Ambil rasio halaman pertama
                const p1 = await pdfDoc.getPage(1);
                const vp1 = p1.getViewport({ scale: 1 });
                const ratio = vp1.width / vp1.height;

                const stage = document.getElementById('fbStage');
                const isMobile = window.innerWidth < 820;
                const maxH = Math.max(360, stage.clientHeight - 36);
                const maxW = isMobile ? Math.max(260, stage.clientWidth - 24) : Math.max(320, (stage.clientWidth - 64) / 2);

                let pageH = maxH;
                let pageW = Math.round(pageH * ratio);
                if (pageW > maxW) {
                    pageW = Math.round(maxW);
                    pageH = Math.round(pageW / ratio);
                }

                // Buat elemen halaman kosong untuk StPageFlip
                for (let i = 1; i <= total; i++) {
                    const div = document.createElement('div');
                    div.className = 'fb-page';
                    div.id = 'fbPage_' + i;
                    div.innerHTML = '<div class="fb-page-loading">Halaman ' + i + '...</div>';
                    host.appendChild(div);
                }

                pageFlip = new St.PageFlip(host, {
                    width: pageW,
                    height: pageH,
                    size: 'fixed',
                    usePortrait: isMobile,
                    showCover: true,
                    mobileScrollSupport: true,
                    maxShadowOpacity: 0.45,
                    flippingTime: 650
                });
                pageFlip.loadFromHTML(document.querySelectorAll('.fb-page'));

                pageFlip.on('flip', (e) => {
                    const cur = (e.data || 0) + 1;
                    inpPage.value = cur;
                    playFlipSound();
                    preloadAround(e.data || 0);
                });

                // Render 3 halaman pertama sebelum menutup loader
                await renderPdfPage(1);
                renderPdfPage(2);
                renderPdfPage(3);
                loader.style.display = 'none';
            } catch (err) {
                loadInfo.textContent = 'Gagal memuat PDF: ' + (err.message || err);
            }
        }

        document.getElementById('btnPrev').addEventListener('click', () => pageFlip && pageFlip.flipPrev());
        document.getElementById('btnNext').addEventListener('click', () => pageFlip && pageFlip.flipNext());
        inpPage.addEventListener('change', () => {
            if (!pageFlip || !pdfDoc) return;
            let p = parseInt(inpPage.value, 10) || 1;
            p = Math.max(1, Math.min(pdfDoc.numPages, p));
            inpPage.value = p;
            pageFlip.flip(p - 1);
            preloadAround(p - 1);
        });

        function applyZoom() {
            host.style.transform = 'scale(' + zoom.toFixed(2) + ')';
            lblZoom.textContent = Math.round(zoom * 100) + '%';
        }
        document.getElementById('btnZoomIn').addEventListener('click', () => { zoom = Math.min(2.0, zoom + 0.15); applyZoom(); });
        document.getElementById('btnZoomOut').addEventListener('click', () => { zoom = Math.max(0.7, zoom - 0.15); applyZoom(); });
        document.getElementById('btnZoomReset').addEventListener('click', () => { zoom = 1; applyZoom(); });

        btnSound.addEventListener('click', () => {
            soundOn = !soundOn;
            btnSound.innerHTML = soundOn ? '<i class="bi bi-volume-up-fill"></i>' : '<i class="bi bi-volume-mute-fill"></i>';
        });

        document.getElementById('btnFullscreen').addEventListener('click', () => {
            if (!document.fullscreenElement) {
                document.documentElement.requestFullscreen && document.documentElement.requestFullscreen();
            } else {
                document.exitFullscreen && document.exitFullscreen();
            }
        });

        document.addEventListener('keydown', (e) => {
            if (!pageFlip) return;
            if (e.key === 'ArrowRight') pageFlip.flipNext();
            if (e.key === 'ArrowLeft') pageFlip.flipPrev();
        });

        init();
    })();
    </script>
</body>
</html>
