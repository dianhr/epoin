<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') { http_response_code(403); exit('Akses ditolak. Khusus administrator.'); }

require 'config/koneksi.php';
if ($conn) {
    $sql = "CREATE TABLE IF NOT EXISTS tb_bobot_nilai (
        tahun_pelajaran VARCHAR(20) PRIMARY KEY,
        bobot_reguler DECIMAL(3,2) NOT NULL DEFAULT 0.70,
        bobot_us DECIMAL(3,2) NOT NULL DEFAULT 0.30
    )";
    if ($conn->query($sql)) {
        echo 'Table created successfully';
    } else {
        echo 'Error: ' . $conn->error;
    }
} else {
    echo 'Connection failed';
}
?>