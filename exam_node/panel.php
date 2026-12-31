<?php
/**
 * Dashboard Kontrol Hybrid Exam Node (Server Sekolah <-> VPS Ujian Skala Besar)
 * - Admin: Toggle Mode Hybrid (AKTIF/NONAKTIF), atur URL VPS, API Secret, Test Koneksi, Push/Pull semua quiz.
 * - Guru/Walas: Push quiz miliknya ke VPS, Live Monitoring dari VPS, Reset sesi siswa, Tarik Nilai dari VPS.
 */
date_default_timezone_set('Asia/Jakarta');
session_start();
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/client.php';
require_once __DIR__ . '/deployer.php';

$level   = strtolower(trim((string)($_SESSION['level'] ?? '')));
$isAdmin = ($level === 'admin');
$idGuru  = (int)($_SESSION['id_guru'] ?? 0);

if (!$isAdmin && (!in_array($level, ['guru', 'walas'], true) || $idGuru <= 0)) {
    header('Location: ../login.php');
    exit;
}

exam_node_ensure_tables($conn);
evaluasi_ensure_tables($conn);

function en_h($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

// AJAX Live Monitoring Proxy (Master -> VPS Worker) agar guru memantau dari E-Poin tanpa expose API Secret ke browser
if (isset($_GET['ajax_monitor'])) {
    header('Content-Type: application/json; charset=utf-8');
    $qid = (int)$_GET['ajax_monitor'];
    if ($qid <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Quiz tidak valid.']);
        exit;
    }
    if (!$isAdmin) {
        $stOwn = $conn->prepare("SELECT id_quiz FROM evaluasi_quiz WHERE id_quiz = ? AND id_guru = ? LIMIT 1");
        $stOwn->bind_param('ii', $qid, $idGuru);
        $stOwn->execute();
        $okOwn = ($stOwn->get_result()->num_rows > 0);
        $stOwn->close();
        if (!$okOwn) {
            echo json_encode(['ok' => false, 'message' => 'Anda tidak memiliki akses ke quiz ini.']);
            exit;
        }
    }
    echo json_encode(exam_node_get_monitoring($conn, $qid), JSON_UNESCAPED_UNICODE);
    exit;
}

// AJAX Aksi Reset Sesi / Hasil di VPS
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_vps_action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $qid = (int)($_POST['id_quiz'] ?? 0);
    $sid = (int)($_POST['id_siswa'] ?? 0);
    $act = trim((string)($_POST['act'] ?? ''));
    if (!$isAdmin) {
        $stOwn = $conn->prepare("SELECT id_quiz FROM evaluasi_quiz WHERE id_quiz = ? AND id_guru = ? LIMIT 1");
        $stOwn->bind_param('ii', $qid, $idGuru);
        $stOwn->execute();
        $okOwn = ($stOwn->get_result()->num_rows > 0);
        $stOwn->close();
        if (!$okOwn) {
            echo json_encode(['ok' => false, 'message' => 'Akses ditolak.']);
            exit;
        }
    }
    echo json_encode(exam_node_send_action($conn, $qid, $act, $sid), JSON_UNESCAPED_UNICODE);
    exit;
}

