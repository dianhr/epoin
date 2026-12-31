<?php
/**
 * Secure PDF Viewer / Downloader untuk Hasil TKA (Kelas XII) & ABM (Kelas XI).
 * Hak akses:
 * - Admin, Kurikulum, BP/BK : dapat membuka semua file
 * - Wali Kelas              : dapat membuka file siswa di kelas perwaliannya
 * - Siswa                   : hanya dapat membuka file miliknya sendiri (sekaligus mencatat view/download)
 */
session_start();
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/tka_abm_db.php';

tka_abm_ensure_tables($conn);

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$forceDownload = !empty($_GET['download']);

if ($id <= 0) {
    http_response_code(400);
    exit('Parameter ID dokumen tidak valid.');
}

$stmt = $conn->prepare("
    SELECT h.*, s.nama_siswa, s.nis, k.nama_kelas
    FROM tb_hasil_tka_abm h
    LEFT JOIN tb_siswa s ON s.id_siswa = h.id_siswa
    LEFT JOIN tb_kelas k ON k.id_kelas = COALESCE(h.id_kelas, s.id_kelas)
    WHERE h.id = ?
    LIMIT 1
");
if (!$stmt) {
    http_response_code(500);
    exit('Gagal menyiapkan query dokumen.');
}
$stmt->bind_param('i', $id);
$stmt->execute();
$doc = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$doc) {
    http_response_code(404);
    exit('Dokumen PDF tidak ditemukan.');
}

// Cek otorisasi
$isAuthorized = false;
$isStudentSelf = false;

$access = tka_abm_get_user_access($conn);
if ($access['can_manage'] || !empty($access['is_kesiswaan'])) {
    $isAuthorized = true;
} elseif ($access['is_walas_only']) {
    $docKelas = (int)($doc['id_kelas'] ?? 0);
    if ($docKelas > 0 && in_array($docKelas, $access['walas_kelas_ids'], true)) {
        $isAuthorized = true;
    }
}

if (!$isAuthorized && !empty($_SESSION['login_siswa']) && !empty($_SESSION['siswa_id'])) {
    $loggedSiswaId = (int)$_SESSION['siswa_id'];
    if ($loggedSiswaId > 0 && (int)($doc['id_siswa'] ?? 0) === $loggedSiswaId) {
        $isAuthorized = true;
        $isStudentSelf = true;
    }
}

if (!$isAuthorized) {
    http_response_code(403);
    exit('Akses ditolak. Anda tidak memiliki izin untuk membuka dokumen ini.');
}

// Fitur download (attachment) khusus untuk Kurikulum, BP/BK, atau siswa pemilik dokumen
if ($forceDownload && !$isStudentSelf && empty($access['can_kurikulum_bk'])) {
    $forceDownload = false;
}

$root = tka_abm_upload_root();
$relPath = ltrim(str_replace(['..', '\\'], ['', '/'], (string)$doc['file_path']), '/');
$fullPath = $root . '/' . $relPath;

if (!is_file($fullPath)) {
    http_response_code(404);
    exit('File PDF tidak ditemukan di penyimpanan server.');
}

// Catat statistik akses saat dibuka oleh siswa pemiliknya
if ($isStudentSelf) {
    if ($stLog = @$conn->prepare("UPDATE tb_hasil_tka_abm SET download_count = download_count + 1, last_viewed_at = NOW() WHERE id = ?")) {
        $stLog->bind_param('i', $id);
        $stLog->execute();
        $stLog->close();
    }
}

$niceName = strtoupper((string)$doc['jenis']) . '_'
    . preg_replace('/[^a-zA-Z0-9._-]+/', '_', (string)($doc['nama_siswa'] ?: pathinfo($doc['nama_file_asli'], PATHINFO_FILENAME)))
    . '.pdf';

header('Content-Type: application/pdf');
header('Content-Length: ' . filesize($fullPath));
header('Content-Disposition: ' . ($forceDownload ? 'attachment' : 'inline') . '; filename="' . $niceName . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=300');

readfile($fullPath);
exit;
