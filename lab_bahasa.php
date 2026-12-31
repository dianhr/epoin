<?php
date_default_timezone_set('Asia/Jakarta');
session_start();
include 'config/koneksi.php';
require_once __DIR__ . '/includes/lab_bahasa_db.php';

lab_bahasa_ensure_tables($conn);

$langs = lab_bahasa_languages();
$modes = lab_bahasa_modes();

function lbs_h($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

// Identitas pengguna (siswa login atau preview guru/admin)
$id_siswa_login = (int)($_SESSION['siswa_id'] ?? ($_SESSION['id_siswa'] ?? 0));
$id_kelas_login = (int)($_SESSION['id_kelas'] ?? 0);
$nama_siswa_login = (string)($_SESSION['nama_siswa'] ?? ($_SESSION['nama_user'] ?? ''));
$nis_siswa_login  = (string)($_SESSION['nis'] ?? '');
$user_level = strtolower(trim((string)($_SESSION['level'] ?? '')));
$is_preview_staff = in_array($user_level, ['guru', 'walas', 'admin'], true);

if ($id_siswa_login <= 0 && !$is_preview_staff) {
    $redir = 'lab_bahasa.php' . (!empty($_SERVER['QUERY_STRING']) ? ('?' . $_SERVER['QUERY_STRING']) : '');
    header('Location: login.php?redirect=' . urlencode($redir));
    exit;
}

// Lengkapi data siswa dari DB jika perlu
if ($id_siswa_login > 0 && ($id_kelas_login <= 0 || $nama_siswa_login === '')) {
    if ($stSw = $conn->prepare("SELECT nama_siswa, nis, id_kelas FROM tb_siswa WHERE id_siswa = ? LIMIT 1")) {
        $stSw->bind_param('i', $id_siswa_login);
        $stSw->execute();
        if ($rsw = $stSw->get_result()->fetch_assoc()) {
            $nama_siswa_login = (string)$rsw['nama_siswa'];
            $nis_siswa_login  = (string)$rsw['nis'];
            $id_kelas_login   = (int)$rsw['id_kelas'];
        }
        $stSw->close();
    }
}

$token = trim((string)($_GET['token'] ?? ($_POST['token'] ?? '')));

// =========================================================================
// ENDPOINT AJAX SIMPAN HASIL PRAKTIK SISWA (REKAMAN AUDIO + TRANSKRIP + DIKTE)
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_submit_lab'])) {
    header('Content-Type: application/json; charset=utf-8');
    if ($id_siswa_login <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Mode preview guru/admin tidak menyimpan hasil siswa.']);
        exit;
    }

    $id_sesi   = (int)($_POST['id_sesi'] ?? 0);
    $transkrip = trim((string)($_POST['transkrip_ucapan'] ?? ''));
    $dikte     = trim((string)($_POST['jawaban_dikte'] ?? ''));
    $skor_raw  = $_POST['skor_otomatis'] ?? '';
    $skor_auto = is_numeric($skor_raw) ? max(0, min(100, round((float)$skor_raw, 2))) : null;

    if ($id_sesi <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Sesi lab bahasa tidak valid.']);
        exit;
    }

    // Pastikan sesi aktif
    $stCek = $conn->prepare("SELECT id_sesi FROM lms_lab_sesi WHERE id_sesi = ? AND status = 'aktif' LIMIT 1");
    $stCek->bind_param('i', $id_sesi);
    $stCek->execute();
    $sesiOk = ($stCek->get_result()->num_rows > 0);
    $stCek->close();

    if (!$sesiOk) {
        echo json_encode(['ok' => false, 'message' => 'Sesi lab bahasa tidak ditemukan atau sudah ditutup.']);
        exit;
    }

    // Ambil rekaman lama jika ada
    $existingRec = null;
    if ($stOld = $conn->prepare("SELECT audio_rekaman FROM lms_lab_hasil WHERE id_sesi = ? AND id_siswa = ? LIMIT 1")) {
        $stOld->bind_param('ii', $id_sesi, $id_siswa_login);
        $stOld->execute();
        if ($ro = $stOld->get_result()->fetch_assoc()) $existingRec = $ro['audio_rekaman'];
        $stOld->close();
    }

    // Simpan upload rekaman suara siswa (jika ada)
    $finalRec = $existingRec;
    if (!empty($_FILES['audio_rekaman']['tmp_name']) && ($_FILES['audio_rekaman']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
        if (($_FILES['audio_rekaman']['size'] ?? 0) > 15 * 1024 * 1024) {
            echo json_encode(['ok' => false, 'message' => 'Ukuran rekaman audio melebihi 15 MB.']);
            exit;
        }
        $ext = strtolower(pathinfo($_FILES['audio_rekaman']['name'] ?? 'rec.webm', PATHINFO_EXTENSION));
        if (!in_array($ext, ['webm', 'ogg', 'mp4', 'm4a', 'wav', 'mp3'], true)) {
            $ext = 'webm';
        }
        $recDir = __DIR__ . '/uploads/lab_bahasa/rekaman/';
        if (!is_dir($recDir)) @mkdir($recDir, 0755, true);
        $fname = 's' . $id_sesi . '_u' . $id_siswa_login . '_' . time() . '.' . $ext;
        if (move_uploaded_file($_FILES['audio_rekaman']['tmp_name'], $recDir . $fname)) {
            if (!empty($existingRec) && is_file(__DIR__ . '/' . ltrim($existingRec, '/'))) {
                @unlink(__DIR__ . '/' . ltrim($existingRec, '/'));
            }
            $finalRec = 'uploads/lab_bahasa/rekaman/' . $fname;
        }
    }

    $nowStr = date('Y-m-d H:i:s');
    $stUp = $conn->prepare("
        INSERT INTO lms_lab_hasil
            (id_sesi, id_siswa, id_kelas, nama_siswa, nis, transkrip_ucapan, jawaban_dikte, audio_rekaman, skor_otomatis, status_kumpul, submitted_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'selesai', ?)
        ON DUPLICATE KEY UPDATE
            nama_siswa = VALUES(nama_siswa),
            nis = VALUES(nis),
            transkrip_ucapan = VALUES(transkrip_ucapan),
            jawaban_dikte = VALUES(jawaban_dikte),
            audio_rekaman = COALESCE(VALUES(audio_rekaman), audio_rekaman),
            skor_otomatis = VALUES(skor_otomatis),
            status_kumpul = IF(nilai_guru IS NOT NULL, 'dinilai', 'selesai'),
            submitted_at = VALUES(submitted_at)
    ");
    if (!$stUp) {
        echo json_encode(['ok' => false, 'message' => 'Gagal menyiapkan penyimpanan: ' . $conn->error]);
        exit;
    }
    $stUp->bind_param('iiisssssds', $id_sesi, $id_siswa_login, $id_kelas_login, $nama_siswa_login, $nis_siswa_login, $transkrip, $dikte, $finalRec, $skor_auto, $nowStr);
    if ($stUp->execute()) {
        $stUp->close();
        echo json_encode([
            'ok' => true,
            'message' => 'Hasil praktik Virtual Lab Bahasa berhasil dikirim ke guru!',
            'audio_url' => $finalRec ? $finalRec : null,
            'submitted_at' => $nowStr,
        ]);
    } else {
        $err = $stUp->error;
        $stUp->close();
        echo json_encode(['ok' => false, 'message' => 'Gagal menyimpan hasil: ' . $err]);
    }
    exit;
}

// =========================================================================
// LOAD SESI AKTIF (BY TOKEN) ATAU DAFTAR SESI KELAS SISWA
// =========================================================================
$active_sesi = null;
$existing_hasil = null;
$daftar_sesi_siswa = [];

if ($token !== '') {
    $st = $conn->prepare("
        SELECT s.*, m.nama_mapel, g.nama_guru
        FROM lms_lab_sesi s
        LEFT JOIN mapel m ON m.id_mapel = s.id_mapel
        LEFT JOIN guru g ON g.id_guru = s.id_guru
        WHERE s.share_token = ?
        LIMIT 1
    ");
    if ($st) {
        $st->bind_param('s', $token);
        $st->execute();
        $active_sesi = $st->get_result()->fetch_assoc();
        $st->close();
    }
    if ($active_sesi && $active_sesi['status'] !== 'aktif' && !$is_preview_staff) {
        $active_sesi = null;
    }
    if ($active_sesi && $id_siswa_login > 0) {
        $sidA = (int)$active_sesi['id_sesi'];
        if ($stH = $conn->prepare("SELECT * FROM lms_lab_hasil WHERE id_sesi = ? AND id_siswa = ? LIMIT 1")) {
            $stH->bind_param('ii', $sidA, $id_siswa_login);
            $stH->execute();
            $existing_hasil = $stH->get_result()->fetch_assoc();
            $stH->close();
        }
    }
} else {
    // Tampilkan daftar sesi aktif untuk kelas siswa ini
    $sqlList = "
        SELECT DISTINCT s.*, m.nama_mapel, g.nama_guru,
               h.skor_otomatis, h.nilai_guru, h.status_kumpul
        FROM lms_lab_sesi s
        LEFT JOIN mapel m ON m.id_mapel = s.id_mapel
        LEFT JOIN guru g ON g.id_guru = s.id_guru
        LEFT JOIN lms_lab_sesi_kelas sk ON sk.id_sesi = s.id_sesi
        LEFT JOIN lms_lab_hasil h ON h.id_sesi = s.id_sesi AND h.id_siswa = ?
        WHERE s.status = 'aktif'
          AND (sk.id_kelas = ? OR NOT EXISTS (SELECT 1 FROM lms_lab_sesi_kelas sk2 WHERE sk2.id_sesi = s.id_sesi))
        ORDER BY s.created_at DESC
    ";
    if ($stL = $conn->prepare($sqlList)) {
        $stL->bind_param('ii', $id_siswa_login, $id_kelas_login);
        if ($stL->execute()) {
            $resL = $stL->get_result();
            while ($rl = $resL->fetch_assoc()) $daftar_sesi_siswa[] = $rl;
        }
        $stL->close();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Virtual Lab Bahasa — E-Poin SMKN 1 Cikampek</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <style>
        body { background: #f1f5f9; font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; color: #0f172a; }
        .vlab-hero {
            background: linear-gradient(125deg, #1e1b4b 0%, #312e81 55%, #0f766e 100%);
            color: #fff; border-radius: 18px; padding: 20px 24px;
            box-shadow: 0 10px 24px rgba(30, 27, 75, .18);
        }
        .vlab-card {
            background: #fff; border: 1px solid #e2e8f0; border-radius: 16px;
            box-shadow: 0 3px 12px rgba(15, 23, 42, .05); overflow: hidden;
        }
        .vlab-naskah {
            background: #f8fafc; border: 1.5px solid #cbd5e1; border-radius: 12px;
            padding: 16px 18px; font-size: 1.05rem; line-height: 1.75;
        }
        .vlab-rtl {
            direction: rtl; text-align: right; font-size: 1.4rem;
            font-family: 'Amiri', 'Traditional Arabic', 'Segoe UI', serif;
        }
        .rec-pulse {
            animation: recPulse 1.1s infinite;
        }
        @keyframes recPulse {
            0%, 100% { box-shadow: 0 0 0 0 rgba(239, 68, 68, 0.5); }
            50% { box-shadow: 0 0 0 10px rgba(239, 68, 68, 0); }
        }
        .live-listener-box {
            background: linear-gradient(135deg, #fff5f5 0%, #ffffff 55%, #ecfdf5 100%);
            border: 2px solid #ef4444;
            border-radius: 16px;
            padding: 14px 18px;
            margin-bottom: 18px;
            box-shadow: 0 8px 22px rgba(239, 68, 68, .12);
        }
        .live-listener-box.is-connected {
            border-color: #16a34a;
            background: linear-gradient(135deg, #f0fdf4 0%, #ffffff 60%, #eff6ff 100%);
            box-shadow: 0 8px 22px rgba(22, 163, 74, .12);
        }
        @keyframes liveDotBlink {
            0%, 100% { opacity: 1; transform: scale(1); }
            50% { opacity: .35; transform: scale(1.3); }
        }
        .live-dot-s {
            display: inline-block; width: 9px; height: 9px; border-radius: 50%;
            background: #fff; margin-right: 6px; animation: liveDotBlink 1.1s infinite;
        }
        /* ===== ZELLO-STYLE LIVE WALKIE-TALKIE CONSOLE (SISWA / HP) ===== */
        .zello-shell {
            background: linear-gradient(165deg, #0b1120 0%, #111c33 55%, #0f172a 100%);
            color: #f8fafc;
            border-radius: 24px;
            border: 1.5px solid rgba(148, 163, 184, 0.18);
            box-shadow: 0 18px 40px rgba(2, 6, 23, 0.34);
            overflow: hidden;
            margin-bottom: 18px;
        }
        .min-w-0 { min-width: 0 !important; }
        .zello-top {
            padding: 14px 16px;
            background: rgba(255, 255, 255, 0.04);
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            max-width: 100%;
            overflow: hidden;
        }
        .zello-top > .min-w-0 {
            flex: 1 1 0;
            min-width: 0;
            overflow: hidden;
        }
        .zello-top .badge {
            white-space: nowrap;
            font-size: 0.72rem;
            padding: 5px 10px !important;
        }
        .zello-ch-title {
            font-weight: 800;
            font-size: 0.98rem;
            color: #ffffff;
            line-height: 1.25;
        }
        .zello-ch-sub {
            font-size: 0.76rem;
            color: #94a3b8;
            line-height: 1.35;
        }
        .zello-speaker-bar {
            padding: 8px 16px;
            background: rgba(15, 23, 42, 0.72);
            border-bottom: 1px solid rgba(255, 255, 255, 0.06);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            font-size: 0.8rem;
            font-weight: 700;
            min-height: 38px;
        }
        .zello-stage {
            padding: 26px 18px 22px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            position: relative;
        }
        .zello-orb-wrap {
            position: relative;
            width: 196px;
            height: 196px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 4px auto 14px;
        }
        .zello-ring {
            position: absolute;
            inset: 0;
            border-radius: 50%;
            border: 3px solid rgba(148, 163, 184, 0.22);
            pointer-events: none;
            transition: all 0.25s ease;
        }
        .zello-ring.ring-pulse {
            animation: zelloRingPulse 1.6s cubic-bezier(0.22, 1, 0.36, 1) infinite;
        }
        @keyframes zelloRingPulse {
            0%   { transform: scale(0.92); opacity: 0.9; }
            100% { transform: scale(1.22); opacity: 0; }
        }
        .zello-ptt-btn {
            position: relative;
            z-index: 2;
            width: 162px;
            height: 162px;
            border-radius: 50%;
            border: 5px solid rgba(255, 255, 255, 0.14);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 6px;
            color: #fff;
            cursor: pointer;
            user-select: none;
            -webkit-tap-highlight-color: transparent;
            transition: transform 0.14s ease, box-shadow 0.22s ease, background 0.22s ease;
        }
        .zello-ptt-btn:active { transform: scale(0.95); }
        .zello-ptt-btn i { font-size: 2.6rem; line-height: 1; }
        .zello-ptt-label {
            font-size: 0.78rem;
            font-weight: 800;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            line-height: 1.2;
            padding: 0 10px;
        }
        /* State Themes */
        .zello-state-offline .zello-ptt-btn {
            background: radial-gradient(circle at 35% 30%, #334155, #1e293b 70%);
            box-shadow: 0 10px 26px rgba(0, 0, 0, 0.45), inset 0 2px 6px rgba(255,255,255,0.08);
            color: #cbd5e1;
        }
        .zello-state-available .zello-ptt-btn {
            background: radial-gradient(circle at 35% 30%, #f97316, #dc2626 72%);
            border-color: rgba(254, 202, 202, 0.45);
            box-shadow: 0 0 0 8px rgba(239, 68, 68, 0.18), 0 14px 32px rgba(220, 38, 38, 0.45);
        }
        .zello-state-available .zello-ring { border-color: rgba(239, 68, 68, 0.65); }

        .zello-state-listening .zello-ptt-btn {
            background: radial-gradient(circle at 35% 30%, #10b981, #047857 74%);
            border-color: rgba(167, 243, 208, 0.42);
            box-shadow: 0 0 0 8px rgba(16, 185, 129, 0.18), 0 14px 32px rgba(5, 150, 105, 0.40);
        }
        .zello-state-listening .zello-ring { border-color: rgba(16, 185, 129, 0.65); }

        .zello-state-hand .zello-ptt-btn {
            background: radial-gradient(circle at 35% 30%, #fbbf24, #d97706 74%);
            border-color: rgba(254, 243, 199, 0.55);
            box-shadow: 0 0 0 8px rgba(245, 158, 11, 0.22), 0 14px 32px rgba(217, 119, 6, 0.42);
            color: #1e293b;
        }
        .zello-state-hand .zello-ring { border-color: rgba(251, 191, 36, 0.72); }

        .zello-state-ready-mic .zello-ptt-btn {
            background: radial-gradient(circle at 35% 30%, #38bdf8, #2563eb 74%);
            border-color: rgba(191, 219, 254, 0.55);
            box-shadow: 0 0 0 8px rgba(59, 130, 246, 0.25), 0 14px 34px rgba(37, 99, 235, 0.48);
        }
        .zello-state-ready-mic .zello-ring { border-color: rgba(56, 189, 248, 0.75); }

        .zello-state-talking .zello-ptt-btn {
            background: radial-gradient(circle at 35% 30%, #ef4444, #b91c1c 74%);
            border-color: rgba(254, 202, 202, 0.65);
            box-shadow: 0 0 0 10px rgba(239, 68, 68, 0.28), 0 16px 38px rgba(220, 38, 38, 0.55);
        }
        .zello-state-talking .zello-ring { border-color: rgba(248, 113, 113, 0.85); }

        .zello-state-connecting .zello-ptt-btn {
            background: radial-gradient(circle at 35% 30%, #64748b, #334155 74%);
            border-color: rgba(226, 232, 240, 0.35);
            box-shadow: 0 10px 26px rgba(15, 23, 42, 0.5);
        }

        /* Equalizer Bars */
        .zello-eq {
            display: inline-flex;
            align-items: flex-end;
            justify-content: center;
            gap: 4px;
            height: 26px;
            margin-bottom: 8px;
        }
        .zello-eq span {
            width: 5px;
            height: 5px;
            border-radius: 99px;
            background: rgba(148, 163, 184, 0.35);
            transition: height 0.08s linear, background-color 0.15s ease;
        }
        .zello-eq.realtime span {
            animation: none !important;
        }
        .zello-eq.active span {
            background: #34d399;
            animation: zelloEqBounce 0.9s ease-in-out infinite;
        }
        .zello-eq.active.talking span { background: #f87171; }
        .zello-eq.active span:nth-child(1) { animation-delay: 0.05s; }
        .zello-eq.active span:nth-child(2) { animation-delay: 0.18s; }
        .zello-eq.active span:nth-child(3) { animation-delay: 0.32s; }
        .zello-eq.active span:nth-child(4) { animation-delay: 0.12s; }
        .zello-eq.active span:nth-child(5) { animation-delay: 0.26s; }
        .zello-eq.active span:nth-child(6) { animation-delay: 0.40s; }
        .zello-eq.active span:nth-child(7) { animation-delay: 0.15s; }
        .zello-eq.active span:nth-child(8) { animation-delay: 0.30s; }
        .zello-eq.active span:nth-child(9) { animation-delay: 0.08s; }
        @keyframes zelloEqBounce {
            0%, 100% { height: 5px; }
            50%      { height: 22px; }
        }
        .zello-hint {
            font-size: 0.8rem;
            color: #cbd5e1;
            max-width: 340px;
            line-height: 1.4;
        }
        .zello-controls {
            padding: 12px 16px;
            background: rgba(2, 6, 23, 0.48);
            border-top: 1px solid rgba(255, 255, 255, 0.08);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }
        .zello-vol-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.14);
            border-radius: 999px;
            padding: 5px 12px;
        }
        .zello-vol-pill input[type="range"] {
            width: 88px;
            accent-color: #10b981;
        }
        .zello-room-chips {
            padding: 10px 16px 14px;
            background: rgba(2, 6, 23, 0.32);
            border-top: 1px solid rgba(255, 255, 255, 0.07);
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            justify-content: center;
        }
        .zello-ai-bar {
            padding: 8px 16px;
            background: rgba(15, 23, 42, 0.55);
            border-top: 1px solid rgba(255, 255, 255, 0.07);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: center;
            gap: 7px;
        }
        .zello-ai-chip {
            border: 1px solid rgba(148, 163, 184, 0.35);
            background: rgba(255, 255, 255, 0.06);
            color: #cbd5e1;
            border-radius: 999px;
            padding: 4px 11px;
            font-size: 0.72rem;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: all 0.16s ease;
        }
        .zello-ai-chip.is-on {
            background: rgba(16, 185, 129, 0.22);
            border-color: rgba(52, 211, 153, 0.65);
            color: #6ee7b7;
        }
        .zello-ai-chip.clarity.is-on {
            background: rgba(56, 189, 248, 0.2);
            border-color: rgba(125, 211, 252, 0.65);
            color: #bae6fd;
        }
        .rec-vu-wrap {
            height: 7px;
            background: #e2e8f0;
            border-radius: 999px;
            overflow: hidden;
            margin-top: 6px;
        }
        .rec-vu-bar {
            height: 100%;
            width: 0%;
            background: linear-gradient(90deg, #10b981 0%, #f59e0b 75%, #ef4444 100%);
            transition: width 0.1s linear;
        }
        @media (max-width: 575.98px) {
            .vlab-hero { padding: 14px 16px; border-radius: 16px; }
            .vlab-hero h4 { font-size: 1.05rem; }
            .zello-shell { border-radius: 20px; }
            .zello-orb-wrap { width: 184px; height: 184px; }
            .zello-ptt-btn { width: 152px; height: 152px; }
            .zello-controls { justify-content: center; }
        }
    </style>
</head>
<body class="py-3 py-md-4">
<div class="container" style="max-width: 1020px;">
    <div class="vlab-hero mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="small text-uppercase fw-bold" style="color:#fde68a; letter-spacing:0.06em;">
                <i class="fas fa-headphones-alt me-1"></i>Virtual Lab Bahasa &bull; SMKN 1 Cikampek
            </div>
            <h4 class="fw-bold mb-1">
                <?= $active_sesi ? lbs_h($active_sesi['judul']) : 'Ruang Praktik Virtual Lab Bahasa' ?>
            </h4>
            <div class="small opacity-75">
                <?= $is_preview_staff ? 'Mode Preview Guru / Admin' : ('Siswa: ' . lbs_h($nama_siswa_login) . ($nis_siswa_login ? ' (' . lbs_h($nis_siswa_login) . ')' : '')) ?>
            </div>
        </div>
        <div class="d-flex gap-2">
            <?php if ($token !== ''): ?>
                <a href="<?= $is_preview_staff ? 'guru/lms/lab_bahasa.php' : 'lab_bahasa.php' ?>" class="btn btn-outline-light btn-sm rounded-pill px-3">
                    <i class="fas fa-arrow-left me-1"></i><?= $is_preview_staff ? 'Kembali ke Guru' : 'Daftar Sesi' ?>
                </a>
            <?php else: ?>
                <a href="<?= $is_preview_staff ? 'guru/lms/lab_bahasa.php' : 'pages/osis/dashboard.php' ?>" class="btn btn-outline-light btn-sm rounded-pill px-3">
                    <i class="fas fa-arrow-left me-1"></i>Kembali
                </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- SALURAN AUDIO REALTIME (ZELLO-STYLE WALKIE-TALKIE LIVE) -->
    <div id="liveListenerWrap" class="mb-3">
        <div class="zello-shell zello-state-offline">
            <div class="zello-top">
                <div>
                    <div class="zello-ch-title"><i class="fas fa-broadcast-tower text-info me-2"></i>Saluran Live Kelas</div>
                    <div class="zello-ch-sub">Memeriksa siaran audio aktif dari guru...</div>
                </div>
                <span class="badge rounded-pill bg-secondary px-3 py-2">STANDBY</span>
            </div>
            <div class="zello-stage">
                <div class="zello-orb-wrap">
                    <div class="zello-ring"></div>
                    <button type="button" class="zello-ptt-btn" onclick="window.__lbLiveRefresh && window.__lbLiveRefresh()">
                        <i class="fas fa-sync-alt fa-spin"></i>
                        <span class="zello-ptt-label">Memeriksa...</span>
                    </button>
                </div>
                <div class="zello-hint">Menunggu saluran siaran audio dari guru.</div>
            </div>
        </div>
    </div>
    <audio id="liveRemoteAudio" autoplay playsinline class="d-none"></audio>

    <?php if ($token !== '' && !$active_sesi): ?>
        <div class="alert alert-warning rounded-4 p-4 text-center">
            <h5 class="fw-bold mb-1">Sesi Virtual Lab Bahasa Tidak Ditemukan</h5>
            <p class="small mb-3">Tautan mungkin sudah tidak aktif atau masih berstatus draft.</p>
            <a href="<?= $is_preview_staff ? 'guru/lms/lab_bahasa.php' : 'lab_bahasa.php' ?>" class="btn btn-primary rounded-pill px-4">Kembali</a>
        </div>
    <?php elseif ($active_sesi):
        $lMeta = $langs[$active_sesi['bahasa']] ?? $langs['en-US'];
        $isRtl = ($lMeta['dir'] === 'rtl');
        $modeAktif = (string)$active_sesi['mode_latihan'];
        $showSpeaking  = in_array($modeAktif, ['kombinasi', 'speaking'], true);
        $showDictation = in_array($modeAktif, ['kombinasi', 'dictation'], true);
    ?>
        <!-- Info Sesi & Nilai Guru jika sudah dinilai -->
        <div class="vlab-card p-3 mb-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="d-flex flex-wrap gap-1 align-items-center">
                    <span class="badge border <?= lbs_h($lMeta['badge_cls']) ?> px-3 py-2"><?= lbs_h($lMeta['nama']) ?></span>
                    <span class="badge bg-light text-dark border px-3 py-2"><?= lbs_h($modes[$modeAktif] ?? $modeAktif) ?></span>
                    <span class="small text-muted ms-1">Guru: <strong><?= lbs_h($active_sesi['nama_guru'] ?: '-') ?></strong></span>
                </div>
                <?php if ($existing_hasil && $existing_hasil['nilai_guru'] !== null): ?>
                    <span class="badge bg-success rounded-pill px-3 py-2 fs-6">
                        <i class="fas fa-award me-1"></i>Nilai Guru: <?= lbs_h($existing_hasil['nilai_guru']) ?>
                    </span>
                <?php elseif ($existing_hasil): ?>
                    <span class="badge bg-primary-subtle text-primary rounded-pill px-3 py-2">
                        <i class="fas fa-check-circle me-1"></i>Sudah Dikirim (<?= date('d/m H:i', strtotime($existing_hasil['submitted_at'])) ?>)
                    </span>
                <?php endif; ?>
            </div>
            <?php if (!empty($active_sesi['instruksi'])): ?>
                <div class="alert alert-info py-2 px-3 small mt-2 mb-0">
                    <strong><i class="fas fa-info-circle me-1"></i>Instruksi Guru:</strong> <?= nl2br(lbs_h($active_sesi['instruksi'])) ?>
                </div>
            <?php endif; ?>
            <?php if ($existing_hasil && !empty($existing_hasil['catatan_guru'])): ?>
                <div class="alert alert-success py-2 px-3 small mt-2 mb-0">
                    <strong><i class="fas fa-comment-dots me-1"></i>Umpan Balik Guru:</strong> <?= nl2br(lbs_h($existing_hasil['catatan_guru'])) ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- STUDIO 1: LISTENING (AUDIO / TTS) -->
        <div class="vlab-card p-3 p-md-4 mb-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h5 class="fw-bold mb-0 text-primary"><i class="fas fa-volume-up me-2"></i>1. Studio Listening (Menyimak)</h5>
                <div class="d-flex flex-wrap align-items-center gap-1">
                    <span class="small text-muted me-1">Kecepatan:</span>
                    <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 tts-rate-btn" data-rate="0.7">0.7x</button>
                    <button type="button" class="btn btn-sm btn-primary py-0 px-2 tts-rate-btn" data-rate="0.95">1x</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 tts-rate-btn" data-rate="1.2">1.2x</button>
                </div>
            </div>

            <?php if (!empty($active_sesi['audio_path'])): ?>
                <div class="mb-3 p-3 bg-light rounded-3 border">
                    <div class="small fw-semibold text-muted mb-1"><i class="fas fa-music me-1"></i>Audio Rekaman Guru:</div>
                    <audio id="guruAudioPlayer" controls class="w-100">
                        <source src="<?= lbs_h($active_sesi['audio_path']) ?>">
                    </audio>
                </div>
            <?php endif; ?>

            <div class="d-flex flex-wrap gap-2 mb-3">
                <button type="button" class="btn btn-primary btn-sm rounded-pill px-3" onclick="playTtsLab()">
                    <i class="fas fa-play me-1"></i>Putar Suara Otomatis (TTS <?= lbs_h($lMeta['short']) ?>)
                </button>
                <button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-3" onclick="stopTtsLab()">
                    <i class="fas fa-stop me-1"></i>Berhenti
                </button>
                <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3 ms-auto" onclick="toggleNaskahBox()">
                    <i class="fas fa-eye-slash me-1"></i>Sembunyikan / Tampilkan Naskah
                </button>
            </div>

            <div id="naskahWrapper">
                <div class="vlab-naskah <?= $isRtl ? 'vlab-rtl' : '' ?>" id="targetNaskahEl">
                    <?= nl2br(lbs_h($active_sesi['naskah_teks'])) ?>
                </div>
                <?php if (!empty($active_sesi['terjemahan'])): ?>
                    <div class="mt-2 small text-muted bg-light border rounded-3 p-2 px-3">
                        <strong>Terjemahan / Catatan:</strong> <?= nl2br(lbs_h($active_sesi['terjemahan'])) ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- STUDIO 2: SPEAKING & PRONUNCIATION -->
        <?php if ($showSpeaking): ?>
        <div class="vlab-card p-3 p-md-4 mb-3">
            <h5 class="fw-bold mb-2 text-success"><i class="fas fa-microphone-alt me-2"></i>2. Studio Speaking &amp; Pronunciation</h5>
            <p class="small text-muted mb-3">Rekam suara Anda membaca naskah di atas agar dapat didengarkan guru, atau gunakan <strong>Cek Pengucapan Otomatis</strong> untuk melihat akurasi pelafalan secara langsung.</p>

            <div class="row g-3">
                <div class="col-md-6">
                    <div class="border rounded-3 p-3 h-100 bg-light">
                        <div class="fw-bold small mb-2 d-flex flex-wrap justify-content-between align-items-center gap-1">
                            <span><i class="fas fa-record-vinyl text-danger me-1"></i>Rekam Suara (Untuk Dinilai Guru)</span>
                            <span id="recQualityBadge" class="badge rounded-pill bg-secondary" style="font-size:0.7rem;">AI Audio Siap</span>
                        </div>
                        <div class="d-flex flex-wrap gap-2 mb-2 align-items-center">
                            <div class="form-check form-switch mb-0 small">
                                <input class="form-check-input" type="checkbox" id="recAiNoiseChk" checked onchange="window.__lbSetAiSetting('noiseCancel', this.checked)">
                                <label class="form-check-label fw-semibold" for="recAiNoiseChk" style="font-size:0.74rem;">Noise Cancel</label>
                            </div>
                            <div class="form-check form-switch mb-0 small">
                                <input class="form-check-input" type="checkbox" id="recAiClarityChk" checked onchange="window.__lbSetAiSetting('voiceClarity', this.checked)">
                                <label class="form-check-label fw-semibold" for="recAiClarityChk" style="font-size:0.74rem;">Suara HD</label>
                            </div>
                        </div>
                        <div class="d-flex flex-wrap gap-2 mb-2">
                            <button type="button" id="btnStartRec" class="btn btn-danger btn-sm rounded-pill px-3" onclick="startAudioRec()">
                                <i class="fas fa-microphone me-1"></i>Mulai Rekam
                            </button>
                            <button type="button" id="btnStopRec" class="btn btn-secondary btn-sm rounded-pill px-3 d-none" onclick="stopAudioRec()">
                                <i class="fas fa-stop me-1"></i>Selesai Rekam
                            </button>
                            <span id="recTimer" class="small text-danger fw-bold align-self-center"></span>
                        </div>
                        <div class="rec-vu-wrap d-none" id="recVuWrap">
                            <div class="rec-vu-bar" id="recVuBar"></div>
                        </div>
                        <audio id="studentRecPreview" controls class="w-100 mt-2 <?= !empty($existing_hasil['audio_rekaman']) ? '' : 'd-none' ?>">
                            <?php if (!empty($existing_hasil['audio_rekaman'])): ?>
                                <source src="<?= lbs_h($existing_hasil['audio_rekaman']) ?>">
                            <?php endif; ?>
                        </audio>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="border rounded-3 p-3 h-100 bg-light">
                        <div class="fw-bold small mb-2"><i class="fas fa-spell-check text-success me-1"></i>Cek Pengucapan Otomatis (Speech-to-Text)</div>
                        <div class="d-flex flex-wrap gap-2 mb-2">
                            <button type="button" id="btnStartStt" class="btn btn-success btn-sm rounded-pill px-3" onclick="toggleSpeechCheck()">
                                <i class="fas fa-assistive-listening-systems me-1"></i>Mulai Uji Pelafalan
                            </button>
                            <span id="sttScoreBadge" class="badge bg-secondary rounded-pill align-self-center px-3 py-2">Skor: -</span>
                        </div>
                        <textarea id="inputTranskrip" rows="3" class="form-control form-control-sm <?= $isRtl ? 'text-end' : '' ?>" dir="<?= $isRtl ? 'rtl' : 'ltr' ?>" placeholder="Hasil deteksi ucapan Anda akan muncul di sini..."><?= lbs_h($existing_hasil['transkrip_ucapan'] ?? '') ?></textarea>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- STUDIO 3: DICTATION -->
        <?php if ($showDictation): ?>
        <div class="vlab-card p-3 p-md-4 mb-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <h5 class="fw-bold mb-0 text-warning-emphasis"><i class="fas fa-keyboard me-2"></i>3. Studio Dictation (Dikte Interaktif)</h5>
                <span id="dikteScoreBadge" class="badge bg-secondary rounded-pill px-3 py-2">Akurasi Dikte: -</span>
            </div>
            <p class="small text-muted mb-2">Sembunyikan naskah di atas, dengarkan audio/TTS, lalu ketik ulang kalimat yang Anda dengar:</p>
            <textarea id="inputDikte" rows="3" class="form-control mb-2 <?= $isRtl ? 'vlab-rtl' : '' ?>" dir="<?= $isRtl ? 'rtl' : 'ltr' ?>" placeholder="Ketik kalimat yang Anda dengar di sini..."><?= lbs_h($existing_hasil['jawaban_dikte'] ?? '') ?></textarea>
            <button type="button" class="btn btn-outline-warning text-dark btn-sm fw-semibold rounded-pill px-3" onclick="checkDictationScore()">
                <i class="fas fa-check-double me-1"></i>Periksa Akurasi Dikte
            </button>
        </div>
        <?php endif; ?>

        <!-- TOMBOL KIRIM KE GURU -->
        <div class="vlab-card p-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div id="submitStatusMsg" class="small text-muted">
                Pastikan rekaman suara / hasil latihan sudah sesuai sebelum dikirim ke guru.
            </div>
            <button type="button" id="btnSubmitLab" class="btn btn-primary fw-bold rounded-pill px-4" onclick="submitLabResult()" <?= $is_preview_staff ? 'disabled title="Mode Preview Guru"' : '' ?>>
                <i class="fas fa-paper-plane me-1"></i>Kirim Hasil ke Guru
            </button>
        </div>

        <script>
        const LAB_CONFIG = {
            idSesi: <?= (int)$active_sesi['id_sesi'] ?>,
            token: <?= json_encode($active_sesi['share_token']) ?>,
            langKode: <?= json_encode($active_sesi['bahasa']) ?>,
            ttsLang: <?= json_encode($lMeta['tts_lang']) ?>,
            sttLang: <?= json_encode($lMeta['stt_lang']) ?>,
            targetText: <?= json_encode($active_sesi['naskah_teks'], JSON_UNESCAPED_UNICODE) ?>
        };
        let currentTtsRate = 0.95;
        let mediaRecorder = null;
        let recordedChunks = [];
        let recordedBlob = null;
        let recInterval = null;
        let recSec = 0;
        let lastAutoScore = <?= $existing_hasil && $existing_hasil['skor_otomatis'] !== null ? (float)$existing_hasil['skor_otomatis'] : 'null' ?>;

        document.querySelectorAll('.tts-rate-btn').forEach(btn => {
            btn.addEventListener('click', function () {
                document.querySelectorAll('.tts-rate-btn').forEach(b => {
                    b.classList.remove('btn-primary');
                    b.classList.add('btn-outline-secondary');
                });
                this.classList.remove('btn-outline-secondary');
                this.classList.add('btn-primary');
                currentTtsRate = parseFloat(this.dataset.rate) || 1.0;
                const audioEl = document.getElementById('guruAudioPlayer');
                if (audioEl) audioEl.playbackRate = currentTtsRate;
            });
        });

        let siswaTtsAudio = null;
        let siswaTtsQueue = [];
        let siswaTtsStopFlag = false;

        function splitTtsChunksSiswa(text, maxLen) {
            const clean = String(text || '').replace(/\s+/g, ' ').trim();
            if (!clean) return [];
            const parts = clean.split(/(?<=[.!?؟،。、\n])\s+/);
            const chunks = [];
            let cur = '';
            parts.forEach(p => {
                if ((cur + ' ' + p).trim().length <= maxLen) {
                    cur = (cur + ' ' + p).trim();
                } else {
                    if (cur) chunks.push(cur);
                    if (p.length <= maxLen) {
                        cur = p;
                    } else {
                        const words = p.split(' ');
                        let sub = '';
                        words.forEach(w => {
                            if ((sub + ' ' + w).trim().length <= maxLen) sub = (sub + ' ' + w).trim();
                            else { if (sub) chunks.push(sub); sub = w; }
                        });
                        cur = sub;
                    }
                }
            });
            if (cur) chunks.push(cur);
            return chunks;
        }

        function playFallbackTtsSiswa(text, langCode) {
            stopTtsLab();
            siswaTtsStopFlag = false;
            siswaTtsQueue = splitTtsChunksSiswa(text, 160);
            const nextChunk = () => {
                if (siswaTtsStopFlag || siswaTtsQueue.length === 0) return;
                const q = siswaTtsQueue.shift();
                const url = 'lab_bahasa_tts.php?lang=' + encodeURIComponent(langCode) + '&q=' + encodeURIComponent(q);
                siswaTtsAudio = new Audio(url);
                siswaTtsAudio.playbackRate = currentTtsRate;
                siswaTtsAudio.onended = nextChunk;
                siswaTtsAudio.onerror = () => {
                    alert('Gagal memutar audio TTS. Pastikan koneksi internet aktif atau putar audio rekaman guru.');
                };
                siswaTtsAudio.play().catch(() => {});
            };
            nextChunk();
        }

        function playTtsLab() {
            stopTtsLab();
            const shortPrefix = String(LAB_CONFIG.langKode || 'en').split('-')[0].toLowerCase();
            if ('speechSynthesis' in window) {
                const voices = window.speechSynthesis.getVoices() || [];
                const matched = voices.find(v => (v.lang || '').toLowerCase().startsWith(shortPrefix));
                if (matched && shortPrefix !== 'su') {
                    const u = new SpeechSynthesisUtterance(LAB_CONFIG.targetText);
                    u.voice = matched;
                    u.lang = matched.lang;
                    u.rate = currentTtsRate;
                    window.speechSynthesis.speak(u);
                    return;
                }
            }
            // Fallback otomatis ke proxy TTS (terutama Bahasa Arab & Sunda)
            playFallbackTtsSiswa(LAB_CONFIG.targetText, LAB_CONFIG.langKode);
        }

        function stopTtsLab() {
            siswaTtsStopFlag = true;
            siswaTtsQueue = [];
            if (siswaTtsAudio) {
                siswaTtsAudio.pause();
                siswaTtsAudio = null;
            }
            if ('speechSynthesis' in window) window.speechSynthesis.cancel();
        }
        if ('speechSynthesis' in window) {
            window.speechSynthesis.getVoices();
        }

        function toggleNaskahBox() {
            const el = document.getElementById('naskahWrapper');
            if (el) el.classList.toggle('d-none');
        }

        // Normalisasi & hitung kemiripan teks (0 - 100%)
        function normalizeLangText(str) {
            return String(str || '')
                .toLowerCase()
                .replace(/[\u064B-\u065F\u0670]/g, '') // hapus harakat Arab agar perbandingan adil
                .replace(/[.,!?;:"'()\[\]{}\-—–。、！？「」]/g, ' ')
                .replace(/\s+/g, ' ')
                .trim();
        }

        function computeSimilarityPct(target, actual) {
            const a = normalizeLangText(target);
            const b = normalizeLangText(actual);
            if (!a || !b) return 0;
            // Jika tanpa spasi (mis. Jepang), gunakan bigram karakter; selainnya gunakan perbandingan kata + karakter
            const useChars = (a.indexOf(' ') === -1);
            const tokensA = useChars ? Array.from(a.replace(/\s+/g, '')) : a.split(' ');
            const tokensB = useChars ? Array.from(b.replace(/\s+/g, '')) : b.split(' ');
            if (tokensA.length === 0) return 0;
            const freqB = {};
            tokensB.forEach(t => { freqB[t] = (freqB[t] || 0) + 1; });
            let match = 0;
            tokensA.forEach(t => {
                if (freqB[t] > 0) { match++; freqB[t]--; }
            });
            const precision = match / Math.max(1, tokensB.length);
            const recall = match / Math.max(1, tokensA.length);
            const f1 = (precision + recall) > 0 ? (2 * precision * recall) / (precision + recall) : 0;
            return Math.round(f1 * 100);
        }

        // MediaRecorder (Rekam suara siswa dengan AI Noise Cancellation & Voice Clarity HD)
        let recAudioMlProc = null;
        let recRawStream = null;
        async function startAudioRec() {
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                alert('Browser/perangkat Anda tidak mendukung perekaman mikrofon (pastikan akses via HTTPS).');
                return;
            }
            try {
                const rawStream = await navigator.mediaDevices.getUserMedia({
                    audio: { channelCount: 1, echoCancellation: true, noiseSuppression: true, autoGainControl: true },
                    video: false
                });
                recRawStream = rawStream;
                const vuWrap = document.getElementById('recVuWrap');
                const vuBar = document.getElementById('recVuBar');
                const qBadge = document.getElementById('recQualityBadge');
                if (vuWrap) vuWrap.classList.remove('d-none');

                let recordStream = rawStream;
                if (window.LabAudioML && typeof window.LabAudioML.createProcessor === 'function') {
                    recAudioMlProc = window.LabAudioML.createProcessor(rawStream, (m) => {
                        if (vuBar) vuBar.style.width = m.level + '%';
                        if (qBadge) {
                            qBadge.className = 'badge rounded-pill bg-' + m.qualityTone + (m.qualityTone === 'warning' || m.qualityTone === 'info' ? ' text-dark' : '');
                            qBadge.textContent = m.qualityLabel + ' • ' + m.qualityScore + '%';
                        }
                    });
                    recordStream = recAudioMlProc.stream || rawStream;
                    window.__lbActiveRecProc = recAudioMlProc;
                }

                recordedChunks = [];
                mediaRecorder = new MediaRecorder(recordStream);
                mediaRecorder.ondataavailable = e => { if (e.data.size > 0) recordedChunks.push(e.data); };
                mediaRecorder.onstop = () => {
                    recordedBlob = new Blob(recordedChunks, { type: mediaRecorder.mimeType || 'audio/webm' });
                    const prev = document.getElementById('studentRecPreview');
                    if (prev) {
                        prev.src = URL.createObjectURL(recordedBlob);
                        prev.classList.remove('d-none');
                    }
                    if (recAudioMlProc) { recAudioMlProc.destroy(); recAudioMlProc = null; window.__lbActiveRecProc = null; }
                    if (recRawStream) { recRawStream.getTracks().forEach(t => t.stop()); recRawStream = null; }
                    if (vuWrap) vuWrap.classList.add('d-none');
                    if (vuBar) vuBar.style.width = '0%';
                };
                mediaRecorder.start();
                recSec = 0;
                const btnS = document.getElementById('btnStartRec');
                const btnE = document.getElementById('btnStopRec');
                const timer = document.getElementById('recTimer');
                if (btnS) { btnS.classList.add('d-none'); }
                if (btnE) { btnE.classList.remove('d-none'); btnE.classList.add('rec-pulse'); }
                recInterval = setInterval(() => {
                    recSec++;
                    const m = String(Math.floor(recSec / 60)).padStart(2, '0');
                    const s = String(recSec % 60).padStart(2, '0');
                    if (timer) timer.textContent = 'Merekam ' + m + ':' + s;
                }, 1000);
            } catch (err) {
                alert('Gagal mengakses mikrofon: ' + err.message);
            }
        }

        function stopAudioRec() {
            if (mediaRecorder && mediaRecorder.state !== 'inactive') {
                mediaRecorder.stop();
            }
            if (recInterval) { clearInterval(recInterval); recInterval = null; }
            const btnS = document.getElementById('btnStartRec');
            const btnE = document.getElementById('btnStopRec');
            const timer = document.getElementById('recTimer');
            if (btnS) btnS.classList.remove('d-none');
            if (btnE) { btnE.classList.add('d-none'); btnE.classList.remove('rec-pulse'); }
            if (timer) timer.textContent = 'Rekaman siap dikirim.';
        }

        // Web Speech Recognition (Cek pengucapan otomatis)
        let sttRecog = null;
        let sttRunning = false;
        function toggleSpeechCheck() {
            const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
            if (!SR) {
                alert('Speech Recognition otomatis hanya didukung penuh di Chrome / Edge. Anda tetap bisa menggunakan Rekam Suara untuk dinilai guru.');
                return;
            }
            const btn = document.getElementById('btnStartStt');
            if (sttRunning && sttRecog) {
                sttRecog.stop();
                return;
            }
            sttRecog = new SR();
            sttRecog.lang = LAB_CONFIG.sttLang;
            sttRecog.continuous = true;
            sttRecog.interimResults = true;
            sttRunning = true;
            if (btn) {
                btn.classList.remove('btn-success');
                btn.classList.add('btn-danger', 'rec-pulse');
                btn.innerHTML = '<i class="fas fa-stop me-1"></i>Stop Uji Pelafalan';
            }
            let finalTxt = '';
            sttRecog.onresult = (ev) => {
                let interim = '';
                for (let i = ev.resultIndex; i < ev.results.length; i++) {
                    if (ev.results[i].isFinal) finalTxt += ev.results[i][0].transcript + ' ';
                    else interim += ev.results[i][0].transcript;
                }
                const full = (finalTxt + interim).trim();
                const ta = document.getElementById('inputTranskrip');
                if (ta) ta.value = full;
                const sc = computeSimilarityPct(LAB_CONFIG.targetText, full);
                lastAutoScore = sc;
                const b = document.getElementById('sttScoreBadge');
                if (b) {
                    b.textContent = 'Skor: ' + sc + '%';
                    b.className = 'badge rounded-pill align-self-center px-3 py-2 ' + (sc >= 75 ? 'bg-success' : (sc >= 50 ? 'bg-warning text-dark' : 'bg-danger'));
                }
            };
            sttRecog.onend = () => {
                sttRunning = false;
                if (btn) {
                    btn.classList.remove('btn-danger', 'rec-pulse');
                    btn.classList.add('btn-success');
                    btn.innerHTML = '<i class="fas fa-assistive-listening-systems me-1"></i>Mulai Uji Pelafalan';
                }
            };
            sttRecog.start();
        }

        function checkDictationScore() {
            const val = (document.getElementById('inputDikte')?.value || '').trim();
            const sc = computeSimilarityPct(LAB_CONFIG.targetText, val);
            lastAutoScore = sc;
            const b = document.getElementById('dikteScoreBadge');
            if (b) {
                b.textContent = 'Akurasi Dikte: ' + sc + '%';
                b.className = 'badge rounded-pill px-3 py-2 ' + (sc >= 75 ? 'bg-success' : (sc >= 50 ? 'bg-warning text-dark' : 'bg-danger'));
            }
        }

        async function submitLabResult() {
            const btn = document.getElementById('btnSubmitLab');
            const msg = document.getElementById('submitStatusMsg');
            const transkrip = (document.getElementById('inputTranskrip')?.value || '').trim();
            const dikte = (document.getElementById('inputDikte')?.value || '').trim();

            if (!recordedBlob && !transkrip && !dikte) {
                alert('Silakan rekam suara, uji pelafalan, atau isi dikte terlebih dahulu sebelum mengirim.');
                return;
            }
            if (lastAutoScore === null) {
                const refTxt = transkrip || dikte;
                if (refTxt) lastAutoScore = computeSimilarityPct(LAB_CONFIG.targetText, refTxt);
            }

            const fd = new FormData();
            fd.append('ajax_submit_lab', '1');
            fd.append('id_sesi', String(LAB_CONFIG.idSesi));
            fd.append('token', LAB_CONFIG.token);
            fd.append('transkrip_ucapan', transkrip);
            fd.append('jawaban_dikte', dikte);
            if (lastAutoScore !== null) fd.append('skor_otomatis', String(lastAutoScore));
            if (recordedBlob) {
                fd.append('audio_rekaman', recordedBlob, 'rekaman_siswa.webm');
            }

            if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Mengirim...'; }
            try {
                const res = await fetch('lab_bahasa.php', { method: 'POST', body: fd, credentials: 'same-origin' });
                const d = await res.json();
                if (d && d.ok) {
                    if (msg) msg.innerHTML = '<span class="text-success fw-bold"><i class="fas fa-check-circle me-1"></i>' + d.message + '</span>';
                } else {
                    if (msg) msg.innerHTML = '<span class="text-danger fw-bold">' + (d?.message || 'Gagal mengirim.') + '</span>';
                }
            } catch (e) {
                if (msg) msg.innerHTML = '<span class="text-danger fw-bold">Koneksi gagal: ' + e.message + '</span>';
            } finally {
                if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fas fa-paper-plane me-1"></i>Kirim Hasil ke Guru'; }
            }
        }
        </script>

    <?php else: ?>
        <!-- DAFTAR SESI LAB BAHASA UNTUK SISWA -->
        <?php if (empty($daftar_sesi_siswa)): ?>
            <div class="vlab-card p-5 text-center">
                <i class="fas fa-headphones-alt fa-3x text-primary opacity-50 mb-3"></i>
                <h5 class="fw-bold">Belum Ada Sesi Virtual Lab Bahasa</h5>
                <p class="small text-muted mb-0">Guru Anda belum membagikan latihan Virtual Lab Bahasa untuk kelas ini.</p>
            </div>
        <?php else: ?>
            <div class="row g-3">
                <?php foreach ($daftar_sesi_siswa as $ds):
                    $lM = $langs[$ds['bahasa']] ?? $langs['en-US'];
                ?>
                <div class="col-12 col-md-6">
                    <div class="vlab-card p-3 h-100 d-flex flex-column justify-content-between">
                        <div>
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="badge border <?= lbs_h($lM['badge_cls']) ?>"><?= lbs_h($lM['nama']) ?></span>
                                <?php if ($ds['nilai_guru'] !== null): ?>
                                    <span class="badge bg-success rounded-pill">Nilai: <?= lbs_h($ds['nilai_guru']) ?></span>
                                <?php elseif (!empty($ds['status_kumpul'])): ?>
                                    <span class="badge bg-primary-subtle text-primary rounded-pill">Sudah Dikerjakan</span>
                                <?php else: ?>
                                    <span class="badge bg-warning-subtle text-warning-emphasis rounded-pill">Belum Dikerjakan</span>
                                <?php endif; ?>
                            </div>
                            <h6 class="fw-bold mb-1"><?= lbs_h($ds['judul']) ?></h6>
                            <div class="small text-muted mb-3">
                                <?= lbs_h($ds['nama_mapel'] ?: 'Bahasa') ?> &bull; Guru: <?= lbs_h($ds['nama_guru'] ?: '-') ?>
                            </div>
                        </div>
                        <a href="lab_bahasa.php?token=<?= urlencode($ds['share_token']) ?>" class="btn btn-primary btn-sm rounded-pill w-100 fw-semibold">
                            <i class="fas fa-headphones me-1"></i>Masuk Ruang Lab Bahasa
                        </a>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<script src="assets/js/lab-audio-ml.js?v=<?= @filemtime(__DIR__ . '/assets/js/lab-audio-ml.js') ?: time() ?>"></script>
<script>
// =========================================================================
// SALURAN AUDIO REALTIME (WebRTC Listener — Siswa Mendengarkan Guru)
// =========================================================================
(function () {
    const LIVE_API_URL = 'lab_bahasa_live_api.php';
    const LIVE_RTC_CONFIG = {
        iceServers: [
            { urls: 'stun:stun.l.google.com:19302' },
            { urls: 'stun:stun1.l.google.com:19302' },
            { urls: 'stun:stun.cloudflare.com:3478' }
        ]
    };

    const st = {
        joined: false,
        roomId: 0,
        roomMeta: null,
        peerId: '',
        pc: null,
        iceQueue: [],
        iceOutBuffer: [],
        iceFlushTimer: null,
        pollTimer: null,
        pollInFlight: false,
        discoverTimer: null,
        reconnectTimer: null,
        reconnectAttempts: 0,
        connState: 'idle',
        muted: false,
        volume: 1.0,
        availableRooms: [],
        handRaised: false,
        canSpeak: false,
        micActive: false,
        micStream: null,
        micSender: null,
        micError: '',
        currentSpeaker: null
    };

    function tuneOpusSdp(sdp, maxBitrate) {
        if (!sdp || typeof sdp !== 'string') return sdp;
        const br = Math.max(16000, Math.min(48000, Number(maxBitrate) || 24000));
        const lines = sdp.split(/\r\n/);
        let opusPt = null;
        for (const line of lines) {
            const m = line.match(/^a=rtpmap:(\d+)\s+opus\/48000/i);
            if (m) { opusPt = m[1]; break; }
        }
        if (!opusPt) return sdp;
        const extra = `usedtx=1;useinbandfec=1;maxaveragebitrate=${br};stereo=0;sprop-stereo=0`;
        let replaced = false;
        for (let i = 0; i < lines.length; i++) {
            if (lines[i].startsWith(`a=fmtp:${opusPt} `)) {
                let cur = lines[i]
                    .replace(/;?\s*(usedtx|useinbandfec|maxaveragebitrate|stereo|sprop-stereo)=[^;\s]*/gi, '');
                lines[i] = cur + (cur.endsWith(' ') ? '' : ';') + extra;
                replaced = true;
                break;
            }
        }
        if (!replaced) {
            const idx = lines.findIndex(l => l.startsWith(`a=rtpmap:${opusPt} `));
            if (idx >= 0) lines.splice(idx + 1, 0, `a=fmtp:${opusPt} ${extra}`);
        }
        return lines.join('\r\n');
    }

    function queuePeerIce(candidate) {
        if (!st.joined || !st.roomId || !st.peerId || !candidate) return;
        st.iceOutBuffer.push({
            to_peer: 'host',
            sig_type: 'ice',
            payload: candidate.toJSON ? candidate.toJSON() : candidate
        });
        if (!st.iceFlushTimer) {
            st.iceFlushTimer = setTimeout(flushPeerIceBatch, 200);
        }
    }

    function flushPeerIceBatch() {
        if (st.iceFlushTimer) { clearTimeout(st.iceFlushTimer); st.iceFlushTimer = null; }
        if (!st.joined || !st.roomId || !st.peerId || st.iceOutBuffer.length === 0) {
            st.iceOutBuffer = [];
            return;
        }
        const batch = st.iceOutBuffer.splice(0, 50);
        apiPost({
            action: 'send_signals_batch',
            room_id: st.roomId,
            from_peer: st.peerId,
            items: batch
        }).catch(() => {});
        if (st.iceOutBuffer.length > 0) {
            st.iceFlushTimer = setTimeout(flushPeerIceBatch, 150);
        }
    }

    function esc(s) {
        return String(s || '').replace(/[&<>"']/g, c => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c]));
    }

    async function apiPost(payload) {
        const r = await fetch(LIVE_API_URL, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
            credentials: 'same-origin'
        });
        return await r.json();
    }

    function renderListenerUi() {
        const wrap = document.getElementById('liveListenerWrap');
        if (!wrap) return;

        const eqBars = '<span></span><span></span><span></span><span></span><span></span><span></span><span></span><span></span><span></span>';

        // 1. STATE: SUDAH BERGABUNG DI SALURAN LIVE (ZELLO CONSOLE)
        if (st.joined && st.roomMeta) {
            const isConn = st.connState === 'connected';
            const isFail = st.connState === 'failed' || st.connState === 'disconnected';

            let stateCls = 'zello-state-connecting';
            let topBadge = '<span class="badge rounded-pill bg-warning text-dark px-3 py-1"><i class="fas fa-spinner fa-spin me-1"></i>MENYAMBUNG</span>';
            let orbIcon = 'fa-spinner fa-spin';
            let orbLabel = 'MENYAMBUNG';
            let orbAction = '';
            let orbHint = 'Sedang menyambungkan saluran audio WebRTC ke guru...';
            let eqCls = 'zello-eq';
            let ringPulse = '';

            if (isFail) {
                stateCls = 'zello-state-connecting';
                topBadge = '<span class="badge rounded-pill bg-danger px-3 py-1"><i class="fas fa-sync-alt fa-spin me-1"></i>RECONNECT</span>';
                orbIcon = 'fa-sync-alt fa-spin';
                orbLabel = 'MENYAMBUNG ULANG';
                orbHint = 'Koneksi terputus sebentar, sedang mencoba menyambung ulang otomatis...';
            } else if (st.canSpeak && st.micActive) {
                stateCls = 'zello-state-talking';
                topBadge = '<span class="badge rounded-pill bg-danger px-3 py-1"><span class="live-dot-s"></span>ON AIR</span>';
                orbIcon = 'fa-microphone';
                orbLabel = 'ON AIR • SELESAI';
                orbAction = 'window.__lbLiveStopSpeak()';
                orbHint = 'Mikrofon Anda sedang aktif & terdengar oleh guru dan kelas. Ketuk tombol merah untuk selesai bicara.';
                eqCls = 'zello-eq active talking';
                ringPulse = 'ring-pulse';
            } else if (st.canSpeak && !st.micActive) {
                stateCls = 'zello-state-ready-mic';
                topBadge = '<span class="badge rounded-pill bg-primary px-3 py-1"><span class="live-dot-s"></span>IZIN BICARA</span>';
                orbIcon = 'fa-microphone';
                orbLabel = 'TAP AKTIFKAN MIC';
                orbAction = 'window.__lbLiveEnableMic()';
                orbHint = 'Guru mengizinkan Anda berbicara! Ketuk tombol biru untuk menyalakan mikrofon.';
                ringPulse = 'ring-pulse';
            } else if (st.handRaised) {
                stateCls = 'zello-state-hand';
                topBadge = '<span class="badge rounded-pill bg-warning text-dark px-3 py-1"><i class="fas fa-hand-paper me-1"></i>ANTRI BICARA</span>';
                orbIcon = 'fa-hand-paper';
                orbLabel = 'MENUNGGU IZIN';
                orbAction = 'window.__lbLiveToggleHand()';
                orbHint = 'Tangan Anda terangkat menunggu izin guru. Ketuk lagi jika ingin membatalkan.';
                eqCls = 'zello-eq realtime';
                ringPulse = 'ring-pulse';
            } else if (isConn) {
                stateCls = 'zello-state-listening';
                topBadge = '<span class="badge rounded-pill bg-success px-3 py-1"><span class="live-dot-s"></span>TERHUBUNG</span>';
                orbIcon = st.muted ? 'fa-volume-mute' : 'fa-headphones-alt';
                orbLabel = 'MENDENGARKAN';
                orbAction = 'window.__lbLiveToggleHand()';
                orbHint = 'Saluran aktif. Ketuk tombol hijau untuk angkat tangan / meminta izin berbicara ke guru.';
                eqCls = 'zello-eq realtime';
                ringPulse = !st.muted ? 'ring-pulse' : '';
            }

            let speakerBarHtml = '<i class="fas fa-wave-square text-success"></i><span class="text-light">Saluran Audio Live Aktif</span>';
            if (st.currentSpeaker) {
                const isMe = (st.currentSpeaker.peer_id === st.peerId);
                if (isMe) {
                    speakerBarHtml = '<i class="fas fa-microphone text-danger"></i><span class="text-warning">Anda sedang berbicara (ON AIR)</span>';
                } else if (st.currentSpeaker.role === 'guru') {
                    speakerBarHtml = `<i class="fas fa-chalkboard-teacher text-success"></i><span class="text-white">Guru (${esc(st.currentSpeaker.name)}) sedang berbicara</span>`;
                } else {
                    speakerBarHtml = `<i class="fas fa-user text-info"></i><span class="text-info">${esc(st.currentSpeaker.name)} sedang berbicara</span>`;
                }
            }

            let quickSpeakBtn = '';
            if (st.canSpeak && st.micActive) {
                quickSpeakBtn = `<button type="button" class="btn btn-warning text-dark btn-sm rounded-pill fw-bold px-3" onclick="window.__lbLiveStopSpeak()"><i class="fas fa-microphone-slash me-1"></i>Selesai</button>`;
            } else if (st.canSpeak && !st.micActive) {
                quickSpeakBtn = `<button type="button" class="btn btn-outline-light btn-sm rounded-pill px-3" onclick="window.__lbLiveStopSpeak()">Batal Mic</button>`;
            } else {
                quickSpeakBtn = `<button type="button" class="btn ${st.handRaised ? 'btn-warning text-dark' : 'btn-outline-info'} btn-sm rounded-pill fw-semibold px-3" onclick="window.__lbLiveToggleHand()"><i class="fas fa-hand-paper me-1"></i>${st.handRaised ? 'Turunkan Tangan' : 'Minta Bicara'}</button>`;
            }

            wrap.classList.remove('d-none');
            wrap.innerHTML = `
                <div class="zello-shell ${stateCls}">
                    <div class="zello-top">
                        <div class="min-w-0">
                            <div class="zello-ch-title text-truncate">${esc(st.roomMeta.judul)}</div>
                            <div class="zello-ch-sub text-truncate">
                                <i class="fas fa-chalkboard-teacher me-1"></i>${esc(st.roomMeta.nama_guru)}
                                ${st.roomMeta.nama_kelas ? ' &bull; ' + esc(st.roomMeta.nama_kelas) : ''}
                            </div>
                        </div>
                        <div class="flex-shrink-0">${topBadge}</div>
                    </div>
                    <div class="zello-speaker-bar">${speakerBarHtml}</div>
                    <div class="zello-stage">
                        <div class="zello-orb-wrap">
                            <div class="zello-ring ${ringPulse}"></div>
                            <button type="button" class="zello-ptt-btn" ${orbAction ? `onclick="${orbAction}"` : 'disabled'}>
                                <i class="fas ${orbIcon}"></i>
                                <span class="zello-ptt-label">${orbLabel}</span>
                            </button>
                        </div>
                        <div class="${eqCls}" id="zelloLiveEq">${eqBars}</div>
                        <div class="zello-hint">${orbHint}</div>
                        ${st.micError ? `<div class="small text-warning mt-2 fw-semibold"><i class="fas fa-exclamation-triangle me-1"></i>${esc(st.micError)}</div>` : ''}
                    </div>
                    <div class="zello-ai-bar">
                        <button type="button" class="zello-ai-chip ${window.LabAudioML && window.LabAudioML.settings.noiseCancel ? 'is-on' : ''}" onclick="window.__lbToggleAiNoise()" title="Redam kebisingan ruangan otomatis (AI Noise Gate + Filter)">
                            <i class="fas fa-magic"></i> Noise Cancel: ${window.LabAudioML && window.LabAudioML.settings.noiseCancel ? 'ON' : 'OFF'}
                        </button>
                        <button type="button" class="zello-ai-chip clarity ${window.LabAudioML && window.LabAudioML.settings.voiceClarity ? 'is-on' : ''}" onclick="window.__lbToggleAiClarity()" title="Perjelas pelafalan suara & stabilkan volume (HD EQ + Compressor)">
                            <i class="fas fa-sliders-h"></i> Suara HD: ${window.LabAudioML && window.LabAudioML.settings.voiceClarity ? 'ON' : 'OFF'}
                        </button>
                        <span id="zelloAudioQualityBadge" class="badge rounded-pill ${st.micActive ? 'bg-success' : 'bg-secondary'} px-2 py-1" style="font-size:0.7rem;">
                            ${st.micActive ? 'Menganalisis Mic...' : 'AI Audio Siap'}
                        </span>
                    </div>
                    <div class="zello-controls">
                        <div class="zello-vol-pill">
                            <button type="button" class="btn btn-link btn-sm p-0 text-white" onclick="window.__lbLiveToggleMute()" title="${st.muted ? 'Suarakan' : 'Bisukan'}">
                                <i class="fas ${st.muted ? 'fa-volume-mute text-danger' : 'fa-volume-up text-success'}"></i>
                            </button>
                            <input type="range" min="0" max="1" step="0.05" value="${st.muted ? 0 : st.volume}"
                                   oninput="window.__lbLiveSetVol(this.value)" title="Volume">
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            ${quickSpeakBtn}
                            <button type="button" class="btn btn-danger btn-sm rounded-pill fw-bold px-3" onclick="window.__lbLiveLeave()">
                                <i class="fas fa-phone-slash me-1"></i>Keluar
                            </button>
                        </div>
                    </div>
                </div>
            `;
            return;
        }

        // 2. STATE: BELUM ADA SIARAN LIVE (OFFLINE STANDBY)
        if (!st.availableRooms || st.availableRooms.length === 0) {
            wrap.classList.remove('d-none');
            wrap.innerHTML = `
                <div class="zello-shell zello-state-offline">
                    <div class="zello-top">
                        <div>
                            <div class="zello-ch-title"><i class="fas fa-broadcast-tower text-secondary me-2"></i>Saluran Live Kelas</div>
                            <div class="zello-ch-sub">Siaran Audio Realtime (Walkie-Talkie Kelas)</div>
                        </div>
                        <span class="badge rounded-pill bg-secondary px-3 py-1">OFFLINE</span>
                    </div>
                    <div class="zello-stage">
                        <div class="zello-orb-wrap">
                            <div class="zello-ring"></div>
                            <button type="button" class="zello-ptt-btn" onclick="window.__lbLiveRefresh()">
                                <i class="fas fa-broadcast-tower"></i>
                                <span class="zello-ptt-label">CEK SIARAN</span>
                            </button>
                        </div>
                        <div class="zello-eq">${eqBars}</div>
                        <div class="zello-hint">Belum ada siaran aktif dari guru untuk kelas Anda. Tombol akan menyala merah otomatis saat guru mulai LIVE.</div>
                    </div>
                </div>
            `;
            return;
        }

        // 3. STATE: ADA SIARAN LIVE AKTIF (SIAP GABUNG — ZELLO BIG RED ORB)
        const primaryRm = st.availableRooms[0];
        const extraRoomsHtml = st.availableRooms.length > 1
            ? `<div class="zello-room-chips">
                ${st.availableRooms.map(rm => `
                    <button type="button" class="btn btn-sm btn-outline-light rounded-pill px-3" onclick="window.__lbLiveJoin(${parseInt(rm.id_room, 10)})">
                        <span class="live-dot-s bg-danger"></span>${esc(rm.judul)} (${esc(rm.nama_guru)})
                    </button>
                `).join('')}
               </div>`
            : '';

        wrap.classList.remove('d-none');
        wrap.innerHTML = `
            <div class="zello-shell zello-state-available">
                <div class="zello-top">
                    <div class="min-w-0">
                        <div class="zello-ch-title text-truncate">${esc(primaryRm.judul)}</div>
                        <div class="zello-ch-sub text-truncate">
                            <i class="fas fa-chalkboard-teacher me-1"></i>${esc(primaryRm.nama_guru)}
                            &bull; ${esc(primaryRm.nama_kelas || 'Semua Kelas')}
                        </div>
                    </div>
                    <span class="badge rounded-pill bg-danger px-3 py-1 flex-shrink-0">
                        <span class="live-dot-s"></span>LIVE
                    </span>
                </div>
                <div class="zello-speaker-bar">
                    <i class="fas fa-headphones text-warning"></i>
                    <span>${parseInt(primaryRm.listener_count || 0, 10)} siswa sedang mendengarkan</span>
                </div>
                <div class="zello-stage">
                    <div class="zello-orb-wrap">
                        <div class="zello-ring ring-pulse"></div>
                        <button type="button" class="zello-ptt-btn" onclick="window.__lbLiveJoin(${parseInt(primaryRm.id_room, 10)})">
                            <i class="fas fa-headphones-alt"></i>
                            <span class="zello-ptt-label">GABUNG LIVE</span>
                        </button>
                    </div>
                    <div class="zello-eq active talking">${eqBars}</div>
                    <div class="zello-hint">Guru sedang siaran langsung! Ketuk tombol besar di atas untuk bergabung dan mendengarkan audio kelas.</div>
                </div>
                ${extraRoomsHtml}
            </div>
        `;
    }

    async function discoverRooms() {
        if (st.joined || document.hidden) return;
        try {
            const res = await fetch(`${LIVE_API_URL}?action=list_rooms`, { credentials: 'same-origin', cache: 'no-store' });
            const d = await res.json();
            if (d && d.ok) {
                st.availableRooms = d.rooms || [];
                renderListenerUi();
            }
        } catch (e) {}
    }

    function schedulePeerPoll(delayMs) {
        if (!st.joined) return;
        if (st.pollTimer) { clearTimeout(st.pollTimer); st.pollTimer = null; }
        let ms = delayMs;
        if (typeof ms !== 'number') {
            const needFast = (st.connState !== 'connected' || st.handRaised || st.canSpeak);
            ms = needFast ? 1200 : 3500;
        }
        st.pollTimer = setTimeout(pollPeer, ms);
    }

    async function pollPeer() {
        if (!st.joined || !st.roomId || !st.peerId || st.pollInFlight) return;
        st.pollInFlight = true;
        try {
            const res = await fetch(`${LIVE_API_URL}?action=peer_poll&room_id=${encodeURIComponent(st.roomId)}&peer_id=${encodeURIComponent(st.peerId)}`, {
                credentials: 'same-origin',
                cache: 'no-store'
            });
            const d = await res.json();
            if (!d || d.room_active === false) {
                leaveLive(true);
                alert('Siaran audio telah diakhiri oleh guru.');
                return;
            }

            // Sinkronkan status izin bicara, angkat tangan, & pembicara aktif dari server
            let needRenderSpeaker = false;
            if (d.current_speaker) {
                const prevKey = st.currentSpeaker ? (st.currentSpeaker.role + ':' + st.currentSpeaker.peer_id) : '';
                const nextKey = d.current_speaker.role + ':' + d.current_speaker.peer_id;
                if (prevKey !== nextKey) {
                    st.currentSpeaker = d.current_speaker;
                    needRenderSpeaker = true;
                }
            }
            if (d.self_state) {
                const srvCanSpeak = !!parseInt(d.self_state.can_speak || 0, 10);
                const srvHand     = !!parseInt(d.self_state.hand_raised || 0, 10);
                let needRender = needRenderSpeaker || (srvHand !== st.handRaised || srvCanSpeak !== st.canSpeak);
                st.handRaised = srvHand;

                if (srvCanSpeak && !st.canSpeak) {
                    st.canSpeak = true;
                    st.micError = '';
                    enableStudentMic();
                    needRender = true;
                } else if (!srvCanSpeak && (st.canSpeak || st.micActive)) {
                    st.canSpeak = false;
                    disableStudentMic();
                    needRender = true;
                }
                if (needRender) renderListenerUi();
            } else if (needRenderSpeaker) {
                renderListenerUi();
            }

            for (const sig of (d.signals || [])) {
                if (!st.pc) break;
                if (sig.type === 'offer' && sig.payload) {
                    try {
                        await st.pc.setRemoteDescription(new RTCSessionDescription(sig.payload));
                        const answer = await st.pc.createAnswer();
                        await st.pc.setLocalDescription(answer);
                        await apiPost({
                            action: 'send_signal',
                            room_id: st.roomId,
                            from_peer: st.peerId,
                            to_peer: 'host',
                            sig_type: 'answer',
                            payload: st.pc.localDescription
                        });
                        for (const c of st.iceQueue) {
                            await st.pc.addIceCandidate(new RTCIceCandidate(c)).catch(() => {});
                        }
                        st.iceQueue = [];
                    } catch (e) {
                        console.error('Gagal proses offer WebRTC:', e);
                    }
                } else if (sig.type === 'answer' && sig.payload) {
                    try {
                        if (st.pc.signalingState !== 'stable') {
                            await st.pc.setRemoteDescription(new RTCSessionDescription(sig.payload));
                            for (const c of st.iceQueue) {
                                await st.pc.addIceCandidate(new RTCIceCandidate(c)).catch(() => {});
                            }
                            st.iceQueue = [];
                        }
                    } catch (e) {
                        console.error('Gagal proses answer WebRTC:', e);
                    }
                } else if (sig.type === 'ice' && sig.payload) {
                    if (st.pc.remoteDescription && st.pc.remoteDescription.type) {
                        await st.pc.addIceCandidate(new RTCIceCandidate(sig.payload)).catch(() => {});
                    } else {
                        st.iceQueue.push(sig.payload);
                    }
                }
            }
        } catch (e) {
        } finally {
            st.pollInFlight = false;
            if (st.joined) schedulePeerPoll();
        }
    }

    async function joinLive(roomId) {
        if (st.joined) leaveLive(false);
        const rm = (st.availableRooms || []).find(r => parseInt(r.id_room, 10) === parseInt(roomId, 10));
        if (!rm) return;

        const peerId = 'p_' + Math.random().toString(36).slice(2, 10) + '_' + Date.now().toString(36);
        const audioEl = document.getElementById('liveRemoteAudio');
        // Buka kunci autoplay audio browser lewat interaksi klik user
        if (audioEl) {
            try { audioEl.muted = false; audioEl.volume = st.volume; } catch (e) {}
        }

        try {
            const resp = await apiPost({ action: 'peer_join', room_id: roomId, peer_id: peerId });
            if (!resp || !resp.ok) {
                alert(resp?.message || 'Gagal bergabung ke siaran audio.');
                discoverRooms();
                return;
            }

            const pc = new RTCPeerConnection(LIVE_RTC_CONFIG);
            st.joined = true;
            st.roomId = roomId;
            st.roomMeta = rm;
            st.peerId = peerId;
            st.pc = pc;
            st.iceQueue = [];
            st.connState = 'connecting';
            st.muted = false;

            pc.onicecandidate = (ev) => {
                if (ev.candidate && st.joined) {
                    queuePeerIce(ev.candidate);
                }
            };

            pc.ontrack = (ev) => {
                if (audioEl && ev.track && ev.track.kind === 'audio') {
                    const stream = (ev.streams && ev.streams[0]) ? ev.streams[0] : new MediaStream([ev.track]);
                    audioEl.srcObject = stream;
                    audioEl.muted = st.muted;
                    audioEl.volume = st.volume;
                    audioEl.play().catch(() => {});
                    startRemoteAudioMeter(stream);
                }
            };

            pc.onconnectionstatechange = () => {
                st.connState = pc.connectionState;
                renderListenerUi();
                if (pc.connectionState === 'connected') {
                    st.reconnectAttempts = 0;
                    if (st.reconnectTimer) { clearTimeout(st.reconnectTimer); st.reconnectTimer = null; }
                } else if (pc.connectionState === 'failed' && st.joined) {
                    schedulePeerReconnect();
                }
            };

            st.pollInFlight = false;
            st.iceOutBuffer = [];
            renderListenerUi();
            pollPeer();
        } catch (e) {
            alert('Gagal menyambungkan audio realtime: ' + (e.message || e));
        }
    }

    function schedulePeerReconnect() {
        if (!st.joined || !st.roomId || st.reconnectTimer) return;
        if (st.reconnectAttempts >= 3) return;
        st.reconnectAttempts++;
        const targetRoomId = st.roomId;
        const targetMeta = st.roomMeta;
        // Staggered reconnect: backoff bertahap + random jitter 300-2300 ms agar siswa tidak menyerbu serentak
        const delayMs = (1000 * st.reconnectAttempts) + 300 + Math.floor(Math.random() * 2000);
        st.reconnectTimer = setTimeout(() => {
            st.reconnectTimer = null;
            if (!st.joined) return;
            if (targetMeta && !st.availableRooms.some(r => parseInt(r.id_room, 10) === parseInt(targetRoomId, 10))) {
                st.availableRooms.push(targetMeta);
            }
            joinLive(targetRoomId);
        }, delayMs);
    }

    async function enableStudentMic() {
        if (!st.joined || !st.pc || st.micActive) return;
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            st.micError = 'Browser tidak mendukung mikrofon atau halaman belum HTTPS.';
            renderListenerUi();
            return;
        }
        try {
            const rawMicStream = await navigator.mediaDevices.getUserMedia({
                audio: { channelCount: 1, echoCancellation: true, noiseSuppression: true, autoGainControl: true },
                video: false
            });
            st.rawMicStream = rawMicStream;

            let sendStream = rawMicStream;
            if (window.LabAudioML && typeof window.LabAudioML.createProcessor === 'function') {
                st.micMlProc = window.LabAudioML.createProcessor(rawMicStream, (m) => {
                    const qb = document.getElementById('zelloAudioQualityBadge');
                    if (qb) {
                        qb.className = 'badge rounded-pill bg-' + m.qualityTone + (m.qualityTone === 'warning' || m.qualityTone === 'info' ? ' text-dark' : '') + ' px-2 py-1';
                        qb.textContent = m.qualityLabel + ' • ' + m.qualityScore + '%';
                    }
                    const eq = document.getElementById('zelloLiveEq');
                    if (eq && st.micActive) {
                        const bars = eq.querySelectorAll('span');
                        const mults = [0.45, 0.72, 0.9, 1.0, 1.1, 0.95, 0.8, 0.65, 0.45];
                        bars.forEach((b, idx) => {
                            const h = Math.max(5, Math.min(24, Math.round(5 + (m.level / 100) * 19 * (mults[idx] || 0.7))));
                            b.style.animation = 'none';
                            b.style.height = h + 'px';
                        });
                    }
                });
                sendStream = st.micMlProc.stream || rawMicStream;
            }

            const track = sendStream.getAudioTracks()[0];
            if (!track || !st.pc) {
                if (st.micMlProc) { st.micMlProc.destroy(); st.micMlProc = null; }
                rawMicStream.getTracks().forEach(t => t.stop());
                return;
            }
            st.micStream = sendStream;
            // Pakai ulang transceiver audio yang sudah terhubung (sendrecv) agar tidak membuat m-line baru
            const audioTrans = st.pc.getTransceivers
                ? st.pc.getTransceivers().find(t => (t.receiver && t.receiver.track && t.receiver.track.kind === 'audio') || (t.sender && t.sender.track && t.sender.track.kind === 'audio'))
                : null;
            if (audioTrans && audioTrans.sender && typeof audioTrans.sender.replaceTrack === 'function') {
                audioTrans.direction = 'sendrecv';
                await audioTrans.sender.replaceTrack(track);
                st.micSender = audioTrans.sender;
            } else {
                st.micSender = st.pc.addTrack(track, sendStream);
            }
            if (st.micSender && st.micSender.getParameters && st.micSender.setParameters) {
                try {
                    const params = st.micSender.getParameters();
                    if (!params.encodings || params.encodings.length === 0) params.encodings = [{}];
                    params.encodings[0].maxBitrate = 24000;
                    st.micSender.setParameters(params).catch(() => {});
                } catch (e) {}
            }
            st.micActive = true;
            st.micError = '';

            // Kirim renegotiation offer ke host agar guru & kelas mendengar suara siswa
            const offer = await st.pc.createOffer({ offerToReceiveAudio: true, offerToReceiveVideo: false });
            offer.sdp = tuneOpusSdp(offer.sdp, 24000);
            await st.pc.setLocalDescription(offer);
            await apiPost({
                action: 'send_signal',
                room_id: st.roomId,
                from_peer: st.peerId,
                to_peer: 'host',
                sig_type: 'offer',
                payload: st.pc.localDescription
            });
            renderListenerUi();
        } catch (e) {
            st.micError = 'Izin mikrofon diperlukan. Klik "Aktifkan Mic Sekarang" dan izinkan mikrofon.';
            renderListenerUi();
        }
    }

    function disableStudentMic() {
        if (st.micSender && st.pc) {
            try {
                if (typeof st.micSender.replaceTrack === 'function') {
                    st.micSender.replaceTrack(null).catch(() => {});
                } else {
                    st.pc.removeTrack(st.micSender);
                }
            } catch (e) {}
        }
        st.micSender = null;
        if (st.micMlProc) {
            st.micMlProc.destroy();
            st.micMlProc = null;
        }
        if (st.rawMicStream) {
            st.rawMicStream.getTracks().forEach(t => t.stop());
            st.rawMicStream = null;
        }
        if (st.micStream) {
            st.micStream.getTracks().forEach(t => t.stop());
            st.micStream = null;
        }
        st.micActive = false;
        st.micError = '';
    }

    async function toggleRaiseHand() {
        if (!st.joined || !st.roomId || !st.peerId) return;
        const nextVal = st.handRaised ? 0 : 1;
        try {
            const resp = await apiPost({
                action: 'peer_raise_hand',
                room_id: st.roomId,
                peer_id: st.peerId,
                raised: nextVal
            });
            if (resp && resp.ok) {
                st.handRaised = !!nextVal;
                renderListenerUi();
            }
        } catch (e) {}
    }

    async function stopStudentSpeak() {
        disableStudentMic();
        st.canSpeak = false;
        st.handRaised = false;
        if (st.joined && st.roomId && st.peerId) {
            apiPost({
                action: 'peer_raise_hand',
                room_id: st.roomId,
                peer_id: st.peerId,
                stop_speak: 1
            }).catch(() => {});
        }
        renderListenerUi();
    }

    // Real-time FFT Equalizer untuk audio masuk (saat siswa "MENDENGARKAN")
    function stopRemoteAudioMeter() {
        if (st.remoteRafId) {
            cancelAnimationFrame(st.remoteRafId);
            st.remoteRafId = null;
        }
        if (st.remoteAudioCtx) {
            try { if (st.remoteAudioCtx.state !== 'closed') st.remoteAudioCtx.close(); } catch (e) {}
            st.remoteAudioCtx = null;
        }
        st.remoteAnalyser = null;
    }

    function startRemoteAudioMeter(stream) {
        stopRemoteAudioMeter();
        const AudioCtx = window.AudioContext || window.webkitAudioContext;
        if (!AudioCtx || !stream) return;
        try {
            const ctx = new AudioCtx();
            if (ctx.state === 'suspended') ctx.resume().catch(() => {});
            const src = ctx.createMediaStreamSource(stream);
            const analyser = ctx.createAnalyser();
            analyser.fftSize = 256;
            analyser.smoothingTimeConstant = 0.72;
            src.connect(analyser);

            st.remoteAudioCtx = ctx;
            st.remoteAnalyser = analyser;
            const freqData = new Uint8Array(analyser.frequencyBinCount);
            // 9 pita frekuensi suara manusia (rendah -> tinggi)
            const bandRanges = [
                [1, 2], [2, 4], [4, 6], [6, 9], [9, 13],
                [13, 18], [18, 24], [24, 32], [32, 44]
            ];

            function renderRemoteBars() {
                if (!st.joined || !st.remoteAnalyser) {
                    stopRemoteAudioMeter();
                    return;
                }
                if (!st.micActive) {
                    const eq = document.getElementById('zelloLiveEq');
                    if (eq) {
                        const bars = eq.querySelectorAll('span');
                        if (st.muted || st.volume <= 0) {
                            bars.forEach((b) => {
                                b.style.height = '5px';
                                b.style.backgroundColor = 'rgba(148, 163, 184, 0.32)';
                            });
                        } else {
                            analyser.getByteFrequencyData(freqData);
                            const volScale = Math.max(0.35, st.volume);
                            bars.forEach((b, idx) => {
                                const rng = bandRanges[idx] || [2, 6];
                                let sum = 0;
                                const count = Math.max(1, rng[1] - rng[0]);
                                for (let k = rng[0]; k < rng[1] && k < freqData.length; k++) {
                                    sum += freqData[k];
                                }
                                const avg = (sum / count) * volScale;
                                const h = Math.max(5, Math.min(26, Math.round(5 + (avg / 255) * 24)));
                                b.style.height = h + 'px';
                                b.style.backgroundColor = avg > 10 ? '#34d399' : 'rgba(148, 163, 184, 0.35)';
                            });
                        }
                    }
                }
                st.remoteRafId = requestAnimationFrame(renderRemoteBars);
            }
            st.remoteRafId = requestAnimationFrame(renderRemoteBars);
        } catch (e) {}
    }

    function leaveLive(skipApi) {
        stopRemoteAudioMeter();
        disableStudentMic();
        const rid = st.roomId;
        const pid = st.peerId;
        st.joined = false;
        st.roomId = 0;
        st.roomMeta = null;
        st.peerId = '';
        st.connState = 'idle';
        st.handRaised = false;
        st.canSpeak = false;
        st.currentSpeaker = null;
        st.iceQueue = [];

        if (st.pollTimer) { clearTimeout(st.pollTimer); st.pollTimer = null; }
        if (st.iceFlushTimer) { clearTimeout(st.iceFlushTimer); st.iceFlushTimer = null; }
        if (st.reconnectTimer) { clearTimeout(st.reconnectTimer); st.reconnectTimer = null; }
        st.iceOutBuffer = [];
        st.pollInFlight = false;
        if (st.pc) { try { st.pc.close(); } catch (e) {} st.pc = null; }

        const audioEl = document.getElementById('liveRemoteAudio');
        if (audioEl) {
            try { audioEl.pause(); audioEl.srcObject = null; } catch (e) {}
        }

        if (!skipApi && rid > 0 && pid) {
            apiPost({ action: 'peer_leave', room_id: rid, peer_id: pid }).catch(() => {});
        }

        renderListenerUi();
        discoverRooms();
    }

    window.__lbLiveJoin = joinLive;
    window.__lbLiveLeave = () => leaveLive(false);
    window.__lbLiveRefresh = () => discoverRooms();
    window.__lbLiveToggleHand = toggleRaiseHand;
    window.__lbLiveEnableMic = enableStudentMic;
    window.__lbLiveStopSpeak = stopStudentSpeak;
    window.__lbLiveToggleMute = () => {
        st.muted = !st.muted;
        const audioEl = document.getElementById('liveRemoteAudio');
        if (audioEl) audioEl.muted = st.muted;
        renderListenerUi();
    };
    window.__lbLiveSetVol = (val) => {
        const v = Math.max(0, Math.min(1, parseFloat(val) || 0));
        st.volume = v;
        st.muted = (v === 0);
        const audioEl = document.getElementById('liveRemoteAudio');
        if (audioEl) { audioEl.volume = v; audioEl.muted = st.muted; }
    };
    window.__lbSetAiSetting = (key, val) => {
        if (!window.LabAudioML) return;
        window.LabAudioML.settings[key] = !!val;
        if (st.micMlProc) st.micMlProc.updateSettings();
        if (window.__lbActiveRecProc) window.__lbActiveRecProc.updateSettings();
        const chkN = document.getElementById('recAiNoiseChk');
        const chkC = document.getElementById('recAiClarityChk');
        if (chkN) chkN.checked = !!window.LabAudioML.settings.noiseCancel;
        if (chkC) chkC.checked = !!window.LabAudioML.settings.voiceClarity;
        if (st.joined) renderListenerUi();
    };
    window.__lbToggleAiNoise = () => {
        if (!window.LabAudioML) return;
        window.__lbSetAiSetting('noiseCancel', !window.LabAudioML.settings.noiseCancel);
    };
    window.__lbToggleAiClarity = () => {
        if (!window.LabAudioML) return;
        window.__lbSetAiSetting('voiceClarity', !window.LabAudioML.settings.voiceClarity);
    };

    window.addEventListener('beforeunload', () => {
        if (st.joined && st.roomId > 0 && st.peerId && navigator.sendBeacon) {
            const blob = new Blob([JSON.stringify({ action: 'peer_leave', room_id: st.roomId, peer_id: st.peerId })], { type: 'application/json' });
            navigator.sendBeacon(LIVE_API_URL, blob);
        }
    });

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && !st.joined) discoverRooms();
    });

    discoverRooms();
    // Tambahkan sedikit random jitter pada interval agar polling siswa tidak serentak di detik yang sama
    st.discoverTimer = setInterval(discoverRooms, 5000 + Math.floor(Math.random() * 1500));
})();
</script>
</body>
</html>