$flash      = '';
$flashCls   = 'success';
$healthRes  = null;
$deployLog  = [];
$installOut = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = (string)($_POST['aksi'] ?? '');

    if ($aksi === 'install_phpseclib' && $isAdmin) {
        $insRes = exam_node_install_phpseclib();
        $flash = $insRes['message'] ?? 'Selesai.';
        $flashCls = !empty($insRes['ok']) ? 'success' : 'warning';
        $installOut = (string)($insRes['output'] ?? '');
    } elseif ($aksi === 'download_worker_zip' && $isAdmin) {
        $cfgNow = exam_node_get_config($conn);
        $vpsHostDom = parse_url($cfgNow['vps_url'], PHP_URL_HOST) ?: 'ujian.kur2021.my.id';
        $files = exam_node_build_worker_files([
            'api_secret'  => $cfgNow['api_secret'],
            'allowed_ips' => $cfgNow['allowed_ips'],
            'db_host'     => (string)($_POST['db_host'] ?? 'localhost'),
            'db_user'     => (string)($_POST['db_user'] ?? 'root'),
            'db_pass'     => (string)($_POST['db_pass'] ?? ''),
            'db_name'     => (string)($_POST['db_name'] ?? 'db_ujian_vps'),
            'remote_dir'  => (string)($_POST['remote_dir'] ?? '/var/www/ujian'),
            'vps_domain'  => $vpsHostDom,
        ]);
        $zipBytes = exam_node_create_zip_bytes($files);
        $fname = 'epoin_exam_worker_' . date('Ymd_Hi') . '.zip';
        while (ob_get_level() > 0) @ob_end_clean();
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $fname . '"');
        header('Content-Length: ' . strlen($zipBytes));
        header('Cache-Control: no-store');
        echo $zipBytes;
        exit;
    } elseif ($aksi === 'deploy_ssh' && $isAdmin) {
        $cfgNow = exam_node_get_config($conn);
        $vpsHostDom = parse_url($cfgNow['vps_url'], PHP_URL_HOST) ?: 'ujian.kur2021.my.id';
        $depRes = exam_node_deploy_via_ssh([
            'ssh_host'   => (string)($_POST['ssh_host'] ?? ''),
            'ssh_port'   => (int)($_POST['ssh_port'] ?? 22),
            'ssh_user'   => (string)($_POST['ssh_user'] ?? 'root'),
            'ssh_pass'   => (string)($_POST['ssh_pass'] ?? ''),
            'remote_dir' => (string)($_POST['remote_dir'] ?? '/var/www/ujian'),
        ], [
            'api_secret'  => $cfgNow['api_secret'],
            'allowed_ips' => $cfgNow['allowed_ips'],
            'db_host'     => (string)($_POST['db_host'] ?? 'localhost'),
            'db_user'     => (string)($_POST['db_user'] ?? 'root'),
            'db_pass'     => (string)($_POST['db_pass'] ?? ''),
            'db_name'     => (string)($_POST['db_name'] ?? 'db_ujian_vps'),
            'vps_domain'  => $vpsHostDom,
        ]);
        $flash = $depRes['message'] ?? 'Deploy selesai.';
        $flashCls = !empty($depRes['ok']) ? 'success' : 'danger';
        $deployLog = is_array($depRes['log'] ?? null) ? $depRes['log'] : [];
    } elseif ($aksi === 'save_config' && $isAdmin) {
        $cfgNow = exam_node_get_config($conn);
        $newSecret = trim((string)($_POST['api_secret'] ?? ''));
        if ($newSecret === '') $newSecret = $cfgNow['api_secret'];
        $ok = exam_node_save_config($conn, [
            'node_role'      => 'master',
            'hybrid_enabled' => isset($_POST['hybrid_enabled']) ? 1 : 0,
            'vps_url'        => (string)($_POST['vps_url'] ?? ''),
            'api_secret'     => $newSecret,
            'redirect_mode'  => (string)($_POST['redirect_mode'] ?? 'synced'),
            'allowed_ips'    => (string)($_POST['allowed_ips'] ?? ''),
        ], (string)($_SESSION['nama_user'] ?? 'Admin'));
        if ($ok) {
            $flash = 'Konfigurasi Hybrid VPS Ujian berhasil disimpan.';
        } else {
            $flash = 'Gagal menyimpan konfigurasi.';
            $flashCls = 'danger';
        }
    } elseif ($aksi === 'toggle_hybrid' && $isAdmin) {
        $cfgNow = exam_node_get_config($conn);
        $nextState = ((int)$cfgNow['hybrid_enabled'] === 1) ? 0 : 1;
        if ($nextState === 1 && ($cfgNow['vps_url'] === '' || $cfgNow['api_secret'] === '')) {
            $flash = 'Isi URL VPS dan API Secret terlebih dahulu sebelum mengaktifkan Mode Hybrid.';
            $flashCls = 'warning';
        } else {
            $cfgNow['hybrid_enabled'] = $nextState;
            exam_node_save_config($conn, $cfgNow, (string)($_SESSION['nama_user'] ?? 'Admin'));
            $flash = $nextState === 1
                ? 'Mode Hybrid VPS Ujian sekarang AKTIF. Link ujian yang disinkronkan akan diarahkan ke VPS.'
                : 'Mode Hybrid VPS Ujian sekarang NONAKTIF. Semua ujian kembali berjalan di server sekolah.';
        }
    } elseif ($aksi === 'test_health' && $isAdmin) {
        $healthRes = exam_node_health($conn);
        if (!empty($healthRes['ok'])) {
            $flash = 'Koneksi ke VPS Ujian BERHASIL! (' . ($healthRes['message'] ?? 'Online') . ')';
        } else {
            $flash = 'Gagal terhubung ke VPS Ujian: ' . ($healthRes['message'] ?? 'Unknown error');
            $flashCls = 'danger';
        }
    } elseif ($aksi === 'push_quiz') {
        $qid = (int)($_POST['id_quiz'] ?? 0);
        $canAct = $isAdmin;
        if (!$canAct && $qid > 0) {
            $stOwn = $conn->prepare("SELECT id_quiz FROM evaluasi_quiz WHERE id_quiz = ? AND id_guru = ? LIMIT 1");
            $stOwn->bind_param('ii', $qid, $idGuru);
            $stOwn->execute();
            $canAct = ($stOwn->get_result()->num_rows > 0);
            $stOwn->close();
        }
        if (!$canAct) {
            $flash = 'Anda tidak memiliki akses untuk mengirim quiz ini.';
            $flashCls = 'danger';
        } else {
            $resp = exam_node_push_quiz($conn, $qid);
            if (!empty($resp['ok'])) {
                $flash = $resp['message'] ?? 'Quiz berhasil dikirim ke VPS Ujian.';
            } else {
                $flash = 'Gagal kirim ke VPS: ' . ($resp['message'] ?? 'Error');
                $flashCls = 'danger';
            }
        }
    } elseif ($aksi === 'pull_results') {
        $qid = (int)($_POST['id_quiz'] ?? 0);
        $canAct = $isAdmin;
        if (!$canAct && $qid > 0) {
            $stOwn = $conn->prepare("SELECT id_quiz FROM evaluasi_quiz WHERE id_quiz = ? AND id_guru = ? LIMIT 1");
            $stOwn->bind_param('ii', $qid, $idGuru);
            $stOwn->execute();
            $canAct = ($stOwn->get_result()->num_rows > 0);
            $stOwn->close();
        }
        if (!$canAct) {
            $flash = 'Anda tidak memiliki akses untuk menarik nilai quiz ini.';
            $flashCls = 'danger';
        } else {
            $resp = exam_node_pull_results($conn, $qid);
            if (!empty($resp['ok'])) {
                $flash = $resp['message'] ?? 'Hasil nilai berhasil ditarik dari VPS.';
            } else {
                $flash = 'Gagal tarik nilai dari VPS: ' . ($resp['message'] ?? 'Error');
                $flashCls = 'danger';
            }
        }
    }
}

