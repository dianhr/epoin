<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
if (!isset($_SESSION['level'])) {
    http_response_code(403);
    echo json_encode([]);
    exit;
}
include '../config/koneksi.php';

$term = $_GET['term'] ?? '';

$data = [];
if (!empty($term)) {
    $stmt = $conn->prepare("SELECT id_mapel, nama_mapel FROM mapel WHERE nama_mapel LIKE ?");
    $like = "%$term%";
    $stmt->bind_param("s", $like);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $data[] = [
            'label' => $row['nama_mapel'],
            'value' => $row['id_mapel']
        ];
    }

    $stmt->close();
}

echo json_encode($data);
