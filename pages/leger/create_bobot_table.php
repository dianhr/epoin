<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') { http_response_code(403); exit('Akses ditolak. Khusus administrator.'); }

include '../../config/koneksi.php';

// Create tb_bobot_nilai table
$conn->query("CREATE TABLE IF NOT EXISTS `tb_bobot_nilai` (
  `id_bobot` int(11) NOT NULL AUTO_INCREMENT,
  `tahun_pelajaran` varchar(20) NOT NULL,
  `bobot_reguler` decimal(5,2) NOT NULL DEFAULT '0.70' COMMENT 'Bobot rata-rata semester 1-6',
  `bobot_us` decimal(5,2) NOT NULL DEFAULT '0.30' COMMENT 'Bobot nilai US',
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_bobot`),
  UNIQUE KEY `tahun_pelajaran` (`tahun_pelajaran`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;");

// Insert default values for current years
$years = ['2023/2024', '2024/2025', '2025/2026'];
foreach ($years as $year) {
    $conn->query("INSERT IGNORE INTO tb_bobot_nilai (tahun_pelajaran, bobot_reguler, bobot_us) VALUES ('$year', 0.70, 0.30)");
}

echo "<h3>✅ Tabel <code>tb_bobot_nilai</code> berhasil dibuat!</h3>";
echo "<p>Default bobot: Reguler 70%, US 30%</p>";
echo "<a href='index.php' class='btn btn-primary'>Kembali ke Leger Nilai</a>";
?>

