<?php
/**
 * Helper kompresi otomatis file/foto untuk KBM Daring (Guru & Siswa).
 * - Foto (JPG/PNG/WebP): auto-rotate EXIF, resize maks 1280px, kompres JPEG adaptif (~60-180 KB).
 * - Dokumen Office (DOCX/PPTX/XLSX): kompres gambar di dalam media/ & re-zip level maksimal.
 * - Kompatibel penuh PHP 7.4 & PHP 8.1+.
 */

if (!function_exists('kbm_daring_fmt_bytes')) {
    function kbm_daring_fmt_bytes($bytes)
    {
        $b = (int)$bytes;
        if ($b >= 1048576) return number_format($b / 1048576, 2) . ' MB';
        if ($b >= 1024) return number_format($b / 1024, 1) . ' KB';
        return $b . ' B';
    }
}

if (!function_exists('kbm_daring_compress_image_gd')) {
    /**
     * Kompres gambar ke file JPEG tujuan dengan ukuran sangat kecil namun teks tetap terbaca jelas.
     * Mengembalikan true jika berhasil menulis file terkompresi yang lebih kecil atau berdimensi lebih kecil.
     */
    function kbm_daring_compress_image_gd($srcPath, $dstPath, $maxDim = 1280, $targetMaxBytes = 180000)
    {
        if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
            return false;
        }
        if (!is_file($srcPath)) {
            return false;
        }

        $raw = @file_get_contents($srcPath);
        if ($raw === false || $raw === '') {
            return false;
        }
        $srcImg = @imagecreatefromstring($raw);
        if ($srcImg === false) {
            return false;
        }

        // Perbaiki orientasi EXIF untuk foto kamera HP
        if (function_exists('exif_read_data')) {
            $exif = @exif_read_data($srcPath);
            $orient = isset($exif['Orientation']) ? (int)$exif['Orientation'] : 1;
            if ($orient === 3) {
                $srcImg = @imagerotate($srcImg, 180, 0);
            } elseif ($orient === 6) {
                $srcImg = @imagerotate($srcImg, -90, 0);
            } elseif ($orient === 8) {
                $srcImg = @imagerotate($srcImg, 90, 0);
            }
        }

        $srcW = imagesx($srcImg);
        $srcH = imagesy($srcImg);
        if ($srcW <= 0 || $srcH <= 0) {
            imagedestroy($srcImg);
            return false;
        }

        $scale = min(1.0, $maxDim / max(1, $srcW), $maxDim / max(1, $srcH));
        $dstW = max(1, (int)round($srcW * $scale));
        $dstH = max(1, (int)round($srcH * $scale));

        $dstImg = imagecreatetruecolor($dstW, $dstH);
        $white = imagecolorallocate($dstImg, 255, 255, 255);
        imagefill($dstImg, 0, 0, $white);
        imagecopyresampled($dstImg, $srcImg, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);
        imagedestroy($srcImg);

        // Kompresi adaptif: mulai dari kualitas 72, turunkan hingga <= targetMaxBytes (minimal 48)
        $qualities = [72, 62, 54, 48];
        $ok = false;
        foreach ($qualities as $q) {
            $ok = @imagejpeg($dstImg, $dstPath, $q);
            if ($ok && is_file($dstPath) && filesize($dstPath) <= $targetMaxBytes) {
                break;
            }
        }
        imagedestroy($dstImg);

        return ($ok && is_file($dstPath) && filesize($dstPath) > 0);
    }
}

if (!function_exists('kbm_daring_compress_office_file')) {
    /**
     * Kompres gambar di dalam DOCX/PPTX/XLSX tanpa merusak struktur dokumen.
     */
    function kbm_daring_compress_office_file($filePath)
    {
        if (!class_exists('ZipArchive') || !function_exists('imagecreatefromstring') || !is_file($filePath)) {
            return false;
        }
        $before = (int)@filesize($filePath);
        if ($before < 120 * 1024) {
            return false;
        }

        $tmpZipPath = $filePath . '.cmp.zip';
        $zipIn = new ZipArchive();
        if ($zipIn->open($filePath) !== true) {
            return false;
        }

        $zipOut = new ZipArchive();
        if ($zipOut->open($tmpZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            $zipIn->close();
            return false;
        }

        $changed = false;
        $tmpDir = sys_get_temp_dir();
        for ($i = 0; $i < $zipIn->numFiles; $i++) {
            $name = $zipIn->getNameIndex($i);
            $data = $zipIn->getFromIndex($i);
            if ($data === false) continue;

            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg'], true) && strlen($data) > 100 * 1024 && strpos($name, '/media/') !== false) {
                $tSrc = $tmpDir . '/kbm_o_src_' . $i . '_' . mt_rand(1000, 9999) . '.jpg';
                $tDst = $tmpDir . '/kbm_o_dst_' . $i . '_' . mt_rand(1000, 9999) . '.jpg';
                @file_put_contents($tSrc, $data);
                if (kbm_daring_compress_image_gd($tSrc, $tDst, 1280, 160000)) {
                    $newData = @file_get_contents($tDst);
                    if ($newData !== false && strlen($newData) < strlen($data)) {
                        $data = $newData;
                        $changed = true;
                    }
                }
                if (is_file($tSrc)) @unlink($tSrc);
                if (is_file($tDst)) @unlink($tDst);
            }

            $zipOut->addFromString($name, $data);
            if (method_exists($zipOut, 'setCompressionName')) {
                $zipOut->setCompressionName($name, ZipArchive::CM_DEFLATE, 9);
            }
        }
        $zipIn->close();
        $zipOut->close();

        if ($changed && is_file($tmpZipPath) && filesize($tmpZipPath) > 0 && filesize($tmpZipPath) < $before) {
            if (@rename($tmpZipPath, $filePath)) {
                return true;
            }
        }
        if (is_file($tmpZipPath)) @unlink($tmpZipPath);
        return false;
    }
}

