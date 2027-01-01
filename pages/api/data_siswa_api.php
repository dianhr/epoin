<?php
/**
 * SPA Modular JSON API untuk Manajemen Data Siswa (Admin)
 * Mendukung: list (filter, search, pagination, KPI), generate_user, reset_siswa, bulk_generate, bulk_delete.
 */
date_default_timezone_set('Asia/Jakarta');
session_start();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    http_response_code(401);
    echo json_encode(['status' => 'unauthorized', 'message' => 'Akses ditolak. Khusus administrator.']);
    exit;
}

require_once __DIR__ . '/../../config/koneksi.php';

if (empty($_SESSION['csrf_data_siswa'])) {
    $_SESSION['csrf_data_siswa'] = bin2hex(random_bytes(16));
}
$csrf_token = $_SESSION['csrf_data_siswa'];

$action = trim((string)($_REQUEST['action'] ?? 'list'));

// =========================================================================
// POST ACTIONS (DILINDUNGI CSRF)
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedCsrf = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrf_token, $postedCsrf)) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Token keamanan tidak valid. Muat ulang halaman.']);
        exit;
    }

    // 1. GENERATE USER SINGLE
    if ($action === 'generate_user') {
        $id_siswa = (int)($_POST['id_siswa'] ?? 0);
        if ($id_siswa <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'ID siswa tidak valid.']);
            exit;
        }
        $cek = $conn->prepare("SELECT level, username FROM tb_user WHERE id_siswa = ? LIMIT 1");
        $cek->bind_param('i', $id_siswa);
        $cek->execute();
        $ex = $cek->get_result()->fetch_assoc();
        $cek->close();

        if ($ex) {
            $msg = ($ex['level'] === 'km')
                ? 'Siswa ini sudah memiliki akun sebagai KM (' . $ex['username'] . ').'
                : 'Siswa ini sudah memiliki akun siswa (' . $ex['username'] . ').';
            echo json_encode(['status' => 'warning', 'message' => $msg]);
            exit;
        }

        $stS = $conn->prepare("SELECT nama_siswa, nis FROM tb_siswa WHERE id_siswa = ? LIMIT 1");
        $stS->bind_param('i', $id_siswa);
        $stS->execute();
        $siswa = $stS->get_result()->fetch_assoc();
        $stS->close();

        if (!$siswa) {
            echo json_encode(['status' => 'error', 'message' => 'Data siswa tidak ditemukan.']);
            exit;
        }

        $nisClean = trim((string)($siswa['nis'] ?? ''));
        $username = $nisClean !== '' ? $nisClean : ('siswa' . $id_siswa);
        $origU = $username;
        $cnt = 1;
        $stCekU = $conn->prepare("SELECT id_user FROM tb_user WHERE username = ? LIMIT 1");
        while ($stCekU) {
            $stCekU->bind_param('s', $username);
            $stCekU->execute();
            if ($stCekU->get_result()->num_rows === 0) break;
            $username = $origU . $cnt++;
        }
        if ($stCekU) $stCekU->close();

        $password = 'siswa' . substr($nisClean !== '' ? $nisClean : (string)$id_siswa, -3);
        $hashed = password_hash($password, PASSWORD_DEFAULT);

        $stIns = $conn->prepare("INSERT INTO tb_user (username, password, level, id_siswa, nama_user) VALUES (?, ?, 'siswa', ?, ?)");
        $stIns->bind_param('ssis', $username, $hashed, $id_siswa, $siswa['nama_siswa']);
        if ($stIns->execute()) {
            echo json_encode([
                'status'  => 'success',
                'message' => "Akun berhasil dibuat! Username: {$username}, Password: {$password}",
            ]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Gagal membuat akun: ' . $stIns->error]);
        }
        $stIns->close();
        exit;
    }

    // 2. RESET AKUN SISWA
    if ($action === 'reset_siswa') {
        $id_siswa = (int)($_POST['id_siswa'] ?? 0);
        if ($id_siswa <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'ID siswa tidak valid.']);
            exit;
        }
        $stC = $conn->prepare("SELECT u.id_user, u.username, s.nama_siswa FROM tb_user u LEFT JOIN tb_siswa s ON s.id_siswa = u.id_siswa WHERE u.id_siswa = ? LIMIT 1");
        $stC->bind_param('i', $id_siswa);
        $stC->execute();
        $uRow = $stC->get_result()->fetch_assoc();
        $stC->close();

        if (!$uRow) {
            echo json_encode(['status' => 'info', 'message' => 'Siswa ini belum memiliki akun yang perlu direset.']);
            exit;
        }

        $stD = $conn->prepare("DELETE FROM tb_user WHERE id_siswa = ?");
        $stD->bind_param('i', $id_siswa);
        if ($stD->execute()) {
            echo json_encode([
                'status'  => 'success',
                'message' => 'Akun siswa ' . ($uRow['nama_siswa'] ?? '') . ' (' . ($uRow['username'] ?? '-') . ') berhasil direset.',
            ]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Gagal mereset akun: ' . $stD->error]);
        }
        $stD->close();
        exit;
    }

    // 3. BULK GENERATE AKUN SISWA
    if ($action === 'bulk_generate') {
        $rawIds = $_POST['ids'] ?? [];
        if (!is_array($rawIds)) $rawIds = [];
        $ids = array_values(array_unique(array_filter(array_map('intval', $rawIds), fn($v) => $v > 0)));
        if (empty($ids)) {
            echo json_encode(['status' => 'warning', 'message' => 'Pilih minimal 1 siswa terlebih dahulu.']);
            exit;
        }

        $ok = 0; $skipKm = 0; $skipAda = 0;
        $stCek  = $conn->prepare("SELECT level FROM tb_user WHERE id_siswa = ? LIMIT 1");
        $stS    = $conn->prepare("SELECT nama_siswa, nis FROM tb_siswa WHERE id_siswa = ? LIMIT 1");
        $stCekU = $conn->prepare("SELECT id_user FROM tb_user WHERE username = ? LIMIT 1");
        $stIns  = $conn->prepare("INSERT INTO tb_user (username, password, level, id_siswa, nama_user) VALUES (?, ?, 'siswa', ?, ?)");

        foreach ($ids as $sid) {
            $stCek->bind_param('i', $sid);
            $stCek->execute();
            $ex = $stCek->get_result()->fetch_assoc();
            if ($ex) {
                if ($ex['level'] === 'km') $skipKm++; else $skipAda++;
                continue;
            }
            $stS->bind_param('i', $sid);
            $stS->execute();
            $sw = $stS->get_result()->fetch_assoc();
            if (!$sw) continue;

            $nisClean = trim((string)($sw['nis'] ?? ''));
            $username = $nisClean !== '' ? $nisClean : ('siswa' . $sid);
            $origU = $username; $cnt = 1;
            while (true) {
                $stCekU->bind_param('s', $username);
                $stCekU->execute();
                if ($stCekU->get_result()->num_rows === 0) break;
                $username = $origU . $cnt++;
            }
            $password = 'siswa' . substr($nisClean !== '' ? $nisClean : (string)$sid, -3);
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $stIns->bind_param('ssis', $username, $hashed, $sid, $sw['nama_siswa']);
            if ($stIns->execute()) $ok++;
        }
        $stCek->close(); $stS->close(); $stCekU->close(); $stIns->close();

        $msg = "Bulk Generate selesai: {$ok} akun baru dibuat.";
        if ($skipKm > 0 || $skipAda > 0) {
            $msg .= " Dilewati: {$skipKm} KM, {$skipAda} sudah punya akun.";
        }
        echo json_encode(['status' => $ok > 0 ? 'success' : 'info', 'message' => $msg]);
        exit;
    }

    // 4. BULK HAPUS / SINGLE HAPUS SISWA
    if ($action === 'bulk_delete') {
        $rawIds = $_POST['ids'] ?? [];
        if (!is_array($rawIds)) $rawIds = [];
        $ids = array_values(array_unique(array_filter(array_map('intval', $rawIds), fn($v) => $v > 0)));
        if (empty($ids)) {
            echo json_encode(['status' => 'warning', 'message' => 'Pilih minimal 1 siswa yang akan dihapus.']);
            exit;
        }
        $in = implode(',', $ids);
        @$conn->query("DELETE FROM tb_user WHERE id_siswa IN ({$in})");
        @$conn->query("DELETE FROM tb_kelas_km WHERE id_siswa IN ({$in})");
        if ($conn->query("DELETE FROM tb_siswa WHERE id_siswa IN ({$in})")) {
            $delCnt = (int)$conn->affected_rows;
            echo json_encode(['status' => 'success', 'message' => "{$delCnt} data siswa berhasil dihapus."]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Gagal menghapus siswa: ' . $conn->error]);
        }
        exit;
    }

    echo json_encode(['status' => 'error', 'message' => 'Aksi tidak dikenal.']);
    exit;
}

