<?php
session_start(); // Untuk CSRF token dan pesan notifikasi
require_once 'config/koneksi.php';

// --- HELPER FUNCTIONS (dari index.php) ---
function getYouTubeEmbedUrl(?string $url): ?string {
    if ($url === null) return null;
    // Regex untuk menangkap ID video dari berbagai format URL YouTube
    $regex = '/(?:https?:\/\/)?(?:www\.)?(?:youtube\.com\/(?:[^\/\n\s]+\/\S+\/|(?:v|e(?:mbed)?)\/|\S*?[?&]v=)|youtu\.be\/)([a-zA-Z0-9_-]{11})/';
    if (preg_match($regex, $url, $matches)) {
        // Mengembalikan URL embed dengan parameter untuk tampilan yang lebih baik
        return 'https://www.youtube.com/embed/' . $matches[1] . '?autoplay=0&controls=1&showinfo=0&rel=0';
    }
    return null;
}

function isMp4Url(?string $url): bool {
    if ($url === null) return false;
    return (bool)preg_match('/\.(mp4|webm|ogg)$/i', $url);
}

// --- LOGIKA UNTUK KOMENTAR ---

// Generate CSRF token jika belum ada
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$comment_message = '';
$comment_error = '';

// Handle pengiriman form komentar
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_comment'])) {
    // Validasi CSRF
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $comment_error = 'Token keamanan tidak valid. Silakan coba lagi.';
    } else {
        $id_berita_comment = filter_input(INPUT_POST, 'id_berita', FILTER_VALIDATE_INT);
        $nama_pengirim = trim(filter_input(INPUT_POST, 'nama_pengirim', FILTER_SANITIZE_STRING));
        $isi_komentar = trim(filter_input(INPUT_POST, 'isi_komentar', FILTER_SANITIZE_STRING));

        if ($id_berita_comment && !empty($nama_pengirim) && !empty($isi_komentar)) {
            if ($conn) {
                $stmt = $conn->prepare("INSERT INTO berita_komentar (id_berita, nama_pengirim, isi_komentar, status) VALUES (?, ?, ?, 'pending')");

                // Jika prepare gagal, $stmt akan bernilai false sehingga bind_param() error
                if ($stmt) {
                    $stmt->bind_param("iss", $id_berita_comment, $nama_pengirim, $isi_komentar);
                    if ($stmt->execute()) {
                        $comment_message = 'Komentar Anda telah dikirim dan sedang menunggu moderasi. Terima kasih!';
                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); // Regenerate token
                    } else {
                        $comment_error = 'Gagal menyimpan komentar. Silakan coba lagi.';
                    }
                    $stmt->close();
                } else {
                    $comment_error = 'Gagal menyiapkan query komentar. Silakan coba lagi.';
                }
            }
        } else {
            $comment_error = 'Nama dan isi komentar tidak boleh kosong.';
        }
    }
}

// Validasi ID Berita dari URL
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: index.php");
    exit;
}
$id_berita = (int)$_GET['id'];

// Ambil data berita spesifik dari database
$berita = null;
if ($conn) {
    // Gunakan prepared statement untuk mencegah SQL Injection
    $stmt = $conn->prepare("SELECT * FROM berita WHERE id_berita = ? AND status = 'publish'");
    $stmt->bind_param("i", $id_berita);
    $stmt->execute();
    $result = $stmt->get_result();
    $berita = $result->fetch_assoc();
    $stmt->close();

    // Jika berita ditemukan, update jumlah views (dilihat)
    if ($berita) {
        $conn->query("UPDATE berita SET views = views + 1 WHERE id_berita = $id_berita");
    }
}

// Jika berita tidak ditemukan, tampilkan pesan error 404
if (!$berita) {
    http_response_code(404);
    // fallback jika 404.php tidak ada
    if (file_exists(__DIR__ . DIRECTORY_SEPARATOR . '404.php')) {
        include '404.php';
    } else {
        echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">'
           . '<title>404 - Berita Tidak Ditemukan</title>'
           . '<link rel="stylesheet" href="assets/css/style.css"></head>'
           . '<body class="bg-gray-100"><main style="max-width:900px;margin:40px auto;padding:0 16px;font-family:system-ui">'
           . '<h1 style="font-size:28px;margin:0 0 10px">404 - Berita Tidak Ditemukan</h1>'
           . '<p style="margin:0 0 20px;color:#555">Berita dengan ID tersebut tidak tersedia atau masih berstatus draft.</p>'
           . '<a href="index.php" style="display:inline-block;padding:10px 14px;background:#1d4ed8;color:#fff;border-radius:8px;text-decoration:none">Kembali</a>'
           . '</main></body></html>';
    }
    exit;
}


