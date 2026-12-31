<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') { http_response_code(403); exit('Akses ditolak. Khusus administrator.'); }

// Buat tabel tb_tahun_ajaran
$sql1 = "CREATE TABLE IF NOT EXISTS tb_tahun_ajaran (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tahun_ajaran VARCHAR(20) NOT NULL UNIQUE,
    is_active BOOLEAN DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)";

// Buat tabel tb_ruangan
$sql2 = "CREATE TABLE IF NOT EXISTS tb_ruangan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama_ruangan VARCHAR(100) NOT NULL UNIQUE,
    keterangan TEXT NULL,
    is_active BOOLEAN DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)";

include_once 'config/koneksi.php';

if ($conn->query($sql1)) {
    echo "✅ Tabel tb_tahun_ajaran berhasil dibuat/ditemukan<br>";
} else {
    echo "❌ Error tb_tahun_ajaran: " . $conn->error . "<br>";
}

if ($conn->query($sql2)) {
    echo "✅ Tabel tb_ruangan berhasil dibuat/ditemukan<br>";
} else {
    echo "❌ Error tb_ruangan: " . $conn->error . "<br>";
}

// Insert contoh data jika tabel kosong
$check_tahun = $conn->query("SELECT COUNT(*) as total FROM tb_tahun_ajaran");
$row = $check_tahun->fetch_assoc();
if ($row['total'] == 0) {
    $insert_tahun = "INSERT INTO tb_tahun_ajaran (tahun_ajaran, is_active) VALUES 
        ('2025/2026', 1),
        ('2026/2027', 0)";
    if ($conn->query($insert_tahun)) {
        echo "✅ Data contoh tahun ajaran berhasil ditambahkan<br>";
    }
}

$check_ruangan = $conn->query("SELECT COUNT(*) as total FROM tb_ruangan");
$row = $check_ruangan->fetch_assoc();
if ($row['total'] == 0) {
    $insert_ruangan = "INSERT INTO tb_ruangan (nama_ruangan, keterangan) VALUES 
        ('Ruang Kelas X A', 'Ruang Kelas IPA'),
        ('Ruang Kelas X B', 'Ruang Kelas IPS'),
        ('Ruang Guru', 'Ruang untuk istirahat guru'),
        ('Laboratorium Komputer', 'Lab Komputer A'),
        ('Aula', 'Aula Utama Sekolah')";
    if ($conn->query($insert_ruangan)) {
        echo "✅ Data contoh ruangan berhasil ditambahkan<br>";
    }
}
?>