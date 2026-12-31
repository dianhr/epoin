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

$id_siswa = isset($_POST['id_siswa']) ? (int)$_POST['id_siswa'] : 0;
$ekskul_ids = isset($_POST['ekskul']) && is_array($_POST['ekskul']) ? $_POST['ekskul'] : [];
$tahun_pelajaran = isset($_POST['tahun_pelajaran']) ? trim($_POST['tahun_pelajaran']) : '';
$default_semester = isset($_POST['semester']) && (int)$_POST['semester'] > 0
    ? (int)$_POST['semester']
    : ((int)date('n') >= 7 ? 1 : 2);

if ($id_siswa <= 0 || $tahun_pelajaran === '') {
    echo json_encode(['status' => 'error', 'message' => 'ID Siswa dan Tahun Pelajaran tidak boleh kosong.']);
    exit;
}

// Start transaction
$conn->begin_transaction();

try {
    // 0. Simpan sementara nilai/deskripsi/semester lama agar tidak hilang saat Edit Pilihan
    $existing_map = [];
    $stmt_prev = $conn->prepare("SELECT id_ekstrakurikuler, semester, nilai, deskripsi FROM siswa_ekstrakurikuler WHERE id_siswa = ? AND tahun_pelajaran = ?");
    if ($stmt_prev) {
        $stmt_prev->bind_param("is", $id_siswa, $tahun_pelajaran);
        if ($stmt_prev->execute()) {
            $res_prev = $stmt_prev->get_result();
            while ($rp = $res_prev->fetch_assoc()) {
                $existing_map[(int)$rp['id_ekstrakurikuler']] = $rp;
            }
        }
        $stmt_prev->close();
    }

    // 1. Delete existing extracurriculars for the student for the given academic year
    $stmt_delete = $conn->prepare("DELETE FROM siswa_ekstrakurikuler WHERE id_siswa = ? AND tahun_pelajaran = ?");
    if (!$stmt_delete) {
        throw new Exception("Prepare statement (delete) gagal: " . $conn->error);
    }
    $stmt_delete->bind_param("is", $id_siswa, $tahun_pelajaran);
    if (!$stmt_delete->execute()) {
        throw new Exception("Eksekusi (delete) gagal: " . $stmt_delete->error);
    }
    $stmt_delete->close();

    // 2. Insert new extracurriculars if any are selected (selalu menyertakan semester, nilai, deskripsi)
    if (!empty($ekskul_ids)) {
        $stmt_insert = $conn->prepare("INSERT INTO siswa_ekstrakurikuler (id_siswa, id_ekstrakurikuler, tahun_pelajaran, semester, nilai, deskripsi) VALUES (?, ?, ?, ?, ?, ?)");
        if (!$stmt_insert) {
            throw new Exception("Prepare statement (insert) gagal: " . $conn->error);
        }
        
        $seen = [];
        foreach ($ekskul_ids as $raw_ekskul) {
            $id_ekskul = (int)$raw_ekskul;
            if ($id_ekskul <= 0 || isset($seen[$id_ekskul])) continue;
            $seen[$id_ekskul] = true;

            $prev = $existing_map[$id_ekskul] ?? null;
            $sem_val = ($prev && !empty($prev['semester'])) ? (int)$prev['semester'] : $default_semester;
            $nilai_val = ($prev && isset($prev['nilai'])) ? (string)$prev['nilai'] : '';
            $desk_val = ($prev && isset($prev['deskripsi'])) ? (string)$prev['deskripsi'] : '';

            $stmt_insert->bind_param("iisiss", $id_siswa, $id_ekskul, $tahun_pelajaran, $sem_val, $nilai_val, $desk_val);
            if (!$stmt_insert->execute()) {
                throw new Exception("Eksekusi (insert) gagal untuk ekskul ID $id_ekskul: " . $stmt_insert->error);
            }
        }
        $stmt_insert->close();
    }

    // If all queries were successful, commit the transaction
    $conn->commit();
    echo json_encode(['status' => 'success', 'message' => 'Data ekstrakurikuler siswa berhasil diperbarui.']);

} catch (Exception $e) {
    // If any query fails, roll back the transaction
    $conn->rollback();
    echo json_encode(['status' => 'error', 'message' => 'Terjadi kesalahan: ' . $e->getMessage()]);
}

$conn->close();
?>