<?php
date_default_timezone_set('Asia/Jakarta');
session_start();
include '../../config/koneksi.php';
require_once __DIR__ . '/../../guru/evaluasi/_init.php';

// Proteksi akses: hanya admin atau guru yang terdaftar sebagai kajur aktif
$is_authorized = false;
$id_guru_login = (int)($_SESSION['id_guru'] ?? 0);
$user_level = $_SESSION['level'] ?? '';

if ($user_level === 'admin') {
    $is_authorized = true;
} elseif ($id_guru_login > 0) {
    $check_kajur = $conn->prepare("SELECT 1 FROM tb_kajur WHERE id_guru = ? AND status = 'aktif' LIMIT 1");
    $check_kajur->bind_param('i', $id_guru_login);
    $check_kajur->execute();
    $check_kajur->store_result();
    if ($check_kajur->num_rows > 0) {
        $is_authorized = true;
    }
    $check_kajur->close();
}

if (!$is_authorized || !isset($_SESSION['username'])) {
    header('Location: ../../login.php');
    exit;
}

evaluasi_ensure_tables($conn);

function kmev_h($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

$is_admin = ($user_level === 'admin');
$jurusan_list = [];

if ($is_admin) {
    if ($rj = @$conn->query("SELECT id_jurusan, nama_jurusan FROM jurusan ORDER BY nama_jurusan ASC")) {
        while ($row = $rj->fetch_assoc()) $jurusan_list[] = $row;
    }
} else {
    $allowed_jurusan_ids = [];
    $chkCol = @$conn->query("SHOW COLUMNS FROM tb_kajur LIKE 'id_jurusan'");
    if ($chkCol && $chkCol->num_rows > 0) {
        $stKj = $conn->prepare("SELECT DISTINCT id_jurusan FROM tb_kajur WHERE id_guru = ? AND status = 'aktif' AND id_jurusan IS NOT NULL AND id_jurusan > 0");
        if ($stKj) {
            $stKj->bind_param('i', $id_guru_login);
            $stKj->execute();
            $rKj = $stKj->get_result();
            while ($rk = $rKj->fetch_assoc()) $allowed_jurusan_ids[(int)$rk['id_jurusan']] = true;
            $stKj->close();
        }
    }
    if (empty($allowed_jurusan_ids)) {
        $stGm = @$conn->prepare("SELECT DISTINCT m.id_jurusan FROM guru_mapel gm JOIN mapel m ON gm.id_mapel = m.id_mapel WHERE gm.id_guru = ? AND m.id_jurusan IS NOT NULL AND m.id_jurusan > 0");
        if ($stGm) {
            $stGm->bind_param('i', $id_guru_login);
            $stGm->execute();
            $rGm = $stGm->get_result();
            while ($rg = $rGm->fetch_assoc()) $allowed_jurusan_ids[(int)$rg['id_jurusan']] = true;
            $stGm->close();
        }
    }
    if (empty($allowed_jurusan_ids)) {
        $fqs = [
            "SELECT DISTINCT k.id_jurusan FROM guru_mapel_kelas gmk JOIN tb_kelas k ON gmk.id_kelas = k.id_kelas WHERE gmk.id_guru = ? AND k.id_jurusan IS NOT NULL AND k.id_jurusan > 0",
            "SELECT DISTINCT k.id_jurusan FROM tb_walas w JOIN tb_kelas k ON w.id_kelas = k.id_kelas WHERE w.id_guru = ? AND k.id_jurusan IS NOT NULL AND k.id_jurusan > 0",
            "SELECT DISTINCT k.id_jurusan FROM guru g JOIN tb_kelas k ON g.id_kelas = k.id_kelas WHERE g.id_guru = ? AND k.id_jurusan IS NOT NULL AND k.id_jurusan > 0",
        ];
        foreach ($fqs as $fq) {
            $stF = @$conn->prepare($fq);
            if ($stF) {
                $stF->bind_param('i', $id_guru_login);
                if ($stF->execute()) {
                    $rF = $stF->get_result();
                    while ($rf = $rF->fetch_assoc()) $allowed_jurusan_ids[(int)$rf['id_jurusan']] = true;
                }
                $stF->close();
            }
            if (!empty($allowed_jurusan_ids)) break;
        }
    }
    if (!empty($allowed_jurusan_ids)) {
        $inJur = implode(',', array_map('intval', array_keys($allowed_jurusan_ids)));
        if ($rj = @$conn->query("SELECT id_jurusan, nama_jurusan FROM jurusan WHERE id_jurusan IN ($inJur) ORDER BY nama_jurusan ASC")) {
            while ($row = $rj->fetch_assoc()) $jurusan_list[] = $row;
        }
    }
}

$valid_jur_ids = array_map(function ($j) { return (int)$j['id_jurusan']; }, $jurusan_list);
$selected_jurusan = (int)($_GET['id_jurusan'] ?? 0);
if ($selected_jurusan <= 0 || !in_array($selected_jurusan, $valid_jur_ids, true)) {
    $selected_jurusan = !empty($valid_jur_ids) ? $valid_jur_ids[0] : 0;
}

$nama_jurusan_aktif = 'Jurusan';
foreach ($jurusan_list as $j) {
    if ((int)$j['id_jurusan'] === $selected_jurusan) {
        $nama_jurusan_aktif = $j['nama_jurusan'];
        break;
    }
}

// Ambil daftar id_kelas pada jurusan terpilih
$kelas_jurusan_ids = [];
$kelas_jurusan_rows = [];
if ($selected_jurusan > 0) {
    $stKls = $conn->prepare("SELECT id_kelas, nama_kelas FROM tb_kelas WHERE id_jurusan = ? ORDER BY nama_kelas ASC");
    $stKls->bind_param('i', $selected_jurusan);
    $stKls->execute();
    $resKls = $stKls->get_result();
    while ($rk = $resKls->fetch_assoc()) {
        $kelas_jurusan_ids[] = (int)$rk['id_kelas'];
        $kelas_jurusan_rows[] = $rk;
    }
    $stKls->close();
}

// Helper: snapshot live khusus kelas pada jurusan ini
function kmev_fetch_live_snapshot(mysqli $conn, array $kelasIds): array
{
    $now = time();
    $online = [];
    $onlineByQuiz = [];
    $quizzes = [];
    $quizAktifCount = 0;
    $totalSelesai = 0;
    $avgSemua = 0.0;

    if (!empty($kelasIds)) {
        $inK = implode(',', array_map('intval', $kelasIds));

        $resOn = @$conn->query("
            SELECT sa.*,
                   q.judul_quiz, q.durasi_menit, q.id_guru,
                   g.nama_guru,
                   m.nama_mapel,
                   k.nama_kelas
            FROM evaluasi_sesi_aktif sa
            JOIN evaluasi_quiz q ON q.id_quiz = sa.id_quiz
            LEFT JOIN paket_soal p ON p.id_paket = q.id_paket
            LEFT JOIN mapel m ON m.id_mapel = p.id_mapel
            LEFT JOIN guru g ON g.id_guru = q.id_guru
            LEFT JOIN tb_kelas k ON k.id_kelas = sa.id_kelas
            WHERE sa.id_kelas IN ($inK)
              AND sa.last_ping >= DATE_SUB(NOW(), INTERVAL 90 SECOND)
              AND sa.deadline_at >= DATE_SUB(NOW(), INTERVAL 2 MINUTE)
            ORDER BY sa.last_ping DESC, sa.mulai_at DESC
        ");
        if ($resOn instanceof mysqli_result) {
            while ($r = $resOn->fetch_assoc()) {
                $r['ping_ago'] = max(0, $now - strtotime((string)$r['last_ping']));
                $r['sisa_sec'] = max(0, strtotime((string)$r['deadline_at']) - $now);
                $online[] = $r;
                $qid = (int)$r['id_quiz'];
                $onlineByQuiz[$qid] = ($onlineByQuiz[$qid] ?? 0) + 1;
            }
        }

        // Semua evaluasi yang menargetkan minimal 1 kelas pada jurusan ini
        $resQ = @$conn->query("
            SELECT q.id_quiz, q.id_guru, q.judul_quiz, q.durasi_menit, q.status, q.waktu_mulai, q.waktu_selesai, q.created_at,
                   g.nama_guru,
                   m.nama_mapel,
                   (SELECT COUNT(*) FROM soal s WHERE s.id_paket = q.id_paket) AS jumlah_soal,
                   (SELECT COUNT(*) FROM evaluasi_hasil h WHERE h.id_quiz = q.id_quiz AND h.id_kelas IN ($inK)) AS jumlah_selesai,
                   (SELECT ROUND(AVG(h.nilai), 2) FROM evaluasi_hasil h WHERE h.id_quiz = q.id_quiz AND h.id_kelas IN ($inK)) AS rata_nilai,
                   (SELECT MAX(h.nilai) FROM evaluasi_hasil h WHERE h.id_quiz = q.id_quiz AND h.id_kelas IN ($inK)) AS nilai_max,
                   (SELECT MIN(h.nilai) FROM evaluasi_hasil h WHERE h.id_quiz = q.id_quiz AND h.id_kelas IN ($inK)) AS nilai_min,
                   (SELECT GROUP_CONCAT(k.nama_kelas ORDER BY k.nama_kelas SEPARATOR ', ')
                      FROM evaluasi_quiz_kelas qk2
                      JOIN tb_kelas k ON k.id_kelas = qk2.id_kelas
                     WHERE qk2.id_quiz = q.id_quiz AND qk2.id_kelas IN ($inK)) AS daftar_kelas
            FROM evaluasi_quiz q
            LEFT JOIN guru g ON g.id_guru = q.id_guru
            LEFT JOIN paket_soal p ON p.id_paket = q.id_paket
            LEFT JOIN mapel m ON m.id_mapel = p.id_mapel
            WHERE EXISTS (
                SELECT 1 FROM evaluasi_quiz_kelas qk
                WHERE qk.id_quiz = q.id_quiz AND qk.id_kelas IN ($inK)
            )
            ORDER BY (q.status = 'aktif') DESC, q.id_quiz DESC
        ");
        if ($resQ instanceof mysqli_result) {
            while ($q = $resQ->fetch_assoc()) {
                $qid = (int)$q['id_quiz'];
                $q['jumlah_online'] = $onlineByQuiz[$qid] ?? 0;
                if (($q['status'] ?? '') === 'aktif') $quizAktifCount++;
                $quizzes[] = $q;
            }
        }

        if ($rK = @$conn->query("SELECT COUNT(*) AS c, COALESCE(ROUND(AVG(nilai), 2), 0) AS avg_n FROM evaluasi_hasil WHERE id_kelas IN ($inK)")) {
            $rk = $rK->fetch_assoc();
            $totalSelesai = (int)($rk['c'] ?? 0);
            $avgSemua = (float)($rk['avg_n'] ?? 0);
        }
    }

    return [
        'server_time' => date('H:i:s'),
        'kpi' => [
            'siswa_online'      => count($online),
            'quiz_sedang_jalan' => count($onlineByQuiz),
            'total_quiz'        => count($quizzes),
            'quiz_aktif'        => $quizAktifCount,
            'total_selesai'     => $totalSelesai,
            'rata_nilai'        => $avgSemua,
        ],
        'online'  => $online,
        'quizzes' => $quizzes,
    ];
}

// Endpoint AJAX live refresh
if (isset($_GET['ajax']) && $_GET['ajax'] === 'live') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true, 'data' => kmev_fetch_live_snapshot($conn, $kelas_jurusan_ids)], JSON_UNESCAPED_UNICODE);
    exit;
}

