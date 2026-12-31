<?php
date_default_timezone_set('Asia/Jakarta');
session_start();
include __DIR__ . '/config/koneksi.php';
require_once __DIR__ . '/guru/evaluasi/_init.php';

evaluasi_ensure_tables($conn);

$token = trim($_GET['token'] ?? $_POST['token'] ?? '');
$error = '';
$quiz = null;

if ($token !== '') {
    $stmt = $conn->prepare("
        SELECT q.*, p.nama_paket, m.nama_mapel, g.nama_guru
        FROM evaluasi_quiz q
        LEFT JOIN paket_soal p ON p.id_paket = q.id_paket
        LEFT JOIN mapel m ON m.id_mapel = p.id_mapel
        LEFT JOIN guru g ON g.id_guru = q.id_guru
        WHERE q.share_token = ?
        LIMIT 1
    ");
    if ($stmt) {
        $stmt->bind_param('s', $token);
        $stmt->execute();
        $quiz = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }
}

function qh($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

// Validasi status & jendela waktu
$availability_error = '';
if (!$quiz) {
    $availability_error = 'Link quiz tidak valid atau quiz sudah dihapus.';
} elseif ($quiz['status'] !== 'aktif') {
    $availability_error = ($quiz['status'] === 'draft')
        ? 'Quiz ini belum dibuka oleh guru.'
        : 'Quiz ini sudah ditutup / selesai.';
} else {
    $now = time();
    if (!empty($quiz['waktu_mulai']) && $now < strtotime($quiz['waktu_mulai'])) {
        $availability_error = 'Quiz baru dapat dikerjakan mulai ' . date('d/m/Y H:i', strtotime($quiz['waktu_mulai'])) . ' WIB.';
    } elseif (!empty($quiz['waktu_selesai']) && $now > strtotime($quiz['waktu_selesai'])) {
        $availability_error = 'Batas waktu akses quiz sudah berakhir pada ' . date('d/m/Y H:i', strtotime($quiz['waktu_selesai'])) . ' WIB.';
    }
}

$id_quiz = $quiz ? (int)$quiz['id_quiz'] : 0;
$allowed_kelas = [];
$siswa_by_kelas = [];
$logged_siswa = null;
$logged_siswa_allowed = false;

if ($quiz && $availability_error === '') {
    $stmtK = $conn->prepare("
        SELECT k.id_kelas, k.nama_kelas
        FROM evaluasi_quiz_kelas qk
        JOIN tb_kelas k ON k.id_kelas = qk.id_kelas
        WHERE qk.id_quiz = ?
        ORDER BY k.nama_kelas ASC
    ");
    $stmtK->bind_param('i', $id_quiz);
    $stmtK->execute();
    $resK = $stmtK->get_result();
    $kelasIds = [];
    while ($rk = $resK->fetch_assoc()) {
        $allowed_kelas[] = $rk;
        $kelasIds[] = (int)$rk['id_kelas'];
    }
    $stmtK->close();

    // Deteksi jika siswa sedang login dari pages/osis/dashboard.php
    if (!empty($_SESSION['login_siswa']) && !empty($_SESSION['siswa_id'])) {
        $sidLogin = (int)$_SESSION['siswa_id'];
        $stLog = $conn->prepare("
            SELECT s.id_siswa, s.id_kelas, s.nama_siswa, s.nis, k.nama_kelas
            FROM tb_siswa s
            LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
            WHERE s.id_siswa = ?
            LIMIT 1
        ");
        if ($stLog) {
            $stLog->bind_param('i', $sidLogin);
            $stLog->execute();
            $logged_siswa = $stLog->get_result()->fetch_assoc();
            $stLog->close();
            if ($logged_siswa && in_array((int)$logged_siswa['id_kelas'], $kelasIds, true)) {
                $logged_siswa_allowed = true;
            }
        }
    }

    if (!empty($kelasIds)) {
        $inK = implode(',', $kelasIds);
        $resS = $conn->query("SELECT id_siswa, id_kelas, nama_siswa, nis FROM tb_siswa WHERE id_kelas IN ($inK) ORDER BY nama_siswa ASC");
        if ($resS) {
            while ($rs = $resS->fetch_assoc()) {
                $idk = (int)$rs['id_kelas'];
                $siswa_by_kelas[$idk][] = [
                    'id_siswa'   => (int)$rs['id_siswa'],
                    'nama_siswa' => $rs['nama_siswa'],
                    'nis'        => $rs['nis'] ?? '',
                ];
            }
        }
    }
}

$sessionKey = 'eval_quiz_attempt_' . $id_quiz;
$hasil_submit = null;
$forced_logout_notice = false;

// Endpoint heartbeat live untuk monitoring admin (siswa sedang online mengerjakan quiz)
if ($quiz && ($_GET['action'] ?? '') === 'ping' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $attemptPing = $_SESSION[$sessionKey] ?? null;
    if (!$attemptPing) {
        echo json_encode(['ok' => false]);
        exit;
    }
    $raw = json_decode(file_get_contents('php://input'), true);
    $dijawab = max(0, (int)($raw['dijawab'] ?? 0));
    $pel = max(0, (int)($raw['pelanggaran'] ?? 0));
    $totalS = count($attemptPing['soal_ids'] ?? []);
    $mulaiAt = date('Y-m-d H:i:s', (int)$attemptPing['mulai_ts']);
    $deadlineAt = date('Y-m-d H:i:s', (int)$attemptPing['deadline_ts']);
    $nowAt = date('Y-m-d H:i:s');
    $stP = @$conn->prepare("
        INSERT INTO evaluasi_sesi_aktif
            (id_quiz, id_siswa, id_kelas, nama_siswa, nis, total_soal, soal_dijawab, pelanggaran, mulai_at, deadline_at, last_ping)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            soal_dijawab = VALUES(soal_dijawab),
            pelanggaran = VALUES(pelanggaran),
            last_ping = VALUES(last_ping)
    ");
    if ($stP) {
        $sid = (int)$attemptPing['id_siswa'];
        $kid = (int)$attemptPing['id_kelas'];
        $snama = (string)$attemptPing['nama_siswa'];
        $snis = (string)($attemptPing['nis'] ?? '');
        $stP->bind_param('iiissiiisss', $id_quiz, $sid, $kid, $snama, $snis, $totalS, $dijawab, $pel, $mulaiAt, $deadlineAt, $nowAt);
        $stP->execute();
        $stP->close();
    }
    echo json_encode(['ok' => true]);
    exit;
}

// Handle mulai quiz
if ($quiz && $availability_error === '' && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['step'] ?? '') === 'start') {
    $id_kelas = (int)($_POST['id_kelas'] ?? 0);
    $id_siswa = (int)($_POST['id_siswa'] ?? 0);

    // Validasi kelas ada di daftar allowed_kelas
    $validKelas = false;
    foreach ($allowed_kelas as $ak) {
        if ((int)$ak['id_kelas'] === $id_kelas) {
            $validKelas = true;
            break;
        }
    }

    if (!$validKelas || $id_siswa <= 0) {
        $error = 'Pilih kelas dan nama siswa terlebih dahulu.';
    } else {
        // Pastikan siswa benar-benar berada di kelas tersebut
        $stS = $conn->prepare("SELECT id_siswa, id_kelas, nama_siswa, nis FROM tb_siswa WHERE id_siswa = ? AND id_kelas = ? LIMIT 1");
        $stS->bind_param('ii', $id_siswa, $id_kelas);
        $stS->execute();
        $siswaRow = $stS->get_result()->fetch_assoc();
        $stS->close();

        if (!$siswaRow) {
            $error = 'Data siswa tidak sesuai dengan kelas yang dipilih.';
        } else {
            // Cek apakah sudah pernah submit
            $cekH = $conn->prepare("SELECT * FROM evaluasi_hasil WHERE id_quiz = ? AND id_siswa = ? LIMIT 1");
            $cekH->bind_param('ii', $id_quiz, $id_siswa);
            $cekH->execute();
            $existing = $cekH->get_result()->fetch_assoc();
            $cekH->close();

            if ($existing) {
                $hasil_submit = $existing;
            } else {
                // Ambil urutan soal (mendukung 1 paket penuh maupun campuran multi-paket)
                $id_pkt = (int)$quiz['id_paket'];
                $soalIds = evaluasi_get_quiz_soal_ids($conn, $id_quiz, $id_pkt);

                if (!empty($quiz['acak_soal'])) {
                    shuffle($soalIds);
                }

                $durasiSec = max(60, ((int)$quiz['durasi_menit']) * 60);
                $mulaiTs = time();
                $deadlineTs = $mulaiTs + $durasiSec;
                $_SESSION[$sessionKey] = [
                    'id_siswa'   => (int)$siswaRow['id_siswa'],
                    'id_kelas'   => (int)$siswaRow['id_kelas'],
                    'nama_siswa' => $siswaRow['nama_siswa'],
                    'nis'        => $siswaRow['nis'] ?? '',
                    'mulai_ts'   => $mulaiTs,
                    'deadline_ts'=> $deadlineTs,
                    'soal_ids'   => $soalIds,
                ];

                // Catat sesi aktif siswa untuk monitoring live admin
                $stSesi = @$conn->prepare("
                    INSERT INTO evaluasi_sesi_aktif
                        (id_quiz, id_siswa, id_kelas, nama_siswa, nis, total_soal, soal_dijawab, pelanggaran, mulai_at, deadline_at, last_ping)
                    VALUES (?, ?, ?, ?, ?, ?, 0, 0, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                        total_soal = VALUES(total_soal),
                        mulai_at = VALUES(mulai_at),
                        deadline_at = VALUES(deadline_at),
                        last_ping = VALUES(last_ping)
                ");
                if ($stSesi) {
                    $totS = count($soalIds);
                    $mAt = date('Y-m-d H:i:s', $mulaiTs);
                    $dAt = date('Y-m-d H:i:s', $deadlineTs);
                    $sNis = (string)($siswaRow['nis'] ?? '');
                    $stSesi->bind_param('iiississs', $id_quiz, $id_siswa, $id_kelas, $siswaRow['nama_siswa'], $sNis, $totS, $mAt, $dAt, $mAt);
                    $stSesi->execute();
                    $stSesi->close();
                }
            }
        }
    }
}

// Handle submit jawaban
if ($quiz && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['step'] ?? '') === 'submit') {
    $attempt = $_SESSION[$sessionKey] ?? null;
    $is_forced_logout = (($_POST['auto_logout'] ?? '') === '1');
    $pelanggaran_count = max(0, (int)($_POST['pelanggaran'] ?? 0));
    if ($attempt) {
        $id_siswa = (int)$attempt['id_siswa'];
        $id_kelas = (int)$attempt['id_kelas'];

        // Cek duplikat submit
        $cekH = $conn->prepare("SELECT * FROM evaluasi_hasil WHERE id_quiz = ? AND id_siswa = ? LIMIT 1");
        $cekH->bind_param('ii', $id_quiz, $id_siswa);
        $cekH->execute();
        $existing = $cekH->get_result()->fetch_assoc();
        $cekH->close();

        if ($existing) {
            $hasil_submit = $existing;
        } else {
            $jawaban_post = $_POST['j'] ?? [];
            if (!is_array($jawaban_post)) {
                $jawaban_post = [];
            }

            $id_pkt = (int)$quiz['id_paket'];
            $soalRowsGrade = evaluasi_get_quiz_soal_rows($conn, $id_quiz, $id_pkt);

            $benar = 0;
            $salah = 0;
            $total_soal = 0;
            $skor_total = 0.0;
            $skor_maks = 0.0;
            $saved_answers = [];

            foreach ($soalRowsGrade as $s) {
                $total_soal++;
                $sid = (int)$s['id_soal'];
                $bobot = (float)($s['skor'] ?? 1);
                if ($bobot <= 0) $bobot = 1.0;
                $skor_maks += $bobot;

                $ans = trim((string)($jawaban_post[$sid] ?? ''));
                $saved_answers[$sid] = $ans;

                if ($s['tipe_soal'] === 'essay') {
                    // Essay tidak dinilai otomatis
                    continue;
                }

                $kunci = strtoupper(trim((string)($s['jawaban'] ?? '')));
                $ansUp = strtoupper($ans);

                if ($s['tipe_soal'] === 'truefalse') {
                    $kunciNorm = in_array($kunci, ['TRUE', 'BENAR', '1'], true) ? 'TRUE' : 'FALSE';
                    $ansNorm = in_array($ansUp, ['TRUE', 'BENAR', '1'], true) ? 'TRUE' : (in_array($ansUp, ['FALSE', 'SALAH', '0'], true) ? 'FALSE' : '');
                    if ($ansNorm !== '' && $ansNorm === $kunciNorm) {
                        $benar++;
                        $skor_total += $bobot;
                    } else {
                        $salah++;
                    }
                } else {
                    if ($ansUp !== '' && $ansUp === $kunci) {
                        $benar++;
                        $skor_total += $bobot;
                    } else {
                        $salah++;
                    }
                }
            }

            $nilai = ($skor_maks > 0) ? round(($skor_total / $skor_maks) * 100, 2) : 0.0;
            if ($pelanggaran_count > 0) {
                $saved_answers['_pelanggaran'] = $pelanggaran_count;
                $saved_answers['_auto_logout'] = $is_forced_logout ? 1 : 0;
            }
            $jawaban_json = json_encode($saved_answers, JSON_UNESCAPED_UNICODE);
            $mulai_at = date('Y-m-d H:i:s', (int)$attempt['mulai_ts']);
            $selesai_at = date('Y-m-d H:i:s');

            $ins = $conn->prepare("
                INSERT INTO evaluasi_hasil
                (id_quiz, id_siswa, id_kelas, nama_siswa, nis, jumlah_benar, jumlah_salah, total_soal, skor_total, skor_maks, nilai, jawaban_json, mulai_at, selesai_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $ins->bind_param(
                'iiissiiidddsss',
                $id_quiz,
                $id_siswa,
                $id_kelas,
                $attempt['nama_siswa'],
                $attempt['nis'],
                $benar,
                $salah,
                $total_soal,
                $skor_total,
                $skor_maks,
                $nilai,
                $jawaban_json,
                $mulai_at,
                $selesai_at
            );
            $ins->execute();
            $ins->close();

            $hasil_submit = [
                'nama_siswa'   => $attempt['nama_siswa'],
                'jumlah_benar' => $benar,
                'jumlah_salah' => $salah,
                'total_soal'   => $total_soal,
                'nilai'        => $nilai,
                'selesai_at'   => $selesai_at,
            ];
        }

        // Hapus dari sesi aktif karena siswa sudah selesai/mengumpulkan
        $stDelSesi = @$conn->prepare("DELETE FROM evaluasi_sesi_aktif WHERE id_quiz = ? AND id_siswa = ?");
        if ($stDelSesi) {
            $stDelSesi->bind_param('ii', $id_quiz, $id_siswa);
            $stDelSesi->execute();
            $stDelSesi->close();
        }

        unset($_SESSION[$sessionKey]);

        // Jika dipicu pelanggaran ke-3: langsung logout sesi siswa
        if ($is_forced_logout) {
            $forced_logout_notice = true;
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
            }
            session_destroy();
        }
    }
}

// Ambil soal jika sedang mengerjakan
$active_attempt = (!$hasil_submit && isset($_SESSION[$sessionKey])) ? $_SESSION[$sessionKey] : null;
$soal_items = [];
$remaining_sec = 0;
if ($quiz && $active_attempt) {
    $remaining_sec = max(0, (int)$active_attempt['deadline_ts'] - time());
    $id_pkt = (int)$quiz['id_paket'];
    $mapSoal = evaluasi_get_quiz_soal_rows($conn, $id_quiz, $id_pkt);

    foreach ($active_attempt['soal_ids'] as $sid) {
        if (isset($mapSoal[$sid])) {
            $soal_items[] = $mapSoal[$sid];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $quiz ? qh($quiz['judul_quiz']) : 'Evaluasi Quiz' ?> - E-Poin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <style>
        body { background: #f1f5f9; font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; }
        .quiz-topbar {
            background: linear-gradient(120deg, #0b1528, #1d4ed8);
            color: #fff;
            padding: 14px 20px;
            position: sticky;
            top: 0;
            z-index: 1020;
            box-shadow: 0 4px 16px rgba(15, 23, 42, .16);
        }
        .timer-pill {
            background: rgba(245, 158, 11, 0.2);
            border: 1px solid #fbbf24;
            color: #fef08a;
            font-weight: 800;
            font-size: 16px;
            padding: 6px 14px;
            border-radius: 999px;
            font-variant-numeric: tabular-nums;
        }
        .timer-pill.danger {
            background: #dc2626;
            border-color: #fca5a5;
            color: #fff;
        }
        .soal-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 20px;
            margin-bottom: 16px;
            box-shadow: 0 2px 8px rgba(15, 23, 42, .04);
        }
        .opsi-label {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 11px 14px;
            border: 1px solid #cbd5e1;
            border-radius: 12px;
            margin-bottom: 8px;
            cursor: pointer;
            transition: all .15s ease;
        }
        .opsi-label:hover { background: #f8fafc; border-color: #3b82f6; }
        .opsi-label input:checked + span { font-weight: 700; color: #1d4ed8; }
        body.secure-quiz-active {
            -webkit-user-select: none;
            user-select: none;
        }
        .secure-pill {
            background: rgba(16, 185, 129, 0.2);
            border: 1px solid #34d399;
            color: #a7f3d0;
            font-weight: 700;
            font-size: 12.5px;
            padding: 5px 12px;
            border-radius: 999px;
        }
        .secure-pill.warn {
            background: rgba(239, 68, 68, 0.28);
            border-color: #f87171;
            color: #fecaca;
        }
        .secure-overlay {
            position: fixed;
            inset: 0;
            z-index: 2000;
            background: rgba(11, 21, 40, 0.96);
            backdrop-filter: blur(8px);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .secure-box {
            background: #fff;
            border-radius: 20px;
            padding: 28px 24px;
            max-width: 460px;
            width: 100%;
            text-align: center;
            box-shadow: 0 20px 50px rgba(0, 0, 0, .4);
        }
    </style>
</head>
<body class="<?= $active_attempt ? 'secure-quiz-active' : '' ?>">

<div class="quiz-topbar d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div>
        <div class="fw-bold"><?= $quiz ? qh($quiz['judul_quiz']) : 'Evaluasi Quiz Online' ?></div>
        <?php if ($quiz): ?>
            <div class="small opacity-75">
                <?= qh($quiz['nama_mapel'] ?? '-') ?> &bull; Guru: <?= qh($quiz['nama_guru'] ?? '-') ?>
            </div>
        <?php endif; ?>
    </div>
    <?php if ($active_attempt): ?>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="small d-none d-sm-inline"><i class="fas fa-user me-1"></i><?= qh($active_attempt['nama_siswa']) ?></span>
            <span id="secureStatusPill" class="secure-pill"><i class="fas fa-shield-alt me-1"></i>Aman (0/3)</span>
            <div id="quizTimer" class="timer-pill"><i class="fas fa-clock me-1"></i>--:--</div>
        </div>
    <?php endif; ?>
</div>

<div class="container py-4" style="max-width: 860px;">

    <?php if ($availability_error !== ''): ?>
        <div class="card border-0 shadow-sm rounded-4 text-center p-5">
            <i class="fas fa-lock fa-3x text-warning mb-3"></i>
            <h4 class="fw-bold">Quiz Tidak Dapat Diakses</h4>
            <p class="text-muted mb-0"><?= qh($availability_error) ?></p>
        </div>

    <?php elseif ($hasil_submit): ?>
        <div class="card border-0 shadow-sm rounded-4 text-center p-4 p-md-5">
            <?php if ($forced_logout_notice): ?>
                <i class="fas fa-exclamation-triangle fa-4x text-danger mb-3"></i>
                <h3 class="fw-bold text-danger mb-2">Pelanggaran Ke-3 Terdeteksi!</h3>
                <p class="text-muted mb-3">
                    Anda terdeteksi meninggalkan layar ujian / membuka tab lain sebanyak <strong>3 kali</strong>.
                    Jawaban <strong><?= qh($hasil_submit['nama_siswa']) ?></strong> telah <strong>otomatis disimpan</strong> dan sesi Anda telah <strong>di-logout</strong>.
                </p>
            <?php else: ?>
                <i class="fas fa-check-circle fa-4x text-success mb-3"></i>
                <h3 class="fw-bold mb-1">Quiz Selesai!</h3>
                <p class="text-muted mb-4">Terima kasih, <strong><?= qh($hasil_submit['nama_siswa']) ?></strong>. Jawaban Anda telah tersimpan.</p>
            <?php endif; ?>

            <?php if (!empty($quiz['tampilkan_nilai'])): ?>
                <div class="row g-3 justify-content-center mb-3" style="max-width: 480px; margin: 0 auto;">
                    <div class="col-4">
                        <div class="p-3 bg-light rounded-3 border">
                            <div class="small text-muted">Benar</div>
                            <div class="fs-4 fw-bold text-success"><?= (int)$hasil_submit['jumlah_benar'] ?></div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="p-3 bg-light rounded-3 border">
                            <div class="small text-muted">Salah</div>
                            <div class="fs-4 fw-bold text-danger"><?= (int)$hasil_submit['jumlah_salah'] ?></div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="p-3 bg-primary text-white rounded-3">
                            <div class="small opacity-75">Nilai</div>
                            <div class="fs-4 fw-bold"><?= number_format((float)$hasil_submit['nilai'], 1) ?></div>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <div class="alert alert-info d-inline-block">Nilai akan diumumkan oleh guru pengampu.</div>
            <?php endif; ?>

            <?php if ($forced_logout_notice): ?>
                <div class="mt-4">
                    <a href="index.php" class="btn btn-danger rounded-pill px-4 fw-semibold">
                        <i class="fas fa-sign-out-alt me-1"></i> Kembali ke Halaman Utama
                    </a>
                    <div class="small text-muted mt-2">Mengalihkan otomatis ke halaman utama dalam <span id="logoutCountdown">5</span> detik...</div>
                </div>
                <script>
                (function () {
                    if (document.fullscreenElement && document.exitFullscreen) {
                        document.exitFullscreen().catch(function(){});
                    }
                    let c = 5;
                    const el = document.getElementById('logoutCountdown');
                    const iv = setInterval(function () {
                        c--;
                        if (el) el.textContent = c;
                        if (c <= 0) {
                            clearInterval(iv);
                            window.location.href = 'index.php';
                        }
                    }, 1000);
                })();
                </script>
            <?php elseif (!empty($_SESSION['login_siswa'])): ?>
                <div class="mt-4">
                    <a href="pages/osis/dashboard.php" class="btn btn-primary rounded-pill px-4 fw-semibold">
                        <i class="fas fa-arrow-left me-1"></i> Kembali ke Dashboard Siswa
                    </a>
                </div>
            <?php endif; ?>
        </div>

    <?php elseif ($active_attempt): ?>
        <!-- Overlay Gerbang Mode Aman (Fullscreen) -->
        <div id="secureGateOverlay" class="secure-overlay">
            <div class="secure-box">
                <div class="mb-3">
                    <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-primary-subtle text-primary" style="width:64px;height:64px;font-size:28px;">
                        <i class="fas fa-shield-alt"></i>
                    </span>
                </div>
                <h4 class="fw-bold mb-2">Mode Layar Aman (Secure Exam)</h4>
                <p class="text-muted small mb-3">
                    Untuk mencegah kecurangan, quiz ini dijalankan dalam <strong>mode layar penuh (fullscreen)</strong>.
                </p>
                <div class="alert alert-warning text-start small rounded-3 mb-4">
                    <div class="fw-bold mb-1"><i class="fas fa-exclamation-circle me-1"></i> Peraturan Ujian:</div>
                    <ul class="mb-0 ps-3">
                        <li>Dilarang membuka tab lain, pindah aplikasi, atau keluar dari layar penuh.</li>
                        <li>Pelanggaran ke-1 &amp; ke-2 akan memunculkan <strong>peringatan</strong>.</li>
                        <li>Pelanggaran ke-3 akan <strong>otomatis menyimpan jawaban &amp; langsung logout</strong>.</li>
                    </ul>
                </div>
                <button type="button" id="btnEnterSecure" class="btn btn-primary btn-lg w-100 fw-bold rounded-3">
                    <i class="fas fa-expand me-2"></i> Aktifkan Layar Aman &amp; Mulai
                </button>
            </div>
        </div>

        <!-- Overlay Peringatan Pelanggaran -->
        <div id="violationOverlay" class="secure-overlay" style="display:none;">
            <div class="secure-box border border-danger border-3">
                <div class="mb-3">
                    <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-danger-subtle text-danger" style="width:68px;height:68px;font-size:30px;">
                        <i class="fas fa-exclamation-triangle"></i>
                    </span>
                </div>
                <h4 class="fw-bold text-danger mb-2" id="violationTitle">Peringatan Pelanggaran!</h4>
                <p class="text-dark small mb-4" id="violationDesc"></p>
                <button type="button" id="btnResumeSecure" class="btn btn-danger btn-lg w-100 fw-bold rounded-3">
                    <i class="fas fa-expand me-2"></i> Kembali ke Layar Ujian
                </button>
            </div>
        </div>

        <form method="POST" id="quizForm">
            <input type="hidden" name="token" value="<?= qh($token) ?>">
            <input type="hidden" name="step" value="submit">
            <input type="hidden" name="auto_logout" id="inputAutoLogout" value="0">
            <input type="hidden" name="pelanggaran" id="inputPelanggaran" value="0">

            <?php $no = 1; foreach ($soal_items as $s): $sid = (int)$s['id_soal']; ?>
                <div class="soal-card">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="badge bg-primary rounded-pill px-3">Soal <?= $no++ ?></span>
                        <span class="small text-muted">Skor: <?= qh($s['skor'] ?? 1) ?></span>
                    </div>

                    <div class="mb-3" style="font-size: 15.5px; line-height: 1.6;">
                        <?= nl2br(qh($s['pertanyaan'])) ?>
                    </div>

                    <?php if (!empty($s['gambar']) && file_exists(__DIR__ . '/assets/uploads/soal/' . $s['gambar'])): ?>
                        <div class="mb-3">
                            <img src="assets/uploads/soal/<?= qh($s['gambar']) ?>" alt="Gambar soal" class="img-fluid rounded-3 border" style="max-height:320px;">
                        </div>
                    <?php endif; ?>

                    <?php if ($s['tipe_soal'] === 'multichoice'): ?>
                        <?php foreach (['A' => 'a', 'B' => 'b', 'C' => 'c', 'D' => 'd', 'E' => 'e'] as $huruf => $k): ?>
                            <?php
                                $teksOpsi = trim((string)($s['opsi_' . $k] ?? ''));
                                $gbrOpsi  = trim((string)($s['gambar_' . $k] ?? ''));
                                $hasGbrOpsi = ($gbrOpsi !== '' && file_exists(__DIR__ . '/assets/uploads/soal/' . $gbrOpsi));
                            ?>
                            <?php if ($teksOpsi !== '' || $hasGbrOpsi): ?>
                                <label class="opsi-label">
                                    <input type="radio" class="form-check-input mt-1" name="j[<?= $sid ?>]" value="<?= $huruf ?>">
                                    <span>
                                        <strong><?= $huruf ?>.</strong>
                                        <?php if ($teksOpsi !== ''): ?>
                                            <?= nl2br(qh($s['opsi_' . $k])) ?>
                                        <?php endif; ?>
                                        <?php if ($hasGbrOpsi): ?>
                                            <div class="mt-2">
                                                <img src="assets/uploads/soal/<?= qh($gbrOpsi) ?>" alt="Gambar opsi <?= $huruf ?>" class="img-fluid rounded-3 border" style="max-height:220px; background:#fff; padding:3px;">
                                            </div>
                                        <?php endif; ?>
                                    </span>
                                </label>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    <?php elseif ($s['tipe_soal'] === 'truefalse'): ?>
                        <label class="opsi-label">
                            <input type="radio" class="form-check-input mt-1" name="j[<?= $sid ?>]" value="Benar">
                            <span>Benar</span>
                        </label>
                        <label class="opsi-label">
                            <input type="radio" class="form-check-input mt-1" name="j[<?= $sid ?>]" value="Salah">
                            <span>Salah</span>
                        </label>
                    <?php else: ?>
                        <textarea name="j[<?= $sid ?>]" rows="3" class="form-control" placeholder="Tulis jawaban Anda di sini..."></textarea>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>

            <div class="d-grid mt-4">
                <button type="submit" id="btnManualSubmit" class="btn btn-success btn-lg fw-bold rounded-4">
                    <i class="fas fa-paper-plane me-2"></i> Kumpulkan Jawaban
                </button>
            </div>
        </form>

        <script>
        (function () {
            let sisa = <?= (int)$remaining_sec ?>;
            const timerEl = document.getElementById('quizTimer');
            const formEl = document.getElementById('quizForm');
            const btnManual = document.getElementById('btnManualSubmit');
            const gateOverlay = document.getElementById('secureGateOverlay');
            const btnEnterSecure = document.getElementById('btnEnterSecure');
            const violOverlay = document.getElementById('violationOverlay');
            const violTitle = document.getElementById('violationTitle');
            const violDesc = document.getElementById('violationDesc');
            const btnResumeSecure = document.getElementById('btnResumeSecure');
            const pillEl = document.getElementById('secureStatusPill');
            const inputAutoLogout = document.getElementById('inputAutoLogout');
            const inputPelanggaran = document.getElementById('inputPelanggaran');

            const storageKey = 'quiz_viol_<?= (int)$id_quiz ?>_<?= (int)$active_attempt['id_siswa'] ?>';
            const MAX_VIOLATIONS = 3;
            let violations = parseInt(sessionStorage.getItem(storageKey) || '0', 10) || 0;
            let submitted = false;
            let secureArmed = false;
            let enteredFullscreen = false;
            let lastViolationTs = 0;

            function requestFS() {
                const el = document.documentElement;
                try {
                    if (el.requestFullscreen) return el.requestFullscreen();
                    if (el.webkitRequestFullscreen) return el.webkitRequestFullscreen();
                    if (el.msRequestFullscreen) return el.msRequestFullscreen();
                } catch (e) {}
                return Promise.resolve();
            }

            function updatePill() {
                if (!pillEl) return;
                if (violations === 0) {
                    pillEl.className = 'secure-pill';
                    pillEl.innerHTML = '<i class="fas fa-shield-alt me-1"></i>Aman (0/3)';
                } else {
                    pillEl.className = 'secure-pill warn';
                    pillEl.innerHTML = '<i class="fas fa-exclamation-triangle me-1"></i>Peringatan ' + violations + '/3';
                }
            }
            updatePill();

            function forceSubmitAndLogout() {
                if (submitted) return;
                submitted = true;
                secureArmed = false;
                sessionStorage.removeItem(storageKey);
                if (inputAutoLogout) inputAutoLogout.value = '1';
                if (inputPelanggaran) inputPelanggaran.value = String(violations);
                if (violOverlay) {
                    violTitle.textContent = 'Pelanggaran Ke-3! Menyimpan & Logout...';
                    violDesc.textContent = 'Anda telah membuka tab lain / meninggalkan layar ujian sebanyak 3 kali. Jawaban sedang disimpan otomatis dan akun Anda akan segera logout.';
                    if (btnResumeSecure) btnResumeSecure.style.display = 'none';
                    violOverlay.style.display = 'flex';
                }
                setTimeout(function () {
                    formEl.submit();
                }, 400);
            }

            function registerViolation(reason) {
                if (!secureArmed || submitted) return;
                const now = Date.now();
                if (now - lastViolationTs < 1200) return; // debounce agar 1 pindah tab tidak dihitung 2x
                lastViolationTs = now;

                violations++;
                sessionStorage.setItem(storageKey, String(violations));
                if (inputPelanggaran) inputPelanggaran.value = String(violations);
                updatePill();

                if (violations >= MAX_VIOLATIONS) {
                    forceSubmitAndLogout();
                    return;
                }

                if (violations === 1) {
                    violTitle.textContent = 'PERINGATAN KE-1 (1/3)';
                    violDesc.innerHTML = 'Anda terdeteksi <strong>' + reason + '</strong>.<br>Dilarang membuka tab lain selama quiz berlangsung. Sisa toleransi: <strong>1 kali peringatan lagi</strong>.';
                } else {
                    violTitle.textContent = 'PERINGATAN TERAKHIR (2/3)';
                    violDesc.innerHTML = 'Anda kembali terdeteksi <strong>' + reason + '</strong>.<br><span class="text-danger fw-bold">Jika melanggar 1 kali lagi (ke-3), jawaban Anda akan OTOMATIS tersimpan dan akun langsung LOGOUT!</span>';
                }
                violOverlay.style.display = 'flex';
            }

            // Aktifkan mode layar penuh saat tombol gerbang diklik
            btnEnterSecure?.addEventListener('click', function () {
                Promise.resolve(requestFS()).finally(function () {
                    if (document.fullscreenElement || document.webkitFullscreenElement) {
                        enteredFullscreen = true;
                    }
                    gateOverlay.style.display = 'none';
                    setTimeout(function () {
                        secureArmed = true;
                    }, 600);
                });
            });

            btnResumeSecure?.addEventListener('click', function () {
                Promise.resolve(requestFS()).finally(function () {
                    if (document.fullscreenElement || document.webkitFullscreenElement) {
                        enteredFullscreen = true;
                    }
                    violOverlay.style.display = 'none';
                });
            });

            // Deteksi pindah tab / minimize / buka aplikasi lain
            document.addEventListener('visibilitychange', function () {
                if (document.hidden) {
                    registerViolation('membuka tab lain / meninggalkan layar quiz');
                }
            });

            window.addEventListener('blur', function () {
                registerViolation('berpindah jendela / aplikasi lain');
            });

            // Deteksi keluar dari mode fullscreen
            document.addEventListener('fullscreenchange', function () {
                if (!document.fullscreenElement && enteredFullscreen && secureArmed && !submitted) {
                    registerViolation('keluar dari mode layar penuh');
                }
            });

            // Blokir klik kanan, copy, paste, dan shortcut tab baru / devtools
            document.addEventListener('contextmenu', function (e) { e.preventDefault(); });
            document.addEventListener('copy', function (e) { e.preventDefault(); });
            document.addEventListener('cut', function (e) { e.preventDefault(); });
            document.addEventListener('keydown', function (e) {
                const key = (e.key || '').toLowerCase();
                if (
                    e.key === 'F12' ||
                    (e.ctrlKey && ['c', 'v', 'x', 'u', 't', 'n', 'w'].includes(key)) ||
                    (e.ctrlKey && e.shiftKey && ['i', 'j', 'c'].includes(key))
                ) {
                    e.preventDefault();
                }
            });

            // Submit manual oleh siswa
            btnManual?.addEventListener('click', function (e) {
                e.preventDefault();
                secureArmed = false;
                if (confirm('Yakin ingin mengumpulkan semua jawaban sekarang?')) {
                    submitted = true;
                    sessionStorage.removeItem(storageKey);
                    if (inputPelanggaran) inputPelanggaran.value = String(violations);
                    formEl.submit();
                } else {
                    setTimeout(function () { secureArmed = true; }, 400);
                }
            });

            // Countdown timer
            function render() {
                const m = Math.floor(sisa / 60);
                const s = sisa % 60;
                timerEl.innerHTML = '<i class="fas fa-clock me-1"></i>' + String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
                if (sisa <= 60) {
                    timerEl.classList.add('danger');
                }
            }

            render();

            // Heartbeat live setiap 15 detik untuk monitoring admin
            function sendLivePing() {
                if (submitted) return;
                const answeredNames = new Set();
                formEl.querySelectorAll('input[type="radio"]:checked, input[type="checkbox"]:checked').forEach(function (inp) {
                    if (inp.name) answeredNames.add(inp.name);
                });
                formEl.querySelectorAll('textarea, input[type="text"]').forEach(function (inp) {
                    if (inp.name && inp.name.startsWith('j[') && inp.value.trim() !== '') answeredNames.add(inp.name);
                });
                fetch('quiz.php?token=' + encodeURIComponent(<?= json_encode($token) ?>) + '&action=ping', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ dijawab: answeredNames.size, pelanggaran: violations })
                }).catch(function () {});
            }
            sendLivePing();
            setInterval(sendLivePing, 15000);

            const iv = setInterval(function () {
                sisa--;
                if (sisa <= 0) {
                    clearInterval(iv);
                    render();
                    if (!submitted) {
                        submitted = true;
                        secureArmed = false;
                        sessionStorage.removeItem(storageKey);
                        if (inputPelanggaran) inputPelanggaran.value = String(violations);
                        formEl.submit();
                    }
                    return;
                }
                render();
            }, 1000);
        })();
        </script>

    <?php else: ?>
        <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
            <div class="card-body p-4 p-md-5">
                <div class="text-center mb-4">
                    <span class="badge bg-primary-subtle text-primary rounded-pill px-3 py-2 mb-2">
                        <i class="fas fa-stopwatch me-1"></i> Durasi: <?= (int)$quiz['durasi_menit'] ?> Menit
                    </span>
                    <h3 class="fw-bold mb-1"><?= qh($quiz['judul_quiz']) ?></h3>
                    <?php if (!empty($quiz['deskripsi'])): ?>
                        <p class="text-muted mb-0"><?= nl2br(qh($quiz['deskripsi'])) ?></p>
                    <?php endif; ?>
                </div>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger rounded-3"><?= qh($error) ?></div>
                <?php endif; ?>

                <form method="POST" class="row g-3" style="max-width: 520px; margin: 0 auto;">
                    <input type="hidden" name="token" value="<?= qh($token) ?>">
                    <input type="hidden" name="step" value="start">

                    <?php if ($logged_siswa_allowed && $logged_siswa): ?>
                        <input type="hidden" name="id_kelas" value="<?= (int)$logged_siswa['id_kelas'] ?>">
                        <input type="hidden" name="id_siswa" value="<?= (int)$logged_siswa['id_siswa'] ?>">
                        <div class="col-12">
                            <div class="p-3 rounded-3 bg-light border text-start">
                                <div class="small text-muted">Peserta Login:</div>
                                <div class="fw-bold fs-5 text-dark"><?= qh($logged_siswa['nama_siswa']) ?></div>
                                <div class="small text-muted">
                                    Kelas: <strong><?= qh($logged_siswa['nama_kelas'] ?? '-') ?></strong>
                                    <?= !empty($logged_siswa['nis']) ? ' &bull; NIS: ' . qh($logged_siswa['nis']) : '' ?>
                                </div>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Pilih Kelas Anda</label>
                            <select name="id_kelas" id="selectKelas" class="form-select form-select-lg" required>
                                <option value="">-- Pilih Kelas --</option>
                                <?php foreach ($allowed_kelas as $ak): ?>
                                    <option value="<?= (int)$ak['id_kelas'] ?>"><?= qh($ak['nama_kelas']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-semibold">Pilih Nama Siswa</label>
                            <select name="id_siswa" id="selectSiswa" class="form-select form-select-lg" required disabled>
                                <option value="">-- Pilih kelas terlebih dahulu --</option>
                            </select>
                        </div>
                    <?php endif; ?>

                    <div class="col-12 d-grid mt-3">
                        <button type="submit" class="btn btn-primary btn-lg fw-bold rounded-3">
                            <i class="fas fa-play me-2"></i> Mulai Kerjakan Quiz
                        </button>
                    </div>
                    <?php if (!empty($_SESSION['login_siswa'])): ?>
                        <div class="col-12 text-center">
                            <a href="pages/osis/dashboard.php" class="text-decoration-none small text-muted">
                                <i class="fas fa-arrow-left me-1"></i> Kembali ke Dashboard Siswa
                            </a>
                        </div>
                    <?php endif; ?>
                </form>
            </div>
        </div>

        <script>
        (function () {
            const siswaData = <?= json_encode($siswa_by_kelas, JSON_UNESCAPED_UNICODE) ?>;
            const kelasSel = document.getElementById('selectKelas');
            const siswaSel = document.getElementById('selectSiswa');
            if (!kelasSel || !siswaSel) return;

            kelasSel.addEventListener('change', function () {
                const idk = this.value;
                siswaSel.innerHTML = '';
                if (!idk || !siswaData[idk] || siswaData[idk].length === 0) {
                    siswaSel.disabled = true;
                    siswaSel.innerHTML = '<option value="">-- Tidak ada data siswa di kelas ini --</option>';
                    return;
                }
                siswaSel.disabled = false;
                const def = document.createElement('option');
                def.value = '';
                def.textContent = '-- Pilih Nama Anda --';
                siswaSel.appendChild(def);

                siswaData[idk].forEach(function (s) {
                    const opt = document.createElement('option');
                    opt.value = s.id_siswa;
                    opt.textContent = s.nama_siswa + (s.nis ? ' (' + s.nis + ')' : '');
                    siswaSel.appendChild(opt);
                });
            });
        })();
        </script>
    <?php endif; ?>

</div>
</body>
</html>