// =========================================================================
// GET: LIST DATA SISWA (FILTER + SEARCH + PAGINATION + KPI)
// =========================================================================
$limit          = isset($_GET['limit']) ? min(max(10, (int)$_GET['limit']), 200) : 25;
$page           = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$filter_kelas   = isset($_GET['filter_kelas']) ? (int)$_GET['filter_kelas'] : 0;
$filter_tingkat = trim((string)($_GET['filter_tingkat'] ?? ''));
$filter_jurusan = isset($_GET['filter_jurusan']) ? (int)$_GET['filter_jurusan'] : 0;
$filter_akun    = trim((string)($_GET['filter_akun'] ?? ''));
$search_q       = trim((string)($_GET['q'] ?? ''));

$params = [];
$types = '';
$where = [];
$need_kelas_join = ($filter_jurusan > 0 || $filter_tingkat !== '');

if ($filter_kelas > 0) {
    $where[] = "s.id_kelas = ?";
    $params[] = $filter_kelas;
    $types .= 'i';
} elseif ($filter_jurusan > 0) {
    $where[] = "k.id_jurusan = ?";
    $params[] = $filter_jurusan;
    $types .= 'i';
}

if ($filter_tingkat !== '') {
    $where[] = "k.nama_kelas LIKE ?";
    $params[] = $filter_tingkat . '%';
    $types .= 's';
}

