<?php
include '../../config/koneksi.php';

$search = isset($_GET['q']) ? $_GET['q'] : '';

if (empty($search)) {
    echo json_encode([]);
    exit;
}

$search_safe = $conn->real_escape_string($search);

$query = "SELECT s.id_siswa, s.nis, s.nama_siswa, k.nama_kelas 
          FROM tb_siswa s 
          LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas 
          WHERE s.nama_siswa LIKE '%$search_safe%' OR s.nis LIKE '%$search_safe%'
          ORDER BY s.nama_siswa 
          LIMIT 10";

$result = $conn->query($query);

$suggestions = [];
while ($row = $result->fetch_assoc()) {
    $suggestions[] = [
        'id' => $row['id_siswa'],
        'nis' => $row['nis'],
        'nama' => $row['nama_siswa'],
        'kelas' => $row['nama_kelas'] ?? '-'
    ];
}

echo json_encode($suggestions);
