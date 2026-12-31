<?php
session_start();
include '../../config/koneksi.php';
include __DIR__ . '/_init.php';

header('Content-Type: application/json; charset=utf-8');
satgas_ensure_tables($conn);

$level = strtolower(trim((string)($_SESSION['level'] ?? '')));
$is_manager = in_array($level, ['admin', 'bk', 'kesiswaan', 'wakasek_kesiswaan', 'wakasek kesiswaan', 'waka_kesiswaan'], true);
$id_siswa_login = (int)($_SESSION['siswa_id'] ?? $_SESSION['id_siswa'] ?? 0);
$satgas_member = $id_siswa_login > 0 ? satgas_is_student_member($conn, $id_siswa_login) : null;

if (!$is_manager && !$satgas_member) {
    echo json_encode(['status' => 'error', 'message' => 'Akses ditolak. Khusus Admin, BK, atau Anggota Satgas aktif.']);
    exit;
}

$action = $_REQUEST['action'] ?? '';

if ($action === 'cari_siswa') {
    $q = trim((string)($_GET['q'] ?? ''));
    $id_kelas = isset($_GET['id_kelas']) ? (int)$_GET['id_kelas'] : 0;

    $where = [];
    $params = [];
    $types = '';

    if ($q !== '') {
        $where[] = "(s.nama_siswa LIKE ? OR s.nis LIKE ? OR s.nisn LIKE ?)";
        $like = '%' . $q . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $types .= 'sss';
    }
    if ($id_kelas > 0) {
        $where[] = "s.id_kelas = ?";
        $params[] = $id_kelas;
        $types .= 'i';
    }

    $whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';
    $sql = "
        SELECT s.id_siswa, s.nama_siswa, s.nis, s.foto_siswa, k.nama_kelas, j.nama_jurusan
        FROM tb_siswa s
        LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
        LEFT JOIN jurusan j ON j.id_jurusan = k.id_jurusan
        $whereSql
        ORDER BY k.nama_kelas ASC, s.nama_siswa ASC
        LIMIT 40
    ";

    $root_dir = dirname(__DIR__, 2);
    $rows = [];
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        if ($types !== '') {
            $stmt->bind_param($types, ...$params);
        }
        if ($stmt->execute()) {
            $res = $stmt->get_result();
            while ($r = $res->fetch_assoc()) {
                $foto_rel = '';
                $raw = trim((string)($r['foto_siswa'] ?? ''));
                if ($raw !== '') {
                    $clean = ltrim(str_replace('\\', '/', $raw), '/');
                    $cands = [$clean, 'uploads/foto_siswa/' . basename($clean), 'uploads/siswa/' . basename($clean)];
                    foreach ($cands as $c) {
                        if (is_file($root_dir . '/' . $c)) {
                            $foto_rel = $c;
                            break;
                        }
                    }
                }
                $r['foto_rel'] = $foto_rel;
                $rows[] = $r;
            }
        }
        $stmt->close();
    }

    echo json_encode(['status' => 'success', 'data' => $rows]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'verifikasi_log') {
    if (!$is_manager) {
        echo json_encode(['status' => 'error', 'message' => 'Hanya Admin atau Guru BK yang dapat memverifikasi laporan Satgas.']);
        exit;
    }

    $id_log = isset($_POST['id_log']) ? (int)$_POST['id_log'] : 0;
    $status_baru = $_POST['status_verifikasi'] ?? 'terverifikasi';
    if (!in_array($status_baru, ['terverifikasi', 'dibatalkan'], true) || $id_log <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Parameter verifikasi tidak valid.']);
        exit;
    }

    $stmt_get = $conn->prepare("SELECT * FROM satgas_pelanggaran WHERE id_log = ? LIMIT 1");
    $stmt_get->bind_param('i', $id_log);
    $stmt_get->execute();
    $log = $stmt_get->get_result()->fetch_assoc();
    $stmt_get->close();

    if (!$log) {
        echo json_encode(['status' => 'error', 'message' => 'Data laporan pelanggaran tidak ditemukan.']);
        exit;
    }

    $verifikator = trim((string)($_SESSION['nama_user'] ?? ucfirst($level)));
    $now = date('Y-m-d H:i:s');

    $conn->begin_transaction();
    try {
        // Jika dibatalkan dan sebelumnya belum dibatalkan, hapus poin terkait & kurangi catatan_pelanggaran
        if ($status_baru === 'dibatalkan' && $log['status_verifikasi'] !== 'dibatalkan') {
            $id_poin = (int)($log['id_poin'] ?? 0);
            $poin_val = (int)($log['poin'] ?? 0);
            $id_pelanggar = (int)($log['id_siswa_pelanggar'] ?? 0);

            if ($id_poin > 0) {
                $stDelP = $conn->prepare("DELETE FROM poin WHERE id_poin = ?");
                $stDelP->bind_param('i', $id_poin);
                $stDelP->execute();
                $stDelP->close();
            }
            if ($id_pelanggar > 0 && $poin_val > 0) {
                $stDec = $conn->prepare("UPDATE tb_siswa SET catatan_pelanggaran = GREATEST(0, COALESCE(catatan_pelanggaran, 0) - ?) WHERE id_siswa = ?");
                $stDec->bind_param('ii', $poin_val, $id_pelanggar);
                $stDec->execute();
                $stDec->close();
            }
        }

        $stUp = $conn->prepare("
            UPDATE satgas_pelanggaran
            SET status_verifikasi = ?, verifikasi_oleh = ?, verifikasi_at = ?
            WHERE id_log = ?
        ");
        $stUp->bind_param('sssi', $status_baru, $verifikator, $now, $id_log);
        $stUp->execute();
        $stUp->close();

        $conn->commit();
        echo json_encode([
            'status' => 'success',
            'message' => $status_baru === 'dibatalkan'
                ? 'Laporan dibatalkan dan poin pelanggaran siswa telah dikembalikan.'
                : 'Laporan pelanggaran Satgas berhasil diverifikasi.',
        ]);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['status' => 'error', 'message' => 'Gagal memproses verifikasi: ' . $e->getMessage()]);
    }
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Aksi tidak dikenali.']);
