<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') { http_response_code(403); exit('Akses ditolak. Khusus administrator.'); }

include 'config/koneksi.php';

// Cek apakah kolom urutan sudah ada
$result = $conn->query("SHOW COLUMNS FROM mapel LIKE 'urutan'");
if ($result->num_rows == 0) {
    // Tambah kolom urutan
    $conn->query("ALTER TABLE mapel ADD COLUMN urutan INT DEFAULT 0");
    echo "Kolom 'urutan' berhasil ditambahkan ke tabel mapel\n";
    
    // Set nilai default urutan berdasarkan id_mapel
    $conn->query("UPDATE mapel SET urutan = id_mapel WHERE urutan = 0");
    echo "Nilai urutan berhasil diinisialisasi\n";
} else {
    echo "Kolom 'urutan' sudah ada\n";
}

// Verify
$result = $conn->query("DESCRIBE mapel");
echo "\nStruktur tabel mapel setelah perubahan:\n";
while($row = $result->fetch_assoc()) {
    echo $row['Field'] . ' - ' . $row['Type'] . "\n";
}
?>
