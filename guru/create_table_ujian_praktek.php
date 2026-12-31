<?php
/**
 * Script untuk membuat tabel tb_ujian_praktek
 */
include '../config/koneksi.php';

echo "<h2>Membuat Tabel tb_ujian_praktek</h2>";

$sql = "CREATE TABLE IF NOT EXISTS `tb_ujian_praktek` (
  `id_ujian` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` int(11) NOT NULL,
  `id_mapel` int(11) NOT NULL,
  `semester` tinyint(4) NOT NULL,
  `tahun_pelajaran` varchar(20) NOT NULL,
  `item1_score` decimal(5,2) DEFAULT NULL,
  `item2_score` decimal(5,2) DEFAULT NULL,
  `item3_score` decimal(5,2) DEFAULT NULL,
  `item4_score` decimal(5,2) DEFAULT NULL,
  `item5_score` decimal(5,2) DEFAULT NULL,
  `total_nilai` decimal(5,2) GENERATED ALWAYS AS ((COALESCE(`item1_score`,0) + COALESCE(`item2_score`,0) + COALESCE(`item3_score`,0) + COALESCE(`item4_score`,0) + COALESCE(`item5_score`,0)) / 5) STORED,
  `catatan` text DEFAULT NULL,
  `input_by` int(11) NOT NULL,
  `input_date` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_ujian`),
  UNIQUE KEY `unique_siswa_mapel_sem_tahun` (`id_siswa`,`id_mapel`,`semester`,`tahun_pelajaran`),
  KEY `fk_siswa` (`id_siswa`),
  KEY `fk_mapel` (`id_mapel`),
  CONSTRAINT `tb_ujian_praktek_ibfk_1` FOREIGN KEY (`id_siswa`) REFERENCES `tb_siswa` (`id_siswa`) ON DELETE CASCADE,
  CONSTRAINT `tb_ujian_praktek_ibfk_2` FOREIGN KEY (`id_mapel`) REFERENCES `mapel` (`id_mapel`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";

if ($conn->query($sql)) {
    echo "<div class='alert alert-success'>Tabel tb_ujian_praktek berhasil dibuat atau sudah ada!</div>";
} else {
    echo "<div class='alert alert-danger'>Error: " . $conn->error . "</div>";
}

// Tampilkan struktur tabel
echo "<h3>Struktur Tabel:</h3>";
$result = $conn->query("DESCRIBE tb_ujian_praktek");
if ($result) {
    echo "<table class='table table-bordered'>";
    echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th></tr>";
    while ($row = $result->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . htmlspecialchars($row['Field']) . "</td>";
        echo "<td>" . htmlspecialchars($row['Type']) . "</td>";
        echo "<td>" . htmlspecialchars($row['Null']) . "</td>";
        echo "<td>" . htmlspecialchars($row['Key']) . "</td>";
        echo "<td>" . htmlspecialchars($row['Default'] ?? '') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
}

echo "<p><a href='input_ujian_praktek.php' class='btn btn-primary'>Lanjut ke Input Ujian Praktek</a></p>";
echo "<p><a href='index.php' class='btn btn-secondary'>Kembali ke Dashboard</a></p>";
?>

