<?php
/**
 * Proxy TTS audio ringan untuk Virtual Lab Bahasa
 * Digunakan sebagai fallback otomatis saat browser/OS tidak memiliki voice lokal
 * (terutama Bahasa Arab `ar` dan Bahasa Sunda `su` di Windows).
 */
session_start();

// Proteksi: hanya user yang sedang login (guru/walas/admin/siswa)
$loggedIn = !empty($_SESSION['level'])
    || !empty($_SESSION['login_siswa'])
    || !empty($_SESSION['id_guru'])
    || !empty($_SESSION['id_siswa'])
    || !empty($_SESSION['siswa_id']);

if (!$loggedIn) {
    http_response_code(403);
    exit('Unauthorized');
}

$langRaw = strtolower(trim((string)($_GET['lang'] ?? 'ar')));
$langMap = [
    'en-us' => 'en', 'en' => 'en',
    'ja-jp' => 'ja', 'ja' => 'ja',
    'id-id' => 'id', 'id' => 'id',
    'su-id' => 'su', 'su' => 'su',
    'ar-sa' => 'ar', 'ar' => 'ar',
];
$tl = $langMap[$langRaw] ?? 'ar';

$text = trim((string)($_GET['q'] ?? ''));
if ($text === '') {
    http_response_code(400);
    exit('Empty text');
}

// Batasi panjang teks per chunk agar aman dan sesuai batas endpoint TTS
if (function_exists('mb_substr')) {
    $text = mb_substr($text, 0, 190, 'UTF-8');
} else {
    $text = substr($text, 0, 190);
}

$url = 'https://translate.google.com/translate_tts?ie=UTF-8&client=tw-ob&tl=' . rawurlencode($tl) . '&q=' . rawurlencode($text);

$audioData = false;
if (function_exists('curl_init')) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
        CURLOPT_HTTPHEADER     => ['Referer: https://translate.google.com/'],
    ]);
    $res = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($res !== false && $httpCode === 200 && strlen($res) > 100) {
        $audioData = $res;
    }
}

if ($audioData === false) {
    $ctx = stream_context_create([
        'http' => [
            'method'  => 'GET',
            'timeout' => 10,
            'header'  => "User-Agent: Mozilla/5.0\r\nReferer: https://translate.google.com/\r\n",
        ],
        'ssl' => [
            'verify_peer'      => false,
            'verify_peer_name' => false,
        ],
    ]);
    $res = @file_get_contents($url, false, $ctx);
    if ($res !== false && strlen($res) > 100) {
        $audioData = $res;
    }
}

if ($audioData === false) {
    http_response_code(502);
    exit('TTS unavailable');
}

header('Content-Type: audio/mpeg');
header('Content-Length: ' . strlen($audioData));
header('Cache-Control: public, max-age=86400');
echo $audioData;
exit;
