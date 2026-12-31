<?php
include '../config/koneksi.php';

echo "=== Struktur tabel mapel ===\n";
$result = $conn->query("DESCRIBE mapel");
while ($row = $result->fetch_assoc()) {
    echo $row['Field'] . "\n";
}
?>
