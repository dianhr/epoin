<?php
/**
 * Shared AJAX API untuk Kotak Saran Multi-Unit (BP/BK, Kesiswaan, Hubin, Kurikulum).
 * Mendukung:
 * - get_thread   : ambil riwayat percakapan 2 arah
 * - reply        : kirim balasan staf unit ke siswa + update status
 * - transfer_unit: alihkan kotak saran ke unit lain jika siswa salah memilih tujuan
 */
session_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/bk_kotak_saran_db.php';
require_once __DIR__ . '/../includes/bk_saran_assistant_helper.php';

bk_kotak_saran_ensure_tables($conn);

$allowedUnits = bk_saran_user_allowed_units();
if (empty($allowedUnits)) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Akses ditolak. Anda tidak memiliki hak akses Kotak Saran unit.']);
    exit;
}

$action = trim((string)($_REQUEST['action'] ?? ''));

$fetchItem = static function (mysqli $conn, int $idSaran): ?array {
    if ($idSaran <= 0) return null;
    $st = $conn->prepare("SELECT id_saran, COALESCE(NULLIF(tujuan_unit, ''), 'bk') AS tujuan_unit, status_tindak_lanjut FROM bk_kotak_saran WHERE id_saran = ? LIMIT 1");
    if (!$st) return null;
    $st->bind_param('i', $idSaran);
    $row = null;
    if ($st->execute()) {
        $row = $st->get_result()->fetch_assoc() ?: null;
    }
    $st->close();
    return $row;
};

