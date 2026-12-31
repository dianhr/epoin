<?php
/**
 * WebRTC Signaling API untuk Saluran Audio Realtime Virtual Lab Bahasa
 * Mendukung siaran 1-ke-banyak (Guru -> Semua Siswa di Kelas) tanpa server eksternal.
 */
date_default_timezone_set('Asia/Jakarta');
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

include __DIR__ . '/config/koneksi.php';
require_once __DIR__ . '/includes/lab_bahasa_db.php';

// Baca identitas sesi lalu segera lepas session lock agar polling paralel tidak macet
$user_level       = strtolower(trim((string)($_SESSION['level'] ?? '')));
$is_staff         = in_array($user_level, ['guru', 'walas', 'admin'], true);
$id_guru_sess     = (int)($_SESSION['id_guru'] ?? 0);
$nama_user_sess   = trim((string)($_SESSION['nama_user'] ?? ''));
$id_siswa_sess    = (int)($_SESSION['siswa_id'] ?? ($_SESSION['id_siswa'] ?? 0));
$id_kelas_sess    = (int)($_SESSION['id_kelas'] ?? 0);
$nama_siswa_sess  = trim((string)($_SESSION['nama_siswa'] ?? ''));
session_write_close();

if (!$is_staff && $id_siswa_sess <= 0) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Sesi login berakhir. Silakan login kembali.']);
    exit;
}

lab_bahasa_ensure_tables($conn);

// Baca payload JSON jika dikirim sebagai application/json
$rawBody = file_get_contents('php://input');
$jsonBody = [];
if (is_string($rawBody) && $rawBody !== '') {
    $dec = json_decode($rawBody, true);
    if (is_array($dec)) $jsonBody = $dec;
}

function lb_live_param(string $key, $default = null)
{
    global $jsonBody;
    if (array_key_exists($key, $jsonBody)) return $jsonBody[$key];
    if (isset($_POST[$key])) return $_POST[$key];
    if (isset($_GET[$key])) return $_GET[$key];
    return $default;
}