if ($filter_akun === 'punya') {
    $where[] = "EXISTS (SELECT 1 FROM tb_user u2 WHERE u2.id_siswa = s.id_siswa)";
} elseif ($filter_akun === 'belum') {
    $where[] = "NOT EXISTS (SELECT 1 FROM tb_user u2 WHERE u2.id_siswa = s.id_siswa)";
} elseif ($filter_akun === 'foto') {
    $where[] = "(s.foto_siswa IS NOT NULL AND s.foto_siswa != '')";
} elseif ($filter_akun === 'tanpa_foto') {
    $where[] = "(s.foto_siswa IS NULL OR s.foto_siswa = '')";
}

if ($search_q !== '') {
    $where[] = "(s.nama_siswa LIKE ? OR s.nis LIKE ? OR COALESCE(s.nisn,'') LIKE ?)";
    $lk = '%' . $search_q . '%';
    array_push($params, $lk, $lk, $lk);
    $types .= 'sss';
}

$whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

// Total filtered
$countFrom = $need_kelas_join
    ? "FROM tb_siswa s LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas"
    : "FROM tb_siswa s";
$stTot = $conn->prepare("SELECT COUNT(*) AS total {$countFrom} {$whereSql}");
if ($types !== '') $stTot->bind_param($types, ...$params);
$stTot->execute();
$totalData = (int)($stTot->get_result()->fetch_assoc()['total'] ?? 0);
$stTot->close();

$totalPages = max(1, (int)ceil($totalData / $limit));
if ($page > $totalPages) $page = $totalPages;
$offset = ($page - 1) * $limit;

// Rows untuk halaman aktif
$sqlData = "
    SELECT s.id_siswa, s.nis, s.nisn AS nisn_siswa, s.nama_siswa, s.id_kelas, s.agama, s.foto_siswa, k.nama_kelas
    FROM tb_siswa s
    LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
    {$whereSql}
    ORDER BY k.nama_kelas ASC, s.nama_siswa ASC
    LIMIT ? OFFSET ?
";
$stData = $conn->prepare($sqlData);
$dParams = $params;
$dParams[] = $limit;
$dParams[] = $offset;
$dTypes = $types . 'ii';
$stData->bind_param($dTypes, ...$dParams);
$stData->execute();
$resData = $stData->get_result();

