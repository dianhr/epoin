<?php
/**
 * AJAX Endpoint — Early Warning System (EWS / ML) Khusus Wali Kelas
 * Hanya mengembalikan analisis siswa dari kelas perwalian akun walas yang sedang login.
 */
date_default_timezone_set('Asia/Jakarta');
session_start();
include '../config/koneksi.php';
require_once __DIR__ . '/../includes/bk_ews_ml_helper.php';

header('Content-Type: application/json; charset=utf-8');

$level   = strtolower(trim((string)($_SESSION['level'] ?? '')));
$id_guru = (int)($_SESSION['id_guru'] ?? 0);
$id_user = (int)($_SESSION['id_user'] ?? 0);

if (!in_array($level, ['walas', 'guru'], true) || ($id_guru <= 0 && $id_user <= 0)) {
    echo json_encode(['status' => 'error', 'message' => 'Akses ditolak. Khusus Wali Kelas.']);
    exit;
}

if ($id_guru <= 0 && $id_user > 0) {
    if ($stU = @$conn->prepare("SELECT id_guru FROM tb_user WHERE id_user = ? LIMIT 1")) {
        $stU->bind_param('i', $id_user);
        if ($stU->execute() && ($ru = $stU->get_result()->fetch_assoc())) {
            $id_guru = (int)($ru['id_guru'] ?? 0);
        }
        $stU->close();
    }
}

// Resolve id_kelas perwalian milik akun ini (strict server-side scoping)
$id_kelas_walas = 0;
$nama_kelas = '';

if ($id_guru > 0) {
    if ($st = @$conn->prepare("SELECT g.id_kelas, k.nama_kelas FROM guru g LEFT JOIN tb_kelas k ON k.id_kelas = g.id_kelas WHERE g.id_guru = ? LIMIT 1")) {
        $st->bind_param('i', $id_guru);
        if ($st->execute() && ($r = $st->get_result()->fetch_assoc())) {
            $id_kelas_walas = (int)($r['id_kelas'] ?? 0);
            $nama_kelas = (string)($r['nama_kelas'] ?? '');
        }
        $st->close();
    }
    if ($id_kelas_walas <= 0 && bk_ews_table_exists($conn, 'tb_walas')) {
        if ($st2 = @$conn->prepare("SELECT w.id_kelas, k.nama_kelas FROM tb_walas w LEFT JOIN tb_kelas k ON k.id_kelas = w.id_kelas WHERE w.id_guru = ? LIMIT 1")) {
            $st2->bind_param('i', $id_guru);
            if ($st2->execute() && ($r2 = $st2->get_result()->fetch_assoc())) {
                $id_kelas_walas = (int)($r2['id_kelas'] ?? 0);
                $nama_kelas = (string)($r2['nama_kelas'] ?? '');
            }
            $st2->close();
        }
    }
}

if ($id_kelas_walas <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Akun ini tidak terdaftar sebagai Wali Kelas aktif.']);
    exit;
}

if (isset($_GET['action']) && $_GET['action'] === 'train_ews_model') {
    $trainedBy = trim((string)($_SESSION['nama_user'] ?? ($_SESSION['username'] ?? 'Wali Kelas')));
    $resTrain = bk_ews_train_model($conn, $trainedBy);
    echo json_encode($resTrain, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$ews = bk_ews_analyze($conn, ['id_kelas' => $id_kelas_walas]);

echo json_encode([
    'status'     => 'success',
    'id_kelas'   => $id_kelas_walas,
    'nama_kelas' => $nama_kelas,
    'summary'    => $ews['summary'] ?? [],
    'items'      => $ews['items'] ?? [],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
