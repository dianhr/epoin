<?php
session_start();
if (!isset($_SESSION['level'])) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([]);
    exit;
}
include '../config/koneksi.php';

$term = isset($_GET['q']) ? $_GET['q'] : '';

$data = [];

if (!empty($term)) {
    $stmt = $conn->prepare("SELECT id_perusahaan, nama_perusahaan FROM perusahaan WHERE nama_perusahaan LIKE CONCAT('%', ?, '%') LIMIT 10");
    $stmt->bind_param("s", $term);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $data[] = [
            'id_perusahaan' => $row['id_perusahaan'],
            'nama_perusahaan' => $row['nama_perusahaan']
        ];
    }
}

echo json_encode($data);
?>
