<?php
/**
 * Update Aplikasi via GitHub — Khusus Admin E-Poin
 * - Mendukung Metode 1: Git CLI (git fetch + git pull --ff-only / sync aman + rollback)
 * - Mendukung Metode 2: Fallback GitHub ZIP (cURL + ZipArchive) untuk shared hosting tanpa Git CLI
 * - Selalu melindungi config/koneksi.php, folder uploads/, dapodik/, dan file sensitif lainnya
 */
session_start();
date_default_timezone_set('Asia/Jakarta');

if (!isset($_SESSION['level']) || strtolower(trim((string)$_SESSION['level'])) !== 'admin') {
    header('Location: ../login.php');
    exit;
}

require_once __DIR__ . '/../config/koneksi.php';

// Konfigurasi repositori resmi
define('UPD_GITHUB_OWNER', 'dianhr');
define('UPD_GITHUB_REPO', 'epoin');
define('UPD_GITHUB_BRANCH', 'main');
define('UPD_ROOT_DIR', realpath(__DIR__ . '/..'));

// CSRF Token
if (empty($_SESSION['upd_csrf_token'])) {
    $_SESSION['upd_csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['upd_csrf_token'];

function upd_h($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function upd_can_exec(): bool
{
    if (!function_exists('proc_open')) return false;
    $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
    return !in_array('proc_open', $disabled, true);
}

function upd_run_git(string $args): array
{
    if (!upd_can_exec()) {
        return ['code' => -1, 'out' => 'Fungsi proc_open dinonaktifkan di konfigurasi PHP server ini.'];
    }
    $safeDir = str_replace('\\', '/', (string)UPD_ROOT_DIR);
    $cmd = 'git -c safe.directory=' . escapeshellarg($safeDir) . ' ' . $args . ' 2>&1';
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $proc = @proc_open($cmd, $descriptors, $pipes, UPD_ROOT_DIR);
    if (!is_resource($proc)) {
        return ['code' => -1, 'out' => 'Gagal menjalankan perintah git.'];
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($proc);
    $out = trim($stdout . ($stderr !== '' ? "\n" . $stderr : ''));
    return ['code' => (int)$code, 'out' => $out];
}

function upd_github_api_latest(): array
{
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'Ekstensi PHP cURL tidak aktif.'];
    }
    $url = 'https://api.github.com/repos/' . UPD_GITHUB_OWNER . '/' . UPD_GITHUB_REPO . '/commits/' . UPD_GITHUB_BRANCH;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_USERAGENT      => 'EPoin-Updater/1.0',
        CURLOPT_HTTPHEADER     => ['Accept: application/vnd.github+json'],
    ]);
    $body = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($body === false || $http !== 200) {
        return ['ok' => false, 'error' => $err !== '' ? $err : ('GitHub API HTTP ' . $http . ' (pastikan repo publik atau gunakan Git CLI dengan SSH/Token).')];
    }
    $data = json_decode($body, true);
    if (!is_array($data) || empty($data['sha'])) {
        return ['ok' => false, 'error' => 'Respon GitHub API tidak valid.'];
    }
    return [
        'ok'      => true,
        'sha'     => (string)$data['sha'],
        'short'   => substr((string)$data['sha'], 0, 7),
        'message' => trim((string)($data['commit']['message'] ?? '')),
        'date'    => (string)($data['commit']['committer']['date'] ?? ''),
        'author'  => (string)($data['commit']['author']['name'] ?? ''),
    ];
}

function upd_is_protected_relpath(string $rel): bool
{
    $rel = ltrim(str_replace('\\', '/', $rel), '/');
    if ($rel === '' || strpos($rel, '..') !== false) return true;

    $exactProtected = [
        'config/koneksi.php',
        '.env',
    ];
    if (in_array(strtolower($rel), $exactProtected, true)) return true;

    $prefixProtected = [
        '.git/',
        'uploads/',
        'perpus/uploads/',
        'dapodik/',
    ];
    foreach ($prefixProtected as $pref) {
        if (stripos($rel, $pref) === 0) return true;
    }

    $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
    if (in_array($ext, ['sql', 'xlsx', 'xls', 'env', 'bak'], true)) return true;

    return false;
}