// Ambil Komentar yang sudah disetujui
$komentarList = [];
if ($conn) {
    $stmt_komentar = $conn->prepare("SELECT nama_pengirim, isi_komentar, created_at FROM berita_komentar WHERE id_berita = ? AND status = 'approved' ORDER BY created_at DESC");
    // Add a check to ensure the prepare() call was successful
    if ($stmt_komentar) {
        $stmt_komentar->bind_param("i", $id_berita);
        $stmt_komentar->execute();
        $result_komentar = $stmt_komentar->get_result();
        while ($row = $result_komentar->fetch_assoc()) {
            $komentarList[] = $row;
        }
        $stmt_komentar->close();
    }
}

// Ambil berita lainnya untuk sidebar rekomendasi
$beritaLainnya = [];
if ($conn) {
    $stmtLainnya = $conn->prepare("SELECT id_berita, judul, gambar, created_at FROM berita WHERE status = 'publish' AND id_berita != ? ORDER BY created_at DESC LIMIT 5");
    if ($stmtLainnya) {
        $stmtLainnya->bind_param("i", $id_berita);
        $stmtLainnya->execute();
        $resultLainnya = $stmtLainnya->get_result();
        while ($row = $resultLainnya->fetch_assoc()) {
            $beritaLainnya[] = $row;
        }
        $stmtLainnya->close();
    }
}

