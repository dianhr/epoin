<?php
date_default_timezone_set('Asia/Jakarta');
session_start();
include 'config/koneksi.php';
require_once __DIR__ . '/guru/lms/_init.php';

lms_ensure_tables($conn);

$token = trim((string)($_GET['token'] ?? ''));
$is_preview_req = isset($_GET['preview']) && $_GET['preview'] === '1';

if ($token === '') {
    http_response_code(404);
    die('Tautan materi tidak valid.');
}

$stmt = $conn->prepare("
    SELECT lm.*, m.nama_mapel, g.nama_guru
    FROM lms_materi lm
    LEFT JOIN mapel m ON m.id_mapel = lm.id_mapel
    LEFT JOIN guru g ON g.id_guru = lm.id_guru
    WHERE lm.share_token = ?
    LIMIT 1
");
$stmt->bind_param('s', $token);
$stmt->execute();
$materi = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$materi) {
    http_response_code(404);
    die('Materi LMS tidak ditemukan atau sudah dihapus.');
}

$id_materi = (int)$materi['id_materi'];
$session_level = strtolower(trim((string)($_SESSION['level'] ?? '')));
$is_staff_preview = $is_preview_req && in_array($session_level, ['guru', 'walas', 'admin', 'kurikulum'], true);

if (!$is_staff_preview && ($materi['status'] ?? 'draft') !== 'aktif') {
    die('Materi ini masih berstatus Draft dan belum dibagikan oleh guru.');
}

