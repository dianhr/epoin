<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
if (!isset($_SESSION['level'])) {
    http_response_code(403);
    echo json_encode([]);
    exit;
}
include '../config/koneksi.php';
$term = trim((string)($_GET['term'] ?? ''));
$data = [];
if ($term !== '') {
    $stmt = $conn->prepare("SELECT id_guru, nama_guru FROM guru WHERE nama_guru LIKE ? ORDER BY nama_guru ASC LIMIT 20");
    $like = '%' . $term . '%';
    $stmt->bind_param("s", $like);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $data[] = ['label' => $row['nama_guru'], 'value' => $row['id_guru']];
    }
    $stmt->close();
}
echo json_encode($data);
