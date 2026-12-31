<?php
/**
 * SPA Lazy-Load Endpoint — Dashboard Media
 * Mengembalikan hanya potongan HTML untuk 1 tab yang diminta (?tab=beranda|upload|daftar_foto|optimasi).
 */
require_once __DIR__ . '/api/bootstrap.php';

$req_tab_ajax = strtolower(trim((string)($_GET['tab'] ?? 'beranda')));
if (!in_array($req_tab_ajax, $allowed_media_tabs, true)) {
    http_response_code(400);
    echo '<div class="alert alert-danger rounded-4 m-3">Tab tidak valid.</div>';
    exit;
}

$active_tab = $req_tab_ajax;
$md_load_tabs = [$active_tab];
require __DIR__ . '/api/data_loader.php';

$modFile = __DIR__ . '/modules/tab_' . $active_tab . '.php';
if (is_file($modFile)) {
    include $modFile;
} else {
    echo '<div class="alert alert-warning rounded-4 m-3">Modul tidak ditemukan.</div>';
}
