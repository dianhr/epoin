<?php
session_start();
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/kokurikuler_db.php';

header('Content-Type: application/json; charset=utf-8');

$level = strtolower(trim((string)($_SESSION['level'] ?? '')));
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !in_array($level, ['guru', 'walas', 'admin'], true)) {
    echo json_encode(['status' => 'error', 'message' => 'Akses ditolak. Silakan login kembali.']);
    exit;
}

kokurikuler_ensure_tables($conn);

$action = trim((string)($_POST['action'] ?? 'simpan'));
$id_guru = isset($_SESSION['id_guru']) ? (int)$_SESSION['id_guru'] : 0;

if ($action === 'hapus') {
    $id_row = (int)($_POST['id'] ?? 0);
    if ($id_row <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'ID data tidak valid.']);
        exit;
    }
    $st = $conn->prepare("DELETE FROM siswa_kokurikuler WHERE id = ?");
    if (!$st) {
        echo json_encode(['status' => 'error', 'message' => 'Gagal menyiapkan query hapus: ' . $conn->error]);
        exit;
    }
    $st->bind_param('i', $id_row);
    if ($st->execute()) {
        $st->close();
        echo json_encode(['status' => 'success', 'message' => 'Data kokurikuler siswa berhasil dihapus.']);
    } else {
        $err = $st->error;
        $st->close();
        echo json_encode(['status' => 'error', 'message' => 'Gagal menghapus data: ' . $err]);
    }
    exit;
}

if ($action === 'terapkan_kelas') {
    $id_kelas = (int)($_POST['id_kelas'] ?? 0);
    $id_kokurikuler = (int)($_POST['id_kokurikuler'] ?? 0);
    $tahun_pelajaran = trim((string)($_POST['tahun_pelajaran'] ?? ''));
    $semester = (int)($_POST['semester'] ?? 1);
    $keterangan = trim((string)($_POST['keterangan'] ?? ''));

    if ($id_kelas <= 0 || $id_kokurikuler <= 0 || $tahun_pelajaran === '' || $semester <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Data tidak lengkap. Pilih kegiatan, tahun pelajaran, dan semester.']);
        exit;
    }

    $siswa_ids = [];
    $stS = $conn->prepare("SELECT id_siswa FROM tb_siswa WHERE id_kelas = ?");
    if ($stS) {
        $stS->bind_param('i', $id_kelas);
        $stS->execute();
        $resS = $stS->get_result();
        while ($rs = $resS->fetch_assoc()) $siswa_ids[] = (int)$rs['id_siswa'];
        $stS->close();
    }
    if (empty($siswa_ids)) {
        echo json_encode(['status' => 'error', 'message' => 'Tidak ada siswa pada kelas ini.']);
        exit;
    }

    $conn->begin_transaction();
    try {
        $stIns = $conn->prepare("
            INSERT INTO siswa_kokurikuler (id_siswa, id_kokurikuler, tahun_pelajaran, semester, keterangan, id_guru)
            VALUES (?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE keterangan = VALUES(keterangan), id_guru = VALUES(id_guru)
        ");
        if (!$stIns) throw new Exception($conn->error);

        $count = 0;
        foreach ($siswa_ids as $sid) {
            $stIns->bind_param('iisisi', $sid, $id_kokurikuler, $tahun_pelajaran, $semester, $keterangan, $id_guru);
            if ($stIns->execute()) $count++;
        }
        $stIns->close();
        $conn->commit();
        echo json_encode(['status' => 'success', 'message' => "Kokurikuler berhasil diterapkan ke {$count} siswa di kelas ini."]);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['status' => 'error', 'message' => 'Gagal menerapkan ke kelas: ' . $e->getMessage()]);
    }
    exit;
}

if ($action === 'edit') {
    $edit_id = (int)($_POST['edit_id'] ?? 0);
    $id_kokurikuler = (int)($_POST['id_kokurikuler'] ?? 0);
    $tahun_pelajaran = trim((string)($_POST['tahun_pelajaran'] ?? ''));
    $semester = (int)($_POST['semester'] ?? 1);
    $keterangan = trim((string)($_POST['keterangan'] ?? ''));

    if ($edit_id <= 0 || $id_kokurikuler <= 0 || $tahun_pelajaran === '' || $semester <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Data edit tidak lengkap. Pastikan kegiatan, tahun pelajaran, dan semester terisi.']);
        exit;
    }

    $st = $conn->prepare("
        UPDATE siswa_kokurikuler
        SET id_kokurikuler = ?, tahun_pelajaran = ?, semester = ?, keterangan = ?, id_guru = ?
        WHERE id = ?
    ");
    if (!$st) {
        echo json_encode(['status' => 'error', 'message' => 'Gagal menyiapkan query edit: ' . $conn->error]);
        exit;
    }
    $st->bind_param('isisii', $id_kokurikuler, $tahun_pelajaran, $semester, $keterangan, $id_guru, $edit_id);
    if ($st->execute()) {
        $st->close();
        echo json_encode(['status' => 'success', 'message' => 'Data kokurikuler siswa berhasil diperbarui.']);
    } else {
        $err = $st->error;
        $st->close();
        echo json_encode(['status' => 'error', 'message' => 'Gagal memperbarui kokurikuler: ' . $err]);
    }
    exit;
}

// Default: simpan 1 siswa
$id_siswa = (int)($_POST['id_siswa'] ?? 0);
$id_kokurikuler = (int)($_POST['id_kokurikuler'] ?? 0);
$tahun_pelajaran = trim((string)($_POST['tahun_pelajaran'] ?? ''));
$semester = (int)($_POST['semester'] ?? 1);
$keterangan = trim((string)($_POST['keterangan'] ?? ''));

if ($id_siswa <= 0 || $id_kokurikuler <= 0 || $tahun_pelajaran === '' || $semester <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Data tidak lengkap. Pastikan siswa, kegiatan kokurikuler, tahun pelajaran, dan semester terisi.']);
    exit;
}

$st = $conn->prepare("
    INSERT INTO siswa_kokurikuler (id_siswa, id_kokurikuler, tahun_pelajaran, semester, keterangan, id_guru)
    VALUES (?, ?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE keterangan = VALUES(keterangan), id_guru = VALUES(id_guru)
");
if (!$st) {
    echo json_encode(['status' => 'error', 'message' => 'Gagal menyiapkan query simpan: ' . $conn->error]);
    exit;
}
$st->bind_param('iisisi', $id_siswa, $id_kokurikuler, $tahun_pelajaran, $semester, $keterangan, $id_guru);
if ($st->execute()) {
    $st->close();
    echo json_encode(['status' => 'success', 'message' => 'Data kokurikuler siswa berhasil disimpan.']);
} else {
    $err = $st->error;
    $st->close();
    echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan kokurikuler: ' . $err]);
}