$snap = kmev_fetch_live_snapshot($conn, $kelas_jurusan_ids);

// Filter Rekap Nilai
$f_guru  = (int)($_GET['guru'] ?? 0);
$f_quiz  = (int)($_GET['quiz'] ?? 0);
$f_kelas = (int)($_GET['kelas'] ?? 0);
$f_q     = trim((string)($_GET['q'] ?? ''));
$active_tab = $_GET['tab'] ?? 'online';
if (!in_array($active_tab, ['online', 'evaluasi', 'nilai'], true)) {
    $active_tab = 'online';
}
if ($f_guru > 0 || $f_quiz > 0 || $f_kelas > 0 || $f_q !== '') {
    $active_tab = 'nilai';
}

// Daftar guru yang punya quiz di jurusan ini
$guru_opts = [];
$seenGuru = [];
foreach ($snap['quizzes'] as $qz) {
    $gid = (int)($qz['id_guru'] ?? 0);
    if ($gid > 0 && !isset($seenGuru[$gid])) {
        $seenGuru[$gid] = true;
        $guru_opts[] = ['id_guru' => $gid, 'nama_guru' => $qz['nama_guru'] ?? '-'];
    }
}
usort($guru_opts, function ($a, $b) { return strcmp($a['nama_guru'], $b['nama_guru']); });

