<?php
include '../../config/koneksi.php';
session_start();
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}
header('Content-Type: application/json');

$kelas = isset($_GET['kelas']) ? intval($_GET['kelas']) : 0;
$mapel = isset($_GET['mapel']) ? intval($_GET['mapel']) : 0;
$semester = isset($_GET['semester']) ? intval($_GET['semester']) : 1;
$tahun = isset($_GET['tahun']) ? $_GET['tahun'] : '2024/2025';

if ($kelas == 0 || $mapel == 0) {
    echo json_encode(['error' => 'Kelas dan Mapel harus dipilih']);
    exit;
}

$kelas_safe = $conn->real_escape_string($kelas);
$mapel_safe = $conn->real_escape_string($mapel);
$semester_safe = $conn->real_escape_string($semester);
$tahun_safe = $conn->real_escape_string($tahun);

$query = "
    SELECT 
        s.id_siswa, s.nis, s.nama_siswa, k.nama_kelas,
        COALESCE(ln.nilai, 0) as nilai_current
    FROM tb_siswa s
    JOIN tb_kelas k ON s.id_kelas = k.id_kelas
    LEFT JOIN tb_leger_nilai ln ON ln.id_siswa = s.id_siswa 
        AND ln.id_pelajaran = ? AND ln.semester = ? AND ln.tahun_pelajaran = ?
    WHERE s.id_kelas = ?
    ORDER BY s.nama_siswa
";

$stmt = $conn->prepare($query);
$stmt->bind_param("iisi", $mapel_safe, $semester_safe, $tahun_safe, $kelas_safe);
$stmt->execute();
$result = $stmt->get_result();

$siswa_list = [];
while ($row = $result->fetch_assoc()) {
    $siswa_list[] = $row;
}

echo json_encode([
    'success' => true,
    'count' => count($siswa_list),
    'data' => $siswa_list,
    'params' => ['kelas' => $kelas, 'mapel' => $mapel, 'semester' => $semester, 'tahun' => $tahun]
]);
?>
