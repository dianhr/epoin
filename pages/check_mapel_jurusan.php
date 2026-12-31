<?php
include '../config/koneksi.php';

echo "=== Data Mapel dengan Jurusan ===\n\n";

$result = $conn->query("SELECT m.*, j.nama_jurusan FROM mapel m LEFT JOIN Jurusan j ON m.id_jurusan = j.id_jurusan ORDER BY m.id_mapel DESC LIMIT 20");

if (!$result) {
    echo "Error: " . $conn->error . "\n";
    exit;
}

while ($row = $result->fetch_assoc()) {
    echo $row['id_mapel'] . " | " . str_pad($row['nama_mapel'], 40) . " | " . ($row['nama_jurusan'] ?? 'UMUM') . "\n";
}
?>
