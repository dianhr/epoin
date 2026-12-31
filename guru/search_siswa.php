<?php
session_start();
include '../config/koneksi.php';

// Check if user is logged in as guru or walas
if (!isset($_SESSION['level']) || ($_SESSION['level'] !== 'guru' && $_SESSION['level'] !== 'walas')) {
    echo json_encode([]);
    exit;
}

$nama_siswa = trim($_POST['nama_siswa'] ?? '');
$id_jurusan = $_POST['id_jurusan'] ?? '';
$id_kelas = $_POST['id_kelas'] ?? '';

$query = "SELECT s.id_siswa, s.nis, s.nama_siswa, j.nama_jurusan, k.nama_kelas FROM tb_siswa s
          LEFT JOIN tb_jurusan j ON s.id_jurusan = j.id_jurusan
          LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
          WHERE 1=1";

$params = [];
$types = '';

if (!empty($nama_siswa)) {
    $query .= " AND s.nama_siswa LIKE ?";
    $params[] = "%$nama_siswa%";
    $types .= 's';
}

if (!empty($id_jurusan)) {
    $query .= " AND s.id_jurusan = ?";
    $params[] = $id_jurusan;
    $types .= 'i';
}

if (!empty($id_kelas)) {
    $query .= " AND s.id_kelas = ?";
    $params[] = $id_kelas;
    $types .= 'i';
}

$query .= " LIMIT 10";

$stmt = $conn->prepare($query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

$siswa = [];
while ($row = $result->fetch_assoc()) {
    $siswa[] = $row;
}

echo json_encode($siswa);
?>
