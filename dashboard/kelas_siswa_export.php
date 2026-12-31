<?php
session_start();
include '../config/koneksi.php';

// Proteksi role walas
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'walas') {
    header("Location: ../login.php");
    exit;
}

// Ambil input
$id_kelas = $_POST['id_kelas'] ?? 0;
$tanggal = $_POST['tanggal'] ?? date('Y-m-d');

if (!$id_kelas) {
    die("Kelas tidak valid.");
}

// Ambil nama kelas
$stmtKelas = $conn->prepare("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = ?");
$stmtKelas->bind_param("i", $id_kelas);
$stmtKelas->execute();
$nama_kelas = $stmtKelas->get_result()->fetch_assoc()['nama_kelas'];
$stmtKelas->close();

// Ambil data siswa dan status absensi hari ini
$stmtSiswa = $conn->prepare("
    SELECT s.id_siswa, s.nama_siswa, s.nis, a.status
    FROM tb_siswa s
    LEFT JOIN absensi a ON s.id_siswa = a.id_siswa AND a.tanggal = ?
    WHERE s.id_kelas = ?
    ORDER BY s.nama_siswa ASC
");
$stmtSiswa->bind_param("si", $tanggal, $id_kelas);
$stmtSiswa->execute();
$resultSiswa = $stmtSiswa->get_result();

// Ambil rekap kumulatif absensi semua siswa
$rekap = [];
$stmtRekap = $conn->prepare("
    SELECT id_siswa, status, COUNT(*) as jumlah
    FROM absensi
    WHERE id_siswa IN (SELECT id_siswa FROM tb_siswa WHERE id_kelas = ?)
    GROUP BY id_siswa, status
");
$stmtRekap->bind_param("i", $id_kelas);
$stmtRekap->execute();
$resultRekap = $stmtRekap->get_result();
while ($row = $resultRekap->fetch_assoc()) {
    $rekap[$row['id_siswa']][$row['status']] = $row['jumlah'];
}
$stmtRekap->close();

// Header untuk download Excel
header("Content-Type: application/vnd.ms-excel");
header("Content-Disposition: attachment; filename=absensi_kelas_{$nama_kelas}_{$tanggal}.xls");
header("Pragma: no-cache");
header("Expires: 0");

// Buat tabel Excel
echo "<table border='1'>";
echo "<tr>
        <th>No</th>
        <th>Nama Siswa</th>
        <th>NIS</th>
        <th>Status Hari Ini</th>
        <th>Hadir</th>
        <th>Izin</th>
        <th>Sakit</th>
        <th>Alfa</th>
      </tr>";

$no = 1;
while ($row = $resultSiswa->fetch_assoc()) {
    $id_siswa = $row['id_siswa'];
    $status = $row['status'] ?? 'Belum Absen';
    $hadir = $rekap[$id_siswa]['Hadir'] ?? 0;
    $izin = $rekap[$id_siswa]['Izin'] ?? 0;
    $sakit = $rekap[$id_siswa]['Sakit'] ?? 0;
    $alfa = $rekap[$id_siswa]['Alfa'] ?? 0;

    echo "<tr>
            <td>{$no}</td>
            <td>{$row['nama_siswa']}</td>
            <td>{$row['nis']}</td>
            <td>{$status}</td>
            <td>{$hadir}</td>
            <td>{$izin}</td>
            <td>{$sakit}</td>
            <td>{$alfa}</td>
          </tr>";
    $no++;
}
echo "</table>";
exit;
?>
