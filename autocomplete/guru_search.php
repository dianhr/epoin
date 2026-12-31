<?php
session_start();
if (!isset($_SESSION['level'])) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([]);
    exit;
}
include '../config/koneksi.php';

header('Content-Type: application/json');

$term = isset($_GET['q']) ? trim($_GET['q']) : '';

$data = [];

if (strlen($term) >= 2) {
    $stmt = $conn->prepare("SELECT id_guru, nama_guru FROM guru WHERE nama_guru LIKE CONCAT('%', ?, '%') LIMIT 10");
    $stmt->bind_param("s", $term);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $data[] = $row;
    }
    $stmt->close();
}

echo json_encode($data);
?>
