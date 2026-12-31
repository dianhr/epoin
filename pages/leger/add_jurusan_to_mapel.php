<?php
include '../../config/koneksi.php';

// Tambah kolom id_jurusan ke tabel mapel
$query = "ALTER TABLE mapel ADD COLUMN id_jurusan INT(11) DEFAULT NULL AFTER nama_mapel";

if ($conn->query($query)) {
    echo "SUCCESS: Kolom id_jurusan ditambahkan ke tabel mapel!\n";
} else {
    echo "ERROR: " . $conn->error . "\n";
}

// Verify
echo "\n=== Struktur mapel setelah diubah ===\n";
$describe = $conn->query("DESCRIBE mapel");
while ($row = $describe->fetch_assoc()) {
    echo $row['Field'] . " - " . $row['Type'] . "\n";
}
?>