function lb_live_out(array $data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// Garbage collection ringan (konsisten memakai timezone PHP Asia/Jakarta, bukan NOW() MySQL)
$nowSql = date('Y-m-d H:i:s');
if (mt_rand(1, 15) === 1) {
    $gcSig  = date('Y-m-d H:i:s', time() - 600);
    $gcRoom = date('Y-m-d H:i:s', time() - 180);
    $gcPeer = date('Y-m-d H:i:s', time() - 120);
    if ($stGc1 = @$conn->prepare("DELETE FROM lms_lab_live_signal WHERE created_at < ?")) {
        $stGc1->bind_param('s', $gcSig);
        $stGc1->execute();
        $stGc1->close();
    }
    if ($stGc2 = @$conn->prepare("UPDATE lms_lab_live_room SET is_active = 0 WHERE is_active = 1 AND host_heartbeat < ?")) {
        $stGc2->bind_param('s', $gcRoom);
        $stGc2->execute();
        $stGc2->close();
    }
    if ($stGc3 = @$conn->prepare("DELETE FROM lms_lab_live_peer WHERE last_seen < ?")) {
        $stGc3->bind_param('s', $gcPeer);
        $stGc3->execute();
        $stGc3->close();
    }
}

$action = trim((string)lb_live_param('action', ''));

// =========================================================================
// 1. HOST START: Guru mulai siaran audio realtime
// =========================================================================
if ($action === 'host_start') {
    if (!$is_staff || $id_guru_sess <= 0) {
        lb_live_out(['ok' => false, 'message' => 'Hanya guru/admin yang dapat memulai siaran audio.'], 403);
    }

    $id_kelas = max(0, (int)lb_live_param('id_kelas', 0));
    $judul    = trim((string)lb_live_param('judul', 'Siaran Audio Kelas'));
    if ($judul === '') $judul = 'Siaran Audio Kelas';
    $judul    = mb_substr($judul, 0, 190);

    $langs  = lab_bahasa_languages();
    $bahasa = (string)lb_live_param('bahasa', 'en-US');
    if (!isset($langs[$bahasa])) $bahasa = 'en-US';

    // Nama guru
    $nama_guru = $nama_user_sess !== '' ? $nama_user_sess : 'Guru';
    if ($stG = @$conn->prepare("SELECT nama_guru FROM guru WHERE id_guru = ? LIMIT 1")) {
        $stG->bind_param('i', $id_guru_sess);
        if ($stG->execute() && ($rg = $stG->get_result()->fetch_assoc()) && !empty($rg['nama_guru'])) {
            $nama_guru = (string)$rg['nama_guru'];
        }
        $stG->close();
    }

    // Nama kelas
    $nama_kelas = 'Semua Kelas';
    if ($id_kelas > 0 && ($stK = @$conn->prepare("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = ? LIMIT 1"))) {
        $stK->bind_param('i', $id_kelas);
        if ($stK->execute() && ($rk = $stK->get_result()->fetch_assoc()) && !empty($rk['nama_kelas'])) {
            $nama_kelas = (string)$rk['nama_kelas'];
        } else {
            $id_kelas = 0;
        }
        $stK->close();
    }

    // Nonaktifkan room lama milik guru ini jika masih aktif
    if ($stOld = @$conn->prepare("UPDATE lms_lab_live_room SET is_active = 0 WHERE id_guru = ? AND is_active = 1")) {
        $stOld->bind_param('i', $id_guru_sess);
        $stOld->execute();
        $stOld->close();
    }

    $room_code = 'live_' . lab_bahasa_gen_token();
    $stIns = $conn->prepare("
        INSERT INTO lms_lab_live_room (room_code, id_guru, nama_guru, id_kelas, nama_kelas, judul, bahasa, is_active, host_heartbeat)
        VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)
    ");
    if (!$stIns) {
        lb_live_out(['ok' => false, 'message' => 'Gagal membuat ruang siaran: ' . $conn->error], 500);
    }
    $stIns->bind_param('sisissss', $room_code, $id_guru_sess, $nama_guru, $id_kelas, $nama_kelas, $judul, $bahasa, $nowSql);
    if (!$stIns->execute()) {
        $err = $stIns->error;
        $stIns->close();
        lb_live_out(['ok' => false, 'message' => 'Gagal memulai siaran: ' . $err], 500);
    }
    $room_id = (int)$conn->insert_id;
    $stIns->close();

    lb_live_out([
        'ok'         => true,
        'room_id'    => $room_id,
        'room_code'  => $room_code,
        'nama_guru'  => $nama_guru,
        'id_kelas'   => $id_kelas,
        'nama_kelas' => $nama_kelas,
        'judul'      => $judul,
        'bahasa'     => $bahasa,
    ]);
}

// =========================================================================
// 2. HOST POLL: Heartbeat guru + daftar siswa aktif + sinyal masuk
// =========================================================================
if ($action === 'host_poll') {
    if (!$is_staff || $id_guru_sess <= 0) {
        lb_live_out(['ok' => false, 'message' => 'Unauthorized'], 403);
    }
    $room_id = (int)lb_live_param('room_id', 0);
    if ($room_id <= 0) {
        lb_live_out(['ok' => false, 'message' => 'Room tidak valid.'], 400);
    }

    // Update heartbeat hanya jika room milik guru ini
    $stUp = $conn->prepare("UPDATE lms_lab_live_room SET host_heartbeat = ? WHERE id_room = ? AND id_guru = ? AND is_active = 1");
    $stUp->bind_param('sii', $nowSql, $room_id, $id_guru_sess);
    $stUp->execute();
    $affected = $stUp->affected_rows;
    $stUp->close();

    // Verifikasi kepemilikan room (affected_rows bisa 0 jika timestamp detik sama)
    $stCek = $conn->prepare("SELECT id_room FROM lms_lab_live_room WHERE id_room = ? AND id_guru = ? AND is_active = 1 LIMIT 1");
    $stCek->bind_param('ii', $room_id, $id_guru_sess);
    $stCek->execute();
    $roomActive = ($stCek->get_result()->num_rows > 0);
    $stCek->close();

    if (!$roomActive) {
        lb_live_out(['ok' => false, 'room_active' => false, 'message' => 'Ruang siaran sudah tidak aktif.']);
    }

    // Bersihkan peer yang sudah tidak heartbeat > 60 detik
    $cutoffPeer = date('Y-m-d H:i:s', time() - 60);
    if ($stDelP = @$conn->prepare("DELETE FROM lms_lab_live_peer WHERE id_room = ? AND last_seen < ?")) {
        $stDelP->bind_param('is', $room_id, $cutoffPeer);
        $stDelP->execute();
        $stDelP->close();
    }

    // Ambil daftar peer aktif (termasuk status angkat tangan & izin bicara)
    $peers = [];
    if ($stP = @$conn->prepare("SELECT peer_id, id_siswa, nama_peer, nama_kelas, hand_raised, can_speak FROM lms_lab_live_peer WHERE id_room = ? ORDER BY can_speak DESC, hand_raised DESC, created_at ASC")) {
        $stP->bind_param('i', $room_id);
        if ($stP->execute()) {
            $rp = $stP->get_result();
            while ($row = $rp->fetch_assoc()) {
                $row['hand_raised'] = (int)($row['hand_raised'] ?? 0);
                $row['can_speak']   = (int)($row['can_speak'] ?? 0);
                $peers[] = $row;
            }
        }
        $stP->close();
    }

    // Ambil sinyal belum dibaca untuk 'host'
    $signals = [];
    $sigIds  = [];
    if ($stS = @$conn->prepare("SELECT id_signal, from_peer, sig_type, payload FROM lms_lab_live_signal WHERE id_room = ? AND to_peer = 'host' AND is_read = 0 ORDER BY id_signal ASC LIMIT 100")) {
        $stS->bind_param('i', $room_id);
        if ($stS->execute()) {
            $rs = $stS->get_result();
            while ($row = $rs->fetch_assoc()) {
                $sigIds[] = (int)$row['id_signal'];
                $signals[] = [
                    'id'        => (int)$row['id_signal'],
                    'from_peer' => (string)$row['from_peer'],
                    'type'      => (string)$row['sig_type'],
                    'payload'   => json_decode((string)$row['payload'], true),
                ];
            }
        }
        $stS->close();
    }
    if (!empty($sigIds)) {
        $inIds = implode(',', $sigIds);
        @$conn->query("UPDATE lms_lab_live_signal SET is_read = 1 WHERE id_signal IN ($inIds)");
    }

    lb_live_out([
        'ok'          => true,
        'room_active' => true,
        'peers'       => $peers,
        'signals'     => $signals,
    ]);
}

// =========================================================================
// 3. HOST STOP: Guru menghentikan siaran audio
// =========================================================================
if ($action === 'host_stop') {
    if (!$is_staff || $id_guru_sess <= 0) {
        lb_live_out(['ok' => false, 'message' => 'Unauthorized'], 403);
    }
    $room_id = (int)lb_live_param('room_id', 0);
    if ($room_id > 0) {
        if ($stStop = @$conn->prepare("UPDATE lms_lab_live_room SET is_active = 0 WHERE id_room = ? AND id_guru = ?")) {
            $stStop->bind_param('ii', $room_id, $id_guru_sess);
            $stStop->execute();
            $stStop->close();
        }
        if ($stDp = @$conn->prepare("DELETE FROM lms_lab_live_peer WHERE id_room = ?")) {
            $stDp->bind_param('i', $room_id);
            $stDp->execute();
            $stDp->close();
        }
        if ($stDs = @$conn->prepare("DELETE FROM lms_lab_live_signal WHERE id_room = ?")) {
            $stDs->bind_param('i', $room_id);
            $stDs->execute();
            $stDs->close();
        }
    }
    lb_live_out(['ok' => true]);
}

// =========================================================================
// 4. LIST ROOMS: Siswa mengecek apakah ada siaran LIVE untuk kelasnya
// =========================================================================
if ($action === 'list_rooms') {
    $kelas_siswa = $id_kelas_sess;
    if ($id_siswa_sess > 0) {
        if ($stSw = @$conn->prepare("SELECT id_kelas FROM tb_siswa WHERE id_siswa = ? LIMIT 1")) {
            $stSw->bind_param('i', $id_siswa_sess);
            if ($stSw->execute() && ($rsw = $stSw->get_result()->fetch_assoc())) {
                $kelas_siswa = (int)$rsw['id_kelas'];
            }
            $stSw->close();
        }
    }

    $cutoffHost = date('Y-m-d H:i:s', time() - 90);
    $cutoffPeer = date('Y-m-d H:i:s', time() - 60);
    $rooms = [];

    if ($is_staff) {
        $st = $conn->prepare("
            SELECT r.id_room, r.room_code, r.nama_guru, r.id_kelas, r.nama_kelas, r.judul, r.bahasa, r.created_at,
                   (SELECT COUNT(*) FROM lms_lab_live_peer p WHERE p.id_room = r.id_room AND p.last_seen >= ?) AS listener_count
            FROM lms_lab_live_room r
            WHERE r.is_active = 1 AND r.host_heartbeat >= ?
            ORDER BY r.created_at DESC
        ");
        if ($st) {
            $st->bind_param('ss', $cutoffPeer, $cutoffHost);
            if ($st->execute()) {
                $res = $st->get_result();
                while ($row = $res->fetch_assoc()) $rooms[] = $row;
            }
            $st->close();
        }
    } else {
        $st = $conn->prepare("
            SELECT r.id_room, r.room_code, r.nama_guru, r.id_kelas, r.nama_kelas, r.judul, r.bahasa, r.created_at,
                   (SELECT COUNT(*) FROM lms_lab_live_peer p WHERE p.id_room = r.id_room AND p.last_seen >= ?) AS listener_count
            FROM lms_lab_live_room r
            WHERE r.is_active = 1 AND r.host_heartbeat >= ?
              AND (r.id_kelas = 0 OR r.id_kelas = ?)
            ORDER BY r.created_at DESC
        ");
        if ($st) {
            $st->bind_param('ssi', $cutoffPeer, $cutoffHost, $kelas_siswa);
            if ($st->execute()) {
                $res = $st->get_result();
                while ($row = $res->fetch_assoc()) $rooms[] = $row;
            }
            $st->close();
        }
    }

    lb_live_out(['ok' => true, 'rooms' => $rooms]);
}

// =========================================================================
// 5. PEER JOIN: Siswa bergabung mendengarkan siaran
// =========================================================================
if ($action === 'peer_join') {
    $room_id = (int)lb_live_param('room_id', 0);
    $peer_id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)lb_live_param('peer_id', ''));
    if ($room_id <= 0 || $peer_id === '' || $peer_id === 'host') {
        lb_live_out(['ok' => false, 'message' => 'Parameter bergabung tidak valid.'], 400);
    }

    $cutoffHost = date('Y-m-d H:i:s', time() - 90);
    $stCek = $conn->prepare("SELECT id_room, id_kelas, nama_guru, judul, nama_kelas FROM lms_lab_live_room WHERE id_room = ? AND is_active = 1 AND host_heartbeat >= ? LIMIT 1");
    $stCek->bind_param('is', $room_id, $cutoffHost);
    $stCek->execute();
    $room = $stCek->get_result()->fetch_assoc();
    $stCek->close();

    if (!$room) {
        lb_live_out(['ok' => false, 'message' => 'Siaran audio sudah berakhir atau tidak tersedia.']);
    }

    // Identitas pendengar
    $nama_peer  = $nama_siswa_sess !== '' ? $nama_siswa_sess : ($nama_user_sess !== '' ? $nama_user_sess : 'Siswa');
    $nama_kls_p = '';
    $kelas_sw   = $id_kelas_sess;

    if ($id_siswa_sess > 0) {
        if ($stSw = @$conn->prepare("SELECT s.nama_siswa, s.id_kelas, k.nama_kelas FROM tb_siswa s LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas WHERE s.id_siswa = ? LIMIT 1")) {
            $stSw->bind_param('i', $id_siswa_sess);
            if ($stSw->execute() && ($rsw = $stSw->get_result()->fetch_assoc())) {
                if (!empty($rsw['nama_siswa'])) $nama_peer = (string)$rsw['nama_siswa'];
                $kelas_sw   = (int)$rsw['id_kelas'];
                $nama_kls_p = (string)($rsw['nama_kelas'] ?? '');
            }
            $stSw->close();
        }
        // Cek batasan kelas jika room khusus kelas tertentu
        if (!$is_staff && (int)$room['id_kelas'] > 0 && $kelas_sw !== (int)$room['id_kelas']) {
            lb_live_out(['ok' => false, 'message' => 'Siaran ini khusus untuk kelas ' . $room['nama_kelas'] . '.'], 403);
        }
    } elseif ($is_staff) {
        $nama_kls_p = 'Preview';
    }

    $stIns = $conn->prepare("
        INSERT INTO lms_lab_live_peer (id_room, peer_id, id_siswa, nama_peer, nama_kelas, last_seen)
        VALUES (?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE nama_peer = VALUES(nama_peer), nama_kelas = VALUES(nama_kelas), last_seen = VALUES(last_seen)
    ");
    if (!$stIns) {
        lb_live_out(['ok' => false, 'message' => 'Gagal mendaftar ke ruang siaran.'], 500);
    }
    $stIns->bind_param('isisss', $room_id, $peer_id, $id_siswa_sess, $nama_peer, $nama_kls_p, $nowSql);
    $stIns->execute();
    $stIns->close();

    lb_live_out([
        'ok'        => true,
        'room_id'   => $room_id,
        'peer_id'   => $peer_id,
        'nama_guru' => $room['nama_guru'],
        'judul'     => $room['judul'],
    ]);
}

// =========================================================================
// 6. PEER POLL: Heartbeat siswa + ambil offer/ICE dari guru
// =========================================================================
if ($action === 'peer_poll') {
    $room_id = (int)lb_live_param('room_id', 0);
    $peer_id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)lb_live_param('peer_id', ''));
    if ($room_id <= 0 || $peer_id === '' || $peer_id === 'host') {
        lb_live_out(['ok' => false, 'message' => 'Parameter tidak valid.'], 400);
    }

    $cutoffHost = date('Y-m-d H:i:s', time() - 90);
    $stCek = $conn->prepare("SELECT id_room, nama_guru FROM lms_lab_live_room WHERE id_room = ? AND is_active = 1 AND host_heartbeat >= ? LIMIT 1");
    $stCek->bind_param('is', $room_id, $cutoffHost);
    $stCek->execute();
    $roomRow = $stCek->get_result()->fetch_assoc();
    $roomActive = !empty($roomRow);
    $stCek->close();

    if (!$roomActive) {
        lb_live_out(['ok' => true, 'room_active' => false, 'signals' => []]);
    }

    if ($stUp = @$conn->prepare("UPDATE lms_lab_live_peer SET last_seen = ? WHERE id_room = ? AND peer_id = ?")) {
        $stUp->bind_param('sis', $nowSql, $room_id, $peer_id);
        $stUp->execute();
        $stUp->close();
    }

    // Ambil status izin bicara & angkat tangan siswa ini
    $selfState = ['hand_raised' => 0, 'can_speak' => 0];
    if ($stSelf = @$conn->prepare("SELECT hand_raised, can_speak FROM lms_lab_live_peer WHERE id_room = ? AND peer_id = ? LIMIT 1")) {
        $stSelf->bind_param('is', $room_id, $peer_id);
        if ($stSelf->execute() && ($rSelf = $stSelf->get_result()->fetch_assoc())) {
            $selfState['hand_raised'] = (int)($rSelf['hand_raised'] ?? 0);
            $selfState['can_speak']   = (int)($rSelf['can_speak'] ?? 0);
        }
        $stSelf->close();
    }

    $signals = [];
    $sigIds  = [];
    if ($stS = @$conn->prepare("SELECT id_signal, from_peer, sig_type, payload FROM lms_lab_live_signal WHERE id_room = ? AND to_peer = ? AND is_read = 0 ORDER BY id_signal ASC LIMIT 50")) {
        $stS->bind_param('is', $room_id, $peer_id);
        if ($stS->execute()) {
            $rs = $stS->get_result();
            while ($row = $rs->fetch_assoc()) {
                $sigIds[] = (int)$row['id_signal'];
                $signals[] = [
                    'id'        => (int)$row['id_signal'],
                    'from_peer' => (string)$row['from_peer'],
                    'type'      => (string)$row['sig_type'],
                    'payload'   => json_decode((string)$row['payload'], true),
                ];
            }
        }
        $stS->close();
    }
    if (!empty($sigIds)) {
        $inIds = implode(',', $sigIds);
        @$conn->query("UPDATE lms_lab_live_signal SET is_read = 1 WHERE id_signal IN ($inIds)");
    }

    // Cari siapa yang sedang mendapat giliran bicara saat ini (hanya 1 orang: siswa terpilih atau prioritas guru)
    $currentSpeaker = [
        'role'    => 'guru',
        'name'    => (string)($roomRow['nama_guru'] ?? 'Guru'),
        'peer_id' => 'host',
    ];
    if ($stSpk = @$conn->prepare("SELECT peer_id, nama_peer FROM lms_lab_live_peer WHERE id_room = ? AND can_speak = 1 LIMIT 1")) {
        $stSpk->bind_param('i', $room_id);
        if ($stSpk->execute() && ($rSpk = $stSpk->get_result()->fetch_assoc())) {
            $currentSpeaker = [
                'role'    => 'siswa',
                'name'    => (string)$rSpk['nama_peer'],
                'peer_id' => (string)$rSpk['peer_id'],
            ];
        }
        $stSpk->close();
    }

    lb_live_out([
        'ok'              => true,
        'room_active'     => true,
        'self_state'      => $selfState,
        'current_speaker' => $currentSpeaker,
        'signals'         => $signals,
    ]);
}

// =========================================================================
// 6b. PEER RAISE HAND: Siswa angkat tangan / batalkan / selesai bicara
// =========================================================================
if ($action === 'peer_raise_hand') {
    $room_id = (int)lb_live_param('room_id', 0);
    $peer_id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)lb_live_param('peer_id', ''));
    $raised  = (int)lb_live_param('raised', 1) ? 1 : 0;
    $stop_speak = (int)lb_live_param('stop_speak', 0) ? 1 : 0;

    if ($room_id <= 0 || $peer_id === '' || $peer_id === 'host') {
        lb_live_out(['ok' => false, 'message' => 'Parameter tidak valid.'], 400);
    }

    if ($stop_speak === 1) {
        if ($stU = @$conn->prepare("UPDATE lms_lab_live_peer SET hand_raised = 0, can_speak = 0, last_seen = ? WHERE id_room = ? AND peer_id = ?")) {
            $stU->bind_param('sis', $nowSql, $room_id, $peer_id);
            $stU->execute();
            $stU->close();
        }
        lb_live_out(['ok' => true, 'hand_raised' => 0, 'can_speak' => 0]);
    } else {
        if ($stU = @$conn->prepare("UPDATE lms_lab_live_peer SET hand_raised = ?, last_seen = ? WHERE id_room = ? AND peer_id = ?")) {
            $stU->bind_param('isis', $raised, $nowSql, $room_id, $peer_id);
            $stU->execute();
            $stU->close();
        }
        lb_live_out(['ok' => true, 'hand_raised' => $raised]);
    }
}

