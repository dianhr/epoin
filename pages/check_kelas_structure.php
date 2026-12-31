<?php
include '../config/koneksi.php';

echo "=== Struktur tabel tb_kelas ===\n";
$result = $conn->query("DESCRIBE tb_kelas");
while ($row = $result->fetch_assoc()) {
    echo $row['Field'] . "\n";
}
?>

