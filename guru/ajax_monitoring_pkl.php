<?php
error_reporting(0);
ini_set('display_errors', '0');
ob_start();
session_start();
include '../config/koneksi.php';
include '../includes/pkl_monitoring_db.php';
include '../includes/pkl_plagiarisme_helper.php';

header('Content-Type: application/json; charset=utf-8');

$sess_level = strtolower(trim((string)($_SESSION['level'] ?? '')));
if (!in_array($sess_level, ['guru', 'walas'], true)) {
    if (ob_get_length()) ob_clean();
    echo json_encode(['status' => 'error', 'message' => 'Akses ditolak.']);
    exit;
}

$id_guru = isset($_SESSION['id_guru']) ? (int)$_SESSION['id_guru'] : 0;
session_write_close();
if ($id_guru <= 0) {
    if (ob_get_length()) ob_clean();
    echo json_encode(['status' => 'error', 'message' => 'Sesi guru tidak valid.']);
    exit;
}

pkl_monitoring_ensure_tables($conn);

$action = $_REQUEST['action'] ?? '';

// Helper: ambil peta siswa bimbingan guru aktif
$getSupervisedMeta = function () use ($conn, $id_guru): array {
    $map = [];
    if ($st = $conn->prepare("
        SELECT dp.id_siswa, s.nama_siswa, s.nis, k.nama_kelas, p.nama_perusahaan
        FROM data_pkl dp
        LEFT JOIN tb_siswa s ON s.id_siswa = dp.id_siswa
        LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
        LEFT JOIN perusahaan p ON p.id_perusahaan = dp.id_perusahaan AND dp.id_perusahaan > 0
        WHERE dp.id_guru = ? AND dp.id_siswa > 0
        ORDER BY s.nama_siswa ASC
    ")) {
        $st->bind_param('i', $id_guru);
        if ($st->execute()) {
            $res = $st->get_result();
            while ($r = $res->fetch_assoc()) {
                $sid = (int)$r['id_siswa'];
                if ($sid > 0) $map[$sid] = $r;
            }
        }
        $st->close();
    }
    return $map;
};

// SPA Lazy Tab 2: Monitoring Kehadiran Selfie
if ($action === 'list_kehadiran') {
    $metaMap = $getSupervisedMeta();
    $rows = [];
    $belum = [];
    $today = date('Y-m-d');
    if (!empty($metaMap)) {
        $idsIn = implode(',', array_map('intval', array_keys($metaMap)));
        $hadirToday = [];
        if ($res = @$conn->query("
            SELECT pa.*, s.nama_siswa, s.nis, k.nama_kelas
            FROM pkl_absensi pa
            LEFT JOIN tb_siswa s ON s.id_siswa = pa.id_siswa
            LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
            WHERE pa.id_siswa IN ($idsIn)
            ORDER BY pa.tanggal DESC, pa.waktu_absen DESC
            LIMIT 500
        ")) {
            while ($r = $res->fetch_assoc()) {
                $sid = (int)$r['id_siswa'];
                $r['nama_perusahaan'] = $metaMap[$sid]['nama_perusahaan'] ?? '-';
                $rows[] = $r;
                if (($r['tanggal'] ?? '') === $today) $hadirToday[$sid] = true;
            }
        }
        foreach ($metaMap as $sid => $m) {
            if (!isset($hadirToday[$sid])) {
                $belum[] = (string)($m['nama_siswa'] ?? '-');
            }
        }
    }
    if (ob_get_length()) ob_clean();
    echo json_encode([
        'status' => 'success',
        'rows' => $rows,
        'belum_absen_hari_ini' => $belum,
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

// SPA Lazy Tab 3: Monitoring Jurnal Harian
if ($action === 'list_jurnal') {
    $metaMap = $getSupervisedMeta();
    $rows = [];
    if (!empty($metaMap)) {
        $idsIn = implode(',', array_map('intval', array_keys($metaMap)));
        if ($res = @$conn->query("
            SELECT pj.*, s.nama_siswa, s.nis, k.nama_kelas
            FROM pkl_jurnal pj
            LEFT JOIN tb_siswa s ON s.id_siswa = pj.id_siswa
            LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
            WHERE pj.id_siswa IN ($idsIn)
            ORDER BY pj.tanggal DESC, pj.id_jurnal DESC
            LIMIT 500
        ")) {
            while ($r = $res->fetch_assoc()) {
                $sid = (int)$r['id_siswa'];
                $r['nama_perusahaan'] = $metaMap[$sid]['nama_perusahaan'] ?? '-';
                $rows[] = $r;
            }
        }
    }
    if (ob_get_length()) ob_clean();
    echo json_encode([
        'status' => 'success',
        'rows' => $rows,
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

// SPA Lazy Tab 4: Laporan PKL Siswa
if ($action === 'list_laporan') {
    $metaMap = $getSupervisedMeta();
    $rows = [];
    if (!empty($metaMap)) {
        $idsIn = implode(',', array_map('intval', array_keys($metaMap)));
        if ($res = @$conn->query("
            SELECT pl.*, s.nama_siswa, s.nis, k.nama_kelas
            FROM pkl_laporan pl
            LEFT JOIN tb_siswa s ON s.id_siswa = pl.id_siswa
            LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
            WHERE pl.id_siswa IN ($idsIn)
            ORDER BY pl.created_at DESC, pl.id_laporan DESC
            LIMIT 300
        ")) {
            while ($r = $res->fetch_assoc()) {
                $sid = (int)$r['id_siswa'];
                $r['nama_perusahaan'] = $metaMap[$sid]['nama_perusahaan'] ?? '-';
                $rows[] = $r;
            }
        }
    }
    if (ob_get_length()) ob_clean();
    echo json_encode([
        'status' => 'success',
        'rows' => $rows,
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if ($action === 'detail_siswa') {
    $id_siswa = isset($_GET['id_siswa']) ? (int)$_GET['id_siswa'] : 0;
    if ($id_siswa <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'ID siswa tidak valid.']);
        exit;
    }

    // Pastikan siswa ini memang bimbingan guru yang login
    $stmt_cek = $conn->prepare("
        SELECT dp.id_pkl, dp.mulai, dp.akhir, s.nama_siswa, s.nis, k.nama_kelas, p.nama_perusahaan
        FROM data_pkl dp
        LEFT JOIN tb_siswa s ON s.id_siswa = dp.id_siswa
        LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
        LEFT JOIN perusahaan p ON p.id_perusahaan = dp.id_perusahaan AND dp.id_perusahaan > 0
        WHERE dp.id_guru = ? AND dp.id_siswa = ?
        LIMIT 1
    ");
    if (!$stmt_cek) {
        echo json_encode(['status' => 'error', 'message' => 'Gagal memeriksa data bimbingan.']);
        exit;
    }
    $stmt_cek->bind_param('ii', $id_guru, $id_siswa);
    $stmt_cek->execute();
    $siswa_info = $stmt_cek->get_result()->fetch_assoc();
    $stmt_cek->close();

    if (!$siswa_info) {
        echo json_encode(['status' => 'error', 'message' => 'Siswa ini bukan termasuk bimbingan PKL Anda.']);
        exit;
    }

    $absensi = [];
    $stmt_a = $conn->prepare("
        SELECT id_absen, tanggal, waktu_absen, status, foto_selfie, keterangan, lokasi, catatan_pembimbing, status_validasi
        FROM pkl_absensi
        WHERE id_siswa = ?
        ORDER BY tanggal DESC, waktu_absen DESC
        LIMIT 60
    ");
    if ($stmt_a) {
        $stmt_a->bind_param('i', $id_siswa);
        $stmt_a->execute();
        $res_a = $stmt_a->get_result();
        while ($row = $res_a->fetch_assoc()) {
            $absensi[] = $row;
        }
        $stmt_a->close();
    }

    $jurnal = [];
    $stmt_j = $conn->prepare("
        SELECT id_jurnal, tanggal, judul_kegiatan, kegiatan_harian, foto_kegiatan, catatan_pembimbing, status_validasi, created_at
        FROM pkl_jurnal
        WHERE id_siswa = ?
        ORDER BY tanggal DESC, id_jurnal DESC
        LIMIT 60
    ");
    if ($stmt_j) {
        $stmt_j->bind_param('i', $id_siswa);
        $stmt_j->execute();
        $res_j = $stmt_j->get_result();
        while ($row = $res_j->fetch_assoc()) {
            $jurnal[] = $row;
        }
        $stmt_j->close();
    }

    echo json_encode([
        'status' => 'success',
        'siswa' => $siswa_info,
        'absensi' => $absensi,
        'jurnal' => $jurnal,
    ]);
    exit;
}

if ($action === 'cek_plagiarisme') {
    $id_laporan = isset($_REQUEST['id_laporan']) ? (int)$_REQUEST['id_laporan'] : 0;
    if ($id_laporan <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'ID laporan tidak valid.']);
        exit;
    }

    // Pastikan laporan ini milik siswa bimbingan guru yang login
    $stmt_v = $conn->prepare("
        SELECT pl.id_laporan
        FROM pkl_laporan pl
        INNER JOIN data_pkl dp ON dp.id_siswa = pl.id_siswa AND dp.id_guru = ?
        WHERE pl.id_laporan = ?
        LIMIT 1
    ");
    $stmt_v->bind_param('ii', $id_guru, $id_laporan);
    $stmt_v->execute();
    $owned = $stmt_v->get_result()->num_rows > 0;
    $stmt_v->close();

    if (!$owned) {
        echo json_encode(['status' => 'error', 'message' => 'Data laporan tidak ditemukan atau bukan siswa bimbingan Anda.']);
        exit;
    }

    $result = pkl_check_laporan_plagiarism($conn, $id_laporan);
    echo json_encode($result, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Metode permintaan tidak valid.']);
    exit;
}

if ($action === 'validasi_absen') {
    $id_absen = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $status_validasi = $_POST['status_validasi'] ?? 'disetujui';
    $catatan = trim((string)($_POST['catatan_pembimbing'] ?? ''));
    if (!in_array($status_validasi, ['menunggu', 'disetujui', 'ditolak'], true)) {
        $status_validasi = 'disetujui';
    }

    // Verifikasi kepemilikan bimbingan
    $stmt_v = $conn->prepare("
        SELECT pa.id_absen
        FROM pkl_absensi pa
        INNER JOIN data_pkl dp ON dp.id_siswa = pa.id_siswa AND dp.id_guru = ?
        WHERE pa.id_absen = ?
        LIMIT 1
    ");
    $stmt_v->bind_param('ii', $id_guru, $id_absen);
    $stmt_v->execute();
    $owned = $stmt_v->get_result()->num_rows > 0;
    $stmt_v->close();

    if (!$owned) {
        echo json_encode(['status' => 'error', 'message' => 'Data absensi tidak ditemukan atau bukan siswa bimbingan Anda.']);
        exit;
    }

    $now = date('Y-m-d H:i:s');
    $stmt_u = $conn->prepare("
        UPDATE pkl_absensi
        SET status_validasi = ?, catatan_pembimbing = ?, validated_at = ?
        WHERE id_absen = ?
    ");
    $stmt_u->bind_param('sssi', $status_validasi, $catatan, $now, $id_absen);
    if ($stmt_u->execute()) {
        echo json_encode([
            'status' => 'success',
            'message' => 'Validasi kehadiran PKL berhasil disimpan.',
            'status_validasi' => $status_validasi,
            'catatan_pembimbing' => $catatan,
        ]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan validasi: ' . $stmt_u->error]);
    }
    $stmt_u->close();
    exit;
}

if ($action === 'validasi_jurnal') {
    $id_jurnal = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $status_validasi = $_POST['status_validasi'] ?? 'disetujui';
    $catatan = trim((string)($_POST['catatan_pembimbing'] ?? ''));
    if (!in_array($status_validasi, ['menunggu', 'disetujui', 'revisi'], true)) {
        $status_validasi = 'disetujui';
    }

    $stmt_v = $conn->prepare("
        SELECT pj.id_jurnal
        FROM pkl_jurnal pj
        INNER JOIN data_pkl dp ON dp.id_siswa = pj.id_siswa AND dp.id_guru = ?
        WHERE pj.id_jurnal = ?
        LIMIT 1
    ");
    $stmt_v->bind_param('ii', $id_guru, $id_jurnal);
    $stmt_v->execute();
    $owned = $stmt_v->get_result()->num_rows > 0;
    $stmt_v->close();

    if (!$owned) {
        echo json_encode(['status' => 'error', 'message' => 'Data jurnal tidak ditemukan atau bukan siswa bimbingan Anda.']);
        exit;
    }

    $now = date('Y-m-d H:i:s');
    $stmt_u = $conn->prepare("
        UPDATE pkl_jurnal
        SET status_validasi = ?, catatan_pembimbing = ?, validated_at = ?
        WHERE id_jurnal = ?
    ");
    $stmt_u->bind_param('sssi', $status_validasi, $catatan, $now, $id_jurnal);
    if ($stmt_u->execute()) {
        echo json_encode([
            'status' => 'success',
            'message' => 'Validasi jurnal harian PKL berhasil disimpan.',
            'status_validasi' => $status_validasi,
            'catatan_pembimbing' => $catatan,
        ]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan validasi: ' . $stmt_u->error]);
    }
    $stmt_u->close();
    exit;
}

if ($action === 'validasi_laporan') {
    $id_laporan = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $status_validasi = $_POST['status_validasi'] ?? 'disetujui';
    $catatan = trim((string)($_POST['catatan_pembimbing'] ?? ''));
    if (!in_array($status_validasi, ['menunggu', 'disetujui', 'revisi'], true)) {
        $status_validasi = 'disetujui';
    }

    $stmt_v = $conn->prepare("
        SELECT pl.id_laporan
        FROM pkl_laporan pl
        INNER JOIN data_pkl dp ON dp.id_siswa = pl.id_siswa AND dp.id_guru = ?
        WHERE pl.id_laporan = ?
        LIMIT 1
    ");
    $stmt_v->bind_param('ii', $id_guru, $id_laporan);
    $stmt_v->execute();
    $owned = $stmt_v->get_result()->num_rows > 0;
    $stmt_v->close();

    if (!$owned) {
        echo json_encode(['status' => 'error', 'message' => 'Data laporan PKL tidak ditemukan atau bukan siswa bimbingan Anda.']);
        exit;
    }

    $now = date('Y-m-d H:i:s');
    $stmt_u = $conn->prepare("
        UPDATE pkl_laporan
        SET status_validasi = ?, catatan_pembimbing = ?, validated_at = ?
        WHERE id_laporan = ?
    ");
    $stmt_u->bind_param('sssi', $status_validasi, $catatan, $now, $id_laporan);
    if ($stmt_u->execute()) {
        echo json_encode([
            'status' => 'success',
            'message' => 'Validasi laporan PKL siswa berhasil disimpan.',
            'status_validasi' => $status_validasi,
            'catatan_pembimbing' => $catatan,
        ]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan validasi: ' . $stmt_u->error]);
    }
    $stmt_u->close();
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Aksi tidak dikenali.']);