// =========================================================================
// 6c. HOST SET SPEAK: Guru mengizinkan/mematikan mic siswa (Single-Speaker + Prioritas Guru)
// =========================================================================
if ($action === 'host_set_speak') {
    if (!$is_staff || $id_guru_sess <= 0) {
        lb_live_out(['ok' => false, 'message' => 'Hanya guru yang dapat mengatur izin bicara siswa.'], 403);
    }
    $room_id = (int)lb_live_param('room_id', 0);
    $peer_id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)lb_live_param('peer_id', ''));
    $allow   = (int)lb_live_param('allow', 0) ? 1 : 0;

    if ($room_id <= 0 || $peer_id === '' || $peer_id === 'host') {
        lb_live_out(['ok' => false, 'message' => 'Parameter tidak valid.'], 400);
    }

    // Pastikan room milik guru ini
    $stOwn = $conn->prepare("SELECT id_room FROM lms_lab_live_room WHERE id_room = ? AND id_guru = ? AND is_active = 1 LIMIT 1");
    $stOwn->bind_param('ii', $room_id, $id_guru_sess);
    $stOwn->execute();
    $ownOk = ($stOwn->get_result()->num_rows > 0);
    $stOwn->close();
    if (!$ownOk) {
        lb_live_out(['ok' => false, 'message' => 'Room tidak aktif atau bukan milik Anda.'], 403);
    }

    if ($peer_id === 'all' && $allow === 0) {
        // Prioritas Guru: matikan mic semua siswa agar guru langsung ambil alih bicara
        if ($stReset = @$conn->prepare("UPDATE lms_lab_live_peer SET can_speak = 0 WHERE id_room = ?")) {
            $stReset->bind_param('i', $room_id);
            $stReset->execute();
            $stReset->close();
        }
        lb_live_out(['ok' => true, 'peer_id' => 'all', 'can_speak' => 0]);
    }

    if ($allow === 1) {
        // Pastikan hanya 1 siswa yang bisa bicara pada satu waktu: matikan siswa lain terlebih dahulu
        if ($stReset = @$conn->prepare("UPDATE lms_lab_live_peer SET can_speak = 0 WHERE id_room = ?")) {
            $stReset->bind_param('i', $room_id);
            $stReset->execute();
            $stReset->close();
        }
    }

    if ($stU = @$conn->prepare("UPDATE lms_lab_live_peer SET can_speak = ?, hand_raised = 0 WHERE id_room = ? AND peer_id = ?")) {
        $stU->bind_param('iis', $allow, $room_id, $peer_id);
        $stU->execute();
        $stU->close();
    }

    lb_live_out(['ok' => true, 'peer_id' => $peer_id, 'can_speak' => $allow]);
}

