<?php
include '../config/koneksi.php';
$term = $_GET['term'] ?? '';
$data = [];

$q = $conn->prepare("SELECT id_guru, nama_guru FROM tb_guru WHERE nama_guru LIKE ?");
$like = "%$term%";
$q->bind_param("s", $like);
$q->execute();
$res = $q->get_result();
while ($row = $res->fetch_assoc()) {
    $data[] = ["label" => $row['nama_guru'], "value" => $row['id_guru']];
}
echo json_encode($data);
