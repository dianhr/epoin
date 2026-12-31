<?php
include '../../../config/koneksi.php';

$term = $_GET['term'];

$sql = "SELECT id_perusahaan, nama_perusahaan FROM perusahaan 
        WHERE nama_perusahaan LIKE '%$term%' LIMIT 10";

$result = mysqli_query($conn, $sql);
$data = [];

while($row = mysqli_fetch_assoc($result)) {
    $data[] = ['label' => $row['nama_perusahaan'], 'value' => $row['id_perusahaan']];
}

echo json_encode($data);