function upd_apply_github_zip(): array
{
    if (!function_exists('curl_init') || !class_exists('ZipArchive')) {
        return ['ok' => false, 'log' => 'PHP cURL dan ekstensi ZipArchive wajib aktif untuk metode Fallback ZIP.'];
    }
    $zipUrl  = 'https://github.com/' . UPD_GITHUB_OWNER . '/' . UPD_GITHUB_REPO . '/archive/refs/heads/' . UPD_GITHUB_BRANCH . '.zip';
    $tmpZip  = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'epoin_upd_' . time() . '.zip';
    $ch = curl_init($zipUrl);
    $fp = @fopen($tmpZip, 'wb');
    if (!$fp) {
        return ['ok' => false, 'log' => 'Tidak dapat membuat file sementara di ' . sys_get_temp_dir()];
    }
    curl_setopt_array($ch, [
        CURLOPT_FILE           => $fp,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => 60,
        CURLOPT_USERAGENT      => 'EPoin-Updater/1.0',
    ]);
    $okDl = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);
    fclose($fp);

    if (!$okDl || $http !== 200 || !is_file($tmpZip) || filesize($tmpZip) < 1024) {
        @unlink($tmpZip);
        return ['ok' => false, 'log' => 'Gagal mengunduh ZIP dari GitHub (HTTP ' . $http . '). ' . $err];
    }

    $zip = new ZipArchive();
    if ($zip->open($tmpZip) !== true) {
        @unlink($tmpZip);
        return ['ok' => false, 'log' => 'File ZIP dari GitHub rusak atau tidak bisa dibuka.'];
    }

    $updated = 0;
    $skipped = 0;
    $errors  = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entry = $zip->getNameIndex($i);
        if ($entry === false) continue;
        // Strip root folder prefix (mis. epoin-main/)
        $pos = strpos($entry, '/');
        if ($pos === false) continue;
        $rel = substr($entry, $pos + 1);
        if ($rel === '' || substr($rel, -1) === '/') continue;

        if (upd_is_protected_relpath($rel)) {
            $skipped++;
            continue;
        }

        $dest = UPD_ROOT_DIR . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        $dir  = dirname($dest);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            $errors[] = 'Gagal buat folder: ' . $rel;
            continue;
        }
        $content = $zip->getFromIndex($i);
        if ($content === false) {
            $errors[] = 'Gagal baca entri ZIP: ' . $rel;
            continue;
        }
        if (@file_put_contents($dest, $content) === false) {
            $errors[] = 'Gagal tulis file: ' . $rel;
            continue;
        }
        $updated++;
    }
    $zip->close();
    @unlink($tmpZip);

    $log = "Fallback ZIP selesai.\nFile diperbarui: {$updated}\nFile sensitif dilindungi (dilewati): {$skipped}";
    if (!empty($errors)) {
        $log .= "\nPeringatan (" . count($errors) . "):\n- " . implode("\n- ", array_slice($errors, 0, 10));
    }
    return ['ok' => empty($errors), 'log' => $log];
}

// ================= DIAGNOSA SERVER =================
$has_exec        = upd_can_exec();
$git_ver_res     = $has_exec ? upd_run_git('--version') : ['code' => -1, 'out' => ''];
$has_git_bin     = ($git_ver_res['code'] === 0);
$has_git_dir     = is_dir(UPD_ROOT_DIR . DIRECTORY_SEPARATOR . '.git');
$has_curl        = function_exists('curl_init');
$has_zip         = class_exists('ZipArchive');
$root_writable   = is_writable(UPD_ROOT_DIR);
$htaccess_txt    = @file_get_contents(UPD_ROOT_DIR . DIRECTORY_SEPARATOR . '.htaccess') ?: '';
$htaccess_git_ok = (strpos($htaccess_txt, '\.git') !== false);
$koneksi_ignored = ($has_git_bin && $has_git_dir) ? (upd_run_git('check-ignore config/koneksi.php')['code'] === 0) : true;

