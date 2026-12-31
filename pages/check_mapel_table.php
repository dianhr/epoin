<?php
include '../config/koneksi.php';

echo "=== Struktur tabel mapel ===\n";
$describe = $conn->query("DESCRIBE mapel");
while ($row = $describe->fetch_assoc()) {
    echo $row['Field'] . " - " . $row['Type'] . "\n";
}

echo "\n=== Data mapel ===\n";
$result = $conn->query("SELECT * FROM mapel LIMIT 10");
while ($row = $result->fetch_assoc()) {
    print_r($row);
}

echo "\n=== Data Jurusan ===\n";
$result = $conn->query("SELECT * FROMJurusan");
while ($row = $result->fetch_assoc()) {
    print_r($row);
}
?>
