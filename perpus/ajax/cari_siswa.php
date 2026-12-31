<?php
session_start();
require __DIR__ . '/../../config/koneksi.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['perpus_login'])) {
    http_response_code(401);
    echo json_encode([]);
    exit;
}

$q = trim($_GET['q'] ?? '');
$len = function_exists('mb_strlen') ? mb_strlen($q, 'UTF-8') : strlen($q);
if ($len < 3) {
    echo json_encode([]);
    exit;
}

$like = '%' . $q . '%';
$items = [];

$sql = "
    SELECT s.id_siswa, s.nama_siswa, s.nis, k.nama_kelas
    FROM tb_siswa s
    LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
    WHERE s.nama_siswa LIKE ? OR s.nis LIKE ?
    ORDER BY s.nama_siswa ASC
    LIMIT 20
";

$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param('ss', $like, $like);
    if ($stmt->execute()) {
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $items[] = [
                'id_siswa'   => (int)$row['id_siswa'],
                'nama_siswa' => $row['nama_siswa'] ?? '',
                'nis'        => $row['nis'] ?? '',
                'nama_kelas' => $row['nama_kelas'] ?? '',
            ];
        }
    }
    $stmt->close();
}

echo json_encode($items);
