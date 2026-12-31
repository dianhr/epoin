<?php
/**
 * SPA Lazy Data Loader — Dashboard Sarana & Prasarana (Sarpras)
 * Hanya mengeksekusi query untuk tab yang sedang diminta.
 * Kompatibel penuh PHP 7.4 & PHP 8.1+.
 */
session_start();
require_once __DIR__ . '/../../../config/koneksi.php';
require_once __DIR__ . '/../../../includes/sarpras_db.php';

sarpras_ensure_tables($conn);

if (!sarpras_is_authorized()) {
    http_response_code(403);
    exit('<div class="alert alert-danger m-3">Akses ditolak.</div>');
}

$tab = strtolower(trim((string)($_GET['tab'] ?? 'beranda')));
$allowed_tabs = ['beranda', 'inventaris', 'ruangan', 'kerusakan', 'peminjaman', 'pengadaan', 'mutasi', 'laporan'];
if (!in_array($tab, $allowed_tabs, true)) {
    $tab = 'beranda';
}

// Helper ringkas memuat daftar ruangan & inventaris aktif saat dibutuhkan tab tertentu
$sp_ruangan_opts = [];
if (in_array($tab, ['inventaris', 'kerusakan', 'peminjaman', 'mutasi'], true)) {
    if ($r = @$conn->query("SELECT id, kode_ruang, nama_ruang, kategori FROM sarpras_ruangan ORDER BY kategori ASC, nama_ruang ASC")) {
        while ($w = $r->fetch_assoc()) $sp_ruangan_opts[] = $w;
    }
}

$sp_inv_opts = [];
if (in_array($tab, ['kerusakan', 'peminjaman', 'mutasi'], true)) {
    if ($r = @$conn->query("SELECT i.id, i.kode_barang, i.nama_barang, i.jumlah, r.nama_ruang FROM sarpras_inventaris i LEFT JOIN sarpras_ruangan r ON r.id = i.id_ruangan WHERE i.status_aset = 'Aktif' ORDER BY i.nama_barang ASC")) {
        while ($w = $r->fetch_assoc()) $sp_inv_opts[] = $w;
    }
}

$modFile = __DIR__ . '/../modules/tab_' . $tab . '.php';
if (is_file($modFile)) {
    include $modFile;
} else {
    echo '<div class="alert alert-warning">Modul belum tersedia.</div>';
}
