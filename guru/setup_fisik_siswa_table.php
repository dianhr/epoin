<?php
include __DIR__ . '/../config/koneksi.php';

$create_table = "CREATE TABLE IF NOT EXISTS fisik_siswa (
    id_fisik INT AUTO_INCREMENT PRIMARY KEY,
    id_siswa INT NOT NULL,
    id_guru INT NOT NULL,
    tempat_lahir VARCHAR(100) DEFAULT NULL,
    tanggal_lahir DATE DEFAULT NULL,
    umur INT DEFAULT NULL,
    tinggi_badan DECIMAL(5,2) DEFAULT NULL,
    berat_badan DECIMAL(5,2) DEFAULT NULL,
    imt DECIMAL(5,2) DEFAULT NULL,
    kategori_imt VARCHAR(30) DEFAULT NULL,
    keterangan TEXT DEFAULT NULL,
    tanggal_input TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_siswa (id_siswa),
    INDEX idx_fisik_guru (id_guru),
    CONSTRAINT fk_fisik_siswa FOREIGN KEY (id_siswa) REFERENCES tb_siswa(id_siswa) ON DELETE CASCADE,
    CONSTRAINT fk_fisik_guru FOREIGN KEY (id_guru) REFERENCES guru(id_guru) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

if (!$conn->query($create_table)) {
    die('Gagal membuat tabel fisik_siswa: ' . htmlspecialchars($conn->error));
}
?>
