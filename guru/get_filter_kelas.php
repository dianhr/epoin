<?php
include '../config/koneksi.php';
header('Content-Type: application/json; charset=utf-8');

$tingkat = $_GET['tingkat'] ?? '';
if (empty($tingkat)) {
    echo json_encode([]);
    exit;
}

$query = "SELECT id_kelas, nama_kelas FROM tb_kelas WHERE nama_kelas LIKE ? ORDER BY nama_kelas";
$stmt = $conn->prepare($query);
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['error' => 'Prepare failed: ' . $conn->error]);
    exit;
}

$like = $tingkat . '%';
$stmt->bind_param("s", $like);
if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode(['error' => 'Execute failed: ' . $stmt->error]);
    exit;
}

$result = $stmt->get_result();
$kelas = [];
while ($row = $result->fetch_assoc()) {
    $kelas[] = $row;
}

echo json_encode($kelas);
$stmt->close();
$conn->close();
?>

