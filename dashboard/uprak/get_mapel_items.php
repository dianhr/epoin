<?php
header('Content-Type: application/json');
include '../../config/koneksi.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid method']);
    exit;
}

$mapel_id = intval($_POST['mapel_id']);
if ($mapel_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid mapel ID']);
    exit;
}

$stmt = $conn->prepare("SELECT items_json FROM mapel_items WHERE id_mapel = ?");
$stmt->bind_param("i", $mapel_id);
$stmt->execute();
$result = $stmt->get_result();

$items = ['Teknik Pelaksanaan', 'Keselamatan Kerja', 'Efisiensi Waktu', 'Kreativitas Solusi', 'Kualitas Hasil']; // Default

if ($row = $result->fetch_assoc()) {
    $items = json_decode($row['items_json'], true) ?: $items;
}

echo json_encode(['success' => true, 'items' => $items]);
?>