// ================= PROSES AKSI AJAX JSON =================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_GET['api'])) {
    header('Content-Type: application/json; charset=utf-8');
    $token = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrf_token, $token)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Token keamanan (CSRF) tidak valid. Muat ulang halaman.']);
        exit;
    }

    $act = trim((string)($_POST['act'] ?? ''));

    // 1. Cek update terbaru dari GitHub
    if ($act === 'check') {
        if ($has_git_bin && $has_git_dir) {
            $fetch = upd_run_git('fetch origin ' . UPD_GITHUB_BRANCH);
            if ($fetch['code'] !== 0) {
                echo json_encode(['ok' => false, 'error' => 'Gagal fetch dari GitHub.', 'log' => $fetch['out']]);
                exit;
            }
            $localSha  = upd_run_git('rev-parse --short HEAD')['out'];
            $remoteSha = upd_run_git('rev-parse --short origin/' . UPD_GITHUB_BRANCH)['out'];
            $behindCnt = (int)trim(upd_run_git('rev-list --count HEAD..origin/' . UPD_GITHUB_BRANCH)['out']);
            $incoming  = $behindCnt > 0
                ? upd_run_git('log HEAD..origin/' . UPD_GITHUB_BRANCH . ' --pretty=format:"%h | %ad | %s" --date=short -n 15')['out']
                : '';
            $dirtyOut  = upd_run_git('status --short')['out'];

            echo json_encode([
                'ok'        => true,
                'mode'      => 'git',
                'local_sha' => $localSha,
                'remote_sha'=> $remoteSha,
                'behind'    => $behindCnt,
                'incoming'  => $incoming,
                'dirty'     => $dirtyOut,
                'log'       => $behindCnt > 0
                    ? "Tersedia {$behindCnt} commit baru dari origin/" . UPD_GITHUB_BRANCH . " ({$localSha} -> {$remoteSha})."
                    : "Aplikasi sudah menggunakan versi terbaru ({$localSha}).",
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Fallback cek via GitHub API
        $api = upd_github_api_latest();
        if (!$api['ok']) {
            echo json_encode(['ok' => false, 'error' => $api['error']]);
            exit;
        }
        echo json_encode([
            'ok'         => true,
            'mode'       => 'zip',
            'local_sha'  => 'Non-Git',
            'remote_sha' => $api['short'],
            'behind'     => 1,
            'incoming'   => $api['short'] . ' | ' . substr($api['date'], 0, 10) . ' | ' . $api['message'],
            'dirty'      => '',
            'log'        => 'Versi terbaru di GitHub: ' . $api['short'] . ' — ' . $api['message'],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 2. Jalankan Update Aman via Git Pull (--ff-only)
    if ($act === 'pull_safe') {
        if (!$has_git_bin || !$has_git_dir) {
            echo json_encode(['ok' => false, 'error' => 'Git CLI atau folder .git tidak tersedia di server ini. Gunakan Metode Fallback ZIP.']);
            exit;
        }
        $fetch = upd_run_git('fetch origin ' . UPD_GITHUB_BRANCH);
        if ($fetch['code'] !== 0) {
            echo json_encode(['ok' => false, 'error' => 'Gagal menghubungi GitHub.', 'log' => $fetch['out']]);
            exit;
        }
        $pull = upd_run_git('pull --ff-only origin ' . UPD_GITHUB_BRANCH);
        $newSha = upd_run_git('rev-parse --short HEAD')['out'];
        if ($pull['code'] !== 0) {
            echo json_encode([
                'ok'    => false,
                'error' => 'Fast-forward pull tertahan karena ada perubahan lokal di server. Gunakan opsi "Sinkronisasi Paksa" jika ingin menyamakan penuh dengan GitHub.',
                'log'   => $pull['out'],
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        echo json_encode([
            'ok'      => true,
            'new_sha' => $newSha,
            'message' => 'Aplikasi berhasil diperbarui ke versi ' . $newSha . '.',
            'log'     => $pull['out'],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 3. Sinkronisasi Paksa (Reset Hard ke origin/main — file .gitignore tetap 100% aman)
    if ($act === 'reset_sync') {
        if (!$has_git_bin || !$has_git_dir) {
            echo json_encode(['ok' => false, 'error' => 'Git CLI atau folder .git tidak tersedia.']);
            exit;
        }
        $fetch = upd_run_git('fetch origin ' . UPD_GITHUB_BRANCH);
        if ($fetch['code'] !== 0) {
            echo json_encode(['ok' => false, 'error' => 'Gagal fetch dari GitHub.', 'log' => $fetch['out']]);
            exit;
        }
        $res = upd_run_git('reset --hard origin/' . UPD_GITHUB_BRANCH);
        $newSha = upd_run_git('rev-parse --short HEAD')['out'];
        echo json_encode([
            'ok'      => ($res['code'] === 0),
            'new_sha' => $newSha,
            'message' => $res['code'] === 0 ? 'Kode berhasil disinkronkan penuh ke GitHub (' . $newSha . ').' : 'Sinkronisasi gagal.',
            'log'     => $res['out'],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 4. Rollback ke commit tertentu
    if ($act === 'rollback') {
        if (!$has_git_bin || !$has_git_dir) {
            echo json_encode(['ok' => false, 'error' => 'Rollback hanya tersedia pada mode Git CLI.']);
            exit;
        }
        $sha = trim((string)($_POST['sha'] ?? ''));
        if (!preg_match('/^[0-9a-f]{7,40}$/i', $sha)) {
            echo json_encode(['ok' => false, 'error' => 'Hash commit tidak valid.']);
            exit;
        }
        $res = upd_run_git('reset --hard ' . $sha);
        echo json_encode([
            'ok'      => ($res['code'] === 0),
            'message' => $res['code'] === 0 ? 'Rollback berhasil ke commit ' . $sha . '.' : 'Rollback gagal.',
            'log'     => $res['out'],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 5. Fallback Update via GitHub ZIP
    if ($act === 'pull_zip') {
        $z = upd_apply_github_zip();
        echo json_encode([
            'ok'      => $z['ok'],
            'message' => $z['ok'] ? 'Update via GitHub ZIP berhasil diterapkan.' : 'Update ZIP selesai dengan catatan.',
            'log'     => $z['log'],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(['ok' => false, 'error' => 'Aksi tidak dikenali.']);
    exit;
}

// Ambil info versi & riwayat commit lokal untuk tampilan awal
$local_branch  = '-';
$local_commit  = '-';
$local_date    = '-';
$local_msg     = 'Repositori Git belum memiliki commit (jalankan fetch & reset ke origin/' . UPD_GITHUB_BRANCH . ').';
$local_history = [];
if ($has_git_bin && $has_git_dir) {
    $headCheck = upd_run_git('rev-parse --verify HEAD');
    if ($headCheck['code'] === 0) {
        $local_branch = trim(upd_run_git('rev-parse --abbrev-ref HEAD')['out']);
        $local_commit = trim(upd_run_git('rev-parse --short HEAD')['out']);
        $local_date   = trim(upd_run_git('log -1 --pretty=format:"%ad" --date=format:"%d %b %Y %H:%M"')['out']);
        $local_msg    = trim(upd_run_git('log -1 --pretty=format:"%s"')['out']);
        $histRaw      = upd_run_git('log -n 8 --pretty=format:"%h||%ad||%s" --date=format:"%d %b %Y %H:%M"')['out'];
        if ($histRaw !== '') {
            foreach (explode("\n", $histRaw) as $line) {
                $parts = explode('||', $line, 3);
                if (count($parts) === 3) {
                    $local_history[] = ['sha' => $parts[0], 'date' => $parts[1], 'msg' => $parts[2]];
                }
            }
        }
    } else {
        $local_branch = 'belum sinkron';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Update Aplikasi (GitHub) &bull; Admin E-Poin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root {
            --pw-forest: #053d2e;
            --pw-emerald: #065f46;
            --pw-cream: #f6f7f2;
            --pw-border: #dfe7e1;
        }
        body {
            background:
                radial-gradient(circle at 0% 0%, rgba(16,185,129,0.08), transparent 36%),
                radial-gradient(circle at 100% 0%, rgba(245,158,11,0.08), transparent 32%),
                var(--pw-cream);
            font-family: 'Plus Jakarta Sans', system-ui, sans-serif;
            color: #142822;
            min-height: 100vh;
        }
        .pw-ribbon {
            height: 4px;
            background: linear-gradient(90deg, #065f46 0%, #10b981 35%, #f59e0b 70%, #0284c7 100%);
            position: fixed; top: 0; left: 0; right: 0; z-index: 1060;
        }
        .upd-hero {
            background: linear-gradient(125deg, #043326 0%, #065f46 55%, #0f766e 100%);
            color: #fff;
            border-radius: 18px;
            padding: 22px 24px;
            border-bottom: 3px solid #f59e0b;
            box-shadow: 0 12px 28px rgba(4,51,38,0.18);
        }
        .upd-card {
            background: #fff;
            border: 1px solid var(--pw-border);
            border-radius: 16px;
            box-shadow: 0 6px 20px rgba(5,61,46,0.05);
        }
        .upd-console {
            background: #0f172a;
            color: #e2e8f0;
            font-family: Consolas, 'Courier New', monospace;
            font-size: 0.82rem;
            border-radius: 12px;
            padding: 14px 16px;
            min-height: 120px;
            max-height: 300px;
            overflow: auto;
            white-space: pre-wrap;
            word-break: break-word;
        }
        .min-w-0 { min-width: 0 !important; }
    </style>
</head>
<body class="pt-3 pb-5">
<div class="pw-ribbon"></div>

<div class="container" style="max-width: 1040px;">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
        <a href="admin.php" class="btn btn-light border rounded-pill btn-sm px-3 fw-semibold">
            <i class="bi bi-arrow-left me-1"></i>Kembali ke Dashboard Admin
        </a>
        <span class="badge rounded-pill text-bg-light border px-3 py-2 text-dark">
            <i class="bi bi-github me-1"></i><?= upd_h(UPD_GITHUB_OWNER . '/' . UPD_GITHUB_REPO) ?> (branch: <strong><?= upd_h(UPD_GITHUB_BRANCH) ?></strong>)
        </span>
    </div>

    <!-- Hero -->
    <div class="upd-hero mb-4">
        <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
            <div>
                <span class="badge rounded-pill mb-2" style="background:rgba(251,191,36,0.22);color:#fde68a;border:1px solid rgba(251,191,36,0.35);">
                    <i class="bi bi-shield-check me-1"></i>Safe GitHub Deployment
                </span>
                <h1 class="h4 fw-bold mb-1">Update Aplikasi E-Poin dari GitHub</h1>
                <p class="small mb-0 opacity-90">
                    Menarik kode stabil terbaru dari branch <strong><?= upd_h(UPD_GITHUB_BRANCH) ?></strong> secara aman.
                    File <code>config/koneksi.php</code> dan seluruh folder <code>uploads/</code> otomatis dilindungi.
                </p>
            </div>
            <div class="d-flex flex-wrap gap-2 flex-shrink-0">
                <button type="button" id="btnCheckUpd" class="btn btn-warning fw-bold rounded-pill px-4" onclick="updCheck()">
                    <i class="bi bi-arrow-repeat me-1"></i>Cek Update Terbaru
                </button>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <!-- Versi Saat Ini -->
        <div class="col-12 col-lg-7">
            <div class="upd-card p-3 p-md-4 h-100">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <h2 class="h6 fw-bold mb-0"><i class="bi bi-git text-success me-2"></i>Versi Terpasang di Server</h2>
                    <span class="badge rounded-pill bg-success-subtle text-success px-3"><?= upd_h($local_branch) ?></span>
                </div>
                <div class="p-3 rounded-3 bg-light border mb-3">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <span class="badge bg-dark font-monospace" id="lblLocalSha"><?= upd_h($local_commit) ?></span>
                        <span class="small text-muted"><?= upd_h($local_date) ?></span>
                    </div>
                    <div class="fw-semibold text-dark"><?= upd_h($local_msg) ?></div>
                </div>

                <!-- Status Hasil Cek Update -->
                <div id="updStatusBox" class="alert alert-light border rounded-3 small mb-3">
                    Klik tombol <strong>Cek Update Terbaru</strong> untuk membandingkan versi server dengan GitHub.
                </div>

                <!-- Tombol Aksi Update -->
                <div class="d-flex flex-wrap gap-2">
                    <?php if ($has_git_bin && $has_git_dir): ?>
                        <button type="button" id="btnPullSafe" class="btn btn-success rounded-pill px-4 fw-semibold" onclick="updRun('pull_safe', 'Tarik kode terbaru dari GitHub (mode aman fast-forward)?')">
                            <i class="bi bi-cloud-arrow-down-fill me-1"></i>Update Sekarang (Git Aman)
                        </button>
                        <button type="button" id="btnResetSync" class="btn btn-outline-warning text-dark rounded-pill px-3 fw-semibold" onclick="updRun('reset_sync', 'Sinkronisasi paksa menyamakan seluruh kode dengan GitHub (config/koneksi.php & uploads tetap aman). Lanjutkan?')">
                            <i class="bi bi-arrow-clockwise me-1"></i>Sinkronisasi Paksa
                        </button>
                    <?php endif; ?>
                    <?php if ($has_curl && $has_zip): ?>
                        <button type="button" id="btnPullZip" class="btn btn-outline-primary rounded-pill px-3 fw-semibold" onclick="updRun('pull_zip', 'Unduh & terapkan update via ZIP GitHub? File config/koneksi.php dan folder uploads/ tetap dilindungi.')">
                            <i class="bi bi-file-earmark-zip-fill me-1"></i>Update via ZIP (Fallback)
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Diagnosa Kesiapan Server -->
        <div class="col-12 col-lg-5">
            <div class="upd-card p-3 p-md-4 h-100">
                <h2 class="h6 fw-bold mb-3"><i class="bi bi-heart-pulse-fill text-success me-2"></i>Kesiapan Server</h2>
                <ul class="list-group list-group-flush small">
                    <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                        <span>Git CLI &amp; <code>proc_open</code></span>
                        <span class="badge rounded-pill <?= $has_git_bin ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning-emphasis' ?>">
                            <?= $has_git_bin ? 'Tersedia' : 'Tidak Aktif' ?>
                        </span>
                    </li>
                    <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                        <span>Folder <code>.git/</code> Terhubung</span>
                        <span class="badge rounded-pill <?= $has_git_dir ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning-emphasis' ?>">
                            <?= $has_git_dir ? 'Aktif' : 'Belum Init' ?>
                        </span>
                    </li>
                    <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                        <span>Fallback ZIP (<code>cURL</code> + <code>ZipArchive</code>)</span>
                        <span class="badge rounded-pill <?= ($has_curl && $has_zip) ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' ?>">
                            <?= ($has_curl && $has_zip) ? 'Siap' : 'Tidak Lengkap' ?>
                        </span>
                    </li>
                    <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                        <span>Proteksi <code>config/koneksi.php</code></span>
                        <span class="badge rounded-pill <?= $koneksi_ignored ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' ?>">
                            <?= $koneksi_ignored ? 'Aman (Ignored)' : 'Perlu Cek' ?>
                        </span>
                    </li>
                    <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                        <span>Blokir <code>.git/</code> di <code>.htaccess</code></span>
                        <span class="badge rounded-pill <?= $htaccess_git_ok ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' ?>">
                            <?= $htaccess_git_ok ? 'Terproteksi' : 'Belum Diblokir' ?>
                        </span>
                    </li>
                    <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                        <span>Izin Tulis Folder Webroot</span>
                        <span class="badge rounded-pill <?= $root_writable ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' ?>">
                            <?= $root_writable ? 'Writable' : 'Read-Only' ?>
                        </span>
                    </li>
                </ul>
            </div>
        </div>
    </div>

    <!-- Log Console -->
    <div class="upd-card p-3 p-md-4 mb-4">
        <div class="d-flex align-items-center justify-content-between mb-2">
            <h2 class="h6 fw-bold mb-0"><i class="bi bi-terminal-fill text-dark me-2"></i>Log Proses Update</h2>
            <span class="small text-muted" id="updTimeLabel">Siap</span>
        </div>
        <div id="updConsole" class="upd-console">Menunggu perintah admin...</div>
    </div>

    <!-- Riwayat Commit & Rollback -->
    <?php if (!empty($local_history)): ?>
    <div class="upd-card p-3 p-md-4">
        <h2 class="h6 fw-bold mb-3"><i class="bi bi-clock-history text-primary me-2"></i>Riwayat Versi Lokal &amp; Rollback Cepat</h2>
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th style="width:95px;">Commit</th>
                        <th style="width:155px;">Tanggal</th>
                        <th>Pesan Perubahan</th>
                        <th class="text-end" style="width:120px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($local_history as $idx => $h): ?>
                    <tr>
                        <td><span class="badge <?= $idx === 0 ? 'bg-success' : 'bg-secondary' ?> font-monospace"><?= upd_h($h['sha']) ?></span></td>
                        <td class="text-muted"><?= upd_h($h['date']) ?></td>
                        <td class="fw-medium text-dark"><?= upd_h($h['msg']) ?></td>
                        <td class="text-end">
                            <?php if ($idx === 0): ?>
                                <span class="badge bg-success-subtle text-success rounded-pill">Aktif</span>
                            <?php else: ?>
                                <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2 rounded-pill" onclick="updRollback('<?= upd_h($h['sha']) ?>')">
                                    Rollback
                                </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>

<script>
const UPD_CSRF = <?= json_encode($csrf_token) ?>;
const logEl    = document.getElementById('updConsole');
const statEl   = document.getElementById('updStatusBox');
const timeEl   = document.getElementById('updTimeLabel');

function setBusy(busy) {
    ['btnCheckUpd','btnPullSafe','btnResetSync','btnPullZip'].forEach(id => {
        const b = document.getElementById(id);
        if (b) b.disabled = busy;
    });
}

function writeLog(text) {
    if (logEl) logEl.textContent = text || '(tidak ada output)';
    if (timeEl) timeEl.textContent = 'Terakhir: ' + new Date().toLocaleTimeString('id-ID');
}

async function postUpd(payload) {
    const fd = new FormData();
    fd.append('csrf_token', UPD_CSRF);
    Object.keys(payload).forEach(k => fd.append(k, payload[k]));
    const res = await fetch('update_aplikasi.php?api=1', { method: 'POST', body: fd });
    return await res.json();
}

async function updCheck() {
    setBusy(true);
    writeLog('Menghubungi GitHub untuk memeriksa commit terbaru...');
    try {
        const d = await postUpd({ act: 'check' });
        if (!d.ok) {
            statEl.className = 'alert alert-danger rounded-3 small mb-3';
            statEl.textContent = d.error || 'Gagal memeriksa update.';
            writeLog(d.log || d.error || 'Gagal.');
            return;
        }
        if (d.behind > 0) {
            statEl.className = 'alert alert-warning rounded-3 small mb-3';
            statEl.innerHTML = '<strong>Update tersedia!</strong> Versi server <code>' + d.local_sha + '</code> &rarr; GitHub <code>' + d.remote_sha + '</code> (' + d.behind + ' commit baru).';
            writeLog(d.log + (d.incoming ? '\n\nDaftar perubahan masuk:\n' + d.incoming : '') + (d.dirty ? '\n\nPerubahan lokal di server:\n' + d.dirty : ''));
        } else {
            statEl.className = 'alert alert-success rounded-3 small mb-3';
            statEl.innerHTML = '<i class="bi bi-check-circle-fill me-1"></i><strong>Aplikasi sudah paling baru</strong> (commit <code>' + d.local_sha + '</code>).';
            writeLog(d.log + (d.dirty ? '\n\nPerubahan lokal di server:\n' + d.dirty : ''));
        }
    } catch (e) {
        writeLog('Error jaringan: ' + e.message);
    } finally {
        setBusy(false);
    }
}

async function updRun(act, confirmMsg) {
    if (!confirm(confirmMsg)) return;
    setBusy(true);
    writeLog('Menjalankan proses update (' + act + ')... Mohon tunggu, jangan tutup halaman.');
    try {
        const d = await postUpd({ act });
        writeLog((d.message ? d.message + '\n\n' : '') + (d.log || d.error || ''));
        if (d.ok) {
            statEl.className = 'alert alert-success rounded-3 small mb-3';
            statEl.innerHTML = '<i class="bi bi-check-circle-fill me-1"></i>' + (d.message || 'Update berhasil!') + ' <a href="update_aplikasi.php" class="fw-bold ms-2">Muat Ulang Halaman</a>';
        } else {
            statEl.className = 'alert alert-danger rounded-3 small mb-3';
            statEl.textContent = d.error || d.message || 'Update gagal.';
        }
    } catch (e) {
        writeLog('Error jaringan: ' + e.message);
    } finally {
        setBusy(false);
    }
}

async function updRollback(sha) {
    if (!confirm('Yakin ingin rollback kode aplikasi ke commit ' + sha + '?')) return;
    setBusy(true);
    writeLog('Menjalankan rollback ke commit ' + sha + '...');
    try {
        const d = await postUpd({ act: 'rollback', sha });
        writeLog((d.message ? d.message + '\n\n' : '') + (d.log || d.error || ''));
        if (d.ok) {
            statEl.className = 'alert alert-warning rounded-3 small mb-3';
            statEl.innerHTML = d.message + ' <a href="update_aplikasi.php" class="fw-bold ms-2">Muat Ulang Halaman</a>';
        } else {
            statEl.className = 'alert alert-danger rounded-3 small mb-3';
            statEl.textContent = d.error || 'Rollback gagal.';
        }
    } catch (e) {
        writeLog('Error: ' + e.message);
    } finally {
        setBusy(false);
    }
}
</script>
</body>
</html>