// =========================================================================
// 7. PEER LEAVE: Siswa keluar dari siaran
// =========================================================================
if ($action === 'peer_leave') {
    $room_id = (int)lb_live_param('room_id', 0);
    $peer_id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)lb_live_param('peer_id', ''));
    if ($room_id > 0 && $peer_id !== '' && $peer_id !== 'host') {
        if ($stDel = @$conn->prepare("DELETE FROM lms_lab_live_peer WHERE id_room = ? AND peer_id = ?")) {
            $stDel->bind_param('is', $room_id, $peer_id);
            $stDel->execute();
            $stDel->close();
        }
        $byePayload = '{}';
        if ($stBye = @$conn->prepare("INSERT INTO lms_lab_live_signal (id_room, from_peer, to_peer, sig_type, payload) VALUES (?, ?, 'host', 'bye', ?)")) {
            $stBye->bind_param('iss', $room_id, $peer_id, $byePayload);
            $stBye->execute();
            $stBye->close();
        }
    }
    lb_live_out(['ok' => true]);
}

// =========================================================================
// 8. SEND SIGNAL: Kirim SDP Offer/Answer atau ICE Candidate
// =========================================================================
if ($action === 'send_signal') {
    $room_id   = (int)lb_live_param('room_id', 0);
    $from_peer = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)lb_live_param('from_peer', ''));
    $to_peer   = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)lb_live_param('to_peer', ''));
    $sig_type  = (string)lb_live_param('sig_type', '');
    $payload   = lb_live_param('payload', null);

    if ($room_id <= 0 || $from_peer === '' || $to_peer === '' || !in_array($sig_type, ['offer', 'answer', 'ice', 'bye'], true)) {
        lb_live_out(['ok' => false, 'message' => 'Sinyal tidak valid.'], 400);
    }

    // Validasi pengirim
    if ($from_peer === 'host') {
        if (!$is_staff || $id_guru_sess <= 0) {
            lb_live_out(['ok' => false, 'message' => 'Unauthorized host signal'], 403);
        }
        $stOwn = $conn->prepare("SELECT id_room FROM lms_lab_live_room WHERE id_room = ? AND id_guru = ? AND is_active = 1 LIMIT 1");
        $stOwn->bind_param('ii', $room_id, $id_guru_sess);
        $stOwn->execute();
        $ownOk = ($stOwn->get_result()->num_rows > 0);
        $stOwn->close();
        if (!$ownOk) lb_live_out(['ok' => false, 'message' => 'Room tidak aktif.'], 403);
    } else {
        $stP = $conn->prepare("SELECT id_peer FROM lms_lab_live_peer WHERE id_room = ? AND peer_id = ? LIMIT 1");
        $stP->bind_param('is', $room_id, $from_peer);
        $stP->execute();
        $peerOk = ($stP->get_result()->num_rows > 0);
        $stP->close();
        if (!$peerOk) lb_live_out(['ok' => false, 'message' => 'Peer belum terdaftar di room.'], 403);
    }

    $payloadJson = is_string($payload) ? $payload : json_encode($payload);
    if (!is_string($payloadJson) || $payloadJson === '') $payloadJson = '{}';

    $stIns = $conn->prepare("INSERT INTO lms_lab_live_signal (id_room, from_peer, to_peer, sig_type, payload) VALUES (?, ?, ?, ?, ?)");
    if (!$stIns) {
        lb_live_out(['ok' => false, 'message' => 'Gagal menyimpan sinyal.'], 500);
    }
    $stIns->bind_param('issss', $room_id, $from_peer, $to_peer, $sig_type, $payloadJson);
    $stIns->execute();
    $stIns->close();

    lb_live_out(['ok' => true]);
}

