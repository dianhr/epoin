<?php
include '../config/koneksi.php';

echo "=== Data Jurusan ===\n";
$result = $conn->query("SELECT * FROM Jurusan");
if (!$result) {
    echo "Error: " . $conn->error . "\n";
} else {
    while ($row = $result->fetch_assoc()) {
        print_r($row);
    }
}
?>
