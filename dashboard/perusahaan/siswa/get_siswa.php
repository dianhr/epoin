<?php
include '../../../config/koneksi.php';

$kelas = $_GET['kelas'] ?? '';

if ($kelas != '') {
    $q = mysqli_query($conn, "
        SELECT s.id_siswa, s.nama_siswa 
        FROM tb_siswa s
        LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
        WHERE k.nama_kelas = '".mysqli_real_escape_string($conn, $kelas)."'
        ORDER BY s.nama_siswa ASC
    ");

    while ($row = mysqli_fetch_assoc($q)) {
        echo "<option value='{$row['id_siswa']}'>{$row['nama_siswa']}</option>";
    }
}
