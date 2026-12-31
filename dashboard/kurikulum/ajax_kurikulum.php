<?php
/**
 * Router SPA JSON untuk memuat modul tab Dashboard Kurikulum secara dinamis (lazy-load).
 */
$GLOBALS['KR_IS_AJAX'] = true;
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/api/bootstrap.php';

if (isset($_GET['action']) && $_GET['action'] === 'train_ews_model') {
    require_once __DIR__ . '/../../includes/bk_ews_ml_helper.php';
    $trainedBy = trim((string)($_SESSION['nama_user'] ?? ($_SESSION['username'] ?? 'Kurikulum')));
    $resTrain = bk_ews_train_model($conn, $trainedBy);
    echo json_encode($resTrain, JSON_UNESCAPED_UNICODE);
    exit;
}

$req_tab = trim((string)($_GET['tab'] ?? 'beranda'));
if (!in_array($req_tab, $allowed_tabs, true)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Tab modul tidak dikenal.']);
    exit;
}

$active_tab = $req_tab;
$kr_load_tabs = [$req_tab];

require __DIR__ . '/api/data_loader.php';

$modFile = __DIR__ . '/modules/tab_' . $req_tab . '.php';
if (!is_file($modFile)) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'File modul tab tidak ditemukan.']);
    exit;
}

ob_start();
include $modFile;
$html = ob_get_clean();

$meta = [
    'tahun_aktif'      => (string)$tahun_aktif,
    'selected_rp_year' => (string)($selected_rp_year ?? date('Y')),
];

if ($req_tab === 'beranda') {
    $meta['br_abs_top_chart'] = array_map(function ($r) {
        return [
            'kelas'    => (string)$r['nama_kelas'],
            'hari'     => (int)$r['jml_hari'],
            'walas'    => (string)($r['nama_walas'] ?: '-'),
            'jurusan'  => (string)($r['nama_jurusan'] ?: '-'),
            'terakhir' => !empty($r['terakhir_kirim']) ? date('d/m/Y', strtotime($r['terakhir_kirim'])) : '-',
        ];
    }, $br_abs_top_chart ?? []);
} elseif ($req_tab === 'pengampu') {
    $meta['mtj_mapel_to_kelas'] = $mtj_mapel_to_kelas ?? [];
}

echo json_encode([
    'status' => 'success',
    'tab'    => $req_tab,
    'title'  => (string)($tab_titles[$req_tab] ?? 'Dashboard Kurikulum'),
    'html'   => $html,
    'meta'   => $meta,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

if (isset($conn)) {
    $conn->close();
}
