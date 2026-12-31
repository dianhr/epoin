<?php
/**
 * Middleware Autentikasi REST API untuk Exam Node Worker (VPS)
 * Memvalidasi: Role='worker', API Key, Timestamp (anti-replay 5 menit), HMAC-SHA256, & opsional IP whitelist.
 */
date_default_timezone_set('Asia/Jakarta');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../../guru/evaluasi/_init.php';

function exam_api_out(array $data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$examNodeCfg = exam_node_get_config($conn);

// Endpoint ini HANYA aktif saat node berperan sebagai 'worker' (VPS Ujian)
if (($examNodeCfg['node_role'] ?? 'master') !== 'worker') {
    exam_api_out(['ok' => false, 'message' => 'Endpoint Exam Node API nonaktif pada mode Master. Set role=worker di VPS Ujian.'], 403);
}

$expectedSecret = (string)($examNodeCfg['api_secret'] ?? '');
if ($expectedSecret === '') {
    exam_api_out(['ok' => false, 'message' => 'API Secret belum dikonfigurasi pada VPS Worker.'], 500);
}

// Opsional IP Whitelist (jika diisi di config)
$allowedIpsRaw = trim((string)($examNodeCfg['allowed_ips'] ?? ''));
if ($allowedIpsRaw !== '') {
    $allowedList = array_values(array_filter(array_map('trim', explode(',', $allowedIpsRaw))));
    $clientIp = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    if (!empty($allowedList) && !in_array($clientIp, $allowedList, true)) {
        exam_api_out(['ok' => false, 'message' => 'IP ' . $clientIp . ' tidak diizinkan mengakses Exam Node API.'], 403);
    }
}

$reqKey = (string)($_SERVER['HTTP_X_EXAM_NODE_KEY'] ?? '');
$reqTs  = (string)($_SERVER['HTTP_X_EXAM_NODE_TS'] ?? '');
$reqSig = (string)($_SERVER['HTTP_X_EXAM_NODE_SIG'] ?? '');

if ($reqKey === '' || !hash_equals($expectedSecret, $reqKey)) {
    exam_api_out(['ok' => false, 'message' => 'API Key tidak valid.'], 401);
}

if ($reqTs === '' || !ctype_digit($reqTs) || abs(time() - (int)$reqTs) > 300) {
    exam_api_out(['ok' => false, 'message' => 'Timestamp request kedaluwarsa (> 5 menit). Pastikan jam server sinkron (NTP).'], 401);
}

$rawBody = ($_SERVER['REQUEST_METHOD'] === 'GET') ? '' : (string)file_get_contents('php://input');
$expectedSig = hash_hmac('sha256', $reqTs . '.' . $rawBody, $expectedSecret);
if ($reqSig === '' || !hash_equals($expectedSig, $reqSig)) {
    exam_api_out(['ok' => false, 'message' => 'Signature HMAC tidak valid.'], 401);
}

$examApiBody = [];
if ($rawBody !== '') {
    $dec = json_decode($rawBody, true);
    if (is_array($dec)) $examApiBody = $dec;
}

evaluasi_ensure_tables($conn);
