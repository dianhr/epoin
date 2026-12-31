<?php
include '../config/koneksi.php';
header('Content-Type: application/json');

$id_siswa = intval($_GET['id'] ?? 0);
if ($id_siswa <= 0) {
    echo json_encode([]);
    exit;
}

$stmt = $conn->prepare("SELECT id_poin, keterangan, poin, tanggal FROM poin WHERE id_siswa = ? ORDER BY tanggal DESC LIMIT 20");
$stmt->bind_param("i", $id_siswa);
$stmt->execute();
$result = $stmt->get_result();
$violations = [];
while ($row = $result->fetch_assoc()) {
    $violations[] = $row;
}
$stmt->close();

echo json_encode($violations);
?>

