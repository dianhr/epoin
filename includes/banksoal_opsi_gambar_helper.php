<?php
/**
 * Helper dukungan gambar pada opsi jawaban (A-E) di tabel `soal`.
 * Otomatis memastikan kolom `gambar_a` .. `gambar_e` tersedia secara aman.
 */

if (!function_exists('banksoal_ensure_opsi_gambar_columns')) {
    function banksoal_ensure_opsi_gambar_columns(mysqli $conn): void
    {
        static $checked = false;
        if ($checked) {
            return;
        }
        $checked = true;

        $existing = [];
        $res = @$conn->query("SHOW COLUMNS FROM soal");
        if (!$res) {
            return;
        }
        while ($row = $res->fetch_assoc()) {
            $existing[strtolower((string)$row['Field'])] = true;
        }
        $res->free();

        $afterMap = [
            'gambar_a' => 'opsi_a',
            'gambar_b' => 'opsi_b',
            'gambar_c' => 'opsi_c',
            'gambar_d' => 'opsi_d',
            'gambar_e' => 'opsi_e',
        ];

        foreach ($afterMap as $col => $afterCol) {
            if (!isset($existing[$col])) {
                $afterSql = isset($existing[$afterCol]) ? " AFTER `{$afterCol}`" : '';
                @$conn->query("ALTER TABLE `soal` ADD COLUMN `{$col}` VARCHAR(255) NOT NULL DEFAULT ''{$afterSql}");
            }
        }
    }
}

if (!function_exists('banksoal_upload_image')) {
    /**
     * Unggah file gambar soal/opsi ke folder tujuan dengan validasi ekstensi & ukuran.
     * Mengembalikan nama file jika berhasil, null jika tidak ada file yang diunggah,
     * atau false jika terjadi kesalahan validasi/upload (pesan diisi ke $errorMsg).
     */
    function banksoal_upload_image(string $fieldName, string $folder, string $prefix = 'soal', ?string &$errorMsg = null)
    {
        if (!isset($_FILES[$fieldName]) || empty($_FILES[$fieldName]['name'])) {
            return null;
        }

        $file = $_FILES[$fieldName];
        $errCode = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errCode === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ($errCode !== UPLOAD_ERR_OK) {
            $errorMsg = "Gagal mengunggah gambar ({$fieldName}), kode error: {$errCode}.";
            return false;
        }

        $maxBytes = 5 * 1024 * 1024; // 5 MB
        if ((int)($file['size'] ?? 0) > $maxBytes) {
            $errorMsg = "Ukuran gambar ({$fieldName}) melebihi batas maksimal 5 MB.";
            return false;
        }

        $allowedExt = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExt, true)) {
            $errorMsg = "Format gambar ({$fieldName}) harus JPG, JPEG, PNG, GIF, atau WEBP.";
            return false;
        }

        $tmpPath = (string)($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_uploaded_file($tmpPath) || @getimagesize($tmpPath) === false) {
            $errorMsg = "File yang diunggah pada ({$fieldName}) bukan gambar yang valid.";
            return false;
        }

        $folder = rtrim($folder, '/\\') . DIRECTORY_SEPARATOR;
        if (!is_dir($folder)) {
            @mkdir($folder, 0775, true);
        }

        try {
            $rand = random_int(1000, 9999);
        } catch (Throwable $e) {
            $rand = mt_rand(1000, 9999);
        }
        $safePrefix = preg_replace('/[^a-zA-Z0-9_-]/', '', $prefix) ?: 'soal';
        $filename = $safePrefix . '_' . time() . '_' . $rand . '.' . $ext;

        if (!move_uploaded_file($tmpPath, $folder . $filename)) {
            $errorMsg = "Gagal menyimpan file gambar ({$fieldName}) ke server.";
            return false;
        }

        return $filename;
    }
}

if (!function_exists('banksoal_delete_image_file')) {
    function banksoal_delete_image_file(?string $filename, string $folder): void
    {
        $clean = basename(trim((string)$filename));
        if ($clean === '') {
            return;
        }
        $fullPath = rtrim($folder, '/\\') . DIRECTORY_SEPARATOR . $clean;
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }
}
