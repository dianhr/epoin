<?php
session_start();
if (is_file(__DIR__ . '/config/koneksi.php') && is_file(__DIR__ . '/includes/online_users.php')) {
    include __DIR__ . '/config/koneksi.php';
    require_once __DIR__ . '/includes/online_users.php';
    if (isset($conn) && $conn instanceof mysqli && function_exists('epoin_remove_online_user')) {
        epoin_remove_online_user($conn);
    }
}
session_destroy();
header("Location: login.php");
exit;
?>
