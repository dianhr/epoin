<?php
session_start();
include '../../config/koneksi.php';
include __DIR__ . '/_init.php';

header('Content-Type: application/json; charset=utf-8');

if (!kesiswaan_is_authorized()) {
    echo json_encode(['status' => 'error', 'message' => 'Akses ditolak.']);
    exit;
}

kesiswaan_ensure_tables($conn);

$action = $_REQUEST['action'] ?? '';

if ($action === 'train_ews_model') {
    require_once dirname(__DIR__, 2) . '/includes/bk_ews_ml_helper.php';
    $trainedBy = trim((string)($_SESSION['nama_user'] ?? 'Wakasek Kesiswaan'));
    $resTrain = bk_ews_train_model($conn, $trainedBy);
    echo json_encode($resTrain, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// SPA Modular Tab Loader (seluruh 9 modul kesiswaan)
if ($action === 'load_tab' || $action === 'load_ews') {
    $tab = ($action === 'load_ews') ? 'ews' : trim((string)($_GET['tab'] ?? 'ews'));
    if ($tab === 'beranda') {
        $tab = 'ews';
    }
    $allowedTabs = ['ews', 'guru', 'siswa', 'osis', 'mpk', 'satgas', 'kegiatan', 'pelanggaran', 'ekstra', 'saran', 'pantun'];
    if (!in_array($tab, $allowedTabs, true)) {
        echo json_encode(['status' => 'error', 'message' => 'Modul tidak valid.']);
        exit;
    }

    $ks_load_tabs = [$tab];
    require __DIR__ . '/api/data_loader.php';

    $modFile = __DIR__ . '/modules/tab_' . $tab . '.php';
    if (!is_file($modFile)) {
        echo json_encode(['status' => 'error', 'message' => 'File modul tidak ditemukan.']);
        exit;
    }

    ob_start();
    include $modFile;
    $html = ob_get_clean();

    echo json_encode([
        'status' => 'success',
        'tab'    => $tab,
        'html'   => $html,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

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
        SELECT s.id_siswa, s.nama_siswa, s.nis, k.nama_kelas, j.nama_jurusan
        FROM tb_siswa s
        LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
        LEFT JOIN jurusan j ON j.id_jurusan = k.id_jurusan
        $whereSql
        ORDER BY k.nama_kelas ASC, s.nama_siswa ASC
        LIMIT 40
    ";

    $rows = [];
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        if ($types !== '') {
            $stmt->bind_param($types, ...$params);
        }
        if ($stmt->execute()) {
            $res = $stmt->get_result();
            while ($r = $res->fetch_assoc()) {
                $rows[] = $r;
            }
        }
        $stmt->close();
    }

    echo json_encode(['status' => 'success', 'data' => $rows]);
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Aksi tidak dikenali.']);
