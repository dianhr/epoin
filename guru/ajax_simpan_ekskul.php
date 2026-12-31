<?php
session_start();
require_once __DIR__ . '/../config/koneksi.php';

header('Content-Type: application/json');

// Keamanan: Hanya Walas yang boleh mengakses via POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_SESSION['level']) || $_SESSION['level'] !== 'walas') {
    echo json_encode(['status' => 'error', 'message' => 'Akses ditolak.']);
    exit;
}

// Ambil dan bersihkan data dari POST
$id_siswa = isset($_POST['id_siswa']) ? (int)$_POST['id_siswa'] : 0;
$id_ekskul = isset($_POST['id_ekstrakurikuler']) ? (int)$_POST['id_ekstrakurikuler'] : 0;
$tahun_pelajaran = isset($_POST['tahun_pelajaran']) ? trim($_POST['tahun_pelajaran']) : '';
$semester = isset($_POST['semester']) ? (int)$_POST['semester'] : 0;
$nilai = isset($_POST['nilai']) ? trim($_POST['nilai']) : '';
$deskripsi = isset($_POST['deskripsi']) ? trim($_POST['deskripsi']) : null;

// Validasi data
if ($id_siswa <= 0 || $id_ekskul <= 0 || $tahun_pelajaran === '' || $semester <= 0 || $nilai === '') {
    echo json_encode(['status' => 'error', 'message' => 'Data yang dikirim tidak lengkap.']);
    exit;
}

// Gunakan prepared statement dengan INSERT ... ON DUPLICATE KEY UPDATE
// Ini akan membuat data baru jika belum ada, atau memperbarui jika sudah ada (berdasarkan UNIQUE key)
$sql = "
    INSERT INTO siswa_ekstrakurikuler (id_siswa, id_ekstrakurikuler, tahun_pelajaran, semester, nilai, deskripsi)
    VALUES (?, ?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE
        nilai = VALUES(nilai),
        deskripsi = VALUES(deskripsi)
";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    echo json_encode(['status' => 'error', 'message' => 'Gagal mempersiapkan statement: ' . $conn->error]);
    exit;
}

$stmt->bind_param('iisiss', $id_siswa, $id_ekskul, $tahun_pelajaran, $semester, $nilai, $deskripsi);

if ($stmt->execute()) {
    echo json_encode(['status' => 'success', 'message' => 'Data ekstrakurikuler berhasil disimpan.']);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan data ke database: ' . $stmt->error]);
}

$stmt->close();
$conn->close();
?>