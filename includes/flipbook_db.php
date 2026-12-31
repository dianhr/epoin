<?php
/**
 * Helper Database & Upload — Flipbook Digital (Guru -> Perpustakaan -> Siswa)
 */

if (!function_exists('flipbook_ensure_table')) {
    function flipbook_ensure_table(mysqli $conn): void
    {
        static $done = false;
        if ($done) return;
        $done = true;

        @$conn->query("
            CREATE TABLE IF NOT EXISTS perpus_flipbook (
                id INT AUTO_INCREMENT PRIMARY KEY,
                judul VARCHAR(255) NOT NULL,
                kategori VARCHAR(100) NOT NULL DEFAULT 'Modul Ajar',
                pengarang VARCHAR(150) DEFAULT NULL,
                deskripsi TEXT DEFAULT NULL,
                file_pdf VARCHAR(255) NOT NULL,
                cover VARCHAR(255) DEFAULT NULL,
                jumlah_halaman INT NOT NULL DEFAULT 0,
                allow_download TINYINT(1) NOT NULL DEFAULT 0,
                status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
                catatan_moderasi VARCHAR(255) DEFAULT NULL,
                created_by_role ENUM('guru','pustakawan','admin') NOT NULL DEFAULT 'guru',
                created_by_id INT DEFAULT NULL,
                created_by_name VARCHAR(150) NOT NULL,
                approved_by VARCHAR(150) DEFAULT NULL,
                approved_at DATETIME DEFAULT NULL,
                views INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_fb_status (status),
                INDEX idx_fb_creator (created_by_role, created_by_id),
                INDEX idx_fb_kategori (kategori)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
}

if (!function_exists('flipbook_upload_dir')) {
    function flipbook_upload_dir(): string
    {
        return realpath(__DIR__ . '/..') . DIRECTORY_SEPARATOR . 'perpus' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'flipbook';
    }
}

if (!function_exists('flipbook_cover_dir')) {
    function flipbook_cover_dir(): string
    {
        return realpath(__DIR__ . '/..') . DIRECTORY_SEPARATOR . 'perpus' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'flipbook_covers';
    }
}

if (!function_exists('flipbook_save_uploads')) {
    /**
     * Validasi & simpan PDF + auto-cover base64 (dari halaman 1 PDF)
     * @return array{ok:bool, file_pdf?:string, cover?:?string, error?:string}
     */
    function flipbook_save_uploads(array $pdfFile, string $coverDataUrl = ''): array
    {
        if (empty($pdfFile['name']) || (int)($pdfFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'File PDF wajib dipilih.'];
        }
        $size = (int)($pdfFile['size'] ?? 0);
        if ($size <= 0 || $size > 25 * 1024 * 1024) {
            return ['ok' => false, 'error' => 'Ukuran file PDF maksimal 25 MB.'];
        }
        $ext = strtolower(pathinfo((string)$pdfFile['name'], PATHINFO_EXTENSION));
        if ($ext !== 'pdf') {
            return ['ok' => false, 'error' => 'Format file harus PDF (.pdf).'];
        }
        // Cek header magic bytes %PDF-
        $head = @file_get_contents((string)$pdfFile['tmp_name'], false, null, 0, 5);
        if ($head !== '%PDF-') {
            return ['ok' => false, 'error' => 'File tidak dikenali sebagai dokumen PDF yang valid.'];
        }

        $pdfDir = flipbook_upload_dir();
        if (!is_dir($pdfDir)) @mkdir($pdfDir, 0755, true);
        $pdfName = 'fb_' . time() . '_' . bin2hex(random_bytes(4)) . '.pdf';
        if (!@move_uploaded_file((string)$pdfFile['tmp_name'], $pdfDir . DIRECTORY_SEPARATOR . $pdfName)) {
            return ['ok' => false, 'error' => 'Gagal menyimpan file PDF ke server. Periksa izin folder perpus/uploads/flipbook/.'];
        }

        $coverName = null;
        if ($coverDataUrl !== '' && preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,(.+)$/', $coverDataUrl, $m)) {
            $bin = base64_decode($m[2], true);
            if ($bin !== false && strlen($bin) > 100 && strlen($bin) <= 2 * 1024 * 1024) {
                $cExt = $m[1] === 'jpeg' ? 'jpg' : $m[1];
                $covDir = flipbook_cover_dir();
                if (!is_dir($covDir)) @mkdir($covDir, 0755, true);
                $cFile = 'cov_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $cExt;
                if (@file_put_contents($covDir . DIRECTORY_SEPARATOR . $cFile, $bin) !== false) {
                    $coverName = $cFile;
                }
            }
        }

        return ['ok' => true, 'file_pdf' => $pdfName, 'cover' => $coverName];
    }
}

if (!function_exists('flipbook_delete_files')) {
    function flipbook_delete_files(array $row): void
    {
        $pdf = trim((string)($row['file_pdf'] ?? ''));
        if ($pdf !== '') {
            $p = flipbook_upload_dir() . DIRECTORY_SEPARATOR . basename($pdf);
            if (is_file($p)) @unlink($p);
        }
        $cov = trim((string)($row['cover'] ?? ''));
        if ($cov !== '') {
            $c = flipbook_cover_dir() . DIRECTORY_SEPARATOR . basename($cov);
            if (is_file($c)) @unlink($c);
        }
    }
}
