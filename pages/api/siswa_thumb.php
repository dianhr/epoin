<?php
/**
 * Thumbnail Generator ter-cache (96x96 px JPEG ~3-5 KB) untuk foto siswa.
 * Menghemat >95% bandwidth pada halaman Data Siswa.
 */
$raw = trim((string)($_GET['f'] ?? ''));
$raw = str_replace('\\', '/', $raw);
$raw = ltrim($raw, '/');

$rootDir = realpath(__DIR__ . '/../..');
$defaultImg = $rootDir . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'default-user.png';

// Validasi ketat mencegah path traversal
if ($raw === '' || strpos($raw, '..') !== false || strpos($raw, "\0") !== false) {
    header('Location: ../../assets/img/default-user.png');
    exit;
}

$relPath = (strpos($raw, '/') !== false) ? $raw : ('uploads/siswa/' . $raw);
$srcPath = realpath($rootDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath));

$uploadsDir = realpath($rootDir . DIRECTORY_SEPARATOR . 'uploads');
$assetsDir  = realpath($rootDir . DIRECTORY_SEPARATOR . 'assets');

$isAllowed = false;
if ($srcPath && is_file($srcPath)) {
    if ($uploadsDir && strpos($srcPath, $uploadsDir) === 0) $isAllowed = true;
    if ($assetsDir && strpos($srcPath, $assetsDir) === 0) $isAllowed = true;
}

if (!$isAllowed) {
    if (is_file($defaultImg)) {
        header('Content-Type: image/png');
        header('Cache-Control: public, max-age=604800');
        readfile($defaultImg);
    } else {
        http_response_code(404);
    }
    exit;
}

$srcMtime = @filemtime($srcPath) ?: 0;
$etag = '"' . md5($srcPath . '|' . $srcMtime) . '"';
header('ETag: ' . $etag);
header('Cache-Control: public, max-age=2592000');

if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim((string)$_SERVER['HTTP_IF_NONE_MATCH']) === $etag) {
    http_response_code(304);
    exit;
}

// Jika GD tersedia, buat/pakai cache thumbnail 96x96 JPEG
if (function_exists('imagecreatetruecolor') && function_exists('imagejpeg')) {
    $cacheDir = $rootDir . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . '_thumb_cache';
    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0755, true);
    }
    $cacheFile = $cacheDir . DIRECTORY_SEPARATOR . md5($srcPath) . '_96.jpg';

    if (is_file($cacheFile) && (@filemtime($cacheFile) >= $srcMtime)) {
        header('Content-Type: image/jpeg');
        readfile($cacheFile);
        exit;
    }

    $info = @getimagesize($srcPath);
    if ($info && !empty($info[0]) && !empty($info[1])) {
        $w = (int)$info[0];
        $h = (int)$info[1];
        $mime = (string)($info['mime'] ?? '');
        $img = null;
        if ($mime === 'image/jpeg' && function_exists('imagecreatefromjpeg')) {
            $img = @imagecreatefromjpeg($srcPath);
        } elseif ($mime === 'image/png' && function_exists('imagecreatefrompng')) {
            $img = @imagecreatefrompng($srcPath);
        } elseif ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) {
            $img = @imagecreatefromwebp($srcPath);
        } elseif ($mime === 'image/gif' && function_exists('imagecreatefromgif')) {
            $img = @imagecreatefromgif($srcPath);
        }

        if ($img) {
            $size = 96;
            $dst = imagecreatetruecolor($size, $size);
            $white = imagecolorallocate($dst, 255, 255, 255);
            imagefill($dst, 0, 0, $white);

            // Center-crop kotak (sedikit ke atas agar wajah pas foto tidak terpotong)
            $side = min($w, $h);
            $srcX = (int)floor(($w - $side) / 2);
            $srcY = (int)floor(($h - $side) * 0.2);

            imagecopyresampled($dst, $img, 0, 0, $srcX, $srcY, $size, $size, $side, $side);
            @imagejpeg($dst, $cacheFile, 76);

            header('Content-Type: image/jpeg');
            if (is_file($cacheFile)) {
                readfile($cacheFile);
            } else {
                imagejpeg($dst, null, 76);
            }
            imagedestroy($dst);
            imagedestroy($img);
            exit;
        }
    }
}

// Fallback ke file asli jika GD tidak tersedia
$ext = strtolower(pathinfo($srcPath, PATHINFO_EXTENSION));
$mimeMap = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif'];
header('Content-Type: ' . ($mimeMap[$ext] ?? 'application/octet-stream'));
readfile($srcPath);