$rowsMap = [];
$pageIds = [];
$nisNeedDapodik = [];
while ($r = $resData->fetch_assoc()) {
    $sid = (int)$r['id_siswa'];
    $fotoRaw = trim((string)($r['foto_siswa'] ?? ''));
    $fotoClean = $fotoRaw !== '' ? ltrim(str_replace('\\', '/', $fotoRaw), '/') : '';
    $fullFotoUrl = '';
    $thumbUrl = '';
    if ($fotoClean !== '') {
        $fullFotoUrl = (strpos($fotoClean, '/') !== false) ? ('../' . $fotoClean) : ('../uploads/siswa/' . $fotoClean);
        $thumbUrl = 'api/siswa_thumb.php?f=' . rawurlencode($fotoClean);
    }

    $nisn = trim((string)($r['nisn_siswa'] ?? ''));
    $rowsMap[$sid] = [
        'id_siswa'   => $sid,
        'nis'        => (string)($r['nis'] ?? ''),
        'nisn'       => $nisn,
        'nama_siswa' => (string)($r['nama_siswa'] ?? ''),
        'id_kelas'   => (int)($r['id_kelas'] ?? 0),
        'nama_kelas' => (string)($r['nama_kelas'] ?? '-'),
        'agama'      => ucfirst((string)($r['agama'] ?: 'islam')),
        'is_km'      => false,
        'username'   => '',
        'level'      => '',
        'has_foto'   => ($fotoClean !== ''),
        'thumb_url'  => $thumbUrl,
        'foto_url'   => $fullFotoUrl,
    ];
    $pageIds[] = $sid;
    if ($nisn === '' && !empty($r['nis'])) {
        $nisNeedDapodik[] = trim((string)$r['nis']);
    }
}
$stData->close();

if (!empty($pageIds)) {
    $inIds = implode(',', $pageIds);
    if ($rU = @$conn->query("SELECT id_siswa, username, level FROM tb_user WHERE id_siswa IN ({$inIds})")) {
        while ($ru = $rU->fetch_assoc()) {
            $sid = (int)$ru['id_siswa'];
            if (isset($rowsMap[$sid])) {
                $rowsMap[$sid]['username'] = (string)($ru['username'] ?? '');
                $rowsMap[$sid]['level']    = strtolower(trim((string)($ru['level'] ?? '')));
            }
        }
    }
    if ($rKm = @$conn->query("SELECT DISTINCT id_siswa FROM tb_kelas_km WHERE id_siswa IN ({$inIds})")) {
        while ($rkm = $rKm->fetch_assoc()) {
            $sid = (int)$rkm['id_siswa'];
            if (isset($rowsMap[$sid])) $rowsMap[$sid]['is_km'] = true;
        }
    }
    $nisNeedDapodik = array_values(array_unique($nisNeedDapodik));
    if (!empty($nisNeedDapodik)) {
        $escNis = array_map(fn($v) => "'" . $conn->real_escape_string($v) . "'", $nisNeedDapodik);
        $inNis = implode(',', $escNis);
        $dpMap = [];
        if ($rDp = @$conn->query("SELECT nipd, nisn FROM dapodik_siswa WHERE nipd IN ({$inNis}) AND nisn IS NOT NULL AND nisn != '' ORDER BY updated_at DESC, id_dapodik DESC")) {
            while ($rdp = $rDp->fetch_assoc()) {
                $k = trim((string)$rdp['nipd']);
                if (!isset($dpMap[$k])) $dpMap[$k] = (string)$rdp['nisn'];
            }
        }
        foreach ($rowsMap as $sid => &$sr) {
            if ($sr['nisn'] === '' && $sr['nis'] !== '' && isset($dpMap[$sr['nis']])) {
                $sr['nisn'] = $dpMap[$sr['nis']];
            }
        }
        unset($sr);
    }
}

// KPI ringan global
$kpi = ['total_siswa' => 0, 'punya_akun' => 0, 'punya_foto' => 0, 'total_km' => 0];
if ($r = @$conn->query("SELECT COUNT(*) AS tot, SUM(CASE WHEN foto_siswa IS NOT NULL AND foto_siswa != '' THEN 1 ELSE 0 END) AS foto FROM tb_siswa")) {
    if ($rw = $r->fetch_assoc()) {
        $kpi['total_siswa'] = (int)($rw['tot'] ?? 0);
        $kpi['punya_foto']  = (int)($rw['foto'] ?? 0);
    }
}
if ($r = @$conn->query("SELECT COUNT(DISTINCT id_siswa) AS akun, SUM(CASE WHEN LOWER(level)='km' THEN 1 ELSE 0 END) AS km FROM tb_user WHERE id_siswa IS NOT NULL AND id_siswa > 0")) {
    if ($rw = $r->fetch_assoc()) {
        $kpi['punya_akun'] = (int)($rw['akun'] ?? 0);
        $kpi['total_km']   = (int)($rw['km'] ?? 0);
    }
}

echo json_encode([
    'status'     => 'success',
    'kpi'        => $kpi,
    'rows'       => array_values($rowsMap),
    'pagination' => [
        'page'        => $page,
        'limit'       => $limit,
        'offset'      => $offset,
        'total'       => $totalData,
        'total_pages' => $totalPages,
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
