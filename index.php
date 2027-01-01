<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

$isAjaxRequest = (
    ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && in_array($_POST['action'], ['verify_nis', 'send_chat'], true))
    || ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get_chats')
);

if ($isAjaxRequest) {
    require_once 'config/koneksi.php';
}

// AJAX HANDLER - VERIFY NIS
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'verify_nis') {
    header('Content-Type: application/json');
    if (!$conn) { echo json_encode(['status'=>'error','message'=>'Database tidak tersedia!']); exit; }
    $nis = trim($_POST['nis'] ?? '');
    $inputKelas = trim($_POST['kelas'] ?? '');
    if (empty($nis) || empty($inputKelas)) { echo json_encode(['status'=>'error','message'=>'NIS dan Kelas wajib diisi!']); exit; }
    $cekSiswa = $conn->query("SHOW TABLES LIKE 'tb_siswa'");
    $cekKelas = $conn->query("SHOW TABLES LIKE 'tb_kelas'");
    if (!$cekSiswa || !$cekKelas) { echo json_encode(['status'=>'error','message'=>'Query database gagal!']); exit; }
    if ($cekSiswa->num_rows == 0 || $cekKelas->num_rows == 0) { echo json_encode(['status'=>'error','message'=>'Database belum siap!']); exit; }
    $stmt = $conn->prepare("SELECT s.nama_siswa, k.nama_kelas FROM tb_siswa s INNER JOIN tb_kelas k ON s.id_kelas = k.id_kelas WHERE s.nis = ? AND LOWER(k.nama_kelas) = LOWER(?) LIMIT 1");
    $stmt->bind_param("ss", $nis, $inputKelas);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result && $result->num_rows > 0) {
        $row = $result->fetch_assoc();
        echo json_encode(['status'=>'success','nama'=>$row['nama_siswa'],'kelas'=>$row['nama_kelas']]);
    } else {
        $cekNIS = $conn->prepare("SELECT nama_siswa FROM tb_siswa WHERE nis = ? LIMIT 1");
        $cekNIS->bind_param("s", $nis);
        $cekNIS->execute();
        $nisResult = $cekNIS->get_result();
        if ($nisResult->num_rows > 0) {
            $nisRow = $nisResult->fetch_assoc();
            echo json_encode(['status'=>'error','message'=>"NIS ditemukan ({$nisRow['nama_siswa']}), tapi Kelas tidak cocok!"]);
        } else {
            echo json_encode(['status'=>'error','message'=>'NIS tidak terdaftar!']);
        }
    }
    exit;
}

// AJAX HANDLER - SEND CHAT
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'send_chat') {
    header('Content-Type: application/json');
    if (!$conn) { echo json_encode(['status'=>'error','message'=>'Database tidak tersedia!']); exit; }
    $id_topik = isset($_POST['id_topik']) ? (int)$_POST['id_topik'] : 1;
    $nis = trim($_POST['nis'] ?? '');
    $nama = trim($_POST['nama'] ?? '');
    $kelas = trim($_POST['kelas'] ?? '');
    $pesan = trim($_POST['pesan'] ?? '');
    if (empty($nis) || empty($nama) || empty($kelas) || empty($pesan)) { echo json_encode(['status'=>'error','message'=>'Data tidak lengkap']); exit; }
    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare("INSERT INTO tb_forum_pesan (id_topik, nis, nama_siswa, nama_kelas, pesan) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("issss", $id_topik, $nis, $nama, $kelas, $pesan);
        if (!$stmt->execute()) throw new Exception('Gagal menyimpan pesan: ' . $stmt->error);
        $insert_id = $conn->insert_id;
        $stmt->close();
        $updateStmt = $conn->prepare("UPDATE tb_forum_topik SET jumlah_pesan = jumlah_pesan + 1 WHERE id_topik = ?");
        $updateStmt->bind_param("i", $id_topik);
        if (!$updateStmt->execute()) throw new Exception('Gagal update jumlah pesan: ' . $updateStmt->error);
        $updateStmt->close();
        $conn->commit();
        echo json_encode(['status'=>'success','id'=>$insert_id]);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['status'=>'error','message'=>'Gagal menyimpan data ke database.']);
    }
    exit;
}

// AJAX HANDLER - GET CHATS
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get_chats') {
    header('Content-Type: application/json');
    if (!$conn) { echo json_encode([]); exit; }
    $id_topik = isset($_GET['id_topik']) ? (int)$_GET['id_topik'] : 1;
    $stmt = $conn->prepare("SELECT * FROM tb_forum_pesan WHERE id_topik = ? ORDER BY waktu_kirim ASC");
    $stmt->bind_param("i", $id_topik);
    $stmt->execute();
    $result = $stmt->get_result();
    $pesanArray = [];
    while($row = $result->fetch_assoc()) { $pesanArray[] = $row; }
    echo json_encode($pesanArray);
    exit;
}

// HELPER FUNCTIONS
function getYouTubeVideoId(?string $url): ?string {
    if ($url === null) return null;
    $regex = '/(?:https?:\/\/)?(?:www\.)?(?:youtube\.com\/(?:[^\/\n\s]+\/\S+\/|(?:v|e(?:mbed)?)\/|\S*?[?&]v=)|youtu\.be\/)([a-zA-Z0-9_-]{11})/';
    if (preg_match($regex, $url, $matches)) {
        return $matches[1];
    }
    return null;
}
function getYouTubeEmbedUrl(?string $url): ?string {
    $id = getYouTubeVideoId($url);
    return $id ? ('https://www.youtube.com/embed/' . $id . '?autoplay=1&controls=1&rel=0') : null;
}
function mediaThumbUrl(string $relPath, int $width = 480): string {
    $clean = ltrim(str_replace('\\', '/', trim($relPath)), '/');
    return 'api/media_thumb.php?f=' . rawurlencode($clean) . '&w=' . $width;
}
function isMp4Url(?string $url): bool {
    if ($url === null) return false;
    return (bool)preg_match('/\.(mp4|webm|ogg)$/i', $url);
}
function normalizeFotoPath(?string $fotoPath): string {
    if (empty($fotoPath)) return 'uploads/fotokelas/default.jpg';
    $fotoPath = str_replace('../', '', $fotoPath);
    if (strpos($fotoPath, 'uploads/fotokelas/') === false) {
        $namaFile = basename($fotoPath);
        return 'uploads/fotokelas/' . $namaFile;
    }
    return $fotoPath;
}
function getFinalNamaKelas(string $fotoPath, ?string $namaKelasDB, array $kelasNamaById): string {
    $fname = pathinfo($fotoPath, PATHINFO_FILENAME);
    $parts = explode('_', $fname, 2);
    $idKelasDariFile = $parts[0] ?? null;
    if ($idKelasDariFile !== null && isset($kelasNamaById[(string)$idKelasDariFile])) {
        return $kelasNamaById[(string)$idKelasDariFile];
    }
    return $namaKelasDB ?? 'Kelas?';
}
function normalizeBeritaImage(?string $gambar): ?string {
    if ($gambar === null) return null;
    $gambar = trim($gambar);
    if ($gambar === '') return null;
    if (strpos($gambar, 'uploads/berita/') !== false) return $gambar;
    $basename = basename(str_replace('\\', '/', $gambar));
    if ($basename && $basename !== '.' && $basename !== '..') return 'uploads/berita/' . $basename;
    return null;
}

