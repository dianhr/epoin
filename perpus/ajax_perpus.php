<?php
/**
 * SPA Lazy-Load Endpoint — Perpustakaan Digital
 */
require_once __DIR__ . '/api/bootstrap.php';

$req = strtolower(trim((string)($_GET['tab'] ?? 'beranda')));
if (!in_array($req, $allowed_prp_tabs, true)) {
    http_response_code(400);
    echo '<div class="alert alert-danger rounded-4">Modul tidak valid atau akses terbatas.</div>';
    exit;
}

$active_tab = $req;
$prp_load_tabs = [$active_tab];
require __DIR__ . '/api/data_loader.php';

$modFile = __DIR__ . '/modules/tab_' . $active_tab . '.php';
if (is_file($modFile)) {
    include $modFile;
} else {
    echo '<div class="alert alert-warning rounded-4">Modul belum tersedia.</div>';
}
