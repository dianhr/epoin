<?php
/**
 * Endpoint AJAX: Scan & Batch Resize Foto Siswa Lama
 * Tidak mengubah nama file maupun database.
 */
header('Content-Type: application/json; charset=utf-8');

$photo_dir = realpath(__DIR__ . '/../../../assets/img/foto_siswa');
if (!$photo_dir || !is_dir($photo_dir)) {
    echo json_encode(['ok' => false, 'error' => 'Folder assets/img/foto_siswa tidak ditemukan.']);
    exit;
}
if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg') || !function_exists('imagepng')) {
    echo json_encode(['ok' => false, 'error' => 'Ekstensi PHP GD belum aktif di server.']);
    exit;
}

$action = $_REQUEST['action'] ?? '';
$maxW = 480;
$maxH = 720;
$sizeThreshold = 250 * 1024; // 250 KB

if ($action === 'scan') {
    $allFiles = [];
    $needResize = 0;
    $totalBytes = 0;
    $totalAllImages = 0;
    $entries = @scandir($photo_dir);
    if (is_array($entries)) {
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') continue;
            $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
            if (!in_array($ext, ['jpg', 'jpeg', 'png'], true)) continue;
            $fullPath = $photo_dir . DIRECTORY_SEPARATOR . $entry;
            if (!is_file($fullPath)) continue;

            $totalAllImages++;
            $fsize = (int)@filesize($fullPath);
            $totalBytes += $fsize;
            $info = @getimagesize($fullPath);
            $w = $info ? (int)$info[0] : 0;
            $h = $info ? (int)$info[1] : 0;
            if ($w > $maxW || $h > $maxH || $fsize > $sizeThreshold) {
                $needResize++;
                $allFiles[] = $entry;
            }
        }
    }
    echo json_encode([
        'ok'          => true,
        'total_files' => $totalAllImages,
        'need_resize' => $needResize,
        'total_bytes' => $totalBytes,
        'files'       => $allFiles,
    ]);
    exit;
}

if ($action === 'batch' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    @set_time_limit(120);
    $rawBody = file_get_contents('php://input');
    $payload = json_decode($rawBody, true);
    $files = isset($payload['files']) && is_array($payload['files']) ? array_slice($payload['files'], 0, 20) : [];

    $processed = 0;
    $resized = 0;
    $skipped = 0;
    $failed = 0;
    $bytesBefore = 0;
    $bytesAfter = 0;

    foreach ($files as $fname) {
        $fname = (string)$fname;
        if ($fname === '' || basename($fname) !== $fname) {
            $failed++;
            continue;
        }
        $ext = strtolower(pathinfo($fname, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png'], true)) {
            $skipped++;
            continue;
        }
        $fullPath = $photo_dir . DIRECTORY_SEPARATOR . $fname;
        if (!is_file($fullPath) || !is_writable($fullPath)) {
            $failed++;
            continue;
        }

        $processed++;
        $before = (int)@filesize($fullPath);
        $bytesBefore += $before;
        $info = @getimagesize($fullPath);
        if (!$info) {
            $bytesAfter += $before;
            $failed++;
            continue;
        }
        $srcW = (int)$info[0];
        $srcH = (int)$info[1];

        if ($srcW <= $maxW && $srcH <= $maxH && $before <= $sizeThreshold) {
            $bytesAfter += $before;
            $skipped++;
            continue;
        }

        $rawImg = @file_get_contents($fullPath);
        $srcImg = $rawImg !== false ? @imagecreatefromstring($rawImg) : false;
        if ($srcImg === false) {
            $bytesAfter += $before;
            $failed++;
            continue;
        }

        $scale = min(1.0, $maxW / max(1, $srcW), $maxH / max(1, $srcH));
        $dstW = max(1, (int)round($srcW * $scale));
        $dstH = max(1, (int)round($srcH * $scale));
        $dimShrank = ($dstW < $srcW || $dstH < $srcH);

        $dstImg = imagecreatetruecolor($dstW, $dstH);
        if ($ext === 'png') {
            imagealphablending($dstImg, false);
            imagesavealpha($dstImg, true);
            $transparent = imagecolorallocatealpha($dstImg, 255, 255, 255, 127);
            imagefilledrectangle($dstImg, 0, 0, $dstW, $dstH, $transparent);
        } else {
            $white = imagecolorallocate($dstImg, 255, 255, 255);
            imagefill($dstImg, 0, 0, $white);
        }
        imagecopyresampled($dstImg, $srcImg, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);

        $tmpPath = $fullPath . '.resize_tmp';
        $savedOk = ($ext === 'png')
            ? @imagepng($dstImg, $tmpPath, 9)
            : @imagejpeg($dstImg, $tmpPath, 82);

        imagedestroy($dstImg);
        imagedestroy($srcImg);

        if ($savedOk && is_file($tmpPath)) {
            $after = (int)@filesize($tmpPath);
            if ($after > 0 && ($after < $before || $dimShrank)) {
                if (@rename($tmpPath, $fullPath)) {
                    $bytesAfter += $after;
                    $resized++;
                } else {
                    @unlink($tmpPath);
                    $bytesAfter += $before;
                    $failed++;
                }
            } else {
                @unlink($tmpPath);
                $bytesAfter += $before;
                $skipped++;
            }
        } else {
            if (is_file($tmpPath)) @unlink($tmpPath);
            $bytesAfter += $before;
            $failed++;
        }
    }

    echo json_encode([
        'ok'           => true,
        'processed'    => $processed,
        'resized'      => $resized,
        'skipped'      => $skipped,
        'failed'       => $failed,
        'bytes_before' => $bytesBefore,
        'bytes_after'  => $bytesAfter,
    ]);
    exit;
}

echo json_encode(['ok' => false, 'error' => 'Aksi tidak dikenali.']);
exit;
