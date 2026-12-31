<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') { http_response_code(403); exit('Akses ditolak. Khusus administrator.'); }

/**
 * Migrasi: tambah kolom kategori pada tabel mapel (PHP 7.4 compatible)
 * Jalankan SEKALI lewat browser: http://localhost/epoin2025/migrate_kategori_mapel.php
 * Hapus file ini setelah selesai!
 */
include 'config/koneksi.php';

header('Content-Type: text/plain; charset=utf-8');

// 1. Cek apakah kolom kategori sudah ada
$col_exists = false;
$res = $conn->query(
    "SELECT COUNT(*) AS c FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'mapel'
       AND COLUMN_NAME = 'kategori'"
);
if ($res) {
    $col_exists = ((int)$res->fetch_assoc()['c']) > 0;
}

// 2. Tambah kolom + indeks jika belum ada
if (!$col_exists) {
    $sql = "ALTER TABLE `mapel`
              ADD COLUMN `kategori` ENUM('umum','jurusan','pilihan') NOT NULL DEFAULT 'umum' AFTER `nama_mapel`,
              ADD INDEX `idx_kategori` (`kategori`)";
    if ($conn->query($sql)) {
        echo "OK: kolom 'kategori' berhasil ditambahkan.\n";
    } else {
        die("GAGAL menambah kolom: " . $conn->error . "\n");
    }
} else {
    echo "Lewati: kolom 'kategori' sudah ada.\n";
}

// 3. Backfill kategori sesuai daftar lama
$jurusan = [
    'Dasar Dasar Agribisnis Tanaman', 'Dasar Dasar Ketenagalistrikan', 'Dasar Dasar kimia analisis',
    'Dasar Dasar Teknik Elektronika', 'Dasar Dasar Teknik Mesin', 'Dasar Dasar Teknik Otomotif',
    'Dasar Ototronik dan Body Repair', 'Sistem Kontrol Elektropneumatik', 'Teknik Elektronika Industri',
    'Teknik Instalasi Tenaga Listrik', 'Teknik Kendaraan Ringan', 'Teknik Otomasi Industri',
    'Teknik Pemesinan', 'Teknik Pengelasan', 'Teknologi Terapan', 'Urban Farming'
];
$pilihan = [
    'Analisis Mikrobiologi', 'Analisis Pengujian Laboratorium', 'Bahasa Jepang', 'Bahasa Jepang Lanjutan',
    'Kimia Organik'
];

// Gunakan prepared statement (aman, PHP 7.4 compatible)
$stmt_j = $conn->prepare(
    "UPDATE `mapel` SET `kategori` = 'jurusan' WHERE `nama_mapel` = ?"
);
foreach ($jurusan as $nama) {
    $stmt_j->bind_param('s', $nama);
    $stmt_j->execute();
}
$stmt_j->close();

$stmt_p = $conn->prepare(
    "UPDATE `mapel` SET `kategori` = 'pilihan' WHERE `nama_mapel` = ?"
);
foreach ($pilihan as $nama) {
    $stmt_p->bind_param('s', $nama);
    $stmt_p->execute();
}
$stmt_p->close();

// 4. Tampilkan ringkasan hasil
$res = $conn->query(
    "SELECT kategori, COUNT(*) AS jumlah FROM mapel GROUP BY kategori ORDER BY kategori"
);
echo "\nRingkasan:\n";
while ($row = $res->fetch_assoc()) {
    echo str_pad($row['kategori'], 10) . ': ' . $row['jumlah'] . " mapel\n";
}

echo "\nSelesai! Jangan lupa hapus file ini.\n";