$cfg = exam_node_get_config($conn);
$isHybridOn = ((int)$cfg['hybrid_enabled'] === 1);
$hasPhpseclib = exam_node_has_phpseclib();
$vpsHostDefault = parse_url($cfg['vps_url'], PHP_URL_HOST) ?: '';

// Ambil daftar quiz (Admin melihat semua, Guru melihat miliknya)
$quizzes = [];
$sqlQ = "
    SELECT q.id_quiz, q.judul_quiz, q.status, q.share_token, q.durasi_menit, q.waktu_mulai, q.waktu_selesai,
           g.nama_guru, m.nama_mapel,
           CASE
               WHEN (SELECT COUNT(*) FROM evaluasi_quiz_soal qs WHERE qs.id_quiz = q.id_quiz) > 0
               THEN (SELECT COUNT(*) FROM evaluasi_quiz_soal qs WHERE qs.id_quiz = q.id_quiz)
               ELSE (SELECT COUNT(*) FROM soal s WHERE s.id_paket = q.id_paket)
           END AS jumlah_soal,
           (SELECT COUNT(*) FROM evaluasi_hasil h WHERE h.id_quiz = q.id_quiz) AS hasil_lokal,
           sn.last_pushed_at, sn.last_pulled_at, sn.pushed_siswa_count, sn.pulled_hasil_count
    FROM evaluasi_quiz q
    LEFT JOIN guru g ON g.id_guru = q.id_guru
    LEFT JOIN paket_soal p ON p.id_paket = q.id_paket
    LEFT JOIN mapel m ON m.id_mapel = p.id_mapel
    LEFT JOIN tb_exam_node_sync sn ON sn.id_quiz = q.id_quiz
";
if ($isAdmin) {
    $sqlQ .= " ORDER BY q.created_at DESC LIMIT 100";
    if ($rq = @$conn->query($sqlQ)) {
        while ($r = $rq->fetch_assoc()) $quizzes[] = $r;
    }
} else {
    $sqlQ .= " WHERE q.id_guru = ? ORDER BY q.created_at DESC LIMIT 100";
    if ($stQ = $conn->prepare($sqlQ)) {
        $stQ->bind_param('i', $idGuru);
        $stQ->execute();
        $rq = $stQ->get_result();
        while ($r = $rq->fetch_assoc()) $quizzes[] = $r;
        $stQ->close();
    }
}