// AMBIL DATA PUBLIK (DENGAN FILE CACHE 3 MENIT AGAR TIDAK MEMBEBANI MYSQL)
$cacheDir = __DIR__ . '/uploads/_thumb_cache';
$cacheFile = $cacheDir . '/index_public_cache.json';
$cacheTtl = 180; // 3 menit
$bypassCache = isset($_GET['nocache']) && $_GET['nocache'] === '1';

$beritaList = [];
$sliderFoto = [];
$pengumumanList = [];
$loadedFromCache = false;

if (!$bypassCache && is_file($cacheFile) && (time() - (int)@filemtime($cacheFile)) < $cacheTtl) {
    $cachedJson = @file_get_contents($cacheFile);
    $cachedData = $cachedJson ? @json_decode($cachedJson, true) : null;
    if (is_array($cachedData) && isset($cachedData['beritaList'], $cachedData['sliderFoto'], $cachedData['pengumumanList'])) {
        $beritaList = $cachedData['beritaList'];
        $sliderFoto = $cachedData['sliderFoto'];
        $pengumumanList = $cachedData['pengumumanList'];
        $loadedFromCache = true;
    }
}

if (!$loadedFromCache) {
    require_once 'config/koneksi.php';

    if ($conn) {
        $berita = $conn->query("SELECT id_berita, judul, isi, gambar, video_url, created_at FROM berita WHERE status = 'publish' ORDER BY created_at DESC LIMIT 6");
        if ($berita) { while($row = $berita->fetch_assoc()) { $beritaList[] = $row; } }
    }
    $kelasNamaById = [];
    if ($conn) {
        $resK = $conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas");
        if ($resK) { while ($rK = $resK->fetch_assoc()) { $kelasNamaById[(string)$rK['id_kelas']] = $rK['nama_kelas']; } }
    }
    $maxKelasSlider = max(54, count($kelasNamaById));
    if ($conn) {
        $resultSlider = @$conn->query("SELECT a.foto_kondisi, MAX(k.id_kelas) AS id_kelas, MAX(k.nama_kelas) AS nama_kelas, MAX(a.created_at) AS created_at FROM absensi a INNER JOIN tb_siswa s ON a.id_siswa = s.id_siswa INNER JOIN tb_kelas k ON s.id_kelas = k.id_kelas WHERE a.foto_kondisi IS NOT NULL AND a.foto_kondisi != '' GROUP BY a.foto_kondisi ORDER BY created_at DESC LIMIT 300");
        if ($resultSlider) {
            $seenKelas = [];
            while ($row = $resultSlider->fetch_assoc()) {
                $idKelas = (string)$row['id_kelas'];
                if (isset($seenKelas[$idKelas])) continue;
                $fotoPath = normalizeFotoPath($row['foto_kondisi']);
                if (!is_file(__DIR__ . '/' . $fotoPath)) continue;
                $seenKelas[$idKelas] = true;
                $namaKelasFinal = getFinalNamaKelas($fotoPath, $row['nama_kelas'], $kelasNamaById);
                $sliderFoto[] = ['foto_kondisi' => $fotoPath, 'nama_siswa' => $namaKelasFinal, 'created_at' => $row['created_at']];
                if (count($sliderFoto) >= $maxKelasSlider) break;
            }
        }
    }
    // Fallback: ambil foto terbaru per kelas langsung dari folder uploads/fotokelas/ jika query absensi kosong
    if (empty($sliderFoto) && is_dir(__DIR__ . '/uploads/fotokelas')) {
        $files = glob(__DIR__ . '/uploads/fotokelas/*.{jpg,jpeg,png,webp,JPG,JPEG,PNG}', GLOB_BRACE) ?: [];
        usort($files, function ($a, $b) { return filemtime($b) <=> filemtime($a); });
        $seenFallback = [];
        foreach ($files as $fAbs) {
            $rel = 'uploads/fotokelas/' . basename($fAbs);
            $namaK = getFinalNamaKelas($rel, 'Kondisi Kelas', $kelasNamaById);
            if ($namaK !== 'Kondisi Kelas' && isset($seenFallback[$namaK])) continue;
            $seenFallback[$namaK] = true;
            $sliderFoto[] = [
                'foto_kondisi' => $rel,
                'nama_siswa'   => $namaK,
                'created_at'   => date('Y-m-d H:i:s', (int)@filemtime($fAbs)),
            ];
            if (count($sliderFoto) >= $maxKelasSlider) break;
        }
    }
    if ($conn) {
        $pengumumanResult = $conn->query("SELECT isi FROM berita WHERE status = 'publish' AND kategori = 'pengumuman' ORDER BY created_at DESC LIMIT 1");
        if ($pengumumanResult) {
            while($row = $pengumumanResult->fetch_assoc()) {
                $pengumumanList[] = strip_tags($row['isi']);
            }
        }
    }

    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0755, true);
    }
    @file_put_contents($cacheFile, json_encode([
        'beritaList' => $beritaList,
        'sliderFoto' => $sliderFoto,
        'pengumumanList' => $pengumumanList,
    ], JSON_UNESCAPED_UNICODE), LOCK_EX);
}

