<?php
session_start();

// Hapus semua session
session_unset();
session_destroy();

// Arahkan kembali ke login siswa
header("Location: login_siswa.php");
exit;
