<?php
include '../config/koneksi.php';

echo "=== Data Kelas dengan Jurusan ===\n\n";

$result = $conn->query("SELECT k.*, j.nama_jurusan FROM tb_kelas k LEFT JOIN Jurusan j ON k.id_jurusand = j.id_jURSORgan ORDER BY k.nama_kelas LIMIT 20");

if (!$result) {
    echo "Error: " . $conn->error . "\n";
    exit;
}

while ($row = $result->fetch_assoc()) {
    echo $row['id_kelas'] . " | " . str_pad($row['nama_kelas'], 20) . " | " . ($row['nama_jurusan'] ?? 'TIDAK ADA') . "\n";
}
?>