if ($action === 'get_thread') {
    $idSaran = isset($_GET['id_saran']) ? (int)$_GET['id_saran'] : 0;
    $item = $fetchItem($conn, $idSaran);
    if (!$item) {
        echo json_encode(['status' => 'error', 'message' => 'Data kotak saran tidak ditemukan.']);
        exit;
    }
    $itemUnit = bk_saran_normalize_unit($item['tujuan_unit'] ?? 'bk');
    if (!in_array($itemUnit, $allowedUnits, true)) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Anda tidak berwenang melihat kotak saran unit ini.']);
        exit;
    }
    $thread = bk_saran_get_thread($conn, $idSaran);
    echo json_encode(['status' => 'success', 'messages' => $thread], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'reply') {
    $idSaran = isset($_POST['id_saran']) ? (int)$_POST['id_saran'] : 0;
    $statusTl = trim((string)($_POST['status_tindak_lanjut'] ?? 'ditindaklanjuti'));
    $catatan = trim((string)($_POST['catatan_bk'] ?? ''));
    if (!in_array($statusTl, ['baru', 'dibaca', 'ditindaklanjuti'], true)) {
        $statusTl = 'ditindaklanjuti';
    }

    $item = $fetchItem($conn, $idSaran);
    if (!$item) {
        echo json_encode(['status' => 'error', 'message' => 'Data kotak saran tidak ditemukan.']);
        exit;
    }
    $itemUnit = bk_saran_normalize_unit($item['tujuan_unit'] ?? 'bk');
    if (!in_array($itemUnit, $allowedUnits, true)) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Anda tidak berwenang membalas kotak saran unit ini.']);
        exit;
    }

    $unitMeta = bk_saran_unit_meta($itemUnit);
    $namaRaw = trim((string)($_SESSION['nama_user'] ?? $_SESSION['username'] ?? $unitMeta['petugas']));
    $responOleh = $namaRaw !== '' ? ($namaRaw . ' (' . $unitMeta['petugas'] . ')') : $unitMeta['petugas'];
    if (strlen($responOleh) > 120) {
        $responOleh = substr($responOleh, 0, 120);
    }
    $now = date('Y-m-d H:i:s');

    if ($catatan !== '') {
        if ($statusTl === 'baru') {
            $statusTl = 'ditindaklanjuti';
        }
        $st = $conn->prepare("
            UPDATE bk_kotak_saran
            SET status_tindak_lanjut = ?, catatan_bk = ?, respon_oleh = ?, respon_at = ?, is_read_siswa = 0
            WHERE id_saran = ?
        ");
        if (!$st) {
            echo json_encode(['status' => 'error', 'message' => 'Gagal mempersiapkan pembaruan.']);
            exit;
        }
        $st->bind_param('ssssi', $statusTl, $catatan, $responOleh, $now, $idSaran);
    } else {
        $st = $conn->prepare("UPDATE bk_kotak_saran SET status_tindak_lanjut = ? WHERE id_saran = ?");
        if (!$st) {
            echo json_encode(['status' => 'error', 'message' => 'Gagal mempersiapkan pembaruan.']);
            exit;
        }
        $st->bind_param('si', $statusTl, $idSaran);
    }

    if ($st->execute()) {
        if ($catatan !== '') {
            bk_saran_save_message($conn, $idSaran, $itemUnit, $responOleh, $catatan);
        }
        $msg = $catatan !== ''
            ? ('Respon ' . $unitMeta['petugas'] . ' berhasil dikirim ke percakapan siswa.')
            : 'Status tindak lanjut kotak saran berhasil diperbarui.';
        echo json_encode(['status' => 'success', 'message' => $msg]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan: ' . $st->error]);
    }
    $st->close();
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'transfer_unit') {
    $idSaran = isset($_POST['id_saran']) ? (int)$_POST['id_saran'] : 0;
    $targetUnitRaw = strtolower(trim((string)($_POST['target_unit'] ?? '')));
    $catatanAlih = trim((string)($_POST['catatan_alihkan'] ?? ''));

    $units = bk_saran_units();
    if (!isset($units[$targetUnitRaw])) {
        echo json_encode(['status' => 'error', 'message' => 'Unit tujuan pengalihan tidak valid.']);
        exit;
    }

    $item = $fetchItem($conn, $idSaran);
    if (!$item) {
        echo json_encode(['status' => 'error', 'message' => 'Data kotak saran tidak ditemukan.']);
        exit;
    }
    $fromUnit = bk_saran_normalize_unit($item['tujuan_unit'] ?? 'bk');
    if (!in_array($fromUnit, $allowedUnits, true)) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Anda tidak berwenang mengalihkan kotak saran ini.']);
        exit;
    }
    if ($fromUnit === $targetUnitRaw) {
        echo json_encode(['status' => 'error', 'message' => 'Kotak saran sudah berada di unit tersebut.']);
        exit;
    }

    $fromMeta = bk_saran_unit_meta($fromUnit);
    $toMeta   = bk_saran_unit_meta($targetUnitRaw);
    $olehNama = trim((string)($_SESSION['nama_user'] ?? $_SESSION['username'] ?? $fromMeta['petugas']));

    $st = $conn->prepare("
        UPDATE bk_kotak_saran
        SET tujuan_unit = ?, status_tindak_lanjut = 'baru', updated_at = NOW()
        WHERE id_saran = ?
    ");
    if (!$st) {
        echo json_encode(['status' => 'error', 'message' => 'Gagal mempersiapkan pengalihan unit.']);
        exit;
    }
    $st->bind_param('si', $targetUnitRaw, $idSaran);
    if ($st->execute()) {
        $logText = "Kotak saran dialihkan dari {$fromMeta['label']} ke {$toMeta['label']} oleh {$olehNama} agar ditangani oleh {$toMeta['petugas']}.";
        if ($catatanAlih !== '') {
            $logText .= "\nCatatan pengalihan: " . $catatanAlih;
        }
        bk_saran_save_message($conn, $idSaran, 'sistem', 'Sistem Pengalihan Unit', $logText);
        echo json_encode([
            'status'      => 'success',
            'message'     => "Kotak saran berhasil dialihkan ke {$toMeta['label']}.",
            'target_unit' => $targetUnitRaw,
        ]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Gagal mengalihkan unit: ' . $st->error]);
    }
    $st->close();
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Aksi tidak dikenali.']);
