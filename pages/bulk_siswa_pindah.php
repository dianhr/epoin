<?php
session_start();
include '../config/koneksi.php';

// Cek autentikasi admin
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Validasi input
if (!isset($_POST['ids']) || empty($_POST['ids']) || !isset($_POST['kelas_baru']) || empty($_POST['kelas_baru'])) {
    // Set pesan error jika tidak ada siswa atau kelas yang dipilih
    $_SESSION['flash_message'] = "Tidak ada siswa atau kelas tujuan yang dipilih.";
    $_SESSION['flash_type'] = "danger";
    header("Location: data_siswa.php");
    exit;
}

// Sanitasi input
$ids_string = $_POST['ids'];
$kelas_baru_id = (int)$_POST['kelas_baru'];

// Ubah string ID menjadi array integer yang aman
$ids_array = array_map('intval', explode(',', $ids_string));

// Filter array untuk memastikan tidak ada ID 0 atau non-numerik
$ids_array = array_filter($ids_array, function($id) {
    return $id > 0;
});

if (count($ids_array) === 0) {
    $_SESSION['flash_message'] = "Tidak ada siswa valid yang dipilih untuk dipindahkan.";
    $_SESSION['flash_type'] = "warning";
    header("Location: data_siswa.php");
    exit;
}

// Buat placeholder untuk klausa IN
$placeholders = implode(',', array_fill(0, count($ids_array), '?'));
$types = 'i' . str_repeat('i', count($ids_array));
$params = array_merge([$kelas_baru_id], $ids_array);

// Siapkan query update
$sql = "UPDATE tb_siswa SET id_kelas = ? WHERE id_siswa IN ($placeholders)";
$stmt = $conn->prepare($sql);

if ($stmt === false) {
    $_SESSION['flash_message'] = "Gagal mempersiapkan query: " . $conn->error;
    $_SESSION['flash_type'] = "danger";
    header("Location: data_siswa.php");
    exit;
}

// Bind parameter dan eksekusi
$stmt->bind_param($types, ...$params);

if ($stmt->execute()) {
    $affected_rows = $stmt->affected_rows;
    $_SESSION['flash_message'] = "$affected_rows siswa berhasil dipindahkan.";
    $_SESSION['flash_type'] = "success";
} else {
    $_SESSION['flash_message'] = "Gagal memindahkan siswa: " . $stmt->error;
    $_SESSION['flash_type'] = "danger";
}

$stmt->close();
$conn->close();

// Redirect kembali ke halaman data siswa
header("Location: data_siswa.php");
exit;
?>