<?php
include '../config/koneksi.php';

// Function to check if a column exists
function columnExists($conn, $table, $column) {
    $result = $conn->query("SHOW COLUMNS FROM `$table` LIKE '$column'");
    return $result && $result->num_rows > 0;
}

// Function to check if a table exists
function tableExists($conn, $table) {
    $result = $conn->query("SHOW TABLES LIKE '$table'");
    return $result && $result->num_rows > 0;
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Update Database - Struktur KM</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; background: #f5f5f5; }
        .box { background: white; padding: 20px; border-radius: 8px; margin: 10px 0; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .success { color: green; }
        .error { color: red; }
        .info { color: blue; }
    </style>
</head>
<body>
    <h1>🔄 Update Struktur Database untuk Ketua Murid (KM)</h1>
    <div class="box">
        <h2>Log Update</h2>
        <?php
        // 1. Create tb_kelas_km if not exists
        echo "<strong>1. Membuat tabel `tb_kelas_km`...</strong><br>";
        if (!tableExists($conn, 'tb_kelas_km')) {
            $sql_create = "
                CREATE TABLE `tb_kelas_km` (
                  `id` int(11) NOT NULL AUTO_INCREMENT,
                  `id_kelas` int(11) NOT NULL,
                  `id_siswa` int(11) NOT NULL,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `unique_km` (`id_kelas`,`id_siswa`),
                  KEY `fk_km_kelas` (`id_kelas`),
                  KEY `fk_km_siswa` (`id_siswa`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
            ";
            if ($conn->query($sql_create) === TRUE) {
                echo "<p class='success'>✓ Tabel `tb_kelas_km` berhasil dibuat.</p>";
            } else {
                echo "<p class='error'>✗ Gagal membuat tabel `tb_kelas_km`: " . $conn->error . "</p>";
            }
        } else {
            echo "<p class='info'>✓ Tabel `tb_kelas_km` sudah ada.</p>";
        }

        echo "<br><strong>2. Memeriksa kolom `id_km` lama...</strong><br>";
        if (columnExists($conn, 'tb_kelas', 'id_km')) {
            echo "<p class='info'>✓ Kolom `id_km` ditemukan. Proses migrasi dan penghapusan akan dijalankan.</p>";
            $sql_migrate = "INSERT IGNORE INTO tb_kelas_km (id_kelas, id_siswa) SELECT id_kelas, id_km FROM tb_kelas WHERE id_km IS NOT NULL";
            $conn->query($sql_migrate);
            echo "<p class='success'>✓ Data KM lama berhasil dimigrasikan.</p>";
            $sql_drop = "ALTER TABLE `tb_kelas` DROP COLUMN `id_km`";
            if ($conn->query($sql_drop) === TRUE) {
                echo "<p class='success'>✓ Kolom `id_km` yang lama berhasil dihapus dari tabel `tb_kelas`.</p>";
            } else {
                echo "<p class='error'>✗ Gagal menghapus kolom `id_km`: " . $conn->error . "</p>";
            }
        } else {
            echo "<p class='info'>✓ Kolom `id_km` tidak ditemukan di `tb_kelas`, tidak ada tindakan yang diperlukan.</p>";
        }
        ?>
        <hr>
        <p class="fw-bold">Update struktur database selesai.</p>
        <a href="../dashboard/admin.php" class="btn btn-primary">Kembali ke Dashboard</a>
    </div>
</body>
</html>