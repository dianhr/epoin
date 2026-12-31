<?php
session_start();
include __DIR__ . '/../../config/koneksi.php';

if (!isset($_SESSION['perpus_login'])) {
    http_response_code(401);
    echo json_encode(['error' => 'unauthorized']);
    exit;
}

$q = trim($_GET['q'] ?? '');

$sql = 'SELECT id_buku, kode_buku, judul, pengarang FROM buku ';
$params = [];

if ($q !== '') {
    $sql .= 'WHERE (kode_buku LIKE ? OR judul LIKE ? OR pengarang LIKE ?) ';
    $like = "%{$q}%";
    $params = [$like, $like, $like];
}

$sql .= 'ORDER BY id_buku DESC LIMIT 10';

$stmt = $conn->prepare($sql);
if (!$stmt) {
    echo json_encode([]);
    exit;
}

if (!empty($params)) {
    $stmt->bind_param('sss', $params[0], $params[1], $params[2]);
}
$stmt->execute();
$res = $stmt->get_result();
$out = [];
while ($row = $res->fetch_assoc()) {
    $out[] = $row;
}
$stmt->close();

echo json_encode($out);

