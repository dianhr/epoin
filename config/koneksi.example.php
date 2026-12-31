<?php
/**
 * Template koneksi database E-Poin.
 * Salin file ini menjadi config/koneksi.php dan sesuaikan kredensial database Anda.
 */
date_default_timezone_set('Asia/Jakarta');

$host = getenv('DB_HOST') ?: 'localhost';
$db   = getenv('DB_NAME') ?: 'epoin2025';
$user = getenv('DB_USER') ?: 'root';
$pass = getenv('DB_PASS') !== false ? getenv('DB_PASS') : '';

$conn = new mysqli($host, $user, $pass, $db);

if ($conn->connect_error) {
    die("Koneksi gagal: " . $conn->connect_error);
}

$conn->query("SET time_zone = '+07:00'");

if (session_status() === PHP_SESSION_ACTIVE && (!empty($_SESSION['id_user']) || !empty($_SESSION['username']))) {
    $onlineHelperPath = __DIR__ . '/../includes/online_users.php';
    if (is_file($onlineHelperPath)) {
        require_once $onlineHelperPath;
        if (function_exists('epoin_touch_online_user')) {
            epoin_touch_online_user($conn);
        }
    }
}
?>