// Query Rekap Nilai (dibatasi hanya kelas pada jurusan terpilih)
$hasil_rows = [];
if (!empty($kelas_jurusan_ids)) {
    $inK = implode(',', array_map('intval', $kelas_jurusan_ids));
    $where = ["h.id_kelas IN ($inK)"];
    $types = '';
    $params = [];

    if ($f_guru > 0) {
        $where[] = 'q.id_guru = ?';
        $types .= 'i';
        $params[] = $f_guru;
    }
    if ($f_quiz > 0) {
        $where[] = 'h.id_quiz = ?';
        $types .= 'i';
        $params[] = $f_quiz;
    }
    if ($f_kelas > 0 && in_array($f_kelas, $kelas_jurusan_ids, true)) {
        $where[] = 'h.id_kelas = ?';
        $types .= 'i';
        $params[] = $f_kelas;
    }
    if ($f_q !== '') {
        $where[] = '(h.nama_siswa LIKE ? OR h.nis LIKE ? OR q.judul_quiz LIKE ? OR g.nama_guru LIKE ?)';
        $types .= 'ssss';
        $like = '%' . $f_q . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    $sqlNilai = "
        SELECT h.id_hasil, h.id_quiz, h.nama_siswa, h.nis, h.jumlah_benar, h.jumlah_salah, h.total_soal,
               h.nilai, h.jawaban_json, h.mulai_at, h.selesai_at,
               k.nama_kelas,
               q.judul_quiz,
               g.nama_guru,
               m.nama_mapel
        FROM evaluasi_hasil h
        JOIN evaluasi_quiz q ON q.id_quiz = h.id_quiz
        LEFT JOIN paket_soal p ON p.id_paket = q.id_paket
        LEFT JOIN mapel m ON m.id_mapel = p.id_mapel
        LEFT JOIN guru g ON g.id_guru = q.id_guru
        LEFT JOIN tb_kelas k ON k.id_kelas = h.id_kelas
        WHERE " . implode(' AND ', $where) . "
        ORDER BY h.selesai_at DESC, h.id_hasil DESC
        LIMIT 1000
    ";
    $stN = $conn->prepare($sqlNilai);
    if ($stN) {
        if ($types !== '') {
            $stN->bind_param($types, ...$params);
        }
        if ($stN->execute()) {
            $resN = $stN->get_result();
            while ($row = $resN->fetch_assoc()) {
                $jArr = json_decode((string)($row['jawaban_json'] ?? ''), true);
                $row['pelanggaran'] = is_array($jArr) ? (int)($jArr['_pelanggaran'] ?? 0) : 0;
                $row['auto_logout'] = is_array($jArr) ? (int)($jArr['_auto_logout'] ?? 0) : 0;
                $hasil_rows[] = $row;
            }
        }
        $stN->close();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monitoring Evaluasi Jurusan <?= kmev_h($nama_jurusan_aktif) ?> - Portal Kajur</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
    <style>
        body {
            background: #f1f5f9;
            color: #0f172a;
            font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
        }
        .mev-hero {
            background: linear-gradient(120deg, #0b1528 0%, #1d4ed8 60%, #0ea5e9 100%);
            color: #fff;
            border-radius: 18px;
            padding: 22px 26px;
            box-shadow: 0 12px 28px rgba(15, 23, 42, .14);
        }
        .mev-kpi {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 18px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 2px 8px rgba(15, 23, 42, .04);
        }
        .mev-kpi-icon {
            width: 48px;
            height: 48px;
            border-radius: 13px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            flex-shrink: 0;
        }
        .mev-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            box-shadow: 0 2px 10px rgba(15, 23, 42, .04);
            overflow: hidden;
        }
        .mev-card-header {
            padding: 15px 20px;
            border-bottom: 1px solid #eef2f6;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }
        .mev-table th {
            background: #f8fafc !important;
            color: #475569;
            font-size: 11.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            border-bottom: 2px solid #e2e8f0 !important;
            padding: 11px 13px;
            white-space: nowrap;
        }
        .mev-table td {
            padding: 10px 13px;
            vertical-align: middle;
            font-size: 13.5px;
            border-color: #eef2f6;
        }
        .pulse-dot {
            display: inline-block;
            width: 9px;
            height: 9px;
            border-radius: 50%;
            background: #22c55e;
            box-shadow: 0 0 0 0 rgba(34, 197, 94, .7);
            animation: pulseGreen 1.6s infinite;
        }
        @keyframes pulseGreen {
            0%   { box-shadow: 0 0 0 0 rgba(34, 197, 94, .7); }
            70%  { box-shadow: 0 0 0 8px rgba(34, 197, 94, 0); }
            100% { box-shadow: 0 0 0 0 rgba(34, 197, 94, 0); }
        }
        @media print {
            .no-print { display: none !important; }
            body { background: #fff !important; }
        }
    </style>
</head>
<body>

<div class="container-fluid px-3 px-md-4 py-4" style="max-width: 1480px;">

    <!-- Header / Hero -->
    <div class="mev-hero mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="d-flex align-items-center gap-2 small text-uppercase fw-semibold opacity-75 mb-1">
                <span class="pulse-dot"></span> Portal Kajur &bull; Live Monitoring Ujian Evaluasi
            </div>
            <h3 class="fw-bold mb-1">Monitoring Evaluasi &mdash; <?= kmev_h($nama_jurusan_aktif) ?></h3>
            <p class="mb-0 small opacity-75">
                Pantau siswa jurusan <strong><?= kmev_h($nama_jurusan_aktif) ?></strong> yang sedang online mengerjakan quiz, status evaluasi tiap guru, dan rekap nilai.
            </p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2 no-print">
            <?php if (count($jurusan_list) > 1): ?>
            <form method="get" class="d-inline">
                <select name="id_jurusan" class="form-select form-select-sm rounded-pill bg-white text-dark fw-semibold" onchange="this.form.submit()">
                    <?php foreach ($jurusan_list as $j): ?>
                        <option value="<?= (int)$j['id_jurusan'] ?>" <?= (int)$j['id_jurusan'] === $selected_jurusan ? 'selected' : '' ?>>
                            <?= kmev_h($j['nama_jurusan']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
            <?php endif; ?>
            <div class="bg-white bg-opacity-10 border border-white border-opacity-25 rounded-pill px-3 py-1 small">
                <i class="bi bi-clock me-1"></i> Update: <strong id="lastUpdateTime"><?= kmev_h($snap['server_time']) ?></strong>
            </div>
            <div class="form-check form-switch text-white mb-0 ms-1">
                <input class="form-check-input" type="checkbox" id="autoRefreshSwitch" checked>
                <label class="form-check-label small" for="autoRefreshSwitch">Auto 15 dtk</label>
            </div>
            <button type="button" class="btn btn-warning btn-sm fw-bold text-dark rounded-pill px-3" onclick="refreshLive()">
                <i class="bi bi-arrow-clockwise me-1"></i> Refresh
            </button>
            <a href="index.php" class="btn btn-light btn-sm fw-semibold rounded-pill px-3">
                <i class="bi bi-arrow-left me-1"></i> Dashboard Kajur
            </a>
        </div>
    </div>

    <!-- 4 Kartu KPI -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <div class="mev-kpi" style="border-left: 4px solid #16a34a;">
                <div>
                    <div class="small text-muted fw-semibold">Siswa Online Quiz</div>
                    <div class="fs-2 fw-bold text-success" id="kpiOnline"><?= (int)$snap['kpi']['siswa_online'] ?></div>
                    <div class="small text-muted"><span id="kpiQuizJalan"><?= (int)$snap['kpi']['quiz_sedang_jalan'] ?></span> quiz sedang berlangsung</div>
                </div>
                <div class="mev-kpi-icon" style="background:#ecfdf5; color:#16a34a;"><i class="bi bi-broadcast"></i></div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="mev-kpi">
                <div>
                    <div class="small text-muted fw-semibold">Evaluasi di Jurusan</div>
                    <div class="fs-2 fw-bold text-primary" id="kpiTotalQuiz"><?= (int)$snap['kpi']['total_quiz'] ?></div>
                    <div class="small text-muted"><span id="kpiQuizAktif"><?= (int)$snap['kpi']['quiz_aktif'] ?></span> berstatus aktif</div>
                </div>
                <div class="mev-kpi-icon" style="background:#eff6ff; color:#2563eb;"><i class="bi bi-clipboard2-check-fill"></i></div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="mev-kpi">
                <div>
                    <div class="small text-muted fw-semibold">Pengerjaan Selesai</div>
                    <div class="fs-2 fw-bold text-dark" id="kpiSelesai"><?= number_format((int)$snap['kpi']['total_selesai']) ?></div>
                    <div class="small text-muted">Nilai tersimpan jurusan ini</div>
                </div>
                <div class="mev-kpi-icon" style="background:#f0f9ff; color:#0284c7;"><i class="bi bi-check2-all"></i></div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="mev-kpi">
                <div>
                    <div class="small text-muted fw-semibold">Rata-rata Nilai</div>
                    <div class="fs-2 fw-bold text-warning" id="kpiAvg"><?= number_format((float)$snap['kpi']['rata_nilai'], 1) ?></div>
                    <div class="small text-muted"><?= count($kelas_jurusan_rows) ?> kelas di jurusan</div>
                </div>
                <div class="mev-kpi-icon" style="background:#fffbeb; color:#d97706;"><i class="bi bi-bar-chart-line-fill"></i></div>
            </div>
        </div>
    </div>

    <!-- Navigasi Tab -->
    <ul class="nav nav-pills gap-2 mb-3 no-print" id="mevTabs" role="tablist">
        <li class="nav-item">
            <button class="nav-link rounded-pill px-4 fw-semibold <?= $active_tab === 'online' ? 'active' : 'bg-white border text-dark' ?>" data-bs-toggle="tab" data-bs-target="#tab-online" type="button">
                <span class="pulse-dot me-1"></span> Siswa Sedang Online (<span id="badgeOnline"><?= count($snap['online']) ?></span>)
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link rounded-pill px-4 fw-semibold <?= $active_tab === 'evaluasi' ? 'active' : 'bg-white border text-dark' ?>" data-bs-toggle="tab" data-bs-target="#tab-evaluasi" type="button">
                <i class="bi bi-journal-check me-1"></i> Daftar Evaluasi (<span id="badgeQuiz"><?= count($snap['quizzes']) ?></span>)
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link rounded-pill px-4 fw-semibold <?= $active_tab === 'nilai' ? 'active' : 'bg-white border text-dark' ?>" data-bs-toggle="tab" data-bs-target="#tab-nilai" type="button">
                <i class="bi bi-table me-1"></i> Rekap Semua Nilai (<?= count($hasil_rows) ?>)
            </button>
        </li>
    </ul>

    <div class="tab-content">
        <!-- TAB 1: SISWA SEDANG ONLINE (LIVE) -->
        <div class="tab-pane fade <?= $active_tab === 'online' ? 'show active' : '' ?>" id="tab-online">
            <div class="mev-card">
                <div class="mev-card-header">
                    <div>
                        <h6 class="mb-0 fw-bold"><i class="bi bi-broadcast text-success me-2"></i>Siswa <?= kmev_h($nama_jurusan_aktif) ?> Sedang Online</h6>
                        <div class="small text-muted">Menampilkan siswa aktif dengan detak heartbeat dalam 90 detik terakhir</div>
                    </div>
                    <input type="text" id="searchOnline" class="form-control form-control-sm" style="max-width:260px;" placeholder="Cari siswa / kelas / quiz / guru..." oninput="filterOnlineTable()">
                </div>
                <div class="table-responsive">
                    <table class="table mev-table mb-0">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Siswa &amp; NIS</th>
                                <th>Kelas</th>
                                <th>Quiz &amp; Mapel</th>
                                <th>Guru</th>
                                <th>Progres Soal</th>
                                <th class="text-center">Pelanggaran</th>
                                <th class="text-center">Sisa Waktu</th>
                                <th class="text-center">Status</th>
                            </tr>
                        </thead>
                        <tbody id="onlineTableBody"></tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- TAB 2: DAFTAR EVALUASI JURUSAN -->
        <div class="tab-pane fade <?= $active_tab === 'evaluasi' ? 'show active' : '' ?>" id="tab-evaluasi">
            <div class="mev-card">
                <div class="mev-card-header">
                    <div>
                        <h6 class="mb-0 fw-bold"><i class="bi bi-collection-fill text-primary me-2"></i>Daftar Evaluasi (Quiz) pada Jurusan <?= kmev_h($nama_jurusan_aktif) ?></h6>
                        <div class="small text-muted">Mencakup quiz guru produktif maupun guru umum yang menargetkan kelas di jurusan ini</div>
                    </div>
                    <input type="text" id="searchQuiz" class="form-control form-control-sm" style="max-width:260px;" placeholder="Cari judul quiz / guru / mapel..." oninput="filterQuizTable()">
                </div>
                <div class="table-responsive">
                    <table class="table mev-table mb-0">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Judul Quiz &amp; Mapel</th>
                                <th>Guru</th>
                                <th>Kelas Jurusan</th>
                                <th class="text-center">Status</th>
                                <th class="text-center">Online</th>
                                <th class="text-center">Selesai</th>
                                <th class="text-center">Rata / Min / Max</th>
                                <th class="text-end no-print">Rekap</th>
                            </tr>
                        </thead>
                        <tbody id="quizTableBody"></tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- TAB 3: REKAP SEMUA NILAI -->
        <div class="tab-pane fade <?= $active_tab === 'nilai' ? 'show active' : '' ?>" id="tab-nilai">
            <div class="mev-card">
                <div class="mev-card-header">
                    <div>
                        <h6 class="mb-0 fw-bold"><i class="bi bi-award-fill text-warning me-2"></i>Rekap Nilai Evaluasi Siswa &mdash; <?= kmev_h($nama_jurusan_aktif) ?></h6>
                        <div class="small text-muted">Menampilkan hingga 1.000 hasil pengerjaan terbaru siswa di jurusan ini</div>
                    </div>
                    <div class="d-flex flex-wrap gap-2 no-print">
                        <button type="button" class="btn btn-success btn-sm rounded-pill px-3 fw-semibold" onclick="exportNilaiExcel()">
                            <i class="bi bi-file-earmark-excel-fill me-1"></i> Export Excel
                        </button>
                        <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3" onclick="window.print()">
                            <i class="bi bi-printer me-1"></i> Cetak
                        </button>
                    </div>
                </div>

                <!-- Filter Rekap Nilai -->
                <form method="get" action="monitoring_evaluasi.php" class="p-3 bg-light border-bottom no-print">
                    <input type="hidden" name="tab" value="nilai">
                    <input type="hidden" name="id_jurusan" value="<?= (int)$selected_jurusan ?>">
                    <div class="row g-2 align-items-end">
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold mb-1">Guru</label>
                            <select name="guru" class="form-select form-select-sm">
                                <option value="0">-- Semua Guru --</option>
                                <?php foreach ($guru_opts as $go): ?>
                                    <option value="<?= (int)$go['id_guru'] ?>" <?= $f_guru === (int)$go['id_guru'] ? 'selected' : '' ?>>
                                        <?= kmev_h($go['nama_guru']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold mb-1">Evaluasi / Quiz</label>
                            <select name="quiz" class="form-select form-select-sm">
                                <option value="0">-- Semua Quiz --</option>
                                <?php foreach ($snap['quizzes'] as $qo): ?>
                                    <option value="<?= (int)$qo['id_quiz'] ?>" <?= $f_quiz === (int)$qo['id_quiz'] ? 'selected' : '' ?>>
                                        <?= kmev_h($qo['judul_quiz']) ?> (<?= kmev_h($qo['nama_guru'] ?? '-') ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-semibold mb-1">Kelas</label>
                            <select name="kelas" class="form-select form-select-sm">
                                <option value="0">-- Semua Kelas --</option>
                                <?php foreach ($kelas_jurusan_rows as $ko): ?>
                                    <option value="<?= (int)$ko['id_kelas'] ?>" <?= $f_kelas === (int)$ko['id_kelas'] ? 'selected' : '' ?>>
                                        <?= kmev_h($ko['nama_kelas']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-semibold mb-1">Cari Siswa / Quiz</label>
                            <input type="text" name="q" class="form-control form-control-sm" value="<?= kmev_h($f_q) ?>" placeholder="Nama / NIS...">
                        </div>
                        <div class="col-md-2 d-flex gap-1">
                            <button type="submit" class="btn btn-primary btn-sm flex-grow-1 fw-semibold">Filter</button>
                            <a href="monitoring_evaluasi.php?tab=nilai&id_jurusan=<?= (int)$selected_jurusan ?>" class="btn btn-outline-secondary btn-sm">Reset</a>
                        </div>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table mev-table mb-0" id="tableRekapNilai">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Siswa &amp; NIS</th>
                                <th>Kelas</th>
                                <th>Judul Quiz &amp; Mapel</th>
                                <th>Guru</th>
                                <th class="text-center">Benar / Salah</th>
                                <th class="text-center">Nilai</th>
                                <th class="text-center">Pelanggaran</th>
                                <th>Waktu Selesai</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (empty($hasil_rows)): ?>
                            <tr><td colspan="9" class="text-center text-muted py-4">Belum ada data nilai evaluasi pada jurusan ini.</td></tr>
                        <?php else: ?>
                            <?php $no = 1; foreach ($hasil_rows as $hr):
                                $nVal = (float)$hr['nilai'];
                                $nCls = $nVal >= 75 ? 'bg-success-subtle text-success' : ($nVal >= 60 ? 'bg-warning-subtle text-warning-emphasis' : 'bg-danger-subtle text-danger');
                            ?>
                            <tr>
                                <td class="text-muted"><?= $no++ ?></td>
                                <td>
                                    <div class="fw-bold"><?= kmev_h($hr['nama_siswa']) ?></div>
                                    <div class="small text-muted"><?= kmev_h($hr['nis'] ?: '-') ?></div>
                                </td>
                                <td><span class="badge bg-light text-dark border"><?= kmev_h($hr['nama_kelas'] ?? '-') ?></span></td>
                                <td>
                                    <div class="fw-semibold"><?= kmev_h($hr['judul_quiz']) ?></div>
                                    <div class="small text-muted"><?= kmev_h($hr['nama_mapel'] ?? '-') ?></div>
                                </td>
                                <td class="small"><?= kmev_h($hr['nama_guru'] ?? '-') ?></td>
                                <td class="text-center small">
                                    <span class="text-success fw-bold"><?= (int)$hr['jumlah_benar'] ?></span> /
                                    <span class="text-danger fw-bold"><?= (int)$hr['jumlah_salah'] ?></span>
                                    <span class="text-muted">(<?= (int)$hr['total_soal'] ?>)</span>
                                </td>
                                <td class="text-center">
                                    <span class="badge <?= $nCls ?> rounded-pill px-3 fs-6"><?= number_format($nVal, 1) ?></span>
                                </td>
                                <td class="text-center">
                                    <?php if ((int)$hr['pelanggaran'] > 0): ?>
                                        <span class="badge bg-danger rounded-pill"><?= (int)$hr['pelanggaran'] ?>x<?= !empty($hr['auto_logout']) ? ' (Auto-Logout)' : '' ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-success-subtle text-success rounded-pill">Aman</span>
                                    <?php endif; ?>
                                </td>
                                <td class="small text-muted text-nowrap"><?= $hr['selesai_at'] ? date('d/m/Y H:i', strtotime($hr['selesai_at'])) : '-' ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
const SELECTED_JURUSAN = <?= (int)$selected_jurusan ?>;
const JURUSAN_NAME = <?= json_encode($nama_jurusan_aktif) ?>;
let liveData = <?= json_encode($snap, JSON_UNESCAPED_UNICODE) ?>;

function esc(s) {
    return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}
function fmtMMSS(sec) {
    sec = Math.max(0, parseInt(sec, 10) || 0);
    const m = Math.floor(sec / 60);
    const s = sec % 60;
    return String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
}

function renderLiveTables() {
    const kpi = liveData.kpi || {};
    document.getElementById('lastUpdateTime').textContent = liveData.server_time || '-';
    document.getElementById('kpiOnline').textContent = kpi.siswa_online ?? 0;
    document.getElementById('kpiQuizJalan').textContent = kpi.quiz_sedang_jalan ?? 0;
    document.getElementById('kpiTotalQuiz').textContent = kpi.total_quiz ?? 0;
    document.getElementById('kpiQuizAktif').textContent = kpi.quiz_aktif ?? 0;
    document.getElementById('kpiSelesai').textContent = Number(kpi.total_selesai ?? 0).toLocaleString('id-ID');
    document.getElementById('kpiAvg').textContent = Number(kpi.rata_nilai ?? 0).toFixed(1);
    document.getElementById('badgeOnline').textContent = (liveData.online || []).length;
    document.getElementById('badgeQuiz').textContent = (liveData.quizzes || []).length;

    filterOnlineTable();
    filterQuizTable();
}

function filterOnlineTable() {
    const q = (document.getElementById('searchOnline')?.value || '').trim().toLowerCase();
    const rows = (liveData.online || []).filter(r => {
        if (!q) return true;
        const hay = `${r.nama_siswa} ${r.nis} ${r.nama_kelas} ${r.judul_quiz} ${r.nama_mapel} ${r.nama_guru}`.toLowerCase();
        return hay.includes(q);
    });
    const tbody = document.getElementById('onlineTableBody');
    if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="9" class="text-center text-muted py-5"><i class="bi bi-broadcast fs-4 d-block mb-1 opacity-50"></i>Saat ini tidak ada siswa jurusan ini yang sedang online mengerjakan quiz.</td></tr>';
        return;
    }
    tbody.innerHTML = rows.map((r, i) => {
        const tot = parseInt(r.total_soal, 10) || 0;
        const dij = parseInt(r.soal_dijawab, 10) || 0;
        const pct = tot > 0 ? Math.min(100, Math.round((dij / tot) * 100)) : 0;
        const pel = parseInt(r.pelanggaran, 10) || 0;
        const pelBadge = pel > 0
            ? `<span class="badge bg-danger rounded-pill">${pel}/3</span>`
            : `<span class="badge bg-success-subtle text-success rounded-pill">0/3</span>`;
        const sisaBadge = r.sisa_sec <= 120
            ? `<span class="badge bg-danger-subtle text-danger fw-bold">${fmtMMSS(r.sisa_sec)}</span>`
            : `<span class="badge bg-light text-dark border fw-bold">${fmtMMSS(r.sisa_sec)}</span>`;
        return `
        <tr>
            <td class="text-muted">${i + 1}</td>
            <td>
                <div class="fw-bold">${esc(r.nama_siswa)}</div>
                <div class="small text-muted">${esc(r.nis || '-')}</div>
            </td>
            <td><span class="badge bg-primary-subtle text-primary rounded-pill px-2">${esc(r.nama_kelas || '-')}</span></td>
            <td>
                <div class="fw-semibold">${esc(r.judul_quiz)}</div>
                <div class="small text-muted">${esc(r.nama_mapel || '-')}</div>
            </td>
            <td class="small">${esc(r.nama_guru || '-')}</td>
            <td style="min-width:130px;">
                <div class="d-flex justify-content-between small mb-1">
                    <strong>${dij}/${tot}</strong>
                    <span class="text-muted">${pct}%</span>
                </div>
                <div class="progress" style="height:6px;">
                    <div class="progress-bar bg-primary" style="width:${pct}%"></div>
                </div>
            </td>
            <td class="text-center">${pelBadge}</td>
            <td class="text-center">${sisaBadge}</td>
            <td class="text-center text-nowrap">
                <span class="badge bg-success-subtle text-success rounded-pill px-2">
                    <span class="pulse-dot me-1" style="width:7px;height:7px;"></span>Online (${r.ping_ago} dtk)
                </span>
            </td>
        </tr>`;
    }).join('');
}

function filterQuizTable() {
    const q = (document.getElementById('searchQuiz')?.value || '').trim().toLowerCase();
    const rows = (liveData.quizzes || []).filter(r => {
        if (!q) return true;
        const hay = `${r.judul_quiz} ${r.nama_guru} ${r.nama_mapel} ${r.daftar_kelas}`.toLowerCase();
        return hay.includes(q);
    });
    const tbody = document.getElementById('quizTableBody');
    if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="9" class="text-center text-muted py-4">Belum ada evaluasi yang menargetkan kelas pada jurusan ini.</td></tr>';
        return;
    }
    tbody.innerHTML = rows.map((r, i) => {
        const stMap = { aktif: 'bg-success', draft: 'bg-secondary', selesai: 'bg-dark' };
        const stCls = stMap[r.status] || 'bg-secondary';
        const onCnt = parseInt(r.jumlah_online, 10) || 0;
        const onBadge = onCnt > 0
            ? `<span class="badge bg-success rounded-pill px-2"><span class="pulse-dot me-1" style="width:6px;height:6px;background:#fff;"></span>${onCnt} Online</span>`
            : `<span class="text-muted small">0</span>`;
        const avgStr = (parseInt(r.jumlah_selesai, 10) || 0) > 0
            ? `<strong class="text-primary">${Number(r.rata_nilai || 0).toFixed(1)}</strong> <span class="text-muted small">(${Number(r.nilai_min || 0).toFixed(0)} - ${Number(r.nilai_max || 0).toFixed(0)})</span>`
            : '<span class="text-muted small">-</span>';
        return `
        <tr>
            <td class="text-muted">${i + 1}</td>
            <td>
                <div class="fw-bold">${esc(r.judul_quiz)}</div>
                <div class="small text-muted">${esc(r.nama_mapel || '-')} &bull; ${r.jumlah_soal || 0} soal &bull; ${r.durasi_menit || 30} mnt</div>
            </td>
            <td class="small fw-semibold">${esc(r.nama_guru || '-')}</td>
            <td class="small text-muted" style="max-width:200px;">${esc(r.daftar_kelas || '-')}</td>
            <td class="text-center"><span class="badge ${stCls} rounded-pill text-uppercase">${esc(r.status)}</span></td>
            <td class="text-center">${onBadge}</td>
            <td class="text-center fw-bold">${r.jumlah_selesai || 0}</td>
            <td class="text-center text-nowrap">${avgStr}</td>
            <td class="text-end no-print">
                <a href="monitoring_evaluasi.php?tab=nilai&id_jurusan=${SELECTED_JURUSAN}&quiz=${r.id_quiz}" class="btn btn-outline-primary btn-sm rounded-pill px-3">Lihat Nilai</a>
            </td>
        </tr>`;
    }).join('');
}

async function refreshLive() {
    try {
        const res = await fetch('monitoring_evaluasi.php?ajax=live&id_jurusan=' + SELECTED_JURUSAN, { cache: 'no-store' });
        const json = await res.json();
        if (json && json.ok && json.data) {
            liveData = json.data;
            renderLiveTables();
        }
    } catch (e) {}
}

function exportNilaiExcel() {
    const tbl = document.getElementById('tableRekapNilai');
    if (!tbl) return;
    const safeJur = JURUSAN_NAME.replace(/[^A-Za-z0-9_-]+/g, '_');
    const wb = XLSX.utils.table_to_book(tbl, { sheet: 'Rekap Nilai Evaluasi' });
    XLSX.writeFile(wb, 'Rekap_Nilai_Evaluasi_' + safeJur + '.xlsx');
}

renderLiveTables();
setInterval(function () {
    if (document.getElementById('autoRefreshSwitch')?.checked) {
        refreshLive();
    }
}, 15000);
</script>
</body>
</html>