$backUrl = $isAdmin ? '../dashboard/admin.php' : '../guru/evaluasi/index.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hybrid VPS Ujian — Exam Node E-Poin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <style>
        body { background: #f1f5f9; font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; color: #0f172a; }
        .en-hero {
            background: linear-gradient(125deg, #0f172a 0%, #1e3a8a 55%, #0f766e 100%);
            color: #fff; border-radius: 18px; padding: 20px 24px;
            box-shadow: 0 10px 26px rgba(15, 23, 42, .16);
        }
        .en-card {
            background: #fff; border: 1px solid #e2e8f0; border-radius: 16px;
            box-shadow: 0 3px 12px rgba(15, 23, 42, .05);
        }
    </style>
</head>
<body class="py-3 py-md-4">
<div class="container" style="max-width: 1180px;">
    <div class="en-hero mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="small text-uppercase fw-bold" style="color:#fde68a; letter-spacing:0.06em;">
                <i class="fas fa-server me-1"></i>Hybrid Exam Node &bull; Ujian Skala Besar (1.000+ Siswa)
            </div>
            <h4 class="fw-bold mb-1">Kontrol Mode Hybrid VPS Ujian</h4>
            <div class="small opacity-75">
                Pindahkan beban 1.000 siswa ke VPS kuat sementara saat UTS/UAS/US &mdash; guru tetap monitoring dan menarik nilai langsung dari E-Poin sekolah.
            </div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="badge rounded-pill <?= $isHybridOn ? 'bg-success' : 'bg-secondary' ?> px-3 py-2 fs-6">
                <i class="fas <?= $isHybridOn ? 'fa-bolt' : 'fa-power-off' ?> me-1"></i>
                Mode Hybrid: <?= $isHybridOn ? 'AKTIF (VPS)' : 'NONAKTIF (Lokal)' ?>
            </span>
            <a href="panduan.html" target="_blank" class="btn btn-warning text-dark btn-sm rounded-pill px-3 fw-bold">
                <i class="fas fa-book-open me-1"></i>Panduan Implementasi
            </a>
            <a href="<?= en_h($backUrl) ?>" class="btn btn-outline-light btn-sm rounded-pill px-3">
                <i class="fas fa-arrow-left me-1"></i>Kembali
            </a>
        </div>
    </div>

    <?php if ($flash !== ''): ?>
        <div class="alert alert-<?= en_h($flashCls) ?> alert-dismissible fade show rounded-3">
            <i class="fas <?= $flashCls === 'success' ? 'fa-check-circle' : 'fa-exclamation-triangle' ?> me-1"></i><?= en_h($flash) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- PANEL PENGATURAN (ADMIN) / STATUS (GURU) -->
    <?php if ($isAdmin): ?>
    <div class="en-card p-3 p-md-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-2 border-bottom">
            <div>
                <h5 class="fw-bold mb-0"><i class="fas fa-sliders-h text-primary me-2"></i>Pengaturan Server VPS Ujian</h5>
                <div class="small text-muted">Aktifkan hanya saat musim ujian skala besar. Matikan kembali setelah nilai ditarik ke server sekolah.</div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <form method="post" class="d-inline">
                    <input type="hidden" name="aksi" value="toggle_hybrid">
                    <button type="submit" class="btn btn-sm rounded-pill fw-bold px-3 <?= $isHybridOn ? 'btn-outline-danger' : 'btn-success' ?>">
                        <i class="fas <?= $isHybridOn ? 'fa-power-off' : 'fa-bolt' ?> me-1"></i>
                        <?= $isHybridOn ? 'Matikan Mode Hybrid' : 'Aktifkan Mode Hybrid' ?>
                    </button>
                </form>
                <form method="post" class="d-inline">
                    <input type="hidden" name="aksi" value="test_health">
                    <button type="submit" class="btn btn-outline-primary btn-sm rounded-pill fw-semibold px-3">
                        <i class="fas fa-heartbeat me-1"></i>Test Koneksi VPS
                    </button>
                </form>
            </div>
        </div>

        <?php if (is_array($healthRes) && !empty($healthRes['ok'])): ?>
        <div class="alert alert-success py-2 px-3 small mb-3">
            <strong>Status VPS Online:</strong>
            PHP <?= en_h($healthRes['php_version'] ?? '-') ?> &bull;
            Jam VPS: <?= en_h($healthRes['server_time'] ?? '-') ?> &bull;
            Siswa Online: <strong><?= (int)($healthRes['active_sessions'] ?? 0) ?></strong> &bull;
            Quiz di VPS: <strong><?= (int)($healthRes['total_quizzes'] ?? 0) ?></strong> &bull;
            Hasil di VPS: <strong><?= (int)($healthRes['total_hasil'] ?? 0) ?></strong>
            <?php if (!empty($healthRes['load_avg'])): ?>
                &bull; Load Avg: <strong><?= en_h(implode(', ', $healthRes['load_avg'])) ?></strong>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <form method="post" class="row g-3 align-items-end">
            <input type="hidden" name="aksi" value="save_config">
            <div class="col-md-5">
                <label class="form-label small fw-semibold mb-1">URL VPS Ujian (Worker)</label>
                <input type="url" name="vps_url" class="form-control form-control-sm" value="<?= en_h($cfg['vps_url']) ?>" placeholder="https://ujian.kur2021.my.id">
                <div class="form-text">Tanpa garis miring di akhir. Harus HTTPS.</div>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold mb-1">API Secret Key (HMAC-SHA256)</label>
                <div class="input-group input-group-sm">
                    <input type="text" name="api_secret" id="apiSecretInput" class="form-control font-monospace" value="<?= en_h($cfg['api_secret']) ?>" required>
                    <button type="button" class="btn btn-outline-secondary" onclick="genExamSecret()" title="Generate Secret Baru"><i class="fas fa-sync"></i></button>
                </div>
                <div class="form-text">Samakan nilai ini di file <code>exam_node/node_role.php</code> pada VPS.</div>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Mode Pengalihan Link Ujian</label>
                <select name="redirect_mode" class="form-select form-select-sm">
                    <option value="synced" <?= $cfg['redirect_mode'] === 'synced' ? 'selected' : '' ?>>Hanya Quiz yang Sudah Di-Push</option>
                    <option value="all" <?= $cfg['redirect_mode'] === 'all' ? 'selected' : '' ?>>Semua Quiz Aktif ke VPS</option>
                </select>
                <div class="form-text">Rekomendasi: <em>Hanya yang Di-Push</em>.</div>
            </div>
            <div class="col-md-8">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" id="chkHybridEn" name="hybrid_enabled" value="1" <?= $isHybridOn ? 'checked' : '' ?>>
                    <label class="form-check-label small fw-semibold" for="chkHybridEn">
                        Aktifkan Mode Hybrid VPS Ujian (arahkan siswa ke VPS kuat)
                    </label>
                </div>
            </div>
            <div class="col-md-4 text-md-end">
                <button type="submit" class="btn btn-primary btn-sm rounded-pill px-4 fw-bold">
                    <i class="fas fa-save me-1"></i>Simpan Pengaturan
                </button>
            </div>
        </form>
    </div>

    <!-- PANEL DEPLOY & INSTALLER VPS WORKER (ZIP + SSH/SFTP via phpseclib) -->
    <div class="en-card p-3 p-md-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-2 border-bottom">
            <div>
                <h5 class="fw-bold mb-0"><i class="fas fa-rocket text-success me-2"></i>Deploy &amp; Installer File VPS Worker</h5>
                <div class="small text-muted">Kemas otomatis seluruh file yang dibutuhkan VPS (<code>quiz.php</code>, <code>exam_node/</code>, <code>node_role.php</code>, <code>config/koneksi.php</code>, <code>setup_vps.sh</code>) lalu unduh ZIP atau kirim langsung via SSH/SFTP.</div>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <?php if ($hasPhpseclib): ?>
                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3 py-2">
                        <i class="fas fa-check-circle me-1"></i>phpseclib/phpseclib Terpasang (SSH/SFTP Siap)
                    </span>
                <?php else: ?>
                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill px-3 py-2">
                        <i class="fas fa-exclamation-circle me-1"></i>phpseclib Belum Terpasang
                    </span>
                    <form method="post" class="d-inline" onsubmit="return confirm('Jalankan instalasi library murni-PHP phpseclib/phpseclib via Composer sekarang?')">
                        <input type="hidden" name="aksi" value="install_phpseclib">
                        <button type="submit" class="btn btn-dark btn-sm rounded-pill px-3 fw-bold">
                            <i class="fas fa-download me-1"></i>Install phpseclib/phpseclib
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!$hasPhpseclib): ?>
        <div class="alert alert-light border small py-2 px-3 mb-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <i class="fas fa-terminal text-primary me-1"></i>
                Jika tombol install di atas diblokir oleh <code>disable_functions</code> hosting, jalankan perintah ini di terminal folder <code>epoin2025</code>:
                <code class="ms-1 user-select-all">composer require phpseclib/phpseclib:^3.0</code>
            </div>
            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" onclick="copyComposerCmd(this)">
                <i class="fas fa-copy me-1"></i>Salin Perintah
            </button>
        </div>
        <?php endif; ?>

        <?php if ($installOut !== ''): ?>
        <div class="mb-3">
            <div class="small fw-bold text-muted mb-1">Log Instalasi Composer:</div>
            <pre class="bg-dark text-light p-2 rounded-3 small mb-0" style="max-height:180px; overflow:auto;"><?= en_h($installOut) ?></pre>
        </div>
        <?php endif; ?>

        <?php if (!empty($deployLog)): ?>
        <div class="mb-3">
            <div class="small fw-bold text-success mb-1">Log Deploy SSH/SFTP ke VPS:</div>
            <pre class="bg-dark text-light p-2 rounded-3 small mb-0" style="max-height:200px; overflow:auto;"><?= en_h(implode("\n", $deployLog)) ?></pre>
        </div>
        <?php endif; ?>

        <div class="p-3 rounded-3 bg-light border mb-3">
            <div class="fw-bold text-dark mb-1"><i class="fas fa-upload text-success me-1"></i>Auto-Deploy Langsung ke VPS via SSH/SFTP (<code>phpseclib</code>)</div>
            <div class="small text-muted mb-3">Isi kredensial SSH dan database lokal VPS. Password SSH <strong>tidak disimpan</strong> di database (hanya dipakai sekali saat proses salin file).</div>
            <form method="post" class="row g-2" onsubmit="return confirm('Kirim dan salin seluruh file worker ke VPS tujuan via SSH/SFTP sekarang?')">
                <input type="hidden" name="aksi" value="deploy_ssh">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold mb-1">Host / IP VPS <span class="text-danger">*</span></label>
                    <input type="text" name="ssh_host" class="form-control form-control-sm" value="<?= en_h($vpsHostDefault) ?>" placeholder="ujian.kur2021.my.id atau 103.x.x.x" required>
                </div>
                <div class="col-4 col-md-2">
                    <label class="form-label small fw-semibold mb-1">Port SSH</label>
                    <input type="number" name="ssh_port" class="form-control form-control-sm" value="22" min="1" max="65535" required>
                </div>
                <div class="col-8 col-md-3">
                    <label class="form-label small fw-semibold mb-1">User SSH <span class="text-danger">*</span></label>
                    <input type="text" name="ssh_user" class="form-control form-control-sm" value="root" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold mb-1">Password SSH <span class="text-danger">*</span></label>
                    <input type="password" name="ssh_pass" class="form-control form-control-sm" placeholder="Password SSH VPS" autocomplete="new-password" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold mb-1">Path Webroot VPS <span class="text-danger">*</span></label>
                    <input type="text" name="remote_dir" class="form-control form-control-sm" value="/var/www/ujian" required>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold mb-1">DB Host VPS</label>
                    <input type="text" name="db_host" class="form-control form-control-sm" value="localhost" required>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold mb-1">Nama DB VPS</label>
                    <input type="text" name="db_name" class="form-control form-control-sm" value="db_ujian_vps" required>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold mb-1">User DB VPS</label>
                    <input type="text" name="db_user" class="form-control form-control-sm" value="root" required>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold mb-1">Pass DB VPS</label>
                    <input type="password" name="db_pass" class="form-control form-control-sm" placeholder="opsional">
                </div>
                <div class="col-12 pt-2 d-flex flex-wrap justify-content-end gap-2">
                    <button type="submit" class="btn btn-success btn-sm rounded-pill px-4 fw-bold" <?= $hasPhpseclib ? '' : 'disabled' ?>>
                        <i class="fas fa-paper-plane me-1"></i><?= $hasPhpseclib ? 'Deploy Otomatis ke VPS via SSH/SFTP Sekarang' : 'Install phpseclib/phpseclib Dulu di Atas untuk Mengaktifkan' ?>
                    </button>
                </div>
            </form>
        </div>

        <details class="small">
            <summary class="fw-semibold text-primary" style="cursor:pointer;">
                <i class="fas fa-file-archive me-1"></i>Alternatif Manual: Unduh Paket VPS Worker (.zip) + <code>setup_vps.sh</code>
            </summary>
            <div class="p-3 mt-2 rounded-3 bg-light border">
                <form method="post" class="row g-2 align-items-end">
                    <input type="hidden" name="aksi" value="download_worker_zip">
                    <div class="col-6 col-md-2">
                        <label class="form-label small fw-semibold mb-1">DB Host VPS</label>
                        <input type="text" name="db_host" class="form-control form-control-sm" value="localhost" required>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small fw-semibold mb-1">Nama DB VPS</label>
                        <input type="text" name="db_name" class="form-control form-control-sm" value="db_ujian_vps" required>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small fw-semibold mb-1">User DB VPS</label>
                        <input type="text" name="db_user" class="form-control form-control-sm" value="root" required>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small fw-semibold mb-1">Pass DB VPS</label>
                        <input type="password" name="db_pass" class="form-control form-control-sm" placeholder="opsional">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small fw-semibold mb-1">Path Webroot</label>
                        <input type="text" name="remote_dir" class="form-control form-control-sm" value="/var/www/ujian" required>
                    </div>
                    <div class="col-6 col-md-2">
                        <button type="submit" class="btn btn-outline-primary btn-sm rounded-pill w-100 fw-semibold">
                            <i class="fas fa-file-download me-1"></i>Unduh ZIP
                        </button>
                    </div>
                </form>
            </div>
        </details>
    </div>
    <?php else: ?>
    <div class="alert <?= $isHybridOn ? 'alert-success' : 'alert-secondary' ?> rounded-4 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <strong>Status Server Ujian VPS:</strong>
            <?= $isHybridOn ? ('AKTIF &mdash; ' . en_h($cfg['vps_url'])) : 'NONAKTIF (Ujian berjalan di server sekolah seperti biasa).' ?>
        </div>
        <span class="small">Pengaturan aktif/nonaktif dikelola oleh Admin.</span>
    </div>
    <?php endif; ?>

    <!-- DAFTAR QUIZ & KONTROL SINKRONISASI -->
    <div class="en-card p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h5 class="fw-bold mb-0"><i class="fas fa-sync-alt text-success me-2"></i>Sinkronisasi Quiz &amp; Live Monitoring VPS</h5>
                <div class="small text-muted">Urutan kerja: <strong>1. Push ke VPS</strong> &rarr; <strong>2. Pantau Live VPS</strong> saat ujian berlangsung &rarr; <strong>3. Tarik Nilai</strong> setelah ujian selesai.</div>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle small mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Quiz &amp; Mapel</th>
                        <th class="text-center">Soal</th>
                        <th>Status Sinkron VPS</th>
                        <th class="text-center">Hasil di E-Poin</th>
                        <th class="text-end" style="min-width:290px;">Aksi Hybrid VPS</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($quizzes)): ?>
                    <tr><td colspan="5" class="text-center text-muted py-4">Belum ada quiz evaluasi.</td></tr>
                <?php else: ?>
                    <?php foreach ($quizzes as $q):
                        $qid = (int)$q['id_quiz'];
                        $pushed = !empty($q['last_pushed_at']);
                    ?>
                    <tr>
                        <td>
                            <div class="fw-bold text-dark"><?= en_h($q['judul_quiz']) ?></div>
                            <div class="text-muted" style="font-size:12px;">
                                <?= en_h($q['nama_mapel'] ?: '-') ?> &bull; Guru: <?= en_h($q['nama_guru'] ?: '-') ?> &bull;
                                <span class="badge <?= $q['status'] === 'aktif' ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' ?>"><?= en_h(strtoupper($q['status'])) ?></span>
                            </div>
                        </td>
                        <td class="text-center fw-bold"><?= (int)$q['jumlah_soal'] ?></td>
                        <td>
                            <?php if ($pushed): ?>
                                <span class="badge bg-success-subtle text-success border border-success-subtle">Tersinkron ke VPS</span>
                                <div class="text-muted" style="font-size:11.5px;">
                                    Push: <?= date('d/m H:i', strtotime($q['last_pushed_at'])) ?> (<?= (int)$q['pushed_siswa_count'] ?> siswa)
                                    <?php if (!empty($q['last_pulled_at'])): ?>
                                        <br>Tarik nilai: <?= date('d/m H:i', strtotime($q['last_pulled_at'])) ?> (<?= (int)$q['pulled_hasil_count'] ?> hasil)
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <span class="badge bg-light text-muted border">Belum di-Push</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <span class="badge bg-primary-subtle text-primary rounded-pill px-2"><?= (int)$q['hasil_lokal'] ?> siswa</span>
                        </td>
                        <td class="text-end">
                            <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                                <form method="post" class="d-inline" onsubmit="return confirm('Kirim paket soal, gambar, dan daftar siswa quiz ini ke VPS Ujian?')">
                                    <input type="hidden" name="aksi" value="push_quiz">
                                    <input type="hidden" name="id_quiz" value="<?= $qid ?>">
                                    <button type="submit" class="btn btn-outline-primary btn-sm rounded-pill px-2 fw-semibold" <?= $cfg['vps_url'] === '' ? 'disabled' : '' ?>>
                                        <i class="fas fa-cloud-upload-alt me-1"></i>Push VPS
                                    </button>
                                </form>
                                <button type="button" class="btn btn-outline-success btn-sm rounded-pill px-2 fw-semibold"
                                        onclick="openVpsMonitor(<?= $qid ?>, '<?= en_h(addslashes($q['judul_quiz'])) ?>')"
                                        <?= (!$pushed || $cfg['vps_url'] === '') ? 'disabled' : '' ?>>
                                    <i class="fas fa-desktop me-1"></i>Live VPS
                                </button>
                                <form method="post" class="d-inline" onsubmit="return confirm('Tarik seluruh hasil ujian terbaru dari VPS ke database E-Poin sekolah?')">
                                    <input type="hidden" name="aksi" value="pull_results">
                                    <input type="hidden" name="id_quiz" value="<?= $qid ?>">
                                    <button type="submit" class="btn btn-warning text-dark btn-sm rounded-pill px-2 fw-bold" <?= (!$pushed || $cfg['vps_url'] === '') ? 'disabled' : '' ?>>
                                        <i class="fas fa-cloud-download-alt me-1"></i>Tarik Nilai
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- MODAL LIVE MONITORING VPS -->
<div class="modal fade" id="modalVpsMonitor" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content rounded-4 border-0">
            <div class="modal-header bg-primary text-white">
                <div>
                    <h6 class="modal-title fw-bold mb-0" id="monTitle"><i class="fas fa-desktop me-2"></i>Live Monitoring VPS</h6>
                    <div class="small opacity-75" id="monSubtitle">Memuat data dari VPS Ujian...</div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2 mb-3">
                    <div class="col-4">
                        <div class="p-2 px-3 bg-success-subtle rounded-3 text-center">
                            <div class="small text-muted">Sedang Online di VPS</div>
                            <div class="fs-4 fw-bold text-success" id="monOnlineCnt">0</div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="p-2 px-3 bg-primary-subtle rounded-3 text-center">
                            <div class="small text-muted">Sudah Submit di VPS</div>
                            <div class="fs-4 fw-bold text-primary" id="monSelesaiCnt">0</div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="p-2 px-3 bg-info-subtle rounded-3 text-center">
                            <div class="small text-muted">Rata-Rata Nilai</div>
                            <div class="fs-4 fw-bold text-info-emphasis" id="monAvgNilai">0</div>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h6 class="fw-bold mb-0 small text-uppercase text-muted">Peserta Sedang Mengerjakan (Auto-refresh 10 detik)</h6>
                    <button type="button" class="btn btn-outline-primary btn-sm rounded-pill" onclick="fetchVpsMonitorNow()">
                        <i class="fas fa-sync-alt me-1"></i>Refresh
                    </button>
                </div>
                <div class="table-responsive mb-3">
                    <table class="table table-sm table-bordered align-middle small mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Siswa</th>
                                <th>Kelas</th>
                                <th class="text-center">Progres</th>
                                <th class="text-center">Pelanggaran</th>
                                <th>Ping Terakhir</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="monOnlineBody">
                            <tr><td colspan="6" class="text-center text-muted py-3">Memuat...</td></tr>
                        </tbody>
                    </table>
                </div>

                <h6 class="fw-bold mb-2 small text-uppercase text-muted">Terakhir Selesai di VPS</h6>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle small mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Siswa</th>
                                <th>Kelas</th>
                                <th class="text-center">Benar/Salah</th>
                                <th class="text-center">Nilai</th>
                                <th>Selesai</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="monSelesaiBody">
                            <tr><td colspan="6" class="text-center text-muted py-3">Belum ada yang selesai.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
