<?php
include 'config/koneksi.php';

echo "=== All mapel with their jurisdiction ===\n";
$query = "SELECT m.*, j.nama_jurusan 
          FROM mapel m 
          LEFT JOIN Jurusan j ON m.id_jurusan = j.id_jurusan 
          ORDER BY m.id_jurusan, m.nama_mapel";
$result = $conn->query($query);

$umum_count = 0;
$jurusan_count = 0;

while ($row = $result->fetch_assoc()) {
    if (empty($row['id_jurusan'])) {
        echo "[UMUM] " . $row['nama_mapel'] . "\n";
        $umum_count++;
    } else {
        echo "[JURUSAN: " . ($row['nama_jurusan'] ?? $row['id_jurusan']) . "] " . $row['nama_mapel'] . "\n";
        $jurusan_count++;
    }
}

echo "\n=== Summary ===\n";
echo "Total mapel umum: $umum_count\n";
echo "Total mapel jurisdiksi: $jurusan_count\n";

echo "\n=== Jurusan list ===\n";
$j_result = $conn->query("SELECT * FROM Jurusan");
while ($row = $j_result->fetch_assoc()) {
    echo "- ID: " . $row['id_jurusan'] . " | " . $row['nama_jurusan'] . "\n";
}
?>
