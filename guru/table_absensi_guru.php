<?php
include '../config/koneksi.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Setup Tabel Absensi Guru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container mt-5">
    <div class="card">
        <div class="card-header">
            <h2>Membuat Tabel `absensi_guru`</h2>
        </div>
        <div class="card-body">
<?php
$sql = "CREATE TABLE IF NOT EXISTS `absensi_guru` (
  `id_absensi_guru` int(11) NOT NULL AUTO_INCREMENT,
  `id_guru` int(11) NOT NULL,
  `id_kelas` int(11) NOT NULL,
  `id_mapel` int(11) NOT NULL,
  `tanggal` date NOT NULL,
  `jam_mulai` time DEFAULT NULL,
  `jam_selesai` time DEFAULT NULL,
  `status_kehadiran` enum('Hadir','Tidak Hadir','Tugas') NOT NULL,
  `materi_pembahasan` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_absensi_guru`),
  UNIQUE KEY `unique_guru_kelas_tanggal` (`id_guru`,`id_kelas`,`tanggal`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";

if ($conn->query($sql) === TRUE) {
    echo "<div class='alert alert-success'>Tabel `absensi_guru` berhasil dibuat atau sudah ada.</div>";
} else {
    echo "<div class='alert alert-danger'>Error creating table: " . $conn->error . "</div>";
}

$conn->close();
?>
            <a href="absen_harian_guru.php" class="btn btn-primary">Lanjut ke Halaman Absensi</a>
            <a href="index.php" class="btn btn-secondary">Kembali ke Dashboard</a>
        </div>
    </div>
</div>
</body>
</html>