<?php
/**
 * Setup table cek_fisik_siswa if not exists
 * File untuk membuat dan setup tabel cek fisik siswa
 */

include '../config/koneksi.php';

$create_table = "CREATE TABLE IF NOT EXISTS cek_fisik_siswa (
    id_cek_fisik INT AUTO_INCREMENT PRIMARY KEY,
    id_siswa INT NOT NULL,
    id_guru INT NOT NULL,
    kategori_cek ENUM('lari_sprint', 'pull_up', 'situp', 'vertical_jump', 'lari_jarak') NOT NULL,
    lari_sprint_detik DECIMAL(5,2),
    pull_up_putra_kali INT,
    gantung_siku_putri_kali INT,
    jenis_kelamin ENUM('L', 'P'),
    situp_kali INT,
    vertical_jump_cm INT,
    lari_1200m_detik DECIMAL(6,2),
    lari_1000m_detik DECIMAL(6,2),
    keterangan TEXT,
    tanggal_input TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_siswa) REFERENCES tb_siswa(id_siswa) ON DELETE CASCADE,
    FOREIGN KEY (id_guru) REFERENCES guru(id_guru) ON DELETE CASCADE,
    INDEX idx_date (tanggal_input),
    UNIQUE KEY unique_cek (id_siswa, kategori_cek)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

if ($conn->query($create_table)) {
    echo "Tabel cek_fisik_siswa berhasil dibuat atau sudah ada.";
} else {
    echo "Error: " . $conn->error;
}
?>
