<?php
include '../../config/koneksi.php';
session_start();

// Cek autentikasi admin
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$id_mapel = isset($_GET['id_mapel']) ? intval($_GET['id_mapel']) : 0;
$id_jenis = isset($_GET['id_jenis']) ? intval($_GET['id_jenis']) : 0;
$kelas_ids_str = isset($_GET['kelas_ids']) ? $_GET['kelas_ids'] : '';

header('Content-Type: application/json');

if ($id_mapel <= 0 || $id_jenis <= 0 || empty($kelas_ids_str)) {
    echo json_encode([]);
    exit;
}

// Get jenis nilai info
$jenis_stmt = $conn->prepare("SELECT * FROM tb_jenis_nilai WHERE id_jenis = ?");
$jenis_stmt->bind_param("i", $id_jenis);
$jenis_stmt->execute();
$jenis_result = $jenis_stmt->get_result();
$jenis = $jenis_result->fetch_assoc();

if (!$jenis) {
    echo json_encode(['error' => 'Jenis nilai tidak ditemukan']);
    exit;
}

$table_name = $jenis['table_name'];
$column_siswa = $jenis['column_siswa'];
$column_mapel = $jenis['column_mapel'];
$column_nilai = $jenis['column_nilai'];
$tahun_pelajaran = isset($_GET['tahun']) ? $_GET['tahun'] : '2024/2025';

// Get all students in selected kelas
$siswa_query = $conn->query("
    SELECT s.id_siswa, s.nama_siswa, k.nama_kelas 
    FROM tb_siswa s 
    LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas 
    WHERE s.id_kelas IN ($kelas_ids_str)
    ORDER BY k.nama_kelas, s.nama_siswa
");

$siswa_array = [];
while ($row = $siswa_query->fetch_assoc()) {
    $siswa_array[$row['id_siswa']] = $row;
}

$siswa_ids = array_keys($siswa_array);
$ids_str = implode(',', $siswa_ids);

if (empty($ids_str)) {
    echo json_encode([]);
    exit;
}

// Get students who have grades for this mapel
$has_grade_ids = [];

if ($table_name == 'tb_leger_nilai') {
    $query = "SELECT DISTINCT $column_siswa as id_siswa 
               FROM $table_name 
               WHERE $column_mapel = $id_mapel 
               AND $column_nilai IS NOT NULL 
               AND $column_nilai != ''
               AND tahun_pelajaran = '$tahun_pelajaran'
               AND $column_siswa IN ($ids_str)";
    $result = $conn->query($query);
    while ($row = $result->fetch_assoc()) {
        $has_grade_ids[] = $row['id_siswa'];
    }
} elseif ($table_name == 'tb_nilai_us') {
    $query = "SELECT DISTINCT $column_siswa as id_siswa 
               FROM $table_name 
               WHERE $column_mapel = $id_mapel 
               AND $column_nilai IS NOT NULL
               AND tahun_pelajaran = '$tahun_pelajaran'
               AND $column_siswa IN ($ids_str)";
    $result = $conn->query($query);
    while ($row = $result->fetch_assoc()) {
        $has_grade_ids[] = $row['id_siswa'];
    }
}

// Get students without grades
$belum_nilai = [];
foreach ($siswa_array as $id_siswa => $data) {
    if (!in_array($id_siswa, $has_grade_ids)) {
        $belum_nilai[] = [
            'id_siswa' => $id_siswa,
            'nama_siswa' => $data['nama_siswa'],
            'kelas' => $data['nama_kelas']
        ];
    }
}

echo json_encode($belum_nilai);
?>

