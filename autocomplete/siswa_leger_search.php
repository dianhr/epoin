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
$prefix_search = isset($_GET['prefix']) && $_GET['prefix'] === '1';
$filter_tahun = isset($_GET['tahun']) ? $_GET['tahun'] : '';
$filter_tingkat = isset($_GET['tingkat']) ? $_GET['tingkat'] : '';
$filter_kelas = isset($_GET['kelas']) ? intval($_GET['kelas']) : 0;

$data = [];

$term_length = function_exists('mb_strlen')
    ? mb_strlen(trim($term), 'UTF-8')
    : strlen(trim($term));
if ($prefix_search && $term_length < 3) {
    echo json_encode([]);
    exit;
}

if (!empty($term)) {
    $name_condition = $prefix_search
        ? "s.nama_siswa LIKE CONCAT(?, '%')"
        : "s.nama_siswa LIKE CONCAT('%', ?, '%')";
    $where_conditions = [$name_condition];
    $params = [$term];
    $types = "s";
    
    // Apply filters if provided
    if (!$prefix_search && !empty($filter_tahun)) {
        $where_conditions[] = "EXISTS (SELECT 1 FROM tb_leger_nilai ln WHERE ln.id_siswa = s.id_siswa AND ln.tahun_pelajaran = ?)";
        $params[] = $filter_tahun;
        $types .= "s";
    }
    
    if (!empty($filter_tingkat)) {
        $where_conditions[] = "k.nama_kelas LIKE CONCAT(?, '%')";
        $params[] = $filter_tingkat;
        $types .= "s";
    }
    
    if ($filter_kelas > 0) {
        $where_conditions[] = "s.id_kelas = ?";
        $params[] = $filter_kelas;
        $types .= "i";
    }
    
    $where_sql = implode(" AND ", $where_conditions);
    
    $stmt = $conn->prepare("
        SELECT DISTINCT 
            s.id_siswa, 
            s.nis, 
            s.nama_siswa, 
            k.nama_kelas,
            COUNT(ln.id_leger) as jumlah_nilai,
            AVG(ln.nilai) as rata_rata_nilai
        FROM tb_siswa s 
        LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas 
        LEFT JOIN tb_leger_nilai ln ON s.id_siswa = ln.id_siswa
        WHERE $where_sql
        GROUP BY s.id_siswa, s.nis, s.nama_siswa, k.nama_kelas
        ORDER BY s.nama_siswa 
        LIMIT 10
    ");
    
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            $data[] = [
                'id_siswa' => $row['id_siswa'],
                'nis' => $row['nis'],
                'nama_siswa' => $row['nama_siswa'],
                'nama_kelas' => $row['nama_kelas'] ?? '-',
                'jumlah_nilai' => $row['jumlah_nilai'] ?? 0,
                'rata_rata_nilai' => round($row['rata_rata_nilai'] ?? 0, 2)
            ];
        }
    }
}

echo json_encode($data);
?>SESSION['level'])) { http_response_code(403); header('Content-Type: application/json'); echo json_encode([]); exit; }
include '../config/koneksi.php';

$term = isset($_GET['q']) ? $_GET['q'] : '';
$prefix_search = isset($_GET['prefix']) && $_GET['prefix'] === '1';
$filter_tahun = isset($_GET['tahun']) ? $_GET['tahun'] : '';
$filter_tingkat = isset($_GET['tingkat']) ? $_GET['tingkat'] : '';
$filter_kelas = isset($_GET['kelas']) ? intval($_GET['kelas']) : 0;

$data = [];

$term_length = function_exists('mb_strlen')
    ? mb_strlen(trim($term), 'UTF-8')
    : strlen(trim($term));
if ($prefix_search && $term_length < 3) {
    echo json_encode([]);
    exit;
}

if (!empty($term)) {
    $name_condition = $prefix_search
        ? "s.nama_siswa LIKE CONCAT(?, '%')"
        : "s.nama_siswa LIKE CONCAT('%', ?, '%')";
    $where_conditions = [$name_condition];
    $params = [$term];
    $types = "s";
    
    // Apply filters if provided
    if (!$prefix_search && !empty($filter_tahun)) {
        $where_conditions[] = "EXISTS (SELECT 1 FROM tb_leger_nilai ln WHERE ln.id_siswa = s.id_siswa AND ln.tahun_pelajaran = ?)";
        $params[] = $filter_tahun;
        $types .= "s";
    }
    
    if (!empty($filter_tingkat)) {
        $where_conditions[] = "k.nama_kelas LIKE CONCAT(?, '%')";
        $params[] = $filter_tingkat;
        $types .= "s";
    }
    
    if ($filter_kelas > 0) {
        $where_conditions[] = "s.id_kelas = ?";
        $params[] = $filter_kelas;
        $types .= "i";
    }
    
    $where_sql = implode(" AND ", $where_conditions);
    
    $stmt = $conn->prepare("
        SELECT DISTINCT 
            s.id_siswa, 
            s.nis, 
            s.nama_siswa, 
            k.nama_kelas,
            COUNT(ln.id_leger) as jumlah_nilai,
            AVG(ln.nilai) as rata_rata_nilai
        FROM tb_siswa s 
        LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas 
        LEFT JOIN tb_leger_nilai ln ON s.id_siswa = ln.id_siswa
        WHERE $where_sql
        GROUP BY s.id_siswa, s.nis, s.nama_siswa, k.nama_kelas
        ORDER BY s.nama_siswa 
        LIMIT 10
    ");
    
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            $data[] = [
                'id_siswa' => $row['id_siswa'],
                'nis' => $row['nis'],
                'nama_siswa' => $row['nama_siswa'],
                'nama_kelas' => $row['nama_kelas'] ?? '-',
                'jumlah_nilai' => $row['jumlah_nilai'] ?? 0,
                'rata_rata_nilai' => round($row['rata_rata_nilai'] ?? 0, 2)
            ];
        }
    }
}

echo json_encode($data);
?>