if (!function_exists('kbm_daring_jpeg_to_pdf')) {
    /**
     * Membungkus file JPEG terkompresi langsung menjadi 1 halaman PDF A4 (Portrait/Landscape otomatis).
     * Pure PHP 7.4+, tanpa library eksternal, overhead < 1 KB, langsung tampil inline di browser.
     */
    function kbm_daring_jpeg_to_pdf($jpegPath, $pdfPath)
    {
        if (!is_file($jpegPath)) return false;
        $info = @getimagesize($jpegPath);
        if (!$info || ($info[2] ?? 0) !== IMAGETYPE_JPEG) return false;
        $imgW = (int)$info[0];
        $imgH = (int)$info[1];
        if ($imgW <= 0 || $imgH <= 0) return false;

        $jpegData = @file_get_contents($jpegPath);
        if ($jpegData === false || $jpegData === '') return false;

        // Pilih orientasi A4 otomatis mengikuti rasio foto (dalam satuan pt: 595.28 x 841.89)
        if ($imgW > $imgH) {
            $pageW = 841.89;
            $pageH = 595.28;
        } else {
            $pageW = 595.28;
            $pageH = 841.89;
        }

        $margin = 24.0;
        $availW = $pageW - ($margin * 2);
        $availH = $pageH - ($margin * 2);
        $scale  = min($availW / $imgW, $availH / $imgH);
        $drawW  = $imgW * $scale;
        $drawH  = $imgH * $scale;
        $posX   = ($pageW - $drawW) / 2.0;
        $posY   = ($pageH - $drawH) / 2.0;

        $contentStream = sprintf("q\n%.2F 0 0 %.2F %.2F %.2F cm\n/Im0 Do\nQ\n", $drawW, $drawH, $posX, $posY);

        $objects = [];
        $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        $objects[2] = "<< /Type /Pages /Kids [3 0 R] /Count 1 >>";
        $objects[3] = sprintf(
            "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /XObject << /Im0 4 0 R >> >> /Contents 5 0 R >>",
            $pageW,
            $pageH
        );
        $objects[4] = "<< /Type /XObject /Subtype /Image /Width {$imgW} /Height {$imgH} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length "
            . strlen($jpegData) . " >>\nstream\n" . $jpegData . "\nendstream";
        $objects[5] = "<< /Length " . strlen($contentStream) . " >>\nstream\n" . $contentStream . "endstream";

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0 => 0];
        foreach ($objects as $num => $body) {
            $offsets[$num] = strlen($pdf);
            $pdf .= $num . " 0 obj\n" . $body . "\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n" . $xrefOffset . "\n%%EOF\n";

        return (@file_put_contents($pdfPath, $pdf) !== false && is_file($pdfPath) && filesize($pdfPath) > 0);
    }
}