$hasLogo = is_file(__DIR__ . '/assets/logo.png');
$hasJabar = is_file(__DIR__ . '/assets/jabar.png');
$logoThumb = $hasLogo ? mediaThumbUrl('assets/logo.png', 96) : '';
$jabarThumb = $hasJabar ? mediaThumbUrl('assets/jabar.png', 96) : '';
$transparentGif = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';
$placeholderImg = 'data:image/svg+xml;utf8,' . rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 200" preserveAspectRatio="xMidYMid slice"><defs><linearGradient id="g" x1="0" x2="1" y1="0" y2="1"><stop offset="0%" stop-color="#04332a"/><stop offset="60%" stop-color="#065f46"/><stop offset="100%" stop-color="#0f766e"/></linearGradient></defs><rect width="400" height="200" fill="url(#g)"/><g fill="white" opacity="0.95" text-anchor="middle" font-family="Inter,Arial,sans-serif"><text x="200" y="92" font-size="34" font-weight="bold" fill="#fef3c7">E-POIN</text><text x="200" y="122" font-size="13" opacity="0.9">SMK Negeri 1 Cikampek</text><text x="200" y="144" font-size="10" fill="#fbbf24">Gapura Pancawaluya Jawa Barat</text></g></svg>');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>E-Poin SMKN 1 Cikampek — Portal Gapura Pancawaluya Jawa Barat</title>
    <link rel="manifest" href="manifest.json">
    <meta name="theme-color" content="#065f46">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="E-Poin">
    <link rel="icon" type="image/png" href="assets/logo.png">
    <link rel="apple-touch-icon" href="assets/logo.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preconnect" href="https://cdnjs.cloudflare.com" crossorigin>
    <link rel="preconnect" href="https://i.ytimg.com" crossorigin>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" media="print" onload="this.media='all'">
    <noscript><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"></noscript>
    <style>
        body {
            font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
            background-color: #f6f7f2;
            color: #0f172a;
        }
        .pw-hero-bg {
            position: relative;
            background: linear-gradient(125deg, #04332a 0%, #065f46 55%, #0f766e 100%);
            overflow: hidden;
        }
        .pw-hero-bg::before {
            content: "";
            position: absolute;
            inset: 0;
            opacity: 0.08;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='64' height='64' viewBox='0 0 64 64'%3E%3Cg fill='none' stroke='%23fbbf24' stroke-width='1.4'%3E%3Ccircle cx='32' cy='16' r='12'/%3E%3Ccircle cx='32' cy='48' r='12'/%3E%3Ccircle cx='16' cy='32' r='12'/%3E%3Ccircle cx='48' cy='32' r='12'/%3E%3Ccircle cx='32' cy='32' r='4' fill='%23fbbf24'/%3E%3C/g%3E%3C/svg%3E");
            background-size: 64px 64px;
            pointer-events: none;
        }
        .pw-hero-bg::after {
            content: "";
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, #f59e0b 0%, #fbbf24 35%, #34d399 70%, #38bdf8 100%);
        }
        .line-clamp-2 { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        .news-card { transition: transform .2s ease, box-shadow .2s ease, border-color .2s ease; }
        .news-card:hover { transform: translateY(-3px); box-shadow: 0 14px 30px rgba(4, 51, 42, .09); border-color: rgba(5, 150, 105, .35); }
        @keyframes marquee { 0% { transform: translateX(0); } 100% { transform: translateX(-50%); } }
        .marquee { animation: marquee <?= max(1, count($pengumumanList)) * 22 ?>s linear infinite; }
        .marquee:hover { animation-play-state: paused; }
    </style>
</head>
<body class="min-h-screen flex flex-col">

    <!-- NAVBAR MODERN CLEAN -->
    <nav class="bg-white/95 backdrop-blur-md sticky top-0 z-50 border-b-2 border-amber-500/25 shadow-sm">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 py-3 flex justify-between items-center gap-4">
            <a href="index.php" class="flex items-center gap-3 group">
                <div class="flex items-center gap-1.5">
                    <?php if ($hasJabar): ?>
                        <img src="<?= htmlspecialchars($jabarThumb) ?>" alt="Jawa Barat" width="32" height="32" decoding="async" class="w-8 h-8 object-contain" onerror="this.onerror=null;this.src='assets/jabar.png';">
                    <?php endif; ?>
                    <?php if ($hasLogo): ?>
                        <img src="<?= htmlspecialchars($logoThumb) ?>" alt="SMKN 1 Cikampek" width="36" height="36" decoding="async" class="w-9 h-9 object-contain" onerror="this.onerror=null;this.src='assets/logo.png';">
                    <?php endif; ?>
                </div>
                <div class="leading-tight">
                    <div class="text-sm sm:text-base font-extrabold text-emerald-950 tracking-tight group-hover:text-emerald-700 transition">
                        SMKN 1 CIKAMPEK
                    </div>
                    <div class="text-[11px] font-semibold text-amber-700 tracking-wide uppercase">
                        E-Poin &bull; Gapura Pancawaluya
                    </div>
                </div>
            </a>

            <div class="hidden md:flex items-center gap-2.5">
                <a href="#berita" class="px-3.5 py-2 rounded-full text-sm font-semibold text-slate-600 hover:text-emerald-800 hover:bg-emerald-50 transition">
                    Berita
                </a>
                <button type="button" onclick="triggerPwaInstall()" id="navInstallBtn" class="pwa-install-trigger px-4 py-2 rounded-full text-sm font-semibold text-amber-800 bg-amber-50 border border-amber-300 hover:bg-amber-100 transition">
                    <i class="fab fa-android mr-1.5 text-emerald-700"></i>Install App
                </button>
                <a href="http://103.130.182.241:3154/" class="px-4 py-2 rounded-full text-sm font-semibold text-emerald-800 bg-emerald-50 border border-emerald-200 hover:bg-emerald-100 transition">
                    <i class="fas fa-book-open mr-1.5 text-xs"></i>eRapor
                </a>
                <a href="login.php" class="px-5 py-2 rounded-full text-sm font-bold text-white bg-gradient-to-r from-emerald-800 to-teal-700 hover:from-emerald-700 hover:to-teal-600 shadow-md shadow-emerald-900/20 transition">
                    <i class="fas fa-sign-in-alt mr-1.5"></i>Login ePoin
                </a>
            </div>

            <button class="md:hidden w-10 h-10 rounded-xl border border-slate-200 text-emerald-900 flex items-center justify-center hover:bg-emerald-50 transition" onclick="document.getElementById('mobileMenu').classList.toggle('hidden')" aria-label="Menu">
                <i class="fas fa-bars text-lg"></i>
            </button>
        </div>

        <div id="mobileMenu" class="hidden md:hidden bg-white border-t border-slate-100 px-4 py-3 space-y-1.5 shadow-lg">
            <a href="index.php" class="block px-3 py-2 rounded-lg text-sm font-semibold text-slate-700 hover:bg-emerald-50 hover:text-emerald-800">Beranda</a>
            <a href="#berita" class="block px-3 py-2 rounded-lg text-sm font-semibold text-slate-700 hover:bg-emerald-50 hover:text-emerald-800">Berita Sekolah</a>
            <button type="button" onclick="triggerPwaInstall()" class="pwa-install-trigger w-full text-left px-3 py-2 rounded-lg text-sm font-bold text-amber-800 bg-amber-50 border border-amber-200">
                <i class="fab fa-android mr-1.5 text-emerald-700"></i>Install Aplikasi Android
            </button>
            <a href="http://103.130.182.241:3154/" class="block px-3 py-2 rounded-lg text-sm font-semibold text-emerald-800 bg-emerald-50">eRapor</a>
            <a href="login.php" class="block px-3 py-2.5 rounded-lg text-sm font-bold text-center text-white bg-emerald-800 hover:bg-emerald-700 mt-2">
                <i class="fas fa-sign-in-alt mr-1.5"></i>Login ePoin
            </a>
        </div>
    </nav>

    <!-- RUNNING TEXT PENGUMUMAN -->
    <?php if (!empty($pengumumanList)): ?>
    <div class="bg-amber-50 border-b border-amber-200/80 text-amber-950 py-2">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 flex items-center gap-3">
            <span class="inline-flex items-center gap-1.5 bg-amber-500 text-white text-[11px] font-extrabold uppercase tracking-wider px-2.5 py-0.5 rounded-full flex-shrink-0">
                <i class="fas fa-bullhorn text-[10px]"></i> Info
            </span>
            <div class="overflow-hidden flex-1 relative h-5">
                <div class="marquee absolute top-0 left-0 whitespace-nowrap text-xs sm:text-sm font-medium">
                    <?php
                    $pengumumanLoop = array_merge($pengumumanList, $pengumumanList);
                    foreach ($pengumumanLoop as $text):
                    ?>
                        <span class="mx-6 inline-block align-middle"><?= htmlspecialchars($text) ?></span>
                        <i class="fas fa-star text-[10px] text-amber-500 inline-block align-middle"></i>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- HERO BANNER GAPURA PANCAWALUYA -->
    <section class="max-w-7xl mx-auto w-full px-4 sm:px-6 pt-5">
        <div class="pw-hero-bg rounded-3xl p-6 sm:p-8 text-white shadow-xl border border-amber-400/25">
            <div class="relative z-10 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6">
                <div class="max-w-2xl">
                    <div class="inline-flex items-center gap-2 bg-white/10 border border-amber-300/35 rounded-full px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-amber-200 mb-3">
                        <i class="fas fa-landmark text-amber-300"></i>
                        <span>Gapura Pancawaluya &bull; Dinas Pendidikan Jawa Barat</span>
                    </div>
                    <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight leading-snug mb-2">
                        Wilujeng Sumping di Portal Digital <span class="text-amber-300">SMKN 1 Cikampek</span>
                    </h1>
                    <p class="text-sm text-emerald-100/90 leading-relaxed">
                        Portal informasi sekolah, dokumentasi kegiatan kelas, warta terbaru, dan ruang diskusi warga sekolah berlandaskan nilai karakter <strong>Pancawaluya</strong>.
                    </p>
                    <p class="mt-3 text-xs sm:text-sm text-amber-50/95 leading-relaxed bg-white/10 border border-amber-300/25 rounded-xl px-3.5 py-2.5">
                        <strong class="text-amber-300">VISI SMKN 1 Cikampek :</strong> Terwujudnya murid SMKN 1 Cikampek yang Cageur, Bageur, Bener, Pinter, dan Singer melalui peningkatan karakter, Iklim Keamanan Satuan Pendidikan, Iklim Kebinekaan, Kualitas Pembelajaran, Link and Match dengan Dunia Kerja dan Peningkatan Lingkungan yang lebih berkualitas, dan berdaya saing pada tahun 2027
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2.5">
                    <a href="login.php" class="px-5 py-2.5 rounded-xl bg-amber-400 hover:bg-amber-300 text-emerald-950 font-extrabold text-sm shadow-lg shadow-black/15 transition">
                        <i class="fas fa-sign-in-alt mr-1.5"></i>Masuk Portal ePoin
                    </a>
                    <button type="button" onclick="triggerPwaInstall()" class="pwa-install-trigger px-4 py-2.5 rounded-xl bg-white/15 hover:bg-white/25 border border-amber-300/45 text-amber-100 font-bold text-sm transition">
                        <i class="fab fa-android mr-1.5 text-amber-300"></i>Install Aplikasi
                    </button>
                </div>
            </div>

            <!-- 5 Pilar Pancawaluya -->
            <div class="relative z-10 grid grid-cols-2 sm:grid-cols-5 gap-2.5 mt-6 pt-5 border-t border-white/15">
                <div class="flex items-center gap-2.5 bg-white/10 backdrop-blur-sm rounded-xl px-3 py-2 border border-white/10">
                    <span class="w-8 h-8 rounded-lg bg-emerald-400/20 text-emerald-200 flex items-center justify-center flex-shrink-0"><i class="fas fa-heartbeat text-sm"></i></span>
                    <div>
                        <div class="text-xs font-extrabold text-white leading-tight">Cageur</div>
                        <div class="text-[10.5px] text-emerald-100/80 leading-tight">Sehat Jasmani &amp; Rohani</div>
                    </div>
                </div>
                <div class="flex items-center gap-2.5 bg-white/10 backdrop-blur-sm rounded-xl px-3 py-2 border border-white/10">
                    <span class="w-8 h-8 rounded-lg bg-sky-400/20 text-sky-200 flex items-center justify-center flex-shrink-0"><i class="fas fa-hands-helping text-sm"></i></span>
                    <div>
                        <div class="text-xs font-extrabold text-white leading-tight">Bageur</div>
                        <div class="text-[10.5px] text-emerald-100/80 leading-tight">Berakhlak &amp; Santun</div>
                    </div>
                </div>
                <div class="flex items-center gap-2.5 bg-white/10 backdrop-blur-sm rounded-xl px-3 py-2 border border-white/10">
                    <span class="w-8 h-8 rounded-lg bg-amber-400/20 text-amber-200 flex items-center justify-center flex-shrink-0"><i class="fas fa-balance-scale text-sm"></i></span>
                    <div>
                        <div class="text-xs font-extrabold text-white leading-tight">Bener</div>
                        <div class="text-[10.5px] text-emerald-100/80 leading-tight">Jujur &amp; Berintegritas</div>
                    </div>
                </div>
                <div class="flex items-center gap-2.5 bg-white/10 backdrop-blur-sm rounded-xl px-3 py-2 border border-white/10">
                    <span class="w-8 h-8 rounded-lg bg-teal-300/20 text-teal-200 flex items-center justify-center flex-shrink-0"><i class="fas fa-lightbulb text-sm"></i></span>
                    <div>
                        <div class="text-xs font-extrabold text-white leading-tight">Pinter</div>
                        <div class="text-[10.5px] text-emerald-100/80 leading-tight">Cerdas &amp; Kompeten</div>
                    </div>
                </div>
                <div class="col-span-2 sm:col-span-1 flex items-center gap-2.5 bg-white/10 backdrop-blur-sm rounded-xl px-3 py-2 border border-white/10">
                    <span class="w-8 h-8 rounded-lg bg-orange-400/20 text-orange-200 flex items-center justify-center flex-shrink-0"><i class="fas fa-bolt text-sm"></i></span>
                    <div>
                        <div class="text-xs font-extrabold text-white leading-tight">Singer</div>
                        <div class="text-[10.5px] text-emerald-100/80 leading-tight">Cekatan &amp; Kreatif</div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- KONTEN UTAMA -->
    <main class="max-w-7xl mx-auto w-full px-4 sm:px-6 py-6 flex-1">
        <div class="grid grid-cols-1 lg:grid-cols-4 gap-6">
            <!-- SLIDER FOTO KONDISI KELAS (3/4) -->
            <div class="lg:col-span-3 order-1">
                <div class="bg-white rounded-2xl overflow-hidden shadow-sm border border-[#e5e7df] h-full flex flex-col">
                    <div class="px-5 py-3.5 border-b border-[#eef0e8] flex items-center justify-between bg-[#fafbf7]">
                        <div class="flex items-center gap-2">
                            <span class="w-8 h-8 rounded-lg bg-emerald-100 text-emerald-700 flex items-center justify-center"><i class="fas fa-camera-retro text-sm"></i></span>
                            <div>
                                <h2 class="text-sm font-extrabold text-emerald-950 leading-tight">Galeri Kondisi Kelas</h2>
                                <p class="text-[11px] text-slate-500">Dokumentasi kebersihan &amp; kesiapan belajar harian</p>
                            </div>
                        </div>
                        <div class="bg-emerald-900 text-amber-200 text-xs font-bold px-3 py-1 rounded-full">
                            Foto <span id="heroSlideIndex">1</span>/<span id="heroSlideTotal"><?= count($sliderFoto) ?></span>
                        </div>
                    </div>
                    <div id="heroSliderStage" class="relative overflow-hidden bg-emerald-950" style="height: 420px;">
                        <?php if (count($sliderFoto) > 1): ?>
                        <div class="absolute top-3.5 left-3.5 z-20 w-11 h-11 inline-flex items-center justify-center bg-emerald-950/75 backdrop-blur-sm text-amber-200 border border-white/20 text-lg font-extrabold rounded-full shadow-md tabular-nums pointer-events-none" title="Waktu tayang foto berikutnya">
                            <span id="heroSlideCountdown">5</span>
                        </div>
                        <?php endif; ?>
                        <?php if (empty($sliderFoto)): ?>
                            <div class="w-full h-full flex flex-col items-center justify-center text-emerald-100/80 p-6 text-center">
                                <i class="fas fa-images text-4xl mb-2 opacity-50"></i>
                                <p class="text-sm">Belum ada foto kondisi kelas tersedia.</p>
                            </div>
                        <?php else: ?>
                        <?php foreach ($sliderFoto as $i => $foto): ?>
                        <?php
                            $active = $i === 0 ? 'opacity-100' : 'opacity-0';
                            $slideThumb = mediaThumbUrl($foto['foto_kondisi'], 900);
                            $slideOrig = $foto['foto_kondisi'];
                        ?>
                        <div class="slide absolute inset-0 transition-opacity duration-700 <?= $active ?>">
                            <?php if ($i === 0): ?>
                            <img src="<?= htmlspecialchars($slideThumb) ?>"
                                 data-orig="<?= htmlspecialchars($slideOrig) ?>"
                                 alt="<?= htmlspecialchars($foto['nama_siswa']) ?>"
                                 fetchpriority="high"
                                 decoding="async"
                                 class="w-full h-full object-cover"
                                 onerror="if(this.dataset.orig && this.src.indexOf('media_thumb.php')!==-1){this.src=this.dataset.orig;return;}this.onerror=null;this.src='<?= $placeholderImg ?>';">
                            <?php else: ?>
                            <img src="<?= $transparentGif ?>"
                                 data-src="<?= htmlspecialchars($slideThumb) ?>"
                                 data-orig="<?= htmlspecialchars($slideOrig) ?>"
                                 alt="<?= htmlspecialchars($foto['nama_siswa']) ?>"
                                 decoding="async"
                                 class="w-full h-full object-cover"
                                 onerror="if(this.dataset.orig && this.src.indexOf('media_thumb.php')!==-1){this.src=this.dataset.orig;return;}this.onerror=null;this.src='<?= $placeholderImg ?>';">
                            <?php endif; ?>
                            <div class="absolute bottom-0 left-0 right-0 bg-gradient-to-t from-emerald-950/85 via-emerald-950/35 to-transparent p-6">
                                <span class="inline-flex items-center gap-1.5 bg-amber-400/90 text-emerald-950 text-[11px] font-extrabold px-2.5 py-0.5 rounded-full mb-1.5">
                                    <i class="fas fa-school text-[10px]"></i> Kondisi Kelas
                                </span>
                                <h2 class="text-white text-2xl font-extrabold tracking-tight"><?= htmlspecialchars($foto['nama_siswa']) ?></h2>
                                <p class="text-emerald-100/90 text-xs mt-1"><i class="far fa-clock mr-1"></i>Update: <?= date('d M Y', strtotime($foto['created_at'])) ?></p>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <button onclick="prevSlide()" class="absolute left-3.5 top-1/2 -translate-y-1/2 w-10 h-10 bg-white/85 backdrop-blur-sm text-emerald-950 rounded-full hover:bg-white shadow-md flex items-center justify-center z-10 transition" aria-label="Sebelumnya">
                            <i class="fas fa-chevron-left text-sm"></i>
                        </button>
                        <button onclick="nextSlide()" class="absolute right-3.5 top-1/2 -translate-y-1/2 w-10 h-10 bg-white/85 backdrop-blur-sm text-emerald-950 rounded-full hover:bg-white shadow-md flex items-center justify-center z-10 transition" aria-label="Berikutnya">
                            <i class="fas fa-chevron-right text-sm"></i>
                        </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- YOUTUBE SEKOLAH (1/4) -->
            <div class="lg:col-span-1 order-2">
                <div class="bg-white rounded-2xl shadow-sm border border-[#e5e7df] overflow-hidden h-full flex flex-col">
                    <div class="px-4 py-3.5 border-b border-[#eef0e8] bg-[#fafbf7] flex items-center gap-2">
                        <span class="w-8 h-8 rounded-lg bg-red-50 text-red-600 flex items-center justify-center"><i class="fab fa-youtube text-base"></i></span>
                        <div>
                            <h3 class="font-extrabold text-sm text-emerald-950 leading-tight">YouTube Sekolah</h3>
                            <p class="text-[11px] text-slate-500">SMKN 1 Cikampek Official</p>
                        </div>
                    </div>
                    <div class="p-3 flex-1 flex flex-col justify-between gap-3">
                        <div class="w-full flex-1 min-h-[240px] rounded-xl overflow-hidden bg-slate-900 relative">
                            <button type="button"
                                    class="yt-facade group relative w-full h-full min-h-[240px] block bg-slate-900 border-0 p-0 cursor-pointer text-left"
                                    data-yt-id="gI2ZQHgkD4Y"
                                    data-yt-title="YouTube SMKN 1 Cikampek"
                                    aria-label="Putar Video YouTube SMKN 1 Cikampek">
                                <img src="https://i.ytimg.com/vi/gI2ZQHgkD4Y/hqdefault.jpg"
                                     alt="Video YouTube SMKN 1 Cikampek"
                                     loading="lazy"
                                     decoding="async"
                                     class="w-full h-full min-h-[240px] object-cover opacity-90 group-hover:opacity-100 group-hover:scale-105 transition duration-300">
                                <span class="absolute inset-0 bg-black/25 group-hover:bg-black/15 transition flex items-center justify-center">
                                    <span class="w-14 h-10 rounded-xl bg-red-600 group-hover:bg-red-500 text-white shadow-xl flex items-center justify-center transition">
                                        <i class="fas fa-play text-base ml-0.5"></i>
                                    </span>
                                </span>
                            </button>
                        </div>
                        <a href="https://www.youtube.com/watch?v=gI2ZQHgkD4Y" target="_blank" rel="noopener noreferrer"
                           class="w-full inline-flex items-center justify-center gap-2 px-3 py-2 rounded-xl bg-red-600 hover:bg-red-700 text-white text-xs font-bold transition">
                            <i class="fab fa-youtube"></i> Tonton di YouTube
                        </a>
                    </div>
                </div>
            </div>

            <!-- ROW 2: BERITA TERBARU (FULL WIDTH 4/4) -->
            <div class="lg:col-span-4 order-3 mt-2" id="berita">
                <div class="flex justify-between items-center mb-4">
                    <div class="flex items-center gap-2.5">
                        <span class="w-9 h-9 rounded-xl bg-emerald-100 text-emerald-800 flex items-center justify-center">
                            <i class="fas fa-newspaper"></i>
                        </span>
                        <div>
                            <h2 class="text-lg font-extrabold text-emerald-950 leading-tight">Warta &amp; Berita Terbaru</h2>
                            <p class="text-xs text-slate-500">Informasi kegiatan dan prestasi SMKN 1 Cikampek</p>
                        </div>
                    </div>
                    <a href="semua_berita.php" class="px-3.5 py-1.5 rounded-full text-xs font-bold text-emerald-800 bg-emerald-50 border border-emerald-200 hover:bg-emerald-100 transition">
                        Lihat semua <i class="fas fa-arrow-right ml-1"></i>
                    </a>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                    <?php if (empty($beritaList)): ?>
                    <div class="md:col-span-2 lg:col-span-3 bg-white rounded-2xl border border-[#e5e7df] p-10 text-center text-slate-400">
                        <i class="fas fa-newspaper text-4xl mb-3 opacity-40"></i>
                        <p class="text-sm">Belum ada berita tersedia saat ini.</p>
                    </div>
                    <?php else: ?>
                    <?php foreach($beritaList as $b):
                        $imgPath = normalizeBeritaImage($b['gambar'] ?? null);
                        $imgSrc = $imgPath !== null ? $imgPath : $placeholderImg;
                        $imgThumbSrc = $imgPath !== null ? mediaThumbUrl($imgPath, 480) : $placeholderImg;
                        $isLocalImg = $imgPath !== null;

                        $ytVideoId = getYouTubeVideoId($b['video_url'] ?? null);
                        $isMp4 = isMp4Url($b['video_url'] ?? null);
                    ?>
                    <article class="bg-white rounded-2xl border border-[#e5e7df] overflow-hidden news-card flex flex-col">
                        <div class="relative w-full h-44 bg-slate-100 overflow-hidden">
                            <?php if ($ytVideoId): ?>
                                <button type="button"
                                        class="yt-facade group relative w-full h-44 block bg-slate-900 border-0 p-0 cursor-pointer"
                                        data-yt-id="<?= htmlspecialchars($ytVideoId) ?>"
                                        data-yt-title="<?= htmlspecialchars($b['judul']) ?>"
                                        aria-label="Putar video <?= htmlspecialchars($b['judul']) ?>">
                                    <img src="https://i.ytimg.com/vi/<?= htmlspecialchars($ytVideoId) ?>/hqdefault.jpg"
                                         alt="<?= htmlspecialchars($b['judul']) ?>"
                                         loading="lazy"
                                         decoding="async"
                                         class="w-full h-44 object-cover opacity-90 group-hover:opacity-100 transition">
                                    <span class="absolute inset-0 bg-black/25 group-hover:bg-black/15 transition flex items-center justify-center">
                                        <span class="w-12 h-9 rounded-xl bg-red-600 group-hover:bg-red-500 text-white shadow-lg flex items-center justify-center transition">
                                            <i class="fas fa-play text-sm ml-0.5"></i>
                                        </span>
                                    </span>
                                </button>
                            <?php elseif ($isMp4): ?>
                                <video controls preload="none" class="w-full h-44 object-cover">
                                    <source src="<?= htmlspecialchars($b['video_url']) ?>" type="video/mp4">
                                    Browser Anda tidak mendukung tag video.
                                </video>
                            <?php else: ?>
                            <img src="<?= htmlspecialchars($imgThumbSrc) ?>"
                                 <?= $isLocalImg ? 'data-orig="' . htmlspecialchars($imgSrc) . '"' : '' ?>
                                 alt="<?= htmlspecialchars($b['judul']) ?>"
                                 loading="lazy"
                                 decoding="async"
                                 class="w-full h-44 object-cover"
                                 <?= $isLocalImg ? 'onerror="if(this.dataset.orig && this.src.indexOf(\'media_thumb.php\')!==-1){this.src=this.dataset.orig;return;}this.onerror=null;this.src=\'' . $placeholderImg . '\';"' : '' ?>>
                            <?php endif; ?>
                        </div>
                        <div class="p-4 sm:p-5 flex flex-col flex-grow">
                            <div>
                                <span class="inline-flex items-center gap-1 text-[11px] font-bold text-emerald-700 bg-emerald-50 px-2.5 py-0.5 rounded-full">
                                    <i class="far fa-calendar-alt"></i><?= date('d M Y', strtotime($b['created_at'])) ?>
                                </span>
                                <h3 class="font-bold text-base text-slate-900 mt-2 line-clamp-2 leading-snug"><?= htmlspecialchars($b['judul']) ?></h3>
                                <p class="text-slate-600 text-xs sm:text-sm mt-1.5 line-clamp-2 leading-relaxed"><?= htmlspecialchars(strip_tags($b['isi'])) ?></p>
                            </div>
                            <div class="mt-auto pt-3.5 border-t border-slate-100 mt-4">
                                <a href="berita_detail.php?id=<?= (int)$b['id_berita'] ?>" class="text-xs font-bold text-emerald-800 hover:text-amber-600 inline-flex items-center gap-1 transition">
                                    Baca selengkapnya <i class="fas fa-arrow-right text-[10px]"></i>
                                </a>
                            </div>
                        </div>
                    </article>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>

    <!-- FOOTER PANCAWALUYA -->
    <footer class="bg-emerald-950 text-emerald-100 mt-10 border-t-4 border-amber-400">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 py-8">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div>
                    <div class="flex items-center gap-2.5 mb-3">
                        <?php if ($hasLogo): ?>
                            <img src="<?= htmlspecialchars($logoThumb) ?>" alt="Logo" width="32" height="32" loading="lazy" decoding="async" class="w-8 h-8 object-contain bg-white rounded-lg p-1" onerror="this.onerror=null;this.src='assets/logo.png';">
                        <?php endif; ?>
                        <h4 class="font-extrabold text-base text-white">E-POIN SMKN 1 Cikampek</h4>
                    </div>
                    <p class="text-emerald-200/80 text-xs leading-relaxed">
                        Portal Informasi Akademik, Poin Karakter, dan Layanan Digital Sekolah berlandaskan nilai <strong>Gapura Pancawaluya Jawa Barat</strong> (Cageur, Bageur, Bener, Pinter, Singer).
                    </p>
                </div>
                <div>
                    <h4 class="font-bold text-sm uppercase tracking-wider text-amber-300 mb-3">Akses Cepat</h4>
                    <ul class="text-emerald-200/90 text-xs space-y-2">
                        <li><a href="login.php" class="hover:text-amber-300 transition"><i class="fas fa-angle-right mr-1.5 text-amber-400"></i>Login Portal ePoin</a></li>
                        <li><a href="http://103.130.182.241:3154/" class="hover:text-amber-300 transition"><i class="fas fa-angle-right mr-1.5 text-amber-400"></i>Login eRapor</a></li>
                        <li><a href="semua_berita.php" class="hover:text-amber-300 transition"><i class="fas fa-angle-right mr-1.5 text-amber-400"></i>Arsip Berita Sekolah</a></li>
                    </ul>
                </div>
                <div>
                    <h4 class="font-bold text-sm uppercase tracking-wider text-amber-300 mb-3">Alamat Sekolah</h4>
                    <p class="text-emerald-200/85 text-xs leading-relaxed">
                        <i class="fas fa-map-marker-alt text-amber-400 mr-1.5"></i>Jalan Sukamanah Timur, Cikampek, Kabupaten Karawang, Jawa Barat<br>
                        <i class="fas fa-phone-alt text-amber-400 mr-1.5 mt-1.5"></i>Telp. (0264) 301849
                    </p>
                </div>
            </div>
            <div class="border-t border-emerald-800/80 mt-6 pt-4 text-center text-emerald-300/80 text-xs">
                &copy; <?=date('Y')?> SMK Negeri 1 Cikampek &bull; Gapura Pancawaluya Jawa Barat.
            </div>
        </div>
    </footer>

    <!-- NATIVE ANDROID INSTALL BOTTOM BANNER (PWA) -->
    <div id="androidInstallBanner" class="hidden fixed inset-x-3 bottom-3 sm:left-auto sm:right-5 sm:bottom-5 sm:max-w-sm z-50">
        <div class="bg-emerald-950 text-white rounded-2xl shadow-2xl border border-amber-400/40 p-3.5 flex items-center gap-3">
            <img src="<?= htmlspecialchars($logoThumb ?: 'assets/logo.png') ?>" alt="E-Poin" width="48" height="48" loading="lazy" decoding="async" class="w-12 h-12 rounded-xl bg-white p-1.5 object-contain flex-shrink-0 shadow">
            <div class="flex-1 min-w-0">
                <div class="text-xs font-extrabold text-amber-300 uppercase tracking-wider leading-tight">Aplikasi Android</div>
                <div class="text-sm font-bold text-white truncate">E-Poin SMKN 1 Cikampek</div>
                <div class="text-[11px] text-emerald-200/85 leading-tight mt-0.5">Akses cepat langsung dari layar utama HP</div>
            </div>
            <div class="flex flex-col gap-1 flex-shrink-0">
                <button type="button" onclick="triggerPwaInstall()" class="px-3.5 py-1.5 rounded-xl bg-amber-400 hover:bg-amber-300 text-emerald-950 font-extrabold text-xs shadow transition">
                    Install
                </button>
                <button type="button" onclick="dismissAndroidBanner()" class="text-[11px] text-emerald-300/80 hover:text-white">
                    Nanti
                </button>
            </div>
        </div>
    </div>

    <!-- MODAL PANDUAN INSTALL MANUAL (Jika browser belum memicu prompt otomatis / iOS) -->
    <div id="pwaGuideModal" class="hidden fixed inset-0 bg-slate-950/65 backdrop-blur-sm z-50 items-center justify-center p-4">
        <div class="bg-white rounded-3xl max-w-md w-full shadow-2xl border border-slate-200 overflow-hidden">
            <div class="bg-gradient-to-r from-emerald-900 to-teal-800 text-white px-5 py-4 flex items-center justify-between border-b-2 border-amber-400">
                <div class="flex items-center gap-2.5">
                    <img src="<?= htmlspecialchars($logoThumb ?: 'assets/logo.png') ?>" alt="E-Poin" width="32" height="32" loading="lazy" decoding="async" class="w-8 h-8 rounded-lg bg-white p-1 object-contain">
                    <div>
                        <div class="font-extrabold text-sm">Install E-Poin di HP Anda</div>
                        <div class="text-[11px] text-emerald-200">Tampilan penuh seperti aplikasi native Android</div>
                    </div>
                </div>
                <button type="button" onclick="closePwaGuide()" class="text-white/70 hover:text-white text-lg px-1">&times;</button>
            </div>
            <div class="p-5 text-sm text-slate-700 space-y-3">
                <div id="pwaGuideAndroid">
                    <div class="font-bold text-emerald-900 mb-1.5"><i class="fab fa-android text-emerald-600 mr-1.5"></i>Android (Google Chrome):</div>
                    <ol class="list-decimal pl-5 space-y-1 text-xs leading-relaxed">
                        <li>Ketuk ikon menu <strong>&#8942; (titik tiga)</strong> di pojok kanan atas Chrome.</li>
                        <li>Pilih <strong>"Instal aplikasi"</strong> atau <strong>"Tambahkan ke layar utama"</strong>.</li>
                        <li>Ketuk <strong>Instal</strong> &mdash; ikon <strong>E-Poin</strong> akan muncul di layar utama HP Anda.</li>
                    </ol>
                </div>
                <div id="pwaGuideIos" class="pt-2 border-t border-slate-100">
                    <div class="font-bold text-slate-800 mb-1.5"><i class="fab fa-apple mr-1.5"></i>iPhone / iPad (Safari):</div>
                    <ol class="list-decimal pl-5 space-y-1 text-xs leading-relaxed">
                        <li>Ketuk ikon <strong>Bagikan (Share)</strong> di bagian bawah Safari.</li>
                        <li>Pilih <strong>"Tambah ke Layar Utama" (Add to Home Screen)</strong> lalu ketuk <strong>Tambah</strong>.</li>
                    </ol>
                </div>
                <button type="button" onclick="closePwaGuide()" class="w-full mt-2 py-2.5 rounded-xl bg-emerald-800 hover:bg-emerald-700 text-white font-bold text-xs transition">
                    Mengerti
                </button>
            </div>
        </div>
    </div>

    <script>
    (function () {
        // 1. SLIDER KONDISI KELAS (Lazy-load per slide + counter 5 -> 0 ringan 1 FPS + pause saat hover)
        const slides = Array.from(document.querySelectorAll('.slide'));
        const heroIndexEl = document.getElementById('heroSlideIndex');
        const sliderStage = document.getElementById('heroSliderStage');
        const countdownEl = document.getElementById('heroSlideCountdown');
        const SLIDE_SECONDS = 5;
        let currentSlide = 0;
        let remainingSec = SLIDE_SECONDS;
        let isHovered = false;

        function ensureSlideLoaded(idx) {
            if (!slides[idx]) return;
            const img = slides[idx].querySelector('img[data-src]');
            if (img && img.dataset.src) {
                img.src = img.dataset.src;
                img.removeAttribute('data-src');
            }
        }

        function updateCountdownUi() {
            if (countdownEl) countdownEl.textContent = String(remainingSec);
        }

        function goToSlide(idx) {
            if (slides.length <= 1) return;
            const target = ((idx % slides.length) + slides.length) % slides.length;
            ensureSlideLoaded(target);
            ensureSlideLoaded((target + 1) % slides.length);

            slides[currentSlide].classList.remove('opacity-100');
            slides[currentSlide].classList.add('opacity-0');
            currentSlide = target;
            slides[currentSlide].classList.add('opacity-100');
            slides[currentSlide].classList.remove('opacity-0');
            if (heroIndexEl) heroIndexEl.textContent = String(currentSlide + 1);

            remainingSec = SLIDE_SECONDS;
            updateCountdownUi();
        }

        window.nextSlide = function () { goToSlide(currentSlide + 1); };
        window.prevSlide = function () { goToSlide(currentSlide - 1); };

        if (slides.length > 1) {
            if (sliderStage) {
                sliderStage.addEventListener('mouseenter', function () { isHovered = true; });
                sliderStage.addEventListener('mouseleave', function () { isHovered = false; });
            }
            // Preload hanya slide ke-2 setelah halaman idle
            setTimeout(function () { ensureSlideLoaded(1); }, 1200);
            setInterval(function () {
                if (document.hidden || isHovered) return;
                remainingSec -= 1;
                if (remainingSec < 0) {
                    goToSlide(currentSlide + 1);
                } else {
                    updateCountdownUi();
                }
            }, 1000);
        }

        // 2. YOUTUBE FACADE (Muat iframe YouTube hanya saat tombol Play diklik)
        document.querySelectorAll('.yt-facade').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const ytId = btn.getAttribute('data-yt-id');
                if (!ytId) return;
                const title = btn.getAttribute('data-yt-title') || 'YouTube Video';
                const iframe = document.createElement('iframe');
                iframe.src = 'https://www.youtube.com/embed/' + encodeURIComponent(ytId) + '?autoplay=1&rel=0';
                iframe.title = title;
                iframe.className = btn.className.indexOf('h-44') !== -1 ? 'w-full h-44 border-0' : 'w-full h-full min-h-[240px] border-0';
                iframe.allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share';
                iframe.allowFullscreen = true;
                btn.replaceWith(iframe);
            }, { once: true });
        });

        // 3. PWA INSTALL HANDLER
        let deferredPrompt = null;
        const isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;

        // Registrasi Service Worker PWA
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function () {
                navigator.serviceWorker.register('./sw.js').catch(function () {});
            });
        }

        function hideAllInstallUi() {
            document.querySelectorAll('.pwa-install-trigger').forEach(el => el.classList.add('hidden'));
            const banner = document.getElementById('androidInstallBanner');
            if (banner) banner.classList.add('hidden');
        }

        if (isStandalone) {
            hideAllInstallUi();
        } else {
            // Tampilkan bottom banner Android pada perangkat mobile bila belum di-dismiss sesi ini
            const isMobile = /Android|iPhone|iPad|iPod/i.test(navigator.userAgent);
            if (isMobile && !sessionStorage.getItem('epoin_pwa_dismissed')) {
                setTimeout(function () {
                    const banner = document.getElementById('androidInstallBanner');
                    if (banner && !isStandalone) banner.classList.remove('hidden');
                }, 1800);
            }
        }

        window.addEventListener('beforeinstallprompt', function (e) {
            e.preventDefault();
            deferredPrompt = e;
            const banner = document.getElementById('androidInstallBanner');
            if (banner && !isStandalone && !sessionStorage.getItem('epoin_pwa_dismissed')) {
                banner.classList.remove('hidden');
            }
        });

        window.addEventListener('appinstalled', function () {
            deferredPrompt = null;
            hideAllInstallUi();
        });

        window.triggerPwaInstall = async function () {
            if (deferredPrompt) {
                deferredPrompt.prompt();
                try {
                    const choice = await deferredPrompt.userChoice;
                    if (choice && choice.outcome === 'accepted') {
                        hideAllInstallUi();
                    }
                } catch (e) {}
                deferredPrompt = null;
                return;
            }
            const modal = document.getElementById('pwaGuideModal');
            if (modal) {
                modal.classList.remove('hidden');
                modal.classList.add('flex');
            }
        };

        window.dismissAndroidBanner = function () {
            sessionStorage.setItem('epoin_pwa_dismissed', '1');
            const banner = document.getElementById('androidInstallBanner');
            if (banner) banner.classList.add('hidden');
        };

        window.closePwaGuide = function () {
            const modal = document.getElementById('pwaGuideModal');
            if (modal) {
                modal.classList.add('hidden');
                modal.classList.remove('flex');
            }
        };
    })();
    </script>
</body>
</html>
