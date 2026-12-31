<?php
include '../../../config/koneksi.php';

$term = $_GET['term'];

$sql = "SELECT id_guru, nama_guru FROM guru 
        WHERE nama_guru LIKE '%$term%' LIMIT 10";

$result = mysqli_query($conn, $sql);
$data = [];

while($row = mysqli_fetch_assoc($result)) {
    $data[] = ['label' => $row['nama_guru'], 'value' => $row['id_guru']];
}

echo json_encode($data);
