<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') { http_response_code(403); exit('Akses ditolak. Khusus administrator.'); }

/**
 * Script untuk memperbaiki struktur tabel tb_nilai_us
 * Menambahkan kolom id_mapel jika belum ada
 */
include '../config/koneksi.php';

echo "<h2>Perbaikan Struktur Tabel tb_nilai_us</h2>";

// Check if id_mapel column exists
$result = $conn->query("SHOW COLUMNS FROM tb_nilai_us LIKE 'id_mapel'");

if ($result->num_rows == 0) {
    // Column doesn't exist, add it
    echo "<p>Kolom 'id_mapel' tidak ditemukan. Menambahkan kolom...</p>";
    
    $sql = "ALTER TABLE tb_nilai_us 
            ADD COLUMN id_mapel INT(11) NOT NULL DEFAULT 0 AFTER id_siswa,
            ADD UNIQUE KEY unique_siswa_mapel_tahun (id_siswa, id_mapel, tahun_pelajaran),
            ADD KEY idx_mapel (id_mapel)";
    
    if ($conn->query($sql)) {
        echo "<p style='color:green'>✓ Kolom 'id_mapel' berhasil ditambahkan!</p>";
    } else {
        echo "<p style='color:red'>✗ Gagal menambahkan kolom: " . $conn->error . "</p>";
    }
} else {
    echo "<p style='color:green'>✓ Kolom 'id_mapel' sudah ada di tabel.</p>";
}

// Show table structure
echo "<h3>Struktur Tabel Saat Ini:</h3>";
$result = $conn->query("DESCRIBE tb_nilai_us");
echo "<table border='1' cellpadding='5'>";
echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th></tr>";
while ($row = $result->fetch_assoc()) {
    echo "<tr>";
    echo "<td>" . $row['Field'] . "</td>";
    echo "<td>" . $row['Type'] . "</td>";
    echo "<td>" . $row['Null'] . "</td>";
    echo "<td>" . $row['Key'] . "</td>";
    echo "<td>" . $row['Default'] . "</td>";
    echo "</tr>";
}
echo "</table>";

// Show sample data
echo "<h3>Sample Data (5 data pertama):</h3>";
$result = $conn->query("SELECT * FROM tb_nilai_us LIMIT 5");
if ($result && $result->num_rows > 0) {
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>id_nilai_us</th><th>id_siswa</th><th>id_mapel</th><th>tahun_pelajaran</th><th>nilai_us</th></tr>";
    while ($row = $result->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . $row['id_nilai_us'] . "</td>";
        echo "<td>" . $row['id_siswa'] . "</td>";
        echo "<td>" . $row['id_mapel'] . "</td>";
        echo "<td>" . $row['tahun_pelajaran'] . "</td>";
        echo "<td>" . $row['nilai_us'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>Tidak ada data di tabel.</p>";
}

// Count records
$result = $conn->query("SELECT COUNT(*) as total FROM tb_nilai_us");
$row = $result->fetch_assoc();
echo "<p><strong>Total Records:</strong> " . $row['total'] . "</p>";

echo "<hr>";
echo "<h3>Troubleshooting:</h3>";
echo "<ul>";
echo "<li>Pastikan Anda memilih Tahun Pelajaran yang benar</li>";
echo "<li>Pastikan Anda memilih Mata Pelajaran yang benar</li>";
echo "<li>Pastikan ada data siswa di kelas yang dipilih</li>";
echo "<li>Refresh halaman setelah perbaikan ini</li>";
echo "</ul>";

echo "<p><a href='input_nilai_us.php'>Kembali ke Input Nilai US</a></p>";
?>

