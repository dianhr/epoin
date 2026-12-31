<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') { http_response_code(403); exit('Akses ditolak. Khusus administrator.'); }

/**
 * Script Update Database epoin2025
 * Untuk Fitur Leger Nilai
 * 
 * Cara Penggunaan:
 * 1. Buka file ini di browser: http://localhost/epoin2025/pages/leger/update_database.php
 * 2. Atau jalankan dari command line: php update_database.php
 */

// Include koneksi database
include_once '../../config/koneksi.php';

// Function untuk menjalankan query
function runQuery($conn, $sql, $message) {
    echo "<br>>> Executing: " . substr($message, 0, 100) . "...";
    if ($conn->query($sql) === TRUE) {
        echo " <strong>SUCCESS</strong>";
        return true;
    } else {
        echo " <strong>FAILED</strong>: " . $conn->error;
        return false;
    }
}

// Function untuk check apakah kolom ada
function columnExists($conn, $table, $column) {
    $result = $conn->query("SHOW COLUMNS FROM `$table` LIKE '$column'");
    return $result->num_rows > 0;
}

// Function untuk check apakah tabel ada
function tableExists($conn, $table) {
    $result = $conn->query("SHOW TABLES LIKE '$table'");
    return $result->num_rows > 0;
}

?>
<!DOCTYPE html>
<html>
<head>
    <title>Update Database - Leger Nilai</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; background: #f5f5f5; }
        h1 { color: #333; }
        .success { color: green; }
        .error { color: red; }
        .info { color: blue; }
        .box { background: white; padding: 20px; border-radius: 8px; margin: 10px 0; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        pre { background: #f8f8f8; padding: 10px; overflow-x: auto; }
        .btn { display: inline-block; padding: 10px 20px; background: #4CAF50; color: white; text-decoration: none; border-radius: 4px; }
        .btn:hover { background: #45a049; }
    </style>
</head>
<body>
    <h1>🔄 Update Database epoin2025</h1>
    <p>Script untuk memperbarui struktur database untuk fitur Leger Nilai</p>
    
    <div class="box">
        <h2>Status Update</h2>

<?php
$results = [];

echo "<h3>1. Check dan Tambah Kolom id_jurusan di Tabel mapel</h3>";
// Check apakah kolom id_jurusan sudah ada di tabel mapel
if (!columnExists($conn, 'mapel', 'id_jurusan')) {
    $sql = "ALTER TABLE `mapel` ADD COLUMN `id_jurusan` INT(11) NULL AFTER `nama_mapel`";
    if (runQuery($conn, $sql, "Menambahkan kolom id_jurusan ke tabel mapel")) {
        echo "<p class='success'>✓ Kolom id_jurusan berhasil ditambahkan ke tabel mapel</p>";
    }
} else {
    echo "<p class='info'>✓ Kolom id_jurusan sudah ada di tabel mapel (tidak perlu ditambahkan)</p>";
}


echo "<h3>2. Check dan Buat Tabel tb_leger_nilai</h3>";
// Check apakah tabel tb_leger_nilai sudah ada
if (!tableExists($conn, 'tb_leger_nilai')) {
    $sql = "CREATE TABLE IF NOT EXISTS `tb_leger_nilai` (
      `id_leger` INT(11) NOT NULL AUTO_INCREMENT,
      `id_siswa` INT(11) NOT NULL,
      `id_pelajaran` INT(11) NOT NULL,
      `semester` INT(11) NOT NULL DEFAULT 1,
      `tahun_pelajaran` VARCHAR(20) NOT NULL DEFAULT '2024/2025',
      `nilai` DECIMAL(5,2) DEFAULT NULL,
      PRIMARY KEY (`id_leger`),
      UNIQUE KEY `unique_siswa_pelajaran_semester_tahun` (`id_siswa`, `id_pelajaran`, `semester`, `tahun_pelajaran`),
      KEY `id_siswa` (`id_siswa`),
      KEY `id_pelajaran` (`id_pelajaran`),
      KEY `semester` (`semester`),
      KEY `tahun_pelajaran` (`tahun_pelajaran`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";
    
    if (runQuery($conn, $sql, "Membuat tabel tb_leger_nilai")) {
        echo "<p class='success'>✓ Tabel tb_leger_nilai berhasil dibuat</p>";
    }
} else {
    echo "<p class='info'>✓ Tabel tb_leger_nilai sudah ada (tidak perlu dibuat)</p>";
    
    // Check upgrade: apakah kolom tahun_pelajaran sudah ada
    echo "<h4>Check upgrade tabel...</h4>";
    if (!columnExists($conn, 'tb_leger_nilai', 'tahun_pelajaran')) {
        $sql = "ALTER TABLE `tb_leger_nilai` ADD COLUMN `tahun_pelajaran` VARCHAR(20) NOT NULL DEFAULT '2024/2025' AFTER `semester`";
        if (runQuery($conn, $sql, "Menambahkan kolom tahun_pelajaran")) {
            echo "<p class='success'>✓ Kolom tahun_pelajaran berhasil ditambahkan</p>";
        }
    } else {
        echo "<p class='info'>✓ Kolom tahun_pelajaran sudah ada</p>";
    }
    
    // Check unique key
    $result = $conn->query("SHOW INDEX FROM tb_leger_nilai WHERE Key_name = 'unique_siswa_pelajaran_semester_tahun'");
    if ($result->num_rows == 0) {
        $sql = "ALTER TABLE `tb_leger_nilai` ADD UNIQUE KEY `unique_siswa_pelajaran_semester_tahun` (`id_siswa`, `id_pelajaran`, `semester`, `tahun_pelajaran`)";
        if (runQuery($conn, $sql, "Menambahkan unique key")) {
            echo "<p class='success'>✓ Unique key berhasil ditambahkan</p>";
        }
    } else {
        echo "<p class='info'>✓ Unique key sudah ada</p>";
    }
}

echo "<h3>3. Verifikasi Struktur Database</h3>";

// Check struktur mapel
echo "<h4>Struktur Tabel mapel:</h4>";
$result = $conn->query("SHOW COLUMNS FROM mapel");
echo "<pre>";
while ($row = $result->fetch_assoc()) {
    echo $row['Field'] . " - " . $row['Type'] . " - " . ($row['Null'] === 'YES' ? 'NULL' : 'NOT NULL') . "\n";
}
echo "</pre>";

// Check struktur tb_leger_nilai
echo "<h4>Struktur Tabel tb_leger_nilai:</h4>";
$result = $conn->query("SHOW COLUMNS FROM tb_leger_nilai");
echo "<pre>";
while ($row = $result->fetch_assoc()) {
    echo $row['Field'] . " - " . $row['Type'] . " - " . ($row['Null'] === 'YES' ? 'NULL' : 'NOT NULL') . "\n";
}
echo "</pre>";

echo "<h3>4. Info Tambahan</h3>";
echo "<p class='info'>";
echo "• Kolom <strong>id_jurusan</strong> di tabel mapel berfungsi untuk memetakan mata pelajaran perjurusan:<br>";

echo "  - NULL = mata pelajaran UMUM (untuk semua jurusan)<br>";
echo "  - Nilai tertentu = mata pelajaran spesifik untuk jurusan tersebut<br><br>";
echo "• Tabel <strong>tb_leger_nilai</strong> menyimpan nilai siswa untuk setiap mata pelajaran<br>";
echo "• Kolom <strong>tahun_pelajaran</strong> digunakan untuk filter tahun ajaran (default: 2024/2025)";
echo "</p>";

?>

    </div>
    
    <div class="box">
        <h2>🚀 Selesai!</h2>
        <p>Update database telah selesai. Silakan:</p>
        <ul>
            <li><a href="index.php">Buka Halaman Leger Nilai</a></li>
            <li><a href="../data_pelajaran.php">Kelola Mata Pelajaran</a></li>
            <li><a href="../data_leger_nilai.php">Lihat Data Leger Nilai</a></li>
        </ul>
    </div>

</body>
</html>

<?php
// Tutup koneksi
$conn->close();
?>
