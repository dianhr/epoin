<?php
/**
 * Satgas Kedisiplinan SPA Endpoint — Lazy-load Tab HTML + JSON CRUD API
 */
require_once __DIR__ . '/api/bootstrap.php';

$action = trim((string)($_REQUEST['action'] ?? ''));

// 1. Lazy-load Tab HTML (SPA Modular)
if ($action === 'load_tab') {
    header('Content-Type: text/html; charset=utf-8');
    $sg_load_tabs = [$active_tab];
    require __DIR__ . '/api/data_loader.php';
    $modFile = __DIR__ . '/modules/tab_' . $active_tab . '.php';
    if (is_file($modFile)) {
        require $modFile;
    } else {
        echo '<div class="alert alert-warning rounded-4">Modul tidak ditemukan.</div>';
    }
    exit;
}

header('Content-Type: application/json; charset=utf-8');

// 2. Cari Siswa (Autocomplete)
if ($action === 'cari_siswa') {
    $q = trim((string)($_GET['q'] ?? ''));
    $id_kelas = isset($_GET['id_kelas']) ? (int)$_GET['id_kelas'] : 0;

    $where = [];
    $params = [];
    $types = '';
    if ($q !== '') {
        $where[] = "(s.nama_siswa LIKE ? OR s.nis LIKE ? OR s.nisn LIKE ?)";
        $like = '%' . $q . '%';
        $params[] = $like; $params[] = $like; $params[] = $like;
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
    if ($stmt = $conn->prepare($sql)) {
        if ($types !== '') $stmt->bind_param($types, ...$params);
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
    echo json_encode(['status' => 'success', 'data' => $rows], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Method tidak diizinkan.']);
    exit;
}

// Validasi CSRF token untuk semua aksi POST
$posted_csrf = trim((string)($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
if ($posted_csrf === '' || !hash_equals($sg_csrf_token, $posted_csrf)) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Token keamanan tidak valid atau kedaluwarsa. Muat ulang halaman lalu coba lagi.']);
    exit;
}

// 3. Catat Pelanggaran Siswa (Multi-item + Kamera HP)
if ($action === 'catat_pelanggaran') {
    $id_pelanggar = (int)($_POST['id_siswa_pelanggar'] ?? 0);
    $tanggal = trim((string)($_POST['tanggal'] ?? $today));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) $tanggal = $today;
    $waktu = trim((string)($_POST['waktu'] ?? date('H:i')));
    if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $waktu)) $waktu = date('H:i:s');
    elseif (strlen($waktu) === 5) $waktu .= ':00';

    $lokasi   = trim((string)($_POST['lokasi'] ?? ''));
    $catatan  = trim((string)($_POST['catatan_kejadian'] ?? ''));
    $foto_b64 = trim((string)($_POST['foto_bukti_base64'] ?? ''));

    $ket_items  = isset($_POST['keterangan_item']) && is_array($_POST['keterangan_item']) ? $_POST['keterangan_item'] : [];
    $poin_items = isset($_POST['poin_item']) && is_array($_POST['poin_item']) ? $_POST['poin_item'] : [];
    $valid_items = [];
    foreach ($ket_items as $idx => $kv) {
        $kc = trim((string)$kv);
        $pc = max(0, (int)($poin_items[$idx] ?? 0));
        if ($kc !== '') {
            if (!$is_manager) {
                $pc = satgas_resolve_bobot($conn, $kc, $pc);
            }
            $valid_items[] = ['keterangan' => $kc, 'poin' => $pc];
        }
    }
    if (empty($valid_items) && trim((string)($_POST['keterangan'] ?? '')) !== '') {
        $kc_fb = trim((string)$_POST['keterangan']);
        $pc_fb = max(0, (int)($_POST['poin'] ?? 0));
        if (!$is_manager) {
            $pc_fb = satgas_resolve_bobot($conn, $kc_fb, $pc_fb);
        }
        $valid_items[] = ['keterangan' => $kc_fb, 'poin' => $pc_fb];
    }

    if ($id_pelanggar <= 0 || empty($valid_items)) {
        echo json_encode(['status' => 'error', 'message' => 'Siswa pelanggar dan minimal 1 item jenis pelanggaran wajib diisi.']);
        exit;
    }
    if ($lokasi === '') {
        echo json_encode(['status' => 'error', 'message' => 'Tempat / lokasi kejadian wajib diisi.']);
        exit;
    }
    if (!$is_manager && $foto_b64 === '') {
        echo json_encode(['status' => 'error', 'message' => 'Foto bukti wajib diambil langsung melalui kamera HP.']);
        exit;
    }
    if (!$is_manager && $id_pelanggar === $id_siswa_login) {
        echo json_encode(['status' => 'error', 'message' => 'Anda tidak dapat mencatat pelanggaran untuk diri sendiri.']);
        exit;
    }

    $upload = satgas_save_bukti_photo($foto_b64, $id_pelanggar, dirname(__DIR__, 2));
    if (!$upload['ok']) {
        echo json_encode(['status' => 'error', 'message' => $upload['error']]);
        exit;
    }

    $foto_path = $upload['path'];
    $conn->begin_transaction();
    try {
        $id_satgas_pencatat = $is_manager ? 0 : $id_siswa_login;
        $status_ver = $is_manager ? 'terverifikasi' : 'tercatat';
        $ver_oleh   = $is_manager ? $nama_aktor : null;
        $ver_at     = $is_manager ? date('Y-m-d H:i:s') : null;
        $total_poin_added = 0;

        $stP = $conn->prepare("INSERT INTO poin (id_siswa, keterangan, poin, tanggal) VALUES (?, ?, ?, ?)");
        $stL = $conn->prepare("
            INSERT INTO satgas_pelanggaran
                (id_poin, id_siswa_pelanggar, id_siswa_satgas, nama_pencatat, keterangan, poin, tanggal, waktu, lokasi, catatan_kejadian, foto_bukti, status_verifikasi, verifikasi_oleh, verifikasi_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        if (!$stP || !$stL) throw new Exception('Gagal mempersiapkan penyimpanan pelanggaran.');

        foreach ($valid_items as $it) {
            $ket_poin = '[Satgas] ' . $it['keterangan'];
            $p_val = (int)$it['poin'];
            $stP->bind_param('isis', $id_pelanggar, $ket_poin, $p_val, $tanggal);
            if (!$stP->execute()) throw new Exception($stP->error);
            $new_id_poin = (int)$conn->insert_id;

            $stL->bind_param(
                'iiississssssss',
                $new_id_poin, $id_pelanggar, $id_satgas_pencatat, $nama_aktor,
                $it['keterangan'], $p_val, $tanggal, $waktu, $lokasi, $catatan,
                $foto_path, $status_ver, $ver_oleh, $ver_at
            );
            if (!$stL->execute()) throw new Exception($stL->error);
            $total_poin_added += $p_val;
        }
        $stP->close();
        $stL->close();

        if ($total_poin_added > 0) {
            if ($stU = $conn->prepare("UPDATE tb_siswa SET catatan_pelanggaran = COALESCE(catatan_pelanggaran, 0) + ? WHERE id_siswa = ?")) {
                $stU->bind_param('ii', $total_poin_added, $id_pelanggar);
                $stU->execute();
                $stU->close();
            }
        }

        $conn->commit();
        echo json_encode([
            'status' => 'success',
            'message' => count($valid_items) . ' item pelanggaran (Total +' . $total_poin_added . ' poin) berhasil dicatat dan masuk ke sistem poin.',
        ], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        $conn->rollback();
        if (!empty($foto_path)) {
            $abs_foto = dirname(__DIR__, 2) . '/' . ltrim($foto_path, '/');
            if (is_file($abs_foto)) {
                @unlink($abs_foto);
            }
        }
        echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan pencatatan: ' . $e->getMessage()]);
    }
    exit;
}

// 4. Verifikasi / Batalkan Log Pelanggaran (Manager Only)
if ($action === 'verifikasi_log') {
    if (!$is_manager) {
        echo json_encode(['status' => 'error', 'message' => 'Hanya Admin, BK, atau Kesiswaan yang dapat memverifikasi laporan Satgas.']);
        exit;
    }
    $id_log = (int)($_POST['id_log'] ?? 0);
    $status_baru = $_POST['status_verifikasi'] ?? 'terverifikasi';
    if (!in_array($status_baru, ['terverifikasi', 'dibatalkan'], true) || $id_log <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Parameter verifikasi tidak valid.']);
        exit;
    }

    $stGet = $conn->prepare("SELECT * FROM satgas_pelanggaran WHERE id_log = ? LIMIT 1");
    $stGet->bind_param('i', $id_log);
    $stGet->execute();
    $log = $stGet->get_result()->fetch_assoc();
    $stGet->close();

    if (!$log) {
        echo json_encode(['status' => 'error', 'message' => 'Data laporan pelanggaran tidak ditemukan.']);
        exit;
    }
    if ($log['status_verifikasi'] === 'dibatalkan') {
        echo json_encode(['status' => 'error', 'message' => 'Laporan yang sudah dibatalkan tidak dapat diubah statusnya lagi.']);
        exit;
    }
    if ($log['status_verifikasi'] === $status_baru) {
        echo json_encode(['status' => 'success', 'message' => 'Status laporan sudah ' . $status_baru . '.']);
        exit;
    }

    $verifikator = $nama_singkat;
    $now = date('Y-m-d H:i:s');
    $conn->begin_transaction();
    try {
        if ($status_baru === 'dibatalkan' && $log['status_verifikasi'] !== 'dibatalkan') {
            $id_poin = (int)($log['id_poin'] ?? 0);
            $poin_val = (int)($log['poin'] ?? 0);
            $id_pelanggar = (int)($log['id_siswa_pelanggar'] ?? 0);
            if ($id_poin > 0 && ($stDelP = $conn->prepare("DELETE FROM poin WHERE id_poin = ?"))) {
                $stDelP->bind_param('i', $id_poin);
                $stDelP->execute();
                $stDelP->close();
            }
            if ($id_pelanggar > 0 && $poin_val > 0 && ($stDec = $conn->prepare("UPDATE tb_siswa SET catatan_pelanggaran = GREATEST(0, COALESCE(catatan_pelanggaran, 0) - ?) WHERE id_siswa = ?"))) {
                $stDec->bind_param('ii', $poin_val, $id_pelanggar);
                $stDec->execute();
                $stDec->close();
            }
        }
        $stUp = $conn->prepare("UPDATE satgas_pelanggaran SET status_verifikasi = ?, verifikasi_oleh = ?, verifikasi_at = ? WHERE id_log = ?");
        $stUp->bind_param('sssi', $status_baru, $verifikator, $now, $id_log);
        $stUp->execute();
        $stUp->close();
        $conn->commit();

        echo json_encode([
            'status' => 'success',
            'message' => $status_baru === 'dibatalkan'
                ? 'Laporan dibatalkan dan poin pelanggaran siswa telah dikembalikan.'
                : 'Laporan pelanggaran Satgas berhasil diverifikasi.',
        ], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['status' => 'error', 'message' => 'Gagal memproses verifikasi: ' . $e->getMessage()]);
    }
    exit;
}

// 5. Tambah Anggota Satgas (Manager Only)
if ($action === 'tambah_anggota') {
    if (!$is_manager) {
        echo json_encode(['status' => 'error', 'message' => 'Akses ditolak.']);
        exit;
    }
    $id_calon = (int)($_POST['id_siswa_satgas'] ?? 0);
    $jabatan  = trim((string)($_POST['jabatan'] ?? 'Anggota Satgas')) ?: 'Anggota Satgas';
    $regu     = trim((string)($_POST['regu'] ?? ''));

    if ($id_calon <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Silakan pilih siswa yang akan diberi tugas tambahan Satgas.']);
        exit;
    }
    $stAdd = $conn->prepare("
        INSERT INTO satgas_anggota (id_siswa, jabatan, regu, status, diangkat_oleh)
        VALUES (?, ?, ?, 'aktif', ?)
        ON DUPLICATE KEY UPDATE
            jabatan = VALUES(jabatan),
            regu = VALUES(regu),
            status = 'aktif',
            diangkat_oleh = VALUES(diangkat_oleh)
    ");
    $stAdd->bind_param('isss', $id_calon, $jabatan, $regu, $nama_singkat);
    $ok = $stAdd->execute();
    $err = $stAdd->error;
    $stAdd->close();
    echo json_encode($ok
        ? ['status' => 'success', 'message' => 'Siswa berhasil ditetapkan sebagai Anggota Satgas Kedisiplinan.']
        : ['status' => 'error', 'message' => 'Gagal menambahkan anggota: ' . $err], JSON_UNESCAPED_UNICODE);
    exit;
}

// 6. Toggle Status Anggota Satgas (Manager Only)
if ($action === 'toggle_anggota') {
    if (!$is_manager) {
        echo json_encode(['status' => 'error', 'message' => 'Akses ditolak.']);
        exit;
    }
    $id_sat = (int)($_POST['id_satgas'] ?? 0);
    $new_st = ($_POST['new_status'] ?? 'aktif') === 'nonaktif' ? 'nonaktif' : 'aktif';
    if ($id_sat <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'ID anggota tidak valid.']);
        exit;
    }
    $stT = $conn->prepare("UPDATE satgas_anggota SET status = ? WHERE id_satgas = ?");
    $stT->bind_param('si', $new_st, $id_sat);
    $ok = $stT->execute();
    $stT->close();
    echo json_encode($ok
        ? ['status' => 'success', 'message' => 'Status anggota diubah menjadi ' . strtoupper($new_st) . '.']
        : ['status' => 'error', 'message' => 'Gagal mengubah status anggota.'], JSON_UNESCAPED_UNICODE);
    exit;
}

// 7. Hapus Anggota Satgas (Manager Only)
if ($action === 'hapus_anggota') {
    if (!$is_manager) {
        echo json_encode(['status' => 'error', 'message' => 'Akses ditolak.']);
        exit;
    }
    $id_sat = (int)($_POST['id_satgas'] ?? 0);
    if ($id_sat <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'ID anggota tidak valid.']);
        exit;
    }
    $stD = $conn->prepare("DELETE FROM satgas_anggota WHERE id_satgas = ?");
    $stD->bind_param('i', $id_sat);
    $ok = $stD->execute();
    $stD->close();
    echo json_encode($ok
        ? ['status' => 'success', 'message' => 'Anggota Satgas berhasil dihapus.']
        : ['status' => 'error', 'message' => 'Gagal menghapus anggota.'], JSON_UNESCAPED_UNICODE);
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Aksi tidak dikenali.']);
exit;
