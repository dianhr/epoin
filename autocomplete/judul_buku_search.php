<?php
session_start();
if (!isset($_SESSION['level'])) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([]);
    exit;
}
include '../config/koneksi.php';

header('Content-Type: application/json; charset=utf-8');

$q = isset($_GET['q']) ? trim($_GET['q']) : '';

$data = [];

if ($q !== '') {
    $sql = "
        SELECT id_buku, judul
        FROM buku
        WHERE judul LIKE CONCAT('%', ?, '%')
        ORDER BY judul ASC
        LIMIT 10
    ";

    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param('s', $q);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $data[] = [
                'id_buku' => (int)$row['id_buku'],
                'judul' => $row['judul'] ?? ''
            ];
        }
        $stmt->close();
    }
}

echo json_encode($data);
?>