// Ambil pengumuman berjalan
$pengumumanBerjalan = null;
if ($conn) {
    $stmtPengumuman = $conn->prepare("SELECT isi FROM berita WHERE status = 'publish' AND kategori = 'pengumuman' ORDER BY created_at DESC LIMIT 1");
    if ($stmtPengumuman) {
        $stmtPengumuman->execute();
        $resultPengumuman = $stmtPengumuman->get_result();
        if ($rowPengumuman = $resultPengumuman->fetch_assoc()) {
            $pengumumanBerjalan = $rowPengumuman['isi'];
        }
        $stmtPengumuman->close();
    }
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($berita['judul']) ?> - EPOIN</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .video-container {
            position: relative;
            padding-bottom: 56.25%; /* 16:9 aspect ratio */
            height: 0;
            overflow: hidden;
            max-width: 100%;
            background: #000;
            border-radius: 0.5rem; /* rounded-lg */
            margin-bottom: 1.5rem; /* mb-6 */
        }
        .video-container iframe {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
        }
    </style>
</head>
<body class="bg-gray-100">

    <!-- NAVBAR -->
    <nav class="bg-blue-700 text-white sticky top-0 z-50 shadow-lg">
        <div class="container mx-auto px-4 py-3 flex justify-between items-center">
            <a href="index.php" class="flex items-center gap-2 text-xl font-bold hover:text-blue-200 transition">
                <i class="fas fa-school"></i> EPOIN
            </a>
            <a href="index.php" class="bg-white text-blue-700 px-4 py-2 rounded-lg font-semibold hover:bg-blue-100 transition">
                <i class="fas fa-arrow-left mr-2"></i>Kembali
            </a>
        </div>
    </nav>

    <!-- MAIN CONTENT -->
    <main class="container mx-auto px-4 py-8">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            
            <!-- Kolom Konten Berita (2/3) -->
            <article class="lg:col-span-2 bg-white p-6 md:p-8 rounded-xl shadow-lg">
                <h1 class="text-3xl md:text-4xl font-bold text-gray-900 mb-4 leading-tight"><?= htmlspecialchars($berita['judul']) ?></h1>
                
                <div class="flex flex-wrap items-center text-sm text-gray-500 mb-6 gap-x-4 gap-y-2">
                    <span><i class="fas fa-user-edit mr-1"></i> <?= htmlspecialchars($berita['penulis'] ?? 'Admin') ?></span>
                    <span><i class="fas fa-calendar-alt mr-1"></i> <?= date('d F Y', strtotime($berita['created_at'])) ?></span>
                    <span><i class="fas fa-eye mr-1"></i> <?= (int)$berita['views'] ?> Dilihat</span>
                </div>

                <?php
                $videoEmbedUrl = getYouTubeEmbedUrl($berita['video_url'] ?? null);
                $isMp4 = isMp4Url($berita['video_url'] ?? null);
                $hasImage = !empty($berita['gambar']);
                ?>

                <?php if ($videoEmbedUrl): ?>
                    <div class="video-container">
                        <iframe src="<?= htmlspecialchars($videoEmbedUrl) ?>"
                                frameborder="0"
                                allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                                allowfullscreen>
                        </iframe>
                    </div>
                <?php elseif ($isMp4): ?>
                    <div class="mb-6">
                        <video controls class="w-full h-auto max-h-[500px] rounded-lg bg-black">
                            <source src="<?= htmlspecialchars($berita['video_url']) ?>" type="video/mp4">
                            Browser Anda tidak mendukung tag video.
                        </video>
                    </div>
                <?php elseif ($hasImage): ?>
                    <img src="<?= htmlspecialchars($berita['gambar']) ?>" alt="<?= htmlspecialchars($berita['judul']) ?>" class="w-full h-auto max-h-[500px] object-cover rounded-lg mb-6" onerror="this.style.display='none'">
                <?php endif; ?>

                <div class="prose max-w-none text-gray-800 text-lg leading-relaxed">
                    <?= nl2br(htmlspecialchars($berita['isi'])) ?>
                </div>
            </article>

            <!-- Kolom Komentar -->
            <div class="lg:col-span-2 bg-white p-6 md:p-8 rounded-xl shadow-lg mt-8">
                <h2 class="text-2xl font-bold text-gray-800 mb-6">Komentar (<?= count($komentarList) ?>)</h2>

                <!-- Form Tambah Komentar -->
                <div class="mb-8 border-b pb-8">
                    <h3 class="text-xl font-semibold text-gray-700 mb-4">Tinggalkan Komentar</h3>
                    <?php if ($comment_message): ?>
                        <div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-4" role="alert">
                            <p><?= htmlspecialchars($comment_message) ?></p>
                        </div>
                    <?php endif; ?>
                    <?php if ($comment_error): ?>
                        <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-4" role="alert">
                            <p><?= htmlspecialchars($comment_error) ?></p>
                        </div>
                    <?php endif; ?>
                    <form action="berita_detail.php?id=<?= $id_berita ?>#comment-form" method="POST" id="comment-form">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="id_berita" value="<?= $id_berita ?>">
                        <div class="mb-4">
                            <label for="nama_pengirim" class="block text-gray-700 text-sm font-bold mb-2">Nama Anda</label>
                            <input type="text" id="nama_pengirim" name="nama_pengirim" class="shadow appearance-none border rounded w-full py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline" required>
                        </div>
                        <div class="mb-4">
                            <label for="isi_komentar" class="block text-gray-700 text-sm font-bold mb-2">Komentar Anda</label>
                            <textarea id="isi_komentar" name="isi_komentar" rows="4" class="shadow appearance-none border rounded w-full py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline" required></textarea>
                        </div>
                        <div class="text-right">
                            <button type="submit" name="submit_comment" class="bg-blue-600 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded focus:outline-none focus:shadow-outline transition">
                                <i class="fas fa-paper-plane mr-2"></i>Kirim Komentar
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Daftar Komentar -->
                <div class="space-y-6">
                    <?php if (empty($komentarList)): ?>
                        <p class="text-gray-500">Belum ada komentar. Jadilah yang pertama berkomentar!</p>
                    <?php else: ?>
                        <?php foreach ($komentarList as $komentar): ?>
                        <div class="flex items-start gap-4">
                            <div class="flex-shrink-0 w-12 h-12 rounded-full bg-blue-100 text-blue-600 flex items-center justify-center font-bold text-lg"><?= strtoupper(substr($komentar['nama_pengirim'], 0, 1)) ?></div>
                            <div class="flex-1">
                                <div class="flex items-baseline justify-between">
                                    <h4 class="font-bold text-gray-800"><?= htmlspecialchars($komentar['nama_pengirim']) ?></h4>
                                    <span class="text-xs text-gray-500"><?= date('d M Y, H:i', strtotime($komentar['created_at'])) ?></span>
                                </div>
                                <p class="text-gray-700 mt-1"><?= nl2br(htmlspecialchars($komentar['isi_komentar'])) ?></p>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Kolom Berita Lainnya (1/3) -->
            <aside class="lg:col-span-1">
                <div class="sticky top-24">
                    <h2 class="text-2xl font-bold text-gray-800 mb-4">Berita Lainnya</h2>
                    <div class="space-y-4">
                        <?php if (empty($beritaLainnya)): ?>
                            <p class="text-gray-500">Tidak ada berita lain.</p>
                        <?php else: ?>
                            <?php foreach ($beritaLainnya as $item): ?>
                            <a href="berita_detail.php?id=<?= $item['id_berita'] ?>" class="flex items-center gap-4 bg-white p-3 rounded-lg shadow-md hover:shadow-xl transition-shadow duration-300">
                                <img src="<?= htmlspecialchars($item['gambar']) ?>" alt="<?= htmlspecialchars($item['judul']) ?>" class="w-24 h-24 object-cover rounded-md" onerror="this.src='https://via.placeholder.com/100x100?text=Berita'">
                                <div class="flex-1">
                                    <h3 class="font-semibold text-gray-800 line-clamp-2 leading-tight"><?= htmlspecialchars($item['judul']) ?></h3>
                                    <p class="text-xs text-gray-500 mt-1"><?= date('d M Y', strtotime($item['created_at'])) ?></p>
                                </div>
                            </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </aside>
        </div>
    </main>
</body>
</html>