function genExamSecret() {
    const arr = new Uint8Array(24);
    (window.crypto || window.msCrypto).getRandomValues(arr);
    const hex = Array.from(arr, b => b.toString(16).padStart(2, '0')).join('');
    const inp = document.getElementById('apiSecretInput');
    if (inp) inp.value = hex;
}

function copyComposerCmd(btn) {
    const cmd = 'composer require phpseclib/phpseclib:^3.0';
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(cmd).then(() => {
            const orig = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-check me-1"></i>Tersalin!';
            setTimeout(() => { btn.innerHTML = orig; }, 1600);
        });
    } else {
        prompt('Salin perintah Composer:', cmd);
    }
}

let activeMonQuizId = 0;
let monTimer = null;

function escMon(s) {
    return String(s || '').replace(/[&<>"']/g, c => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c]));
}

function openVpsMonitor(qid, title) {
    activeMonQuizId = qid;
    document.getElementById('monTitle').innerHTML = '<i class="fas fa-desktop me-2"></i>Live Monitoring VPS — ' + escMon(title);
    const modalEl = document.getElementById('modalVpsMonitor');
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
    fetchVpsMonitorNow();
    if (monTimer) clearInterval(monTimer);
    monTimer = setInterval(fetchVpsMonitorNow, 10000);
    modalEl.addEventListener('hidden.bs.modal', () => {
        if (monTimer) { clearInterval(monTimer); monTimer = null; }
        activeMonQuizId = 0;
    }, { once: true });
}

async function fetchVpsMonitorNow() {
    if (!activeMonQuizId) return;
    try {
        const res = await fetch('panel.php?ajax_monitor=' + encodeURIComponent(activeMonQuizId), { credentials: 'same-origin', cache: 'no-store' });
        const d = await res.json();
        if (!d || !d.ok) {
            document.getElementById('monSubtitle').textContent = 'Gagal memuat dari VPS: ' + (d?.message || 'Error');
            return;
        }
        document.getElementById('monSubtitle').textContent = 'Terhubung ke VPS • Update: ' + (d.server_time || '');
        document.getElementById('monOnlineCnt').textContent = String(d.online_count || 0);
        document.getElementById('monSelesaiCnt').textContent = String(d.selesai_count || 0);
        document.getElementById('monAvgNilai').textContent = String(d.avg_nilai || 0);

        const onBody = document.getElementById('monOnlineBody');
        const onList = d.online || [];
        if (onList.length === 0) {
            onBody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-3">Tidak ada siswa yang sedang online saat ini.</td></tr>';
        } else {
            onBody.innerHTML = onList.map(r => `<tr>
                <td class="fw-semibold">${escMon(r.nama_siswa)} <span class="text-muted">(${escMon(r.nis || '-')})</span></td>
                <td>${escMon(r.nama_kelas || '-')}</td>
                <td class="text-center">${r.soal_dijawab} / ${r.total_soal}</td>
                <td class="text-center">${parseInt(r.pelanggaran || 0, 10) > 0 ? `<span class="badge bg-danger">${r.pelanggaran}x</span>` : '<span class="badge bg-success-subtle text-success">0</span>'}</td>
                <td>${escMon(r.last_ping || '-')}</td>
                <td class="text-center">
                    <button type="button" class="btn btn-outline-warning btn-sm py-0 px-2" onclick="sendVpsAction(${activeMonQuizId}, ${parseInt(r.id_siswa, 10)}, 'reset_sesi')">Reset Sesi</button>
                </td>
            </tr>`).join('');
        }

        const finBody = document.getElementById('monSelesaiBody');
        const finList = d.selesai || [];
        if (finList.length === 0) {
            finBody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-3">Belum ada siswa yang submit di VPS.</td></tr>';
        } else {
            finBody.innerHTML = finList.map(r => `<tr>
                <td class="fw-semibold">${escMon(r.nama_siswa)} <span class="text-muted">(${escMon(r.nis || '-')})</span></td>
                <td>${escMon(r.nama_kelas || '-')}</td>
                <td class="text-center text-success fw-semibold">${r.jumlah_benar} / <span class="text-danger">${r.jumlah_salah}</span></td>
                <td class="text-center fw-bold">${r.nilai}</td>
                <td>${escMon(r.selesai_at || '-')}</td>
                <td class="text-center">
                    <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2" onclick="sendVpsAction(${activeMonQuizId}, ${parseInt(r.id_siswa, 10)}, 'reset_hasil')">Ulang Ujian</button>
                </td>
            </tr>`).join('');
        }
    } catch (e) {
        document.getElementById('monSubtitle').textContent = 'Koneksi ke VPS terputus.';
    }
}

async function sendVpsAction(qid, sid, act) {
    const label = act === 'reset_hasil' ? 'Hapus hasil & izinkan siswa mengulang ujian di VPS?' : 'Reset sesi aktif siswa di VPS?';
    if (!confirm(label)) return;
    const fd = new FormData();
    fd.append('ajax_vps_action', '1');
    fd.append('id_quiz', String(qid));
    fd.append('id_siswa', String(sid));
    fd.append('act', act);
    try {
        const res = await fetch('panel.php', { method: 'POST', body: fd, credentials: 'same-origin' });
        const d = await res.json();
        alert(d?.message || (d?.ok ? 'Berhasil.' : 'Gagal.'));
        fetchVpsMonitorNow();
    } catch (e) {
        alert('Gagal mengirim perintah ke VPS.');
    }
}
</script>
</body>
</html>
