<?php
/**
 * Health Check Endpoint (VPS Worker)
 */
require_once __DIR__ . '/_auth.php';

$activeSessions = 0;
if ($r1 = @$conn->query("SELECT COUNT(*) AS c FROM evaluasi_sesi_aktif WHERE last_ping >= DATE_SUB(NOW(), INTERVAL 90 SECOND) AND deadline_at >= DATE_SUB(NOW(), INTERVAL 2 MINUTE)")) {
    $activeSessions = (int)($r1->fetch_assoc()['c'] ?? 0);
}
$totalQuizzes = 0;
if ($r2 = @$conn->query("SELECT COUNT(*) AS c FROM evaluasi_quiz")) {
    $totalQuizzes = (int)($r2->fetch_assoc()['c'] ?? 0);
}
$totalHasil = 0;
if ($r3 = @$conn->query("SELECT COUNT(*) AS c FROM evaluasi_hasil")) {
    $totalHasil = (int)($r3->fetch_assoc()['c'] ?? 0);
}

$loadAvg = function_exists('sys_getloadavg') ? @sys_getloadavg() : null;

exam_api_out([
    'ok'              => true,
    'role'            => 'worker',
    'php_version'     => PHP_VERSION,
    'server_time'     => date('Y-m-d H:i:s') . ' WIB',
    'load_avg'        => is_array($loadAvg) ? array_map(static fn($v) => round((float)$v, 2), $loadAvg) : null,
    'active_sessions' => $activeSessions,
    'total_quizzes'   => $totalQuizzes,
    'total_hasil'     => $totalHasil,
    'message'         => 'VPS Exam Node aktif dan siap melayani ujian skala besar.',
]);
