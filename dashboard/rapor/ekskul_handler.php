<?php
session_start();
require_once __DIR__ . '/../../config/koneksi.php';

header('Content-Type: application/json');

// Fungsi helper untuk response JSON
function json_response($success, $message, $data = []) {
    echo json_encode(['success' => $success, 'message' => $message, 'data' => $data]);
    exit;
}

// 1. Keamanan: Cek login dan role (hanya walas dan admin)
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['walas', 'admin'], true)) {
    json_response(false, 'Akses ditolak. Anda harus login sebagai Wali Kelas atau Admin.');
}

// 2. Keamanan: Validasi CSRF Token
if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    json_response(false, 'Sesi tidak valid. Silakan muat ulang halaman dan coba lagi.');
}

// Pastikan metode adalah POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, 'Metode permintaan tidak valid.');
}

// Tentukan aksi: 'save' atau 'delete'
$action = isset($_POST['action']) ? $_POST['action'] : 'save';

if ($action === 'delete') {
    // --- PROSES HAPUS DATA ---
    $id_ekskul_siswa = isset($_POST['id_ekskul_siswa']) ? (int)$_POST['id_ekskul_siswa'] : 0;

    if ($id_ekskul_siswa <= 0) {
        json_response(false, 'ID data tidak valid.');
    }

    $stmt = $conn->prepare("DELETE FROM siswa_ekstrakurikuler WHERE id = ?");
    if (!$stmt) {
        json_response(false, 'Gagal menyiapkan statement: ' . $conn->error);
    }
    $stmt->bind_param('i', $id_ekskul_siswa);

    if ($stmt->execute()) {
        json_response(true, 'Data ekstrakurikuler berhasil dihapus.');
    } else {
        json_response(false, 'Gagal menghapus data: ' . $stmt->error);
    }
    $stmt->close();

} else {
    // --- PROSES SIMPAN / UPDATE DATA ---
    $id_siswa        = isset($_POST['id_siswa']) ? (int)$_POST['id_siswa'] : 0;
    $id_ekskul       = isset($_POST['id_ekstrakurikuler']) ? (int)$_POST['id_ekstrakurikuler'] : 0;
    $tahun_pelajaran = isset($_POST['tahun_pelajaran']) ? trim($_POST['tahun_pelajaran']) : '';
    $semester        = isset($_POST['semester']) ? (int)$_POST['semester'] : 0;
    $nilai           = isset($_POST['nilai']) ? trim($_POST['nilai']) : '';
    $deskripsi       = isset($_POST['deskripsi']) ? trim($_POST['deskripsi']) : null;

    // 3. Validasi Input
    if ($id_siswa <= 0 || $id_ekskul <= 0 || $tahun_pelajaran === '' || $semester <= 0 || $nilai === '') {
        json_response(false, 'Data tidak lengkap. Pastikan semua kolom yang wajib diisi telah terisi.');
    }

    // 4. Query INSERT ... ON DUPLICATE KEY UPDATE
    // Ini akan membuat data baru jika belum ada, atau memperbarui jika sudah ada (berdasarkan UNIQUE KEY).
    $query = "INSERT INTO siswa_ekstrakurikuler (id_siswa, id_ekstrakurikuler, tahun_pelajaran, semester, nilai, deskripsi)
              VALUES (?, ?, ?, ?, ?, ?)
              ON DUPLICATE KEY UPDATE nilai = VALUES(nilai), deskripsi = VALUES(deskripsi)";

    $stmt = $conn->prepare($query);
    if (!$stmt) {
        json_response(false, 'Gagal menyiapkan statement: ' . $conn->error);
    }
    $stmt->bind_param('iisiss', $id_siswa, $id_ekskul, $tahun_pelajaran, $semester, $nilai, $deskripsi);

    if ($stmt->execute()) {
        json_response(true, 'Data ekstrakurikuler berhasil disimpan.');
    } else {
        json_response(false, 'Gagal menyimpan data: ' . $stmt->error);
    }
    $stmt->close();
}

$conn->close();
