<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') { http_response_code(403); exit('Akses ditolak. Khusus administrator.'); }

/**
 * Script to add id_mapel column to tb_nilai_us table
 * This fixes the US column in Leger Nilai not displaying data
 */
include '../../config/koneksi.php';

echo "<h2>Fix: Menambahkan kolom id_mapel ke tb_nilai_us</h2>";

// Check if id_mapel column exists
$check_column = $conn->query("SHOW COLUMNS FROM tb_nilai_us LIKE 'id_mapel'");

if ($check_column->num_rows == 0) {
    // Column doesn't exist, add it
    $sql = "ALTER TABLE tb_nilai_us ADD COLUMN id_mapel INT(11) DEFAULT NULL AFTER id_siswa";
    
    if ($conn->query($sql)) {
        echo "<p style='color: green;'>✓ Kolom 'id_mapel' berhasil ditambahkan!</p>";
        
        // Also add index for better query performance
        $conn->query("ALTER TABLE tb_nilai_us ADD INDEX idx_mapel (id_mapel)");
        echo "<p style='color: green;'>✓ Index untuk id_mapel berhasil ditambahkan!</p>";
    } else {
        echo "<p style='color: red;'>✗ Gagal menambahkan kolom: " . $conn->error . "</p>";
    }
} else {
    echo "<p style='color: blue;'>ℹ Kolom 'id_mapel' sudah ada di tabel.</p>";
}

// Show table structure
echo "<h3>Struktur tabel tb_nilai_us:</h3>";
$structure = $conn->query("DESCRIBE tb_nilai_us");
echo "<table border='1' cellpadding='5'>";
echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th></tr>";
while ($row = $structure->fetch_assoc()) {
    echo "<tr>";
    echo "<td>" . $row['Field'] . "</td>";
    echo "<td>" . $row['Type'] . "</td>";
    echo "<td>" . $row['Null'] . "</td>";
    echo "<td>" . $row['Key'] . "</td>";
    echo "<td>" . $row['Default'] . "</td>";
    echo "</tr>";
}
echo "</table>";

// Check sample data
echo "<h3>Sample data di tb_nilai_us:</h3>";
$data = $conn->query("SELECT * FROM tb_nilai_us LIMIT 5");
if ($data->num_rows > 0) {
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>id_nilai_us</th><th>id_siswa</th><th>id_mapel</th><th>tahun_pelajaran</th><th>nilai_us</th></tr>";
    while ($row = $data->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . $row['id_nilai_us'] . "</td>";
        echo "<td>" . $row['id_siswa'] . "</td>";
        echo "<td>" . ($row['id_mapel'] ?? 'NULL') . "</td>";
        echo "<td>" . $row['tahun_pelajaran'] . "</td>";
        echo "<td>" . $row['nilai_us'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>Belum ada data di tabel tb_nilai_us</p>";
}

echo "<p><a href='index.php'>Kembali ke Leger Nilai</a></p>";

