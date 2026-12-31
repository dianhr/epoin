<?php
/**
 * Endpoint JSON fitur Observasi PBM.
 * Role:
 * - admin: penuh (list, get, save, delete, monitoring_guru, mapping_list, mapping_save, mapping_delete)
 * - guru/walas (mode default): self_assessment milik sendiri
 * - guru/walas (mode=asesor): observasi khusus guru asesi yang ditugaskan kepadanya
 */
session_start();
header('Content-Type: application/json; charset=utf-8');
error_reporting(0);
ini_set('display_errors', 0);

function obs_json(array $payload, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

$level   = $_SESSION['level'] ?? '';
$isAdmin = ($level === 'admin');
$isGuru  = in_array($level, ['guru', 'walas'], true) && !empty($_SESSION['id_guru']);
if (!$isAdmin && !$isGuru) {
    obs_json(['ok' => false, 'message' => 'Akses ditolak.'], 403);
}

require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/observasi_db.php';

$action = $_GET['action'] ?? '';
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';

// Aksi yang mengubah data wajib POST + CSRF
if (in_array($action, ['save', 'delete', 'mapping_save', 'mapping_delete'], true)) {
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!$isPost || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        obs_json(['ok' => false, 'message' => 'Token keamanan tidak valid. Muat ulang halaman.'], 403);
    }
}

try {
    obs_ensure_tables($conn);

    $reqMode        = $_GET['mode'] ?? '';
    $isAsesorMode   = ($isGuru && $reqMode === 'asesor');
    $onlyJenis      = null;
    $onlyIdGuru     = null;
    $allowedGuruIds = null;
    $asesorRow      = null;

    if ($isAsesorMode) {
        $sessGuruId = (int)$_SESSION['id_guru'];
        $allowedGuruIds = obs_asesor_get_asesi_ids($conn, $sessGuruId);
        if (empty($allowedGuruIds)) {
            obs_json(['ok' => false, 'message' => 'Anda belum ditugaskan sebagai asesor untuk guru manapun.'], 403);
        }
        $onlyJenis = 'observasi';
        $stAs = $conn->prepare('SELECT id_guru, nama_guru, nip FROM guru WHERE id_guru = ? LIMIT 1');
        if ($stAs) {
            $stAs->bind_param('i', $sessGuruId);
            $stAs->execute();
            $asesorRow = $stAs->get_result()->fetch_assoc();
            $stAs->close();
        }
    } elseif ($isGuru) {
        $onlyJenis  = 'self_assessment';
        $onlyIdGuru = (int)$_SESSION['id_guru'];
    }

    switch ($action) {
        case 'list':
            obs_json(['ok' => true, 'data' => obs_list($conn, 200, $onlyJenis, $onlyIdGuru, $allowedGuruIds)]);

        case 'monitoring_guru':
            if (!$isAdmin) {
                obs_json(['ok' => false, 'message' => 'Hanya admin yang dapat mengakses status guru.'], 403);
            }
            obs_json(['ok' => true, 'data' => obs_monitoring_guru($conn)]);

        case 'mapping_list':
            if (!$isAdmin) {
                obs_json(['ok' => false, 'message' => 'Hanya admin yang dapat mengelola mapping asesor.'], 403);
            }
            obs_json(['ok' => true, 'data' => obs_asesor_list_mappings($conn)]);

        case 'mapping_save':
            if (!$isAdmin) {
                obs_json(['ok' => false, 'message' => 'Hanya admin yang dapat menyimpan mapping asesor.'], 403);
            }
            $body = json_decode(file_get_contents('php://input'), true);
            $idAsesor = (int)($body['id_asesor'] ?? 0);
            $asesiIds = is_array($body['asesi_ids'] ?? null) ? $body['asesi_ids'] : [];
            if ($idAsesor <= 0 || empty($asesiIds)) {
                obs_json(['ok' => false, 'message' => 'Pilih guru asesor dan minimal satu guru asesi.'], 400);
            }
            $saved = obs_asesor_save_mapping($conn, $idAsesor, $asesiIds);
            obs_json(['ok' => true, 'saved' => $saved, 'data' => obs_asesor_list_mappings($conn)]);

        case 'mapping_delete':
            if (!$isAdmin) {
                obs_json(['ok' => false, 'message' => 'Hanya admin yang dapat menghapus mapping asesor.'], 403);
            }
            $body = json_decode(file_get_contents('php://input'), true);
            $idMapping = (int)($body['id_mapping'] ?? 0);
            $ok = obs_asesor_delete_mapping($conn, $idMapping);
            obs_json(['ok' => $ok, 'data' => obs_asesor_list_mappings($conn)], $ok ? 200 : 404);

        case 'get':
            $data = obs_get($conn, (int)($_GET['id'] ?? 0), $onlyJenis, $onlyIdGuru, $allowedGuruIds);
            if (!$data) obs_json(['ok' => false, 'message' => 'Data tidak ditemukan.'], 404);
            obs_json(['ok' => true, 'data' => $data]);

        case 'save':
            $body = json_decode(file_get_contents('php://input'), true);
            if (!is_array($body)) obs_json(['ok' => false, 'message' => 'Data tidak valid.'], 400);
            $userId = isset($_SESSION['id_user']) ? (int)$_SESSION['id_user'] : (isset($_SESSION['id']) ? (int)$_SESSION['id'] : (int)($_SESSION['id_guru'] ?? 0));

            if ($isAsesorMode) {
                // Validasi nama guru yang dipilih adalah salah satu asesi miliknya
                $targetNama = trim((string)($body['identity']['namaGuru'] ?? ''));
                $matchedAsesiId = 0;
                $masterG = obs_master($conn)['guru'];
                foreach ($masterG as $mg) {
                    if (in_array((int)$mg['id_guru'], $allowedGuruIds, true) && strcasecmp(trim((string)$mg['nama_guru']), $targetNama) === 0) {
                        $matchedAsesiId = (int)$mg['id_guru'];
                        break;
                    }
                }
                if ($matchedAsesiId <= 0) {
                    obs_json(['ok' => false, 'message' => 'Guru yang dipilih bukan termasuk daftar asesi yang ditugaskan kepada Anda.'], 403);
                }
                if ($asesorRow) {
                    $body['identity']['supervisor']    = $asesorRow['nama_guru'];
                    $body['identity']['nipSupervisor'] = $asesorRow['nip'] ?? '';
                }
                $id = obs_save($conn, $body, $userId, 'observasi', $matchedAsesiId);
                obs_json(['ok' => true, 'id' => $id]);
            }

            $jenis = $isGuru ? 'self_assessment' : 'observasi';
            $id = obs_save($conn, $body, $userId, $jenis, $onlyIdGuru);
            obs_json(['ok' => true, 'id' => $id]);

        case 'delete':
            $body = json_decode(file_get_contents('php://input'), true);
            $ok = is_array($body) && obs_delete($conn, (int)($body['id'] ?? 0), $onlyJenis, $onlyIdGuru, $allowedGuruIds);
            obs_json($ok ? ['ok' => true] : ['ok' => false, 'message' => 'Data tidak ditemukan.'], $ok ? 200 : 404);

        default:
            obs_json(['ok' => false, 'message' => 'Aksi tidak dikenal.'], 400);
    }
} catch (Throwable $e) {
    error_log('observasipbm api: ' . $e->getMessage());
    obs_json(['ok' => false, 'message' => 'Terjadi kesalahan server: ' . $e->getMessage()], 500);
}
