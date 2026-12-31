<?php
include '../../../config/koneksi.php';

$term = $_GET['term'];

$sql = "SELECT id_perusahaan, pembimbing_industri FROM perusahaan 
        WHERE pembimbing_industri LIKE '%$term%' LIMIT 10";

$result = mysqli_query($conn, $sql);
$data = [];

while($row = mysqli_fetch_assoc($result)) {
    // label dan value sama karena kita simpan langsung nama pembimbing
    $data[] = ['label' => $row['pembimbing_industri'], 'value' => $row['pembimbing_industri']];
}

echo json_encode($data);
