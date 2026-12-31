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
    $stmt = $conn->prepare("SELECT s.id_siswa, s.nis, s.nama_siswa, j.nama_jurusan, k.nama_kelas FROM tb_siswa s LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas LEFT JOIN jurusan j ON k.id_jurusan = j.id_jurusan WHERE s.nama_siswa LIKE CONCAT('%', ?, '%') LIMIT 10");
    $stmt->bind_param("s", $term);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $data[] = [
            'id_siswa' => $row['id_siswa'],
            'nis' => $row['nis'],
            'nama_siswa' => $row['nama_siswa'],
            'nama_jurusan' => $row['nama_jurusan'],
            'nama_kelas' => $row['nama_kelas']
        ];
    }
}

echo json_encode($data);
?>
