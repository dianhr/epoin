<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['level']) || $_SESSION['level'] != 'piket') {
    http_response_code(403);
    echo json_encode(['error'=>'Akses ditolak']);
    exit;
}

header('Content-Type: application/json');

$tanggal   = isset($_GET['tanggal']) ? $_GET['tanggal'] : date('Y-m-d');
$status    = isset($_GET['status']) ? $_GET['status'] : '';
$jurusan   = isset($_GET['jurusan']) ? (int)$_GET['jurusan'] : 0;
$kelas     = isset($_GET['kelas']) ? (int)$_GET['kelas'] : 0;
$id_siswa  = isset($_GET['id_siswa']) ? (int)$_GET['id_siswa'] : 0;

$data = [];

if ($id_siswa > 0) {
    // Detail poin siswa
    $sql = "SELECT s.nama_siswa, k.nama_kelas, p.keterangan, p.poin
            FROM poin p
            JOIN tb_siswa s ON p.id_siswa = s.id_siswa
            LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
            WHERE s.id_siswa = ?";
    if ($stmt = $conn->prepare($sql)) {
        $stmt->bind_param("i", $id_siswa);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $data[] = $r;
        }
        $stmt->close();
    }
} else {
    // Detail absensi siswa berdasarkan status, tanggal, jurusan, kelas
    $sql = "SELECT s.nama_siswa, k.nama_kelas, a.status
            FROM absensi a
            JOIN tb_siswa s ON a.id_siswa = s.id_siswa
            LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
            WHERE a.tanggal = ?";
    $params = [$tanggal];
    $types  = "s";

    if ($status !== '') {
        $sql .= " AND a.status = ?";
        $types .= "s";
        $params[] = $status;
    }

    if ($jurusan > 0) {
        $sql .= " AND k.id_jurusan = ?";
        $types .= "i";
        $params[] = $jurusan;
    }

    if ($kelas > 0) {
        $sql .= " AND s.id_kelas = ?";
        $types .= "i";
        $params[] = $kelas;
    }

    $sql .= " ORDER BY s.nama_siswa ASC";

    if ($stmt = $conn->prepare($sql)) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $data[] = $r;
        }
        $stmt->close();
    }
}

echo json_encode($data);
