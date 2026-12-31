<?php
include '../config/koneksi.php';

$term = $_GET['term'] ?? '';
$data = [];

if ($term != '') {
    $stmt = $conn->prepare("SELECT id_mapel, nama_mapel FROM mapel WHERE nama_mapel LIKE CONCAT('%', ?, '%') LIMIT 10");
    $stmt->bind_param("s", $term);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $data[] = [
            'label' => $row['nama_mapel'],
            'value' => $row['id_mapel']
        ];
    }
}

echo json_encode($data);
