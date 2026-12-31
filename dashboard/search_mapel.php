<?php
include '../config/koneksi.php';
$term = $_GET['term'] ?? '';
$data = [];

$q = $conn->prepare("SELECT id_mapel, nama_mapel FROM mapel WHERE nama_mapel LIKE ?");
$like = "%$term%";
$q->bind_param("s", $like);
$q->execute();
$res = $q->get_result();
while ($row = $res->fetch_assoc()) {
    $data[] = ["label" => $row['nama_mapel'], "value" => $row['id_mapel']];
}
echo json_encode($data);
