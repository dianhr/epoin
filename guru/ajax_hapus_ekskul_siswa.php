<?php
session_start();
include '../config/koneksi.php';

header('Content-Type: application/json');

// Basic security check
if (!isset($_SESSION['level']) || ($_SESSION['level'] != 'guru' && $_SESSION['level'] != 'walas')) {
    echo json_encode(['status' => 'error', 'message' => 'Akses ditolak.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Metode request tidak valid.']);
    exit;
}

$id_siswa = $_POST['id_siswa'] ?? null;

if (empty($id_siswa)) {
    echo json_encode(['status' => 'error', 'message' => 'ID Siswa tidak boleh kosong.']);
    exit;
}

// Prepare and execute the deletion
$stmt = $conn->prepare("DELETE FROM siswa_ekstrakurikuler WHERE id_siswa = ?");
if ($stmt) {
    $stmt->bind_param("i", $id_siswa);
    if ($stmt->execute()) {
        // Check if any rows were actually deleted
        if ($stmt->affected_rows > 0) {
            echo json_encode(['status' => 'success', 'message' => 'Semua data ekstrakurikuler untuk siswa ini telah dihapus.']);
        } else {
            echo json_encode(['status' => 'success', 'message' => 'Siswa ini tidak memiliki data ekstrakurikuler untuk dihapus.']);
        }
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Gagal menghapus data: ' . $stmt->error]);
    }
    $stmt->close();
} else {
    echo json_encode(['status' => 'error', 'message' => 'Gagal mempersiapkan statement: ' . $conn->error]);
}

$conn->close();
?>