<?php
include '../../config/koneksi.php';

// Alter existing table if already created with DATE type
$conn->query("ALTER TABLE setting_kelulusan MODIFY tanggal_pengumuman DATETIME NOT NULL");
if ($conn->error) {
    echo "Error or already DATETIME: " . $conn->error . "<br>";
} else {
    echo "Column tanggal_pengumuman changed to DATETIME successfully!<br>";
}
echo "<a href='index.php'>Back to Kelulusan</a>";
?>
