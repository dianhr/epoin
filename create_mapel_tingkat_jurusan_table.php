<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') { http_response_code(403); exit('Akses ditolak. Khusus administrator.'); }

require 'config/koneksi.php';

// Create table mapel_tingkat_jurusan
$sql = "CREATE TABLE IF NOT EXISTS `mapel_tingkat_jurusan` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `id_mapel` int(11) NOT NULL,
    `id_jurusan` int(11) DEFAULT NULL,
    `tingkat` varchar(10) NOT NULL,
    `group_key` varchar(50) NOT NULL,
    `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `unique_mapel_tingkat_jurusan` (`id_mapel`, `id_jurusan`, `tingkat`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";

if ($conn->query($sql) === TRUE) {
    echo "Tabel mapel_tingkat_jurusan berhasil dibuat!";
} else {
    echo "Error creating table: " . $conn->error;
}

$conn->close();
?>