<?php
include '../../../config/koneksi.php';

$term = $_GET['term'];
$kelas = $_GET['kelas'] ?? '';

$sql = "SELECT id_siswa, nama_siswa FROM siswa 
        WHERE nama_siswa LIKE '%$term%'";

if($kelas != '') {
    $sql .= " AND id_kelas='$kelas'";
}

$sql .= " LIMIT 10";

$result = mysqli_query($conn, $sql);
$data = [];

while($row = mysqli_fetch_assoc($result)) {
    $data[] = ['label' => $row['nama_siswa'], 'value' => $row['id_siswa']];
}

echo json_encode($data);
