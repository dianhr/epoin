<?php
include '../../config/koneksi.php';

// Create kelulusan table
$conn->query("CREATE TABLE IF NOT EXISTS `kelulusan` (
  `nis` varchar(20) NOT NULL,
  `tahun_ajaran` varchar(20) NOT NULL,
  `status` enum('LULUS','TIDAK LULUS') NOT NULL DEFAULT 'LULUS',
  PRIMARY KEY (`nis`,`tahun_ajaran`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

// Create setting_kelulusan table
$conn->query("CREATE TABLE IF NOT EXISTS `setting_kelulusan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tahun_ajaran` varchar(20) NOT NULL,
  `nama_kepsek` varchar(100) NOT NULL,
  `nip_kepsek` varchar(20) NOT NULL,
  `tanggal_pengumuman` datetime NOT NULL,
  `status_publish` tinyint(1) DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `tahun_ajaran` (`tahun_ajaran`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

echo "Tables created successfully!<br>";
echo "<a href='index.php'>Back to Kelulusan</a>";
?>