// =========================================================================
// 8b. SEND SIGNALS BATCH: Kirim banyak ICE candidate sekaligus dalam 1 HTTP request
// =========================================================================
if ($action === 'send_signals_batch') {
    $room_id   = (int)lb_live_param('room_id', 0);
    $from_peer = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)lb_live_param('from_peer', ''));
    $items     = lb_live_param('items', []);

    if ($room_id <= 0 || $from_peer === '' || !is_array($items) || empty($items)) {
        lb_live_out(['ok' => false, 'message' => 'Batch sinyal tidak valid.'], 400);
    }

    if ($from_peer === 'host') {
        if (!$is_staff || $id_guru_sess <= 0) {
            lb_live_out(['ok' => false, 'message' => 'Unauthorized host signal'], 403);
        }
        $stOwn = $conn->prepare("SELECT id_room FROM lms_lab_live_room WHERE id_room = ? AND id_guru = ? AND is_active = 1 LIMIT 1");
        $stOwn->bind_param('ii', $room_id, $id_guru_sess);
        $stOwn->execute();
        $ownOk = ($stOwn->get_result()->num_rows > 0);
        $stOwn->close();
        if (!$ownOk) lb_live_out(['ok' => false, 'message' => 'Room tidak aktif.'], 403);
    } else {
        $stP = $conn->prepare("SELECT id_peer FROM lms_lab_live_peer WHERE id_room = ? AND peer_id = ? LIMIT 1");
        $stP->bind_param('is', $room_id, $from_peer);
        $stP->execute();
        $peerOk = ($stP->get_result()->num_rows > 0);
        $stP->close();
        if (!$peerOk) lb_live_out(['ok' => false, 'message' => 'Peer belum terdaftar di room.'], 403);
    }

    $stIns = $conn->prepare("INSERT INTO lms_lab_live_signal (id_room, from_peer, to_peer, sig_type, payload) VALUES (?, ?, ?, ?, ?)");
    if (!$stIns) {
        lb_live_out(['ok' => false, 'message' => 'Gagal menyimpan batch sinyal.'], 500);
    }
    $saved = 0;
    foreach (array_slice($items, 0, 50) as $it) {
        if (!is_array($it)) continue;
        $to_peer  = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($it['to_peer'] ?? ''));
        $sig_type = (string)($it['sig_type'] ?? '');
        if ($to_peer === '' || !in_array($sig_type, ['offer', 'answer', 'ice', 'bye'], true)) continue;
        $pRaw = $it['payload'] ?? null;
        $pJson = is_string($pRaw) ? $pRaw : json_encode($pRaw);
        if (!is_string($pJson) || $pJson === '') $pJson = '{}';
        $stIns->bind_param('issss', $room_id, $from_peer, $to_peer, $sig_type, $pJson);
        if ($stIns->execute()) $saved++;
    }
    $stIns->close();

    lb_live_out(['ok' => true, 'saved' => $saved]);
}

lb_live_out(['ok' => false, 'message' => 'Aksi tidak dikenali.'], 400);
