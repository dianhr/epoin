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
    $stmt = $conn->prepare("
        SELECT DISTINCT 
            s.id_siswa, 
            s.nis, 
            s.nama_siswa, 
            k.nama_kelas,
            p.nama_perusahaan,
            dp.nilai_pkl
        FROM tb_siswa s 
        LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas 
        LEFT JOIN data_pkl dp ON s.id_siswa = dp.id_siswa
        LEFT JOIN perusahaan p ON dp.id_perusahaan = p.id_perusahaan
        WHERE s.nama_siswa LIKE CONCAT('%', ?, '%') 
        ORDER BY s.nama_siswa 
        LIMIT 10
    ");
    $stmt->bind_param("s", $term);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $data[] = [
            'id_siswa' => $row['id_siswa'],
            'nis' => $row['nis'],
            'nama_siswa' => $row['nama_siswa'],
            'nama_kelas' => $row['nama_kelas'] ?? '-',
            'nama_perusahaan' => $row['nama_perusahaan'] ?? '-',
            'nilai_pkl' => $row['nilai_pkl'] ?? 0
        ];
    }
}

echo json_encode($data);
?>