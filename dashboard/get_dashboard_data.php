<?php
session_start();
include '../config/koneksi.php';

$periode = isset($_GET['periode']) ? $_GET['periode'] : 'harian';
switch ($periode) {
    case 'bulanan':
        $whereKehadiran = "WHERE MONTH(a.tanggal) = MONTH(CURDATE()) AND YEAR(a.tanggal) = YEAR(CURDATE())";
        break;
    case 'tahunan':
        $tahunSekarang = date('Y');
        $bulanSekarang = date('n');
        if ($bulanSekarang >= 7) {
            $startDate = "$tahunSekarang-07-01";
            $endDate = ($tahunSekarang + 1) . "-06-30";
        } else {
            $startDate = ($tahunSekarang - 1) . "-07-01";
            $endDate = "$tahunSekarang-06-30";
        }
        $whereKehadiran = "WHERE a.tanggal BETWEEN '$startDate' AND '$endDate'";
        break;
    default:
        $whereKehadiran = "WHERE a.tanggal = CURDATE()";
}

// Data kehadiran tiap kelas
$sqlKehadiran = "
    SELECT k.nama_kelas,
        COALESCE(SUM(a.status='Hadir'),0) AS hadir,
        COALESCE(SUM(a.status='Izin'),0) AS izin,
        COALESCE(SUM(a.status='Sakit'),0) AS sakit,
        COALESCE(SUM(a.status='Alfa'),0) AS alfa
    FROM tb_kelas k
    LEFT JOIN tb_siswa s ON k.id_kelas = s.id_kelas
    LEFT JOIN absensi a ON s.id_siswa = a.id_siswa
    $whereKehadiran
    GROUP BY k.id_kelas
";
$resultKehadiran = $conn->query($sqlKehadiran);

$kelasData = $hadirData = $izinData = $sakitData = $alfaData = [];
while ($row = $resultKehadiran->fetch_assoc()) {
    $kelasData[] = $row['nama_kelas'];
    $hadirData[] = (int)$row['hadir'];
    $izinData[] = (int)$row['izin'];
    $sakitData[] = (int)$row['sakit'];
    $alfaData[] = (int)$row['alfa'];
}

// Data rata-rata kehadiran
$sqlRata = "
    SELECT k.nama_kelas,
        ROUND(AVG(COALESCE(a.status='Hadir',0)) * 100, 2) AS rata_hadir
    FROM tb_kelas k
    LEFT JOIN tb_siswa s ON k.id_kelas = s.id_kelas
    LEFT JOIN absensi a ON s.id_siswa = a.id_siswa
    $whereKehadiran
    GROUP BY k.id_kelas
";
$resultRata = $conn->query($sqlRata);
$kelasRata = $rataData = [];
while ($row = $resultRata->fetch_assoc()) {
    $kelasRata[] = $row['nama_kelas'];
    $rataData[] = (float)$row['rata_hadir'];
}

// Foto kegiatan (path relatif)
$fotoList = [];
$files = glob('../uploads/fotokelas/*.{jpg,jpeg,png,gif}', GLOB_BRACE);
rsort($files);
foreach ($files as $foto) {
    $fotoList[] = str_replace('../', '', $foto);
}

echo json_encode([
    'kelasData' => $kelasData,
    'hadirData' => $hadirData,
    'izinData' => $izinData,
    'sakitData' => $sakitData,
    'alfaData' => $alfaData,
    'kelasRata' => $kelasRata,
    'rataData' => $rataData,
    'fotoList' => $fotoList
]);
