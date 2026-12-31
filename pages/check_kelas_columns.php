<?php
include '../config/koneksi.php';



echo "=== Struktur tabel tb_kelas ===\n";
$describe = $conn->query("DESCRIBE tb_kelas");
while ($row = $describe->fetch_assoc()) {
    echo $row['Field'] . " - " . $row['Type'] . "\n";
}
?>
