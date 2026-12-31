<?php
require_once 'config/koneksi.php';

// Helper function from index.php to ensure image paths are correct
function normalizeBeritaImage(?string $gambar): ?string {
    if ($gambar === null) return null;
    $gambar = trim($gambar);
    if ($gambar === '') return null;
    if (strpos($gambar, 'uploads/berita/') !== false) return $gambar;
    $basename = basename(str_replace('\\', '/', $gambar));
    if ($basename && $basename !== '.' && $basename !== '..') return 'uploads/berita/' . $basename;
    return null;
}

// --- Pagination Logic ---
$limit = 9; // 9 berita per halaman (cocok untuk grid 3 kolom)
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) {
    $page = 1;
}
$offset = ($page - 1) * $limit;

// Ambil total berita untuk paginasi
$total_berita = 0;
if ($conn) {
    $result_total = $conn->query("SELECT COUNT(id_berita) as total FROM berita WHERE status = 'publish'");
    if ($result_total) {
        $total_berita = (int)$result_total->fetch_assoc()['total'];
    }
}
$total_pages = ceil($total_berita / $limit);

// Ambil daftar berita untuk halaman saat ini
$beritaList = [];
if ($conn) {
    $stmt = $conn->prepare("SELECT id_berita, judul, isi, gambar, created_at FROM berita WHERE status = 'publish' ORDER BY created_at DESC LIMIT ? OFFSET ?");
    $stmt->bind_param("ii", $limit, $offset);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $beritaList[] = $row;
        }
    }
    $stmt->close();
}

// Placeholder image from index.php
$placeholderImg = 'data:image/svg+xml;utf8,' . rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 200" preserveAspectRatio="xMidYMid slice"><defs><linearGradient id="g" x1="0" x2="1" y1="0" y2="1"><stop offset="0%" stop-color="#3b82f6"/><stop offset="100%" stop-color="#1e40af"/></linearGradient></defs><rect width="400" height="200" fill="url(#g)"/><g fill="white" opacity="0.95" text-anchor="middle" font-family="Arial,sans-serif"><text x="200" y="95" font-size="40" font-weight="bold">EPOIN</text><text x="200" y="130" font-size="14" opacity="0.85">SMKN 1 Cikampek</text></g></svg>');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Semua Berita - EPOIN</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .line-clamp-2 { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        .news-card { transition: transform .2s ease, box-shadow .2s ease; }
        .news-card:hover { transform: translateY(-2px); box-shadow: 0 10px 25px rgba(0,0,0,.1); }
        .pagination-link { transition: all .2s ease; }
        .pagination-link.active { background-color: #2563eb; color: white; border-color: #2563eb; z-index: 10; }
        .pagination-link.disabled { opacity: 0.5; cursor: not-allowed; }
    </style>
</head>
<body class="bg-gray-50 min-h-screen flex flex-col">

    <!-- NAVBAR -->
    <nav class="bg-blue-700 text-white sticky top-0 z-50 shadow-lg">
        <div class="container mx-auto px-4 py-3 flex justify-between items-center">
            <a href="index.php" class="flex items-center gap-2 text-xl font-bold hover:text-blue-200 transition">
                <i class="fas fa-school"></i> EPOIN
            </a>
            <a href="index.php" class="bg-white text-blue-700 px-4 py-2 rounded-lg font-semibold hover:bg-blue-100 transition">
                <i class="fas fa-arrow-left mr-2"></i>Kembali ke Beranda
            </a>
        </div>
    </nav>

    <!-- MAIN CONTENT -->
    <main class="container mx-auto px-4 py-8 flex-1">
        <h1 class="text-3xl md:text-4xl font-bold text-gray-900 mb-8 text-center">Semua Berita</h1>

        <!-- GRID BERITA -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            <?php if (empty($beritaList)): ?>
                <div class="lg:col-span-3 bg-white rounded-xl shadow-lg p-8 text-center text-gray-500">
                    <i class="fas fa-newspaper text-4xl mb-3 text-gray-300"></i>
                    <p>Tidak ada berita yang ditemukan.</p>
                </div>
            <?php else: ?>
                <?php foreach($beritaList as $b):
                    $imgPath = normalizeBeritaImage($b['gambar'] ?? null);
                    $imgSrc = $imgPath !== null ? $imgPath : $placeholderImg;
                    $isLocalImg = $imgPath !== null;
                ?>
                <div class="bg-white rounded-xl shadow-lg overflow-hidden news-card flex flex-col">
                    <div class="relative w-full h-40 bg-gray-100">
                        <img src="<?= htmlspecialchars($imgSrc) ?>"
                             alt="<?= htmlspecialchars($b['judul']) ?>"
                             class="w-full h-40 object-cover"
                             <?= $isLocalImg ? 'onerror="this.onerror=null;this.src=\'' . $placeholderImg . '\';"' : '' ?>>
                    </div>
                    <div class="p-4 flex flex-col flex-grow">
                        <div>
                            <span class="text-xs text-blue-600 font-medium">
                                <i class="far fa-calendar-alt mr-1"></i><?= date('d M Y', strtotime($b['created_at'])) ?>
                            </span>
                            <h3 class="font-bold text-lg mt-1 line-clamp-2"><?= htmlspecialchars($b['judul']) ?></h3>
                            <p class="text-gray-600 text-sm mt-2 line-clamp-2"><?= htmlspecialchars(strip_tags($b['isi'])) ?></p>
                        </div>
                        <div class="mt-auto pt-3">
                            <a href="berita_detail.php?id=<?= (int)$b['id_berita'] ?>" class="text-blue-600 hover:text-blue-800 font-medium inline-block">
                                Baca selengkapnya <i class="fas fa-arrow-right ml-1"></i>
                            </a>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- PAGINATION -->
        <?php if ($total_pages > 1): ?>
        <nav class="mt-12 flex justify-center" aria-label="Pagination">
            <ul class="flex items-center -space-x-px">
                <li>
                    <a href="<?= $page > 1 ? 'semua_berita.php?page=' . ($page - 1) : '#' ?>" class="pagination-link rounded-l-lg px-3 py-2 leading-tight text-gray-500 bg-white border border-gray-300 hover:bg-gray-100 hover:text-gray-700 <?= $page <= 1 ? 'disabled' : '' ?>">
                        <i class="fas fa-chevron-left"></i>
                    </a>
                </li>
                <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                <li>
                    <a href="semua_berita.php?page=<?= $i ?>" class="pagination-link px-3 py-2 leading-tight border border-gray-300 <?= $i == $page ? 'active' : 'text-gray-500 bg-white hover:bg-gray-100 hover:text-gray-700' ?>"><?= $i ?></a>
                </li>
                <?php endfor; ?>
                <li>
                    <a href="<?= $page < $total_pages ? 'semua_berita.php?page=' . ($page + 1) : '#' ?>" class="pagination-link rounded-r-lg px-3 py-2 leading-tight text-gray-500 bg-white border border-gray-300 hover:bg-gray-100 hover:text-gray-700 <?= $page >= $total_pages ? 'disabled' : '' ?>">
                        <i class="fas fa-chevron-right"></i>
                    </a>
                </li>
            </ul>
        </nav>
        <?php endif; ?>
    </main>

    <!-- FOOTER -->
    <footer class="bg-blue-800 text-white mt-8">
        <div class="container mx-auto px-4 py-6">
            <div class="text-center text-blue-300 text-sm">
                &copy; <?=date('Y')?> EPOIN SMKN 1 Cikampek. All rights reserved.
            </div>
        </div>
    </footer>

</body>
</html>