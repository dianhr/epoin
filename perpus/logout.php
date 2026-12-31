<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
unset($_SESSION['perpus_login'], $_SESSION['id_pustakawan'], $_SESSION['nama_pustakawan'], $_SESSION['level_perpus']);
if (is_file(__DIR__ . '/../logout.php')) {
    header('Location: ../logout.php');
    exit;
}
session_destroy();
header('Location: ../login.php');
exit;