if (!function_exists('kbm_daring_save_uploaded_file')) {
    /**
     * Menyimpan file upload KBM Daring + kompresi otomatis (+ opsional konversi foto -> PDF).
     * Return: ['ok' => bool, 'file_name' => string, 'orig_name' => string, 'size_before' => int, 'size_after' => int, 'compressed' => bool, 'converted_pdf' => bool, 'error' => string]
     */
    function kbm_daring_save_uploaded_file($fileArr, $destDir, $prefix, $convertImageToPdf = false)
    {
        $res = [
            'ok' => false,
            'file_name' => '',
            'orig_name' => '',
            'size_before' => 0,
            'size_after' => 0,
            'compressed' => false,
            'converted_pdf' => false,
            'error' => '',
        ];

        if (empty($fileArr['name']) || (int)($fileArr['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            $res['error'] = 'NO_FILE';
            return $res;
        }
        if ((int)$fileArr['error'] !== UPLOAD_ERR_OK) {
            $res['error'] = 'Gagal mengunggah file (kode ' . (int)$fileArr['error'] . ').';
            return $res;
        }
        $sizeBefore = (int)($fileArr['size'] ?? 0);
        if ($sizeBefore > 15 * 1024 * 1024) {
            $res['error'] = 'Ukuran file maksimal 15 MB.';
            return $res;
        }

        $origName = basename((string)$fileArr['name']);
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $allowedExt = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png', 'webp'];
        if (!in_array($ext, $allowedExt, true)) {
            $res['error'] = 'Format file harus gambar (JPG/PNG/WebP), PDF, atau dokumen Office.';
            return $res;
        }

        if (!is_dir($destDir)) {
            @mkdir($destDir, 0775, true);
        }

        $rand = bin2hex(random_bytes(3));
        $isImage = in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true);

        if ($isImage) {
            $safeJpgName = $prefix . '_' . time() . '_' . $rand . '.jpg';
            $dstJpgPath = rtrim($destDir, '/\\') . '/' . $safeJpgName;
            $compressedOk = kbm_daring_compress_image_gd($fileArr['tmp_name'], $dstJpgPath, 1280, 180000);
            if ($compressedOk) {
                // Jika diminta konversi ke PDF, bungkus JPEG terkompresi langsung menjadi file .pdf
                if ($convertImageToPdf) {
                    $safePdfName = $prefix . '_' . time() . '_' . $rand . '.pdf';
                    $dstPdfPath = rtrim($destDir, '/\\') . '/' . $safePdfName;
                    if (kbm_daring_jpeg_to_pdf($dstJpgPath, $dstPdfPath)) {
                        @unlink($dstJpgPath);
                        $sizeAfter = (int)@filesize($dstPdfPath);
                        $res['ok'] = true;
                        $res['file_name'] = $safePdfName;
                        $res['orig_name'] = pathinfo($origName, PATHINFO_FILENAME) . '.pdf';
                        $res['size_before'] = $sizeBefore;
                        $res['size_after'] = $sizeAfter;
                        $res['compressed'] = ($sizeAfter < $sizeBefore);
                        $res['converted_pdf'] = true;
                        return $res;
                    }
                }
                $sizeAfter = (int)@filesize($dstJpgPath);
                $res['ok'] = true;
                $res['file_name'] = $safeJpgName;
                $res['orig_name'] = pathinfo($origName, PATHINFO_FILENAME) . '.jpg';
                $res['size_before'] = $sizeBefore;
                $res['size_after'] = $sizeAfter;
                $res['compressed'] = ($sizeAfter < $sizeBefore);
                return $res;
            }
            // Fallback jika GD tidak aktif di server (mis. sudah dikompres JPEG oleh browser client)
            if ($convertImageToPdf && in_array($ext, ['jpg', 'jpeg'], true)) {
                $safePdfName = $prefix . '_' . time() . '_' . $rand . '.pdf';
                $dstPdfPath = rtrim($destDir, '/\\') . '/' . $safePdfName;
                if (kbm_daring_jpeg_to_pdf($fileArr['tmp_name'], $dstPdfPath)) {
                    $sizeAfter = (int)@filesize($dstPdfPath);
                    $res['ok'] = true;
                    $res['file_name'] = $safePdfName;
                    $res['orig_name'] = pathinfo($origName, PATHINFO_FILENAME) . '.pdf';
                    $res['size_before'] = $sizeBefore;
                    $res['size_after'] = $sizeAfter;
                    $res['compressed'] = ($sizeAfter < $sizeBefore);
                    $res['converted_pdf'] = true;
                    return $res;
                }
            }
            $safeName = $prefix . '_' . time() . '_' . $rand . '.' . $ext;
            $dstPath = rtrim($destDir, '/\\') . '/' . $safeName;
            if (!@move_uploaded_file($fileArr['tmp_name'], $dstPath)) {
                $res['error'] = 'Gagal menyimpan foto ke server.';
                return $res;
            }
            $res['ok'] = true;
            $res['file_name'] = $safeName;
            $res['orig_name'] = $origName;
            $res['size_before'] = $sizeBefore;
            $res['size_after'] = (int)@filesize($dstPath);
            return $res;
        }

        // Non-image (PDF / Office)
        $safeName = $prefix . '_' . time() . '_' . $rand . '.' . $ext;
        $dstPath = rtrim($destDir, '/\\') . '/' . $safeName;
        if (!@move_uploaded_file($fileArr['tmp_name'], $dstPath)) {
            $res['error'] = 'Gagal menyimpan file ke server.';
            return $res;
        }

        $compressed = false;
        if (in_array($ext, ['docx', 'pptx', 'xlsx'], true)) {
            $compressed = kbm_daring_compress_office_file($dstPath);
        }

        $sizeAfter = (int)@filesize($dstPath);
        $res['ok'] = true;
        $res['file_name'] = $safeName;
        $res['orig_name'] = $origName;
        $res['size_before'] = $sizeBefore;
        $res['size_after'] = $sizeAfter;
        $res['compressed'] = ($compressed && $sizeAfter < $sizeBefore);
        return $res;
    }
}