// Ambil kelas target materi
$kelas_target = [];
$kelas_target_ids = [];
$stK = $conn->prepare("
    SELECT k.id_kelas, k.nama_kelas
    FROM lms_materi_kelas mk
    INNER JOIN tb_kelas k ON k.id_kelas = mk.id_kelas
    WHERE mk.id_materi = ?
    ORDER BY k.nama_kelas ASC
");
$stK->bind_param('i', $id_materi);
$stK->execute();
$resK = $stK->get_result();
while ($rk = $resK->fetch_assoc()) {
    $kelas_target[] = $rk;
    $kelas_target_ids[] = (int)$rk['id_kelas'];
}
$stK->close();

$akses_diberikan = false;
$siswa_aktif = null;
$error_verif = '';

// Helper catat akses siswa
$catatAkses = function (mysqli $conn, int $id_materi, array $sw): void {
    $sid = (int)($sw['id_siswa'] ?? 0);
    $kid = (int)($sw['id_kelas'] ?? 0);
    $nm  = trim((string)($sw['nama_siswa'] ?? ''));
    $nis = trim((string)($sw['nis'] ?? ''));
    if ($sid <= 0) return;
    $now = date('Y-m-d H:i:s');
    $stLog = @$conn->prepare("
        INSERT INTO lms_materi_akses (id_materi, id_siswa, id_kelas, nama_siswa, nis, jumlah_buka, terakhir_buka)
        VALUES (?, ?, ?, ?, ?, 1, ?)
        ON DUPLICATE KEY UPDATE
            jumlah_buka = jumlah_buka + 1,
            terakhir_buka = VALUES(terakhir_buka),
            nama_siswa = VALUES(nama_siswa)
    ");
    if ($stLog) {
        $stLog->bind_param('iiisss', $id_materi, $sid, $kid, $nm, $nis, $now);
        $stLog->execute();
        $stLog->close();
    }
};

if ($is_staff_preview) {
    $akses_diberikan = true;
} elseif ($session_level === 'siswa' && !empty($_SESSION['id_siswa'])) {
    $sidSess = (int)$_SESSION['id_siswa'];
    $stSw = $conn->prepare("SELECT id_siswa, id_kelas, nama_siswa, nis FROM tb_siswa WHERE id_siswa = ? LIMIT 1");
    $stSw->bind_param('i', $sidSess);
    $stSw->execute();
    $swRow = $stSw->get_result()->fetch_assoc();
    $stSw->close();

    if ($swRow && (empty($kelas_target_ids) || in_array((int)$swRow['id_kelas'], $kelas_target_ids, true))) {
        $akses_diberikan = true;
        $siswa_aktif = $swRow;
        $catatAkses($conn, $id_materi, $swRow);
    } else {
        $error_verif = 'Maaf, materi ini hanya dibagikan untuk kelas tertentu yang tidak mencakup kelas Anda.';
    }
} elseif (!empty($_SESSION['lms_verified'][$id_materi])) {
    $akses_diberikan = true;
    $siswa_aktif = $_SESSION['lms_verified'][$id_materi];
}

// Proses verifikasi cepat siswa via link share (NIS + Kelas)
if (!$akses_diberikan && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'verifikasi_siswa') {
    $v_kelas = (int)($_POST['id_kelas'] ?? 0);
    $v_nis   = trim((string)($_POST['nis'] ?? ''));

    if ($v_kelas <= 0 || !in_array($v_kelas, $kelas_target_ids, true)) {
        $error_verif = 'Pilih kelas yang sesuai dengan daftar kelas penerima materi ini.';
    } elseif ($v_nis === '') {
        $error_verif = 'Masukkan NIS Anda untuk membuka materi.';
    } else {
        $stVer = $conn->prepare("SELECT id_siswa, id_kelas, nama_siswa, nis FROM tb_siswa WHERE id_kelas = ? AND TRIM(nis) = ? LIMIT 1");
        $stVer->bind_param('is', $v_kelas, $v_nis);
        $stVer->execute();
        $swFound = $stVer->get_result()->fetch_assoc();
        $stVer->close();

        if (!$swFound) {
            $error_verif = 'NIS tidak ditemukan pada kelas yang dipilih. Periksa kembali NIS dan kelas Anda.';
        } else {
            $_SESSION['lms_verified'][$id_materi] = $swFound;
            $siswa_aktif = $swFound;
            $akses_diberikan = true;
            $catatAkses($conn, $id_materi, $swFound);
        }
    }
}

$tipe = (string)($materi['tipe_materi'] ?? 'pdf');
$file_rel = ltrim(str_replace('\\', '/', (string)($materi['file_path'] ?? '')), '/');
$file_exists = ($file_rel !== '' && is_file(__DIR__ . '/' . $file_rel));
$yt_id = trim((string)($materi['youtube_id'] ?? ''));
if ($yt_id === '' && !empty($materi['youtube_url'])) {
    $yt_id = lms_extract_youtube_id((string)$materi['youtube_url']);
}
$embed_url = trim((string)($materi['embed_url'] ?? ''));
$wajib_tuntas = !empty($materi['wajib_tuntas']) ? 1 : 0;
$cegah_skip   = !empty($materi['cegah_skip']) ? 1 : 0;
$min_menit_baca = max(0, (int)($materi['minimal_menit_baca'] ?? 3));
$min_persen_tonton = max(10, min(100, (int)($materi['minimal_persen_tonton'] ?? 80)));

// Endpoint AJAX pembaruan progres tonton / baca siswa (wajib tuntas + anti-skip)
if ($akses_diberikan && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'update_progres') {
    header('Content-Type: application/json; charset=utf-8');
    $req_durasi  = max(0, (int)($_POST['durasi_detik'] ?? 0));
    $req_terjauh = max(0, (int)($_POST['detik_terjauh'] ?? 0));
    $req_persen  = max(0, min(100, (int)($_POST['persen_progres'] ?? 0)));
    $req_tuntas  = !empty($_POST['tandai_tuntas']) ? 1 : 0;

    if ($is_staff_preview || !$siswa_aktif || empty($siswa_aktif['id_siswa'])) {
        echo json_encode([
            'status'        => 'success',
            'persen'        => $req_persen,
            'status_tuntas' => $req_tuntas ? 'tuntas' : 'proses',
            'preview'       => true,
        ]);
        exit;
    }

    $sidP = (int)$siswa_aktif['id_siswa'];
    $kidP = (int)($siswa_aktif['id_kelas'] ?? 0);
    $nmP  = trim((string)($siswa_aktif['nama_siswa'] ?? ''));
    $nisP = trim((string)($siswa_aktif['nis'] ?? ''));
    $nowP = date('Y-m-d H:i:s');

    // Validasi server-side untuk penandaan tuntas
    $boleh_tuntas = false;
    if ($req_tuntas) {
        if ($tipe === 'youtube') {
            $totalQ = 0;
            $answeredQ = 0;
            $rTq = @$conn->query("SELECT COUNT(*) AS c FROM lms_video_pertanyaan WHERE id_materi = $id_materi");
            if ($rTq && ($rowTq = $rTq->fetch_assoc())) $totalQ = (int)$rowTq['c'];
            if ($totalQ > 0) {
                $rAq = @$conn->query("SELECT COUNT(*) AS c FROM lms_video_jawaban WHERE id_materi = $id_materi AND id_siswa = $sidP");
                if ($rAq && ($rowAq = $rAq->fetch_assoc())) $answeredQ = (int)$rowAq['c'];
            }
            $boleh_tuntas = ($req_persen >= $min_persen_tonton) && ($answeredQ >= $totalQ);
        } else {
            $minDetik = $min_menit_baca * 60;
            $boleh_tuntas = ($req_durasi >= $minDetik);
        }
    }

    $newStatus = $boleh_tuntas ? 'tuntas' : 'proses';
    $finalPersen = $boleh_tuntas ? 100 : $req_persen;
    $tuntasAtVal = $boleh_tuntas ? $nowP : null;

    $stUp = @$conn->prepare("
        INSERT INTO lms_materi_akses
            (id_materi, id_siswa, id_kelas, nama_siswa, nis, jumlah_buka, durasi_detik, detik_terjauh, persen_progres, status_tuntas, tuntas_at, terakhir_buka)
        VALUES (?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            durasi_detik   = GREATEST(durasi_detik, VALUES(durasi_detik)),
            detik_terjauh  = GREATEST(detik_terjauh, VALUES(detik_terjauh)),
            persen_progres = IF(status_tuntas = 'tuntas', 100, GREATEST(persen_progres, VALUES(persen_progres))),
            status_tuntas  = IF(status_tuntas = 'tuntas', 'tuntas', VALUES(status_tuntas)),
            tuntas_at      = COALESCE(tuntas_at, VALUES(tuntas_at)),
            terakhir_buka  = VALUES(terakhir_buka)
    ");
    if ($stUp) {
        $stUp->bind_param('iiissiiisss', $id_materi, $sidP, $kidP, $nmP, $nisP, $req_durasi, $req_terjauh, $finalPersen, $newStatus, $tuntasAtVal, $nowP);
        $stUp->execute();
        $stUp->close();
    }

    echo json_encode([
        'status'        => 'success',
        'persen'        => $finalPersen,
        'status_tuntas' => $newStatus,
    ]);
    exit;
}

// Muat progres tersimpan siswa untuk materi ini
$akses_progress = [
    'durasi_detik'   => 0,
    'detik_terjauh'  => 0,
    'persen_progres' => 0,
    'status_tuntas'  => 'proses',
];
if ($akses_diberikan && !$is_staff_preview && $siswa_aktif && !empty($siswa_aktif['id_siswa'])) {
    $sidCur = (int)$siswa_aktif['id_siswa'];
    $stPr = @$conn->prepare("SELECT durasi_detik, detik_terjauh, persen_progres, status_tuntas FROM lms_materi_akses WHERE id_materi = ? AND id_siswa = ? LIMIT 1");
    if ($stPr) {
        $stPr->bind_param('ii', $id_materi, $sidCur);
        if ($stPr->execute() && ($rPr = $stPr->get_result()->fetch_assoc())) {
            $akses_progress = [
                'durasi_detik'   => (int)$rPr['durasi_detik'],
                'detik_terjauh'  => (int)$rPr['detik_terjauh'],
                'persen_progres' => (int)$rPr['persen_progres'],
                'status_tuntas'  => (string)($rPr['status_tuntas'] ?: 'proses'),
            ];
        }
        $stPr->close();
    }
}

// Muat pertanyaan selingan interaktif (khusus tipe YouTube)
$video_questions = [];
$video_answers_map = [];
if ($akses_diberikan && $tipe === 'youtube') {
    // Endpoint AJAX simpan jawaban pertanyaan selingan video
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'jawab_video') {
        header('Content-Type: application/json; charset=utf-8');
        $req_qid = (int)($_POST['id_pertanyaan'] ?? 0);
        $req_ans = strtoupper(trim((string)($_POST['jawaban'] ?? '')));

        if ($req_qid <= 0 || !in_array($req_ans, ['A', 'B', 'C', 'D'], true)) {
            echo json_encode(['status' => 'error', 'message' => 'Pilihan jawaban tidak valid.']);
            exit;
        }

        $stQ = $conn->prepare("SELECT id_pertanyaan, jawaban_benar, pembahasan FROM lms_video_pertanyaan WHERE id_pertanyaan = ? AND id_materi = ? LIMIT 1");
        $stQ->bind_param('ii', $req_qid, $id_materi);
        $stQ->execute();
        $qRow = $stQ->get_result()->fetch_assoc();
        $stQ->close();

        if (!$qRow) {
            echo json_encode(['status' => 'error', 'message' => 'Pertanyaan tidak ditemukan.']);
            exit;
        }

        $kunci = strtoupper(trim((string)($qRow['jawaban_benar'] ?? 'A')));
        $isBenar = ($req_ans === $kunci) ? 1 : 0;

        // Simpan ke database jika dibuka oleh siswa (bukan mode preview guru)
        if (!$is_staff_preview && $siswa_aktif && !empty($siswa_aktif['id_siswa'])) {
            $sidAns = (int)$siswa_aktif['id_siswa'];
            $stSave = @$conn->prepare("
                INSERT INTO lms_video_jawaban (id_materi, id_pertanyaan, id_siswa, jawaban, is_benar)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    jawaban = VALUES(jawaban),
                    is_benar = VALUES(is_benar)
            ");
            if ($stSave) {
                $stSave->bind_param('iiisi', $id_materi, $req_qid, $sidAns, $req_ans, $isBenar);
                $stSave->execute();
                $stSave->close();
            }
        }

        echo json_encode([
            'status'     => 'success',
            'is_benar'   => (bool)$isBenar,
            'kunci'      => $kunci,
            'pembahasan' => (string)($qRow['pembahasan'] ?? ''),
        ]);
        exit;
    }

    $stVp = $conn->prepare("SELECT * FROM lms_video_pertanyaan WHERE id_materi = ? ORDER BY waktu_detik ASC, id_pertanyaan ASC");
    if ($stVp) {
        $stVp->bind_param('i', $id_materi);
        $stVp->execute();
        $resVp = $stVp->get_result();
        while ($rvp = $resVp->fetch_assoc()) {
            $opts = [];
            foreach (['A' => 'opsi_a', 'B' => 'opsi_b', 'C' => 'opsi_c', 'D' => 'opsi_d'] as $kO => $cO) {
                $vO = trim((string)($rvp[$cO] ?? ''));
                if ($vO !== '') $opts[$kO] = $vO;
            }
            $video_questions[] = [
                'id'         => (int)$rvp['id_pertanyaan'],
                'waktu'      => (int)$rvp['waktu_detik'],
                'waktu_fmt'  => lms_format_seconds_mmss((int)$rvp['waktu_detik']),
                'pertanyaan' => (string)$rvp['pertanyaan'],
                'opsi'       => $opts,
                'kunci'      => strtoupper((string)($rvp['jawaban_benar'] ?? 'A')),
                'pembahasan' => (string)($rvp['pembahasan'] ?? ''),
            ];
        }
        $stVp->close();
    }

    if (!$is_staff_preview && $siswa_aktif && !empty($siswa_aktif['id_siswa']) && !empty($video_questions)) {
        $sidLoad = (int)$siswa_aktif['id_siswa'];
        $stAns = @$conn->prepare("SELECT id_pertanyaan, jawaban, is_benar FROM lms_video_jawaban WHERE id_materi = ? AND id_siswa = ?");
        if ($stAns) {
            $stAns->bind_param('ii', $id_materi, $sidLoad);
            $stAns->execute();
            $rAns = $stAns->get_result();
            while ($ra = $rAns->fetch_assoc()) {
                $video_answers_map[(int)$ra['id_pertanyaan']] = [
                    'jawaban'  => (string)$ra['jawaban'],
                    'is_benar' => (bool)$ra['is_benar'],
                ];
            }
            $stAns->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($materi['judul'], ENT_QUOTES, 'UTF-8') ?> — LMS SMKN 1 Cikampek</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <style>
        body { background: #f1f5f9; font-family: 'Segoe UI', system-ui, -apple-system, sans-serif; }
        .lms-viewer-hero {
            background: linear-gradient(125deg, #064e3b 0%, #047857 55%, #0d9488 100%);
            color: #fff;
            border-radius: 18px;
            padding: 22px 26px;
            box-shadow: 0 10px 28px rgba(6, 78, 59, 0.16);
        }
        .lms-viewer-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 18px;
            box-shadow: 0 6px 20px rgba(15, 23, 42, .05);
            overflow: hidden;
        }
        .pdf-frame {
            width: 100%;
            height: 78vh;
            min-height: 520px;
            border: 0;
            display: block;
        }
        .yt-interactive-stage {
            position: relative;
            background: #0f172a;
        }
        .vp-overlay {
            position: absolute;
            inset: 0;
            z-index: 25;
            background: rgba(15, 23, 42, 0.88);
            backdrop-filter: blur(4px);
            display: none;
            align-items: center;
            justify-content: center;
            padding: 18px;
            overflow-y: auto;
        }
        .vp-overlay.show {
            display: flex;
        }
        .vp-modal-card {
            background: #fff;
            border-radius: 16px;
            max-width: 600px;
            width: 100%;
            padding: 20px 22px;
            box-shadow: 0 20px 44px rgba(0, 0, 0, 0.35);
            animation: vpFadeIn 0.2s ease-out;
        }
        @keyframes vpFadeIn {
            from { opacity: 0; transform: translateY(10px) scale(0.98); }
            to   { opacity: 1; transform: translateY(0) scale(1); }
        }
        .vp-opt-btn {
            text-align: left;
            border: 1.5px solid #cbd5e1;
            border-radius: 10px;
            padding: 9px 13px;
            background: #fff;
            width: 100%;
            font-size: 0.92rem;
            transition: all 0.14s ease;
            display: flex;
            align-items: flex-start;
            gap: 10px;
        }
        .vp-opt-btn:hover:not(:disabled) {
            border-color: #059669;
            background: #ecfdf5;
        }
        .vp-opt-btn.selected {
            border-color: #059669;
            background: #d1fae5;
            font-weight: 600;
        }
        .vp-opt-btn.correct {
            border-color: #16a34a;
            background: #dcfce7;
            color: #14532d;
            font-weight: 600;
        }
        .vp-opt-btn.wrong {
            border-color: #dc2626;
            background: #fee2e2;
            color: #7f1d1d;
        }
        .vp-cp-pill {
            border: 1px solid #cbd5e1;
            background: #fff;
            border-radius: 999px;
            padding: 4px 12px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .vp-cp-pill:hover { border-color: #059669; color: #059669; }
        .vp-cp-pill.cp-benar { background: #dcfce7; border-color: #86efac; color: #166534; }
        .vp-cp-pill.cp-salah { background: #fee2e2; border-color: #fca5a5; color: #991b1b; }
        .antiskip-toast {
            position: fixed;
            bottom: 22px;
            left: 50%;
            transform: translateX(-50%);
            z-index: 1090;
            background: #b45309;
            color: #fff;
            padding: 10px 18px;
            border-radius: 999px;
            font-size: 13px;
            font-weight: 600;
            box-shadow: 0 10px 24px rgba(15, 23, 42, 0.25);
            display: none;
        }
    </style>
</head>
<body>
<div class="container py-4" style="max-width: 1040px;">
    <div class="lms-viewer-hero mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
            <div>
                <div class="small text-uppercase fw-bold mb-1" style="color:#fde68a; letter-spacing:0.05em;">
                    <i class="fas fa-laptop-house me-1"></i>LMS SMKN 1 Cikampek
                    <?php if ($is_staff_preview): ?>
                        <span class="badge bg-warning text-dark ms-2">Mode Preview Guru</span>
                    <?php endif; ?>
                </div>
                <h3 class="fw-bold mb-1"><?= htmlspecialchars($materi['judul'], ENT_QUOTES, 'UTF-8') ?></h3>
                <div class="small opacity-75">
                    <i class="fas fa-book me-1"></i><?= htmlspecialchars($materi['nama_mapel'] ?? '-', ENT_QUOTES, 'UTF-8') ?>
                    &bull; <i class="fas fa-user-tie ms-1 me-1"></i><?= htmlspecialchars($materi['nama_guru'] ?? '-', ENT_QUOTES, 'UTF-8') ?>
                    &bull; <i class="fas fa-calendar-alt ms-1 me-1"></i><?= date('d/m/Y', strtotime($materi['created_at'])) ?>
                </div>
            </div>
            <?php if ($siswa_aktif): ?>
                <span class="badge bg-light text-dark rounded-pill px-3 py-2">
                    <i class="fas fa-user-graduate text-success me-1"></i><?= htmlspecialchars($siswa_aktif['nama_siswa'], ENT_QUOTES, 'UTF-8') ?>
                </span>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!$akses_diberikan): ?>
        <div class="lms-viewer-card p-4 mx-auto" style="max-width: 520px;">
            <h5 class="fw-bold mb-1"><i class="fas fa-lock text-success me-2"></i>Verifikasi Kelas &amp; NIS Siswa</h5>
            <p class="small text-muted mb-3">Materi ini dibagikan khusus untuk kelas tertentu. Pilih kelas Anda dan masukkan NIS untuk membuka materi.</p>

            <?php if ($error_verif !== ''): ?>
                <div class="alert alert-danger small py-2"><?= htmlspecialchars($error_verif, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>

            <?php if (!empty($kelas_target)): ?>
            <form method="POST" class="d-grid gap-3">
                <input type="hidden" name="aksi" value="verifikasi_siswa">
                <div>
                    <label for="id_kelas" class="form-label small fw-semibold">Pilih Kelas</label>
                    <select name="id_kelas" id="id_kelas" class="form-select" required>
                        <option value="">-- Pilih Kelas Anda --</option>
                        <?php foreach ($kelas_target as $kt): ?>
                            <option value="<?= (int)$kt['id_kelas'] ?>"><?= htmlspecialchars($kt['nama_kelas'], ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="nis" class="form-label small fw-semibold">NIS Siswa</label>
                    <input type="text" name="nis" id="nis" class="form-control" required placeholder="Masukkan NIS Anda">
                </div>
                <button type="submit" class="btn btn-success fw-bold rounded-pill py-2">
                    <i class="fas fa-door-open me-1"></i>Buka Materi Sekarang
                </button>
            </form>
            <?php else: ?>
                <div class="alert alert-warning small mb-0">Belum ada kelas target yang ditetapkan untuk materi ini.</div>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <?php if (!empty($materi['deskripsi'])): ?>
            <div class="lms-viewer-card p-3 p-md-4 mb-3">
                <div class="small fw-bold text-success text-uppercase mb-1"><i class="fas fa-align-left me-1"></i>Deskripsi &amp; Instruksi</div>
                <div class="text-dark" style="white-space: pre-line;"><?= htmlspecialchars($materi['deskripsi'], ENT_QUOTES, 'UTF-8') ?></div>
            </div>
        <?php endif; ?>

        <?php if ($wajib_tuntas): ?>
        <!-- Bar Ketuntasan Wajib Baca / Tonton -->
        <div class="lms-viewer-card p-3 mb-3" id="lmsCompletionCard">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="badge <?= $akses_progress['status_tuntas'] === 'tuntas' ? 'bg-success' : 'bg-warning text-dark' ?> rounded-pill px-3 py-2" id="lmsStatusBadge">
                        <?php if ($akses_progress['status_tuntas'] === 'tuntas'): ?>
                            <i class="fas fa-check-circle me-1"></i>Tuntas
                        <?php else: ?>
                            <i class="fas fa-hourglass-half me-1"></i>Wajib Diselesaikan
                        <?php endif; ?>
                    </span>
                    <?php if ($tipe === 'youtube' && $cegah_skip): ?>
                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill">
                            <i class="fas fa-shield-alt me-1"></i>Anti-Skip Aktif
                        </span>
                    <?php endif; ?>
                    <span class="small text-muted" id="lmsProgressHint">
                        <?php if ($tipe === 'youtube'): ?>
                            Tonton minimal <strong><?= $min_persen_tonton ?>%</strong> video<?= !empty($video_questions) ? ' &amp; jawab semua pertanyaan selingan' : '' ?>.
                        <?php else: ?>
                            <?php if ($min_menit_baca > 0): ?>
                                Waktu baca aktif: <strong id="docTimerLabel"><?= lms_format_seconds_mmss((int)$akses_progress['durasi_detik']) ?></strong> / <strong><?= lms_format_seconds_mmss($min_menit_baca * 60) ?></strong>
                                <span id="docPauseNote" class="text-warning-emphasis ms-1 d-none">(Dijeda — kembali ke tab ini)</span>
                            <?php else: ?>
                                Silakan pelajari materi lalu klik tombol selesai di samping.
                            <?php endif; ?>
                        <?php endif; ?>
                    </span>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span class="fw-bold small text-success" id="lmsPercentLabel"><?= (int)$akses_progress['persen_progres'] ?>%</span>
                    <?php if ($tipe !== 'youtube'): ?>
                        <button type="button" id="btnTandaiSelesaiBaca"
                                class="btn btn-sm <?= $akses_progress['status_tuntas'] === 'tuntas' ? 'btn-success' : 'btn-outline-success' ?> rounded-pill px-3 fw-semibold"
                                <?= ($akses_progress['status_tuntas'] !== 'tuntas' && $min_menit_baca > 0 && $akses_progress['durasi_detik'] < ($min_menit_baca * 60)) ? 'disabled' : '' ?>>
                            <i class="fas fa-check-double me-1"></i><?= $akses_progress['status_tuntas'] === 'tuntas' ? 'Sudah Tuntas' : 'Tandai Selesai Membaca' ?>
                        </button>
                    <?php endif; ?>
                </div>
            </div>
            <div class="progress rounded-pill" style="height: 8px; background: #e2e8f0;">
                <div class="progress-bar bg-success" id="lmsProgressBar" style="width: <?= (int)$akses_progress['persen_progres'] ?>%; transition: width 0.3s ease;"></div>
            </div>
        </div>
        <?php endif; ?>

        <div class="lms-viewer-card">
            <?php $use_yt_api = ($tipe === 'youtube' && $yt_id !== '' && (!empty($video_questions) || $wajib_tuntas || $cegah_skip)); ?>
            <?php if ($tipe === 'youtube' && $yt_id !== ''): ?>
                <?php if ($use_yt_api): ?>
                    <div class="yt-interactive-stage">
                        <div class="ratio ratio-16x9 bg-dark">
                            <div id="ytInteractivePlayer"></div>
                        </div>

                        <?php if (!empty($video_questions)): ?>
                        <!-- Overlay Pertanyaan Selingan Interaktif -->
                        <div class="vp-overlay" id="vpOverlay" role="dialog" aria-modal="true">
                            <div class="vp-modal-card">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3">
                                        <i class="fas fa-bolt me-1"></i>Pertanyaan Interaktif &bull; <span id="vpTimeBadge">00:00</span>
                                    </span>
                                    <span class="small text-muted fw-semibold" id="vpCounterBadge">1 / <?= count($video_questions) ?></span>
                                </div>
                                <h6 class="fw-bold text-dark lh-base mb-3" id="vpQuestionText"></h6>
                                <div class="d-grid gap-2 mb-3" id="vpOptionsWrap"></div>
                                <div id="vpFeedbackBox" class="alert small py-2 mb-3 d-none"></div>
                                <div class="d-flex justify-content-end gap-2">
                                    <button type="button" id="vpBtnSubmit" class="btn btn-success btn-sm rounded-pill px-4 fw-bold" disabled>
                                        <i class="fas fa-check me-1"></i>Kirim Jawaban
                                    </button>
                                    <button type="button" id="vpBtnContinue" class="btn btn-primary btn-sm rounded-pill px-4 fw-bold d-none">
                                        Lanjutkan Video <i class="fas fa-play ms-1"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($video_questions)): ?>
                    <!-- Bar Checkpoint & Skor Interaktif -->
                    <div class="p-3 bg-light border-top">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                            <div class="small fw-bold text-dark">
                                <i class="fas fa-flag-checkered text-success me-1"></i>
                                Checkpoint Pertanyaan Video (<?= count($video_questions) ?>)
                                <span class="text-muted fw-normal ms-1">— video otomatis pause di tiap titik</span>
                            </div>
                            <span class="badge bg-success rounded-pill px-3 py-2" id="vpScoreSummary">
                                Skor: 0 / <?= count($video_questions) ?> Benar
                            </span>
                        </div>
                        <div class="d-flex flex-wrap gap-2" id="vpCheckpointBar"></div>
                    </div>
                    <?php endif; ?>

                    <div class="px-3 py-2 bg-white border-top d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <span class="small text-muted">
                            <i class="fab fa-youtube text-danger me-1"></i>Mode Video Interaktif YouTube
                            <?= $cegah_skip ? ' &bull; Anti-Skip Aktif' : '' ?>
                        </span>
                        <a href="https://www.youtube.com/watch?v=<?= htmlspecialchars($yt_id, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-danger rounded-pill px-3">
                            <i class="fab fa-youtube me-1"></i>Tonton di YouTube
                        </a>
                    </div>
                <?php else: ?>
                    <div class="ratio ratio-16x9 bg-dark">
                        <iframe src="https://www.youtube-nocookie.com/embed/<?= htmlspecialchars($yt_id, ENT_QUOTES, 'UTF-8') ?>?rel=0"
                                title="<?= htmlspecialchars($materi['judul'], ENT_QUOTES, 'UTF-8') ?>"
                                allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                                allowfullscreen></iframe>
                    </div>
                    <div class="p-3 bg-light d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <span class="small text-muted"><i class="fab fa-youtube text-danger me-1"></i>Video Pembelajaran YouTube</span>
                        <a href="https://www.youtube.com/watch?v=<?= htmlspecialchars($yt_id, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-danger rounded-pill px-3">
                            <i class="fab fa-youtube me-1"></i>Tonton di YouTube
                        </a>
                    </div>
                <?php endif; ?>

            <?php elseif ($tipe === 'pdf' && $file_exists): ?>
                <div class="p-3 bg-light border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <span class="small fw-semibold">
                        <i class="fas fa-file-pdf text-danger me-1"></i>
                        <?= htmlspecialchars((string)$materi['file_nama_asli'], ENT_QUOTES, 'UTF-8') ?>
                        <span class="text-muted">(<?= lms_format_bytes((int)$materi['file_ukuran']) ?>)</span>
                    </span>
                    <div class="d-flex gap-2">
                        <a href="<?= htmlspecialchars($file_rel, ENT_QUOTES, 'UTF-8') ?>" target="_blank" class="btn btn-sm btn-outline-primary rounded-pill px-3">
                            <i class="fas fa-expand me-1"></i>Layar Penuh
                        </a>
                        <a href="<?= htmlspecialchars($file_rel, ENT_QUOTES, 'UTF-8') ?>" download="<?= htmlspecialchars((string)$materi['file_nama_asli'], ENT_QUOTES, 'UTF-8') ?>" class="btn btn-sm btn-success rounded-pill px-3">
                            <i class="fas fa-download me-1"></i>Download PDF
                        </a>
                    </div>
                </div>
                <iframe src="<?= htmlspecialchars($file_rel, ENT_QUOTES, 'UTF-8') ?>" class="pdf-frame" title="PDF Viewer"></iframe>

            <?php elseif ($tipe === 'ppt'): ?>
                <?php if ($embed_url !== ''): ?>
                    <div class="ratio ratio-16x9 bg-dark">
                        <iframe src="<?= htmlspecialchars($embed_url, ENT_QUOTES, 'UTF-8') ?>" allowfullscreen title="Slide Presentasi"></iframe>
                    </div>
                <?php endif; ?>
                <div class="p-4 text-center">
                    <i class="fas fa-file-powerpoint fa-3x text-warning mb-2"></i>
                    <h5 class="fw-bold mb-1">Materi Presentasi (PowerPoint)</h5>
                    <?php if ($file_exists): ?>
                        <p class="small text-muted mb-3">
                            <?= htmlspecialchars((string)$materi['file_nama_asli'], ENT_QUOTES, 'UTF-8') ?>
                            (<?= lms_format_bytes((int)$materi['file_ukuran']) ?>)
                        </p>
                        <a href="<?= htmlspecialchars($file_rel, ENT_QUOTES, 'UTF-8') ?>" download="<?= htmlspecialchars((string)$materi['file_nama_asli'], ENT_QUOTES, 'UTF-8') ?>" class="btn btn-warning text-dark fw-bold rounded-pill px-4">
                            <i class="fas fa-download me-2"></i>Download Presentasi (.PPT / .PPTX)
                        </a>
                    <?php elseif ($embed_url === ''): ?>
                        <div class="alert alert-warning small mb-0">File presentasi tidak ditemukan di server.</div>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="p-4 text-center text-muted">
                    <i class="fas fa-exclamation-triangle fa-2x mb-2 text-warning"></i>
                    <div>Konten materi belum tersedia atau file tidak ditemukan.</div>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<div class="antiskip-toast" id="antiSkipToast">
    <i class="fas fa-shield-alt me-1"></i>Mode Anti-Skip aktif: tonton video secara berurutan tanpa melompat.
</div>

<?php if ($akses_diberikan && $tipe === 'youtube' && $yt_id !== '' && (!empty($video_questions) || $wajib_tuntas || $cegah_skip)): ?>
<script>
(function () {
    const YT_VIDEO_ID = <?= json_encode($yt_id, JSON_UNESCAPED_UNICODE) ?>;
    const POST_URL    = <?= json_encode('materi.php?token=' . urlencode($token) . ($is_staff_preview ? '&preview=1' : ''), JSON_UNESCAPED_UNICODE) ?>;
    const QUESTIONS   = <?= json_encode($video_questions, JSON_UNESCAPED_UNICODE) ?>;
    const SAVED_ANS   = <?= json_encode($video_answers_map, JSON_UNESCAPED_UNICODE) ?>;
    const WAJIB_TUNTAS = <?= (int)$wajib_tuntas ?> === 1;
    const CEGAH_SKIP   = <?= (int)$cegah_skip ?> === 1 && <?= $is_staff_preview ? 'false' : 'true' ?>;
    const MIN_PERSEN   = <?= (int)$min_persen_tonton ?>;

    const answersState = Object.assign({}, SAVED_ANS);
    const triggeredIds = new Set();
    Object.keys(answersState).forEach(k => triggeredIds.add(Number(k)));

    let player = null;
    let pollTimer = null;
    let syncTimer = null;
    let activeQuestion = null;
    let selectedOpt = '';
    let maxWatchedTime = <?= (int)$akses_progress['detik_terjauh'] ?>;
    let activeSeconds  = <?= (int)$akses_progress['durasi_detik'] ?>;
    let currentPersen  = <?= (int)$akses_progress['persen_progres'] ?>;
    let isTuntas       = <?= json_encode($akses_progress['status_tuntas'] === 'tuntas') ?>;
    let toastTimer     = null;

    const overlayEl   = document.getElementById('vpOverlay');
    const timeBadge   = document.getElementById('vpTimeBadge');
    const cntBadge    = document.getElementById('vpCounterBadge');
    const qTextEl     = document.getElementById('vpQuestionText');
    const optsWrap    = document.getElementById('vpOptionsWrap');
    const feedbackEl  = document.getElementById('vpFeedbackBox');
    const btnSubmit   = document.getElementById('vpBtnSubmit');
    const btnContinue = document.getElementById('vpBtnContinue');
    const cpBar       = document.getElementById('vpCheckpointBar');
    const scoreBadge  = document.getElementById('vpScoreSummary');
    const skipToast   = document.getElementById('antiSkipToast');
    const statusBadge = document.getElementById('lmsStatusBadge');
    const pctLabel    = document.getElementById('lmsPercentLabel');
    const progBar     = document.getElementById('lmsProgressBar');

    function showAntiSkipToast() {
        if (!skipToast) return;
        skipToast.style.display = 'block';
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => { skipToast.style.display = 'none'; }, 2400);
    }

    function updateCompletionUi(persen, tuntas) {
        if (pctLabel) pctLabel.textContent = persen + '%';
        if (progBar) progBar.style.width = persen + '%';
        if (statusBadge && tuntas) {
            statusBadge.className = 'badge bg-success rounded-pill px-3 py-2';
            statusBadge.innerHTML = '<i class="fas fa-check-circle me-1"></i>Tuntas';
        }
    }

    function allQuestionsAnswered() {
        if (QUESTIONS.length === 0) return true;
        return QUESTIONS.every(q => !!answersState[q.id]);
    }

    function syncProgressToServer(forceTuntas) {
        if (!WAJIB_TUNTAS) return;
        const wantTuntas = isTuntas || forceTuntas || (currentPersen >= MIN_PERSEN && allQuestionsAnswered());
        const fd = new FormData();
        fd.append('aksi', 'update_progres');
        fd.append('durasi_detik', String(Math.floor(activeSeconds)));
        fd.append('detik_terjauh', String(Math.floor(maxWatchedTime)));
        fd.append('persen_progres', String(Math.min(100, Math.max(0, Math.round(currentPersen)))));
        fd.append('tandai_tuntas', wantTuntas ? '1' : '0');

        fetch(POST_URL, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(r => r.json())
            .then(res => {
                if (res && res.status === 'success') {
                    if (res.status_tuntas === 'tuntas') {
                        isTuntas = true;
                        currentPersen = 100;
                    }
                    updateCompletionUi(currentPersen, isTuntas);
                }
            })
            .catch(() => {});
    }

    function renderCheckpoints() {
        if (!cpBar || QUESTIONS.length === 0) return;
        let benarCnt = 0;
        cpBar.innerHTML = '';
        QUESTIONS.forEach((q, idx) => {
            const st = answersState[q.id];
            if (st && st.is_benar) benarCnt++;
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'vp-cp-pill' + (st ? (st.is_benar ? ' cp-benar' : ' cp-salah') : '');
            const icon = st ? (st.is_benar ? '<i class="fas fa-check-circle me-1"></i>' : '<i class="fas fa-times-circle me-1"></i>') : '<i class="far fa-circle me-1"></i>';
            btn.innerHTML = icon + '#' + (idx + 1) + ' (' + q.waktu_fmt + ')';
            btn.title = 'Klik untuk membuka pertanyaan #' + (idx + 1);
            btn.addEventListener('click', () => {
                if (CEGAH_SKIP && !st && q.waktu > maxWatchedTime + 3) {
                    showAntiSkipToast();
                    return;
                }
                if (player && typeof player.seekTo === 'function') {
                    player.seekTo(Math.max(0, q.waktu), true);
                    player.pauseVideo();
                }
                showQuestion(q, idx);
            });
            cpBar.appendChild(btn);
        });
        if (scoreBadge) {
            scoreBadge.textContent = 'Skor: ' + benarCnt + ' / ' + QUESTIONS.length + ' Benar';
        }
    }

    function showQuestion(q, idx) {
        if (!overlayEl) return;
        activeQuestion = q;
        selectedOpt = '';
        timeBadge.textContent = q.waktu_fmt;
        cntBadge.textContent = (idx + 1) + ' / ' + QUESTIONS.length;
        qTextEl.textContent = q.pertanyaan;
        feedbackEl.className = 'alert small py-2 mb-3 d-none';
        feedbackEl.textContent = '';

        const prevAns = answersState[q.id] || null;
        optsWrap.innerHTML = '';

        Object.keys(q.opsi).forEach(optKey => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'vp-opt-btn';
            btn.dataset.opt = optKey;
            btn.innerHTML = '<span class="badge bg-secondary rounded-pill">' + optKey + '</span><span></span>';
            btn.querySelector('span:last-child').textContent = q.opsi[optKey];

            if (prevAns) {
                btn.disabled = true;
                if (optKey === q.kunci) btn.classList.add('correct');
                else if (optKey === prevAns.jawaban && !prevAns.is_benar) btn.classList.add('wrong');
            } else {
                btn.addEventListener('click', () => {
                    optsWrap.querySelectorAll('.vp-opt-btn').forEach(b => b.classList.remove('selected'));
                    btn.classList.add('selected');
                    selectedOpt = optKey;
                    btnSubmit.disabled = false;
                });
            }
            optsWrap.appendChild(btn);
        });

        if (prevAns) {
            btnSubmit.classList.add('d-none');
            btnContinue.classList.remove('d-none');
            feedbackEl.className = 'alert small py-2 mb-3 ' + (prevAns.is_benar ? 'alert-success' : 'alert-warning');
            feedbackEl.innerHTML = (prevAns.is_benar
                ? '<strong><i class="fas fa-check-circle me-1"></i>Jawaban Benar!</strong>'
                : '<strong><i class="fas fa-info-circle me-1"></i>Kurang Tepat.</strong> Kunci jawaban: <strong>' + q.kunci + '</strong>.')
                + (q.pembahasan ? '<div class="mt-1">' + q.pembahasan.replace(/</g, '&lt;') + '</div>' : '');
        } else {
            btnSubmit.disabled = true;
            btnSubmit.classList.remove('d-none');
            btnContinue.classList.add('d-none');
        }

        overlayEl.classList.add('show');
    }

    if (btnSubmit) {
        btnSubmit.addEventListener('click', function () {
            if (!activeQuestion || !selectedOpt) return;
            const q = activeQuestion;
            btnSubmit.disabled = true;

            const fd = new FormData();
            fd.append('aksi', 'jawab_video');
            fd.append('id_pertanyaan', String(q.id));
            fd.append('jawaban', selectedOpt);

            fetch(POST_URL, { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(r => r.json())
                .then(res => {
                    const isBenar = res && res.status === 'success' ? !!res.is_benar : (selectedOpt === q.kunci);
                    const kunci   = (res && res.kunci) ? res.kunci : q.kunci;
                    const bahas   = (res && typeof res.pembahasan === 'string') ? res.pembahasan : q.pembahasan;

                    answersState[q.id] = { jawaban: selectedOpt, is_benar: isBenar };
                    triggeredIds.add(q.id);

                    optsWrap.querySelectorAll('.vp-opt-btn').forEach(b => {
                        b.disabled = true;
                        const k = b.dataset.opt;
                        if (k === kunci) b.classList.add('correct');
                        else if (k === selectedOpt && !isBenar) b.classList.add('wrong');
                    });

                    feedbackEl.className = 'alert small py-2 mb-3 ' + (isBenar ? 'alert-success' : 'alert-warning');
                    feedbackEl.innerHTML = (isBenar
                        ? '<strong><i class="fas fa-check-circle me-1"></i>Jawaban Benar!</strong>'
                        : '<strong><i class="fas fa-info-circle me-1"></i>Kurang Tepat.</strong> Kunci jawaban: <strong>' + kunci + '</strong>.')
                        + (bahas ? '<div class="mt-1">' + bahas.replace(/</g, '&lt;') + '</div>' : '');

                    btnSubmit.classList.add('d-none');
                    btnContinue.classList.remove('d-none');
                    renderCheckpoints();
                    syncProgressToServer(false);
                })
                .catch(() => {
                    btnSubmit.disabled = false;
                });
        });
    }

    if (btnContinue) {
        btnContinue.addEventListener('click', function () {
            if (overlayEl) overlayEl.classList.remove('show');
            activeQuestion = null;
            if (player && typeof player.playVideo === 'function') {
                player.playVideo();
            }
        });
    }

    function startPolling() {
        stopPolling();
        pollTimer = setInterval(() => {
            if (!player || typeof player.getCurrentTime !== 'function') return;
            if (overlayEl && overlayEl.classList.contains('show')) return;

            const cur = player.getCurrentTime();
            const dur = typeof player.getDuration === 'function' ? player.getDuration() : 0;

            // Anti-Skip: cegah melompat melebihi batas yang sudah ditonton
            if (CEGAH_SKIP && !isTuntas && cur > maxWatchedTime + 3.5) {
                player.seekTo(maxWatchedTime, true);
                showAntiSkipToast();
                return;
            }

            if (cur > maxWatchedTime) {
                maxWatchedTime = cur;
            }
            activeSeconds += 0.5;

            if (dur > 0 && !isTuntas) {
                const pct = Math.min(100, Math.round((maxWatchedTime / dur) * 100));
                if (pct > currentPersen) {
                    currentPersen = pct;
                    updateCompletionUi(currentPersen, isTuntas);
                }
                if (currentPersen >= MIN_PERSEN && allQuestionsAnswered()) {
                    syncProgressToServer(true);
                }
            }

            for (let i = 0; i < QUESTIONS.length; i++) {
                const q = QUESTIONS[i];
                if (!triggeredIds.has(q.id) && cur >= q.waktu) {
                    triggeredIds.add(q.id);
                    player.pauseVideo();
                    showQuestion(q, i);
                    break;
                }
            }
        }, 500);

        if (WAJIB_TUNTAS) {
            syncTimer = setInterval(() => syncProgressToServer(false), 10000);
        }
    }

    function stopPolling() {
        if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
        if (syncTimer) { clearInterval(syncTimer); syncTimer = null; }
    }

    renderCheckpoints();

    window.onYouTubeIframeAPIReady = function () {
        player = new YT.Player('ytInteractivePlayer', {
            videoId: YT_VIDEO_ID,
            playerVars: { rel: 0, modestbranding: 1, playsinline: 1 },
            events: {
                onStateChange: function (ev) {
                    if (ev.data === YT.PlayerState.PLAYING) {
                        startPolling();
                    } else if (ev.data === YT.PlayerState.ENDED) {
                        stopPolling();
                        const dur = typeof player.getDuration === 'function' ? player.getDuration() : 0;
                        if (dur > 0) maxWatchedTime = Math.max(maxWatchedTime, dur);
                        currentPersen = 100;
                        syncProgressToServer(allQuestionsAnswered());
                    } else {
                        stopPolling();
                        syncProgressToServer(false);
                    }
                }
            }
        });
    };

    const tag = document.createElement('script');
    tag.src = 'https://www.youtube.com/iframe_api';
    document.head.appendChild(tag);
})();
</script>
<?php elseif ($akses_diberikan && $tipe !== 'youtube' && $wajib_tuntas): ?>
<script>
(function () {
    const POST_URL    = <?= json_encode('materi.php?token=' . urlencode($token) . ($is_staff_preview ? '&preview=1' : ''), JSON_UNESCAPED_UNICODE) ?>;
    const TARGET_SEC  = <?= (int)($min_menit_baca * 60) ?>;
    let activeSec     = <?= (int)$akses_progress['durasi_detik'] ?>;
    let isTuntas      = <?= json_encode($akses_progress['status_tuntas'] === 'tuntas') ?>;

    const timerLbl    = document.getElementById('docTimerLabel');
    const pauseNote   = document.getElementById('docPauseNote');
    const pctLbl      = document.getElementById('lmsPercentLabel');
    const progBar     = document.getElementById('lmsProgressBar');
    const statusBadge = document.getElementById('lmsStatusBadge');
    const btnDone     = document.getElementById('btnTandaiSelesaiBaca');

    function fmtMmSs(s) {
        const m = Math.floor(s / 60);
        const r = Math.floor(s % 60);
        return String(m).padStart(2, '0') + ':' + String(r).padStart(2, '0');
    }

    function updateDocUi() {
        const pct = isTuntas ? 100 : (TARGET_SEC > 0 ? Math.min(100, Math.round((activeSec / TARGET_SEC) * 100)) : 100);
        if (timerLbl) timerLbl.textContent = fmtMmSs(activeSec);
        if (pctLbl) pctLbl.textContent = pct + '%';
        if (progBar) progBar.style.width = pct + '%';
        if (btnDone && !isTuntas && activeSec >= TARGET_SEC) {
            btnDone.disabled = false;
            btnDone.classList.remove('btn-outline-success');
            btnDone.classList.add('btn-success');
        }
        if (statusBadge && isTuntas) {
            statusBadge.className = 'badge bg-success rounded-pill px-3 py-2';
            statusBadge.innerHTML = '<i class="fas fa-check-circle me-1"></i>Tuntas';
        }
    }

    function syncDoc(tandaiTuntas) {
        const pct = isTuntas || tandaiTuntas ? 100 : (TARGET_SEC > 0 ? Math.min(99, Math.round((activeSec / TARGET_SEC) * 100)) : 100);
        const fd = new FormData();
        fd.append('aksi', 'update_progres');
        fd.append('durasi_detik', String(Math.floor(activeSec)));
        fd.append('detik_terjauh', '0');
        fd.append('persen_progres', String(pct));
        fd.append('tandai_tuntas', tandaiTuntas ? '1' : '0');

        return fetch(POST_URL, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(r => r.json())
            .then(res => {
                if (res && res.status === 'success' && res.status_tuntas === 'tuntas') {
                    isTuntas = true;
                    if (btnDone) {
                        btnDone.disabled = true;
                        btnDone.className = 'btn btn-sm btn-success rounded-pill px-3 fw-semibold';
                        btnDone.innerHTML = '<i class="fas fa-check-double me-1"></i>Sudah Tuntas';
                    }
                    updateDocUi();
                }
            })
            .catch(() => {});
    }

    if (btnDone) {
        btnDone.addEventListener('click', function () {
            if (isTuntas) return;
            btnDone.disabled = true;
            syncDoc(true);
        });
    }

    document.addEventListener('visibilitychange', function () {
        if (pauseNote) pauseNote.classList.toggle('d-none', document.visibilityState === 'visible');
    });

    if (!isTuntas) {
        setInterval(() => {
            if (isTuntas) return;
            if (document.visibilityState && document.visibilityState !== 'visible') return;
            activeSec++;
            updateDocUi();
        }, 1000);
        setInterval(() => {
            if (!isTuntas) syncDoc(false);
        }, 15000);
    }

    updateDocUi();
})();
</script>
<?php endif; ?>
</body>
</html>
