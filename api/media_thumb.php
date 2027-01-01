<?php
/**
 * Public Cached Image Resizer & WebP/JPEG/PNG Optimizer.
 * Digunakan oleh index.php untuk memperkecil logo, foto berita, dan foto slider kondisi kelas.
 */
$raw = trim((string)($_GET['f'] ?? ''));
$raw = str_replace('\\', '/', $raw);
$raw = ltrim($raw, '/');

// Whitelist ukuran lebar agar cache tidak bisa di-spam ukuran acak
$allowedWidths = [96, 128, 480, 900];
$reqW = isset($_GET['w']) ? (int)$_GET['w'] : 480;
$targetW = 480;
foreach ($allowedWidths as $aw) {
    if ($reqW <= $aw) {
        $targetW = $aw;
        break;
    }
    $targetW = $aw;
}

$rootDir = realpath(__DIR__ . '/..');
if (!$rootDir || $raw === '' || strpos($raw, '..') !== false || strpos($raw, "\0") !== false) {
    http_response_code(400);
    exit;
}

$srcPath = realpath($rootDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $raw));
$uploadsDir = realpath($rootDir . DIRECTORY_SEPARATOR . 'uploads');
$assetsDir  = realpath($rootDir . DIRECTORY_SEPARATOR . 'assets');

$isAllowed = false;
if ($srcPath && is_file($srcPath)) {
    if ($uploadsDir && strpos($srcPath, $uploadsDir) === 0) $isAllowed = true;
    if ($assetsDir && strpos($srcPath, $assetsDir) === 0) $isAllowed = true;
}

if (!$isAllowed) {
    http_response_code(404);
    exit;
}

$ext = strtolower(pathinfo($srcPath, PATHINFO_EXTENSION));
if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
    http_response_code(403);
    exit;
}

$acceptHeader = (string)($_SERVER['HTTP_ACCEPT'] ?? '');
$canWebp = function_exists('imagewebp') && strpos($acceptHeader, 'image/webp') !== false;

$srcMtime = @filemtime($srcPath) ?: 0;
$etag = '"' . md5($srcPath . '|' . $srcMtime . '|' . $targetW . '|' . ($canWebp ? 'webp' : 'orig')) . '"';
header('ETag: ' . $etag);
header('Cache-Control: public, max-age=2592000');
header('Vary: Accept');

if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim((string)$_SERVER['HTTP_IF_NONE_MATCH']) === $etag) {
    http_response_code(304);
    exit;
}

if (function_exists('imagecreatetruecolor')) {
    $cacheDir = $rootDir . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . '_thumb_cache';
    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0755, true);
    }

    $info = @getimagesize($srcPath);
    if ($info && !empty($info[0]) && !empty($info[1])) {
        $w = (int)$info[0];
        $h = (int)$info[1];
        $mime = (string)($info['mime'] ?? '');
        $isAlpha = ($mime === 'image/png' || $mime === 'image/webp' || $mime === 'image/gif');

        $outExt = $canWebp ? 'webp' : ($isAlpha ? 'png' : 'jpg');
        $outMime = $canWebp ? 'image/webp' : ($isAlpha ? 'image/png' : 'image/jpeg');
        $cacheFile = $cacheDir . DIRECTORY_SEPARATOR . md5($srcPath) . '_w' . $targetW . '.' . $outExt;

        if (is_file($cacheFile) && (@filemtime($cacheFile) >= $srcMtime)) {
            header('Content-Type: ' . $outMime);
            readfile($cacheFile);
            exit;
        }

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
            $newW = min($w, $targetW);
            $newH = max(1, (int)round($h * ($newW / $w)));

            $dst = imagecreatetruecolor($newW, $newH);
            if ($isAlpha) {
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
                $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
                imagefilledrectangle($dst, 0, 0, $newW, $newH, $transparent);
            } else {
                $white = imagecolorallocate($dst, 255, 255, 255);
                imagefill($dst, 0, 0, $white);
            }

            imagecopyresampled($dst, $img, 0, 0, 0, 0, $newW, $newH, $w, $h);

            $saved = false;
            if ($outExt === 'webp') {
                $saved = @imagewebp($dst, $cacheFile, 80);
            } elseif ($outExt === 'png') {
                $saved = @imagepng($dst, $cacheFile, 7);
            } else {
                $saved = @imagejpeg($dst, $cacheFile, 80);
            }

            header('Content-Type: ' . $outMime);
            if ($saved && is_file($cacheFile)) {
                readfile($cacheFile);
            } elseif ($outExt === 'webp') {
                imagewebp($dst, null, 80);
            } elseif ($outExt === 'png') {
                imagepng($dst, null, 7);
            } else {
                imagejpeg($dst, null, 80);
            }
            imagedestroy($dst);
            imagedestroy($img);
            exit;
        }
    }
}

// Fallback ke file asli jika GD tidak tersedia
$mimeMap = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif'];
header('Content-Type: ' . ($mimeMap[$ext] ?? 'application/octet-stream'));
readfile($srcPath